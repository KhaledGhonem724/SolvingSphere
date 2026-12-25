<?php

use App\Models\Problem;
use App\Models\Sheet;
use App\Models\Submission;
use App\Models\User;

beforeEach(function () {
    [$this->owner, $this->other] = User::factory()->count(2)->create();
    $this->actingAs($this->owner);
    $this->problems = Problem::factory()->count(5)->sequence(fn ($s) => ['problem_handle' => "p-{$s->index}", 'title' => "Problem {$s->index}"])->create();
    $this->sheet = Sheet::create(['title' => 'Basics', 'description' => 'Start here', 'visibility' => 'public', 'owner_id' => $this->owner->user_handle]);
    $this->sheet->addProblems($this->problems->take(4)->pluck('id'));
    $this->url = "/sheet/{$this->sheet->id}";
    $this->arrange = fn (array $problems, array $sections) => $this->putJson("{$this->url}/order", compact('problems', 'sections'));
    /** What the page shows: each section with its handles */
    $this->shown = function (?Sheet $sheet = null) {
        $sheet = ($sheet ?? $this->sheet)->fresh();
        $titles = $sheet->sections->pluck('title', 'id');

        return $sheet->problems()->get()->map(fn ($problem) => ($titles[$problem->pivot->section_id] ?? '-').':'.$problem->problem_handle)->all();
    };
});

test('the owner changes the name, the text and who can see it', function () {
    $this->put($this->url, ['title' => '', 'visibility' => 'secret'])->assertSessionHasErrors(['title', 'visibility']);
    $this->put($this->url, ['title' => 'Week 1', 'description' => "One\nTwo", 'visibility' => 'private'])->assertRedirect($this->url)->assertSessionHasNoErrors();
    expect($this->sheet->fresh()->only(['title', 'description', 'visibility']))->toBe(['title' => 'Week 1', 'description' => "One\nTwo", 'visibility' => 'private']);
    $first = $this->sheet->fresh()->share_token;
    expect($first)->not->toBeNull();

    // Saving again keeps the link, and so does making it public
    $this->put($this->url, ['title' => 'Week 1', 'visibility' => 'private']);
    $this->put($this->url, ['title' => 'Week 1', 'visibility' => 'public']);
    $this->get("/sheet/shared/{$first}")->assertOk();

    // Many may know the link by now
    $this->put($this->url, ['title' => 'Week 1', 'visibility' => 'private']);
    $this->get("/sheet/shared/{$first}")->assertNotFound();
});

test('sections and order are saved together, and what is left out is deleted', function () {
    ($this->arrange)(['p-3'], [
        ['id' => null, 'title' => 'Warm up', 'problems' => ['p-1', 'p-0']],
        ['id' => null, 'title' => 'Hard', 'problems' => ['p-2']],
        ['id' => null, 'title' => 'Later', 'problems' => []],
    ])->assertOk();
    expect(($this->shown)())->toBe(['-:p-3', 'Warm up:p-1', 'Warm up:p-0', 'Hard:p-2'])
        ->and($this->sheet->sections()->pluck('title')->all())->toBe(['Warm up', 'Hard', 'Later']);

    [$warm, $hard] = $this->sheet->sections()->pluck('id');
    ($this->arrange)([], [
        ['id' => $hard, 'title' => 'Harder', 'problems' => ['p-2', 'p-3']],
        ['id' => $warm, 'title' => 'Warm up', 'problems' => ['p-0', 'p-1']],
    ])->assertOk();
    expect(($this->shown)())->toBe(['Harder:p-2', 'Harder:p-3', 'Warm up:p-0', 'Warm up:p-1'])
        ->and($this->sheet->sections()->pluck('id')->all())->toBe([$hard, $warm]);

    $this->get($this->url)->assertInertia(fn ($page) => $page->where('sheet.sections.0.title', 'Harder')->where('sheet.problems.0.pivot.section_id', $hard));
});

test('an order that does not fit the sheet changes nothing', function (array $problems) {
    ($this->arrange)($problems, [['id' => null, 'title' => 'New', 'problems' => []]])->assertUnprocessable();
    expect(($this->shown)())->toBe(['-:p-0', '-:p-1', '-:p-2', '-:p-3'])->and($this->sheet->sections()->count())->toBe(0);
})->with([
    'one is missing' => [['p-0', 'p-1', 'p-2']],
    'one is not in the sheet' => [['p-0', 'p-1', 'p-2', 'p-4']],
    'one is there twice' => [['p-0', 'p-1', 'p-2', 'p-2']],
    'one too many' => [['p-0', 'p-1', 'p-2', 'p-3', 'p-3']],
]);

test('a section of another sheet is never touched', function () {
    $theirs = Sheet::create(['title' => 'T', 'visibility' => 'public', 'owner_id' => $this->other->user_handle]);
    $section = $theirs->sections()->create(['title' => 'Theirs', 'position' => 0]);

    ($this->arrange)([], [['id' => $section->id, 'title' => 'Mine', 'problems' => ['p-0', 'p-1', 'p-2', 'p-3']]])->assertOk();
    expect($section->fresh()->title)->toBe('Theirs')->and($this->sheet->sections()->sole()->id)->not->toBe($section->id);
});

test('new problems go to the last section or to the one that was asked for', function () {
    ($this->arrange)([], [['title' => 'A', 'problems' => ['p-0', 'p-1']], ['title' => 'B', 'problems' => ['p-2']], ['title' => 'C', 'problems' => ['p-3']]]);
    [$a, , $c] = $this->sheet->sections()->pluck('id');
    $list = "/my-lists/sheet/{$this->sheet->id}";

    $this->postJson($list, ['problems' => ['p-4']])->assertOk();
    expect(($this->shown)())->toBe(['A:p-0', 'A:p-1', 'B:p-2', 'C:p-3', 'C:p-4']);

    $this->deleteJson($list, ['problems' => ['p-4']]);
    $this->postJson($list, ['problems' => ['p-4'], 'section' => $a]);
    expect(($this->shown)())->toBe(['A:p-0', 'A:p-1', 'A:p-4', 'B:p-2', 'C:p-3']);

    $this->deleteJson($list, ['problems' => ['p-4']]);
    $this->postJson("{$list}/paste", ['line' => 'p-4', 'section' => $a])->assertOk();
    expect(($this->shown)()[2])->toBe('A:p-4');
});

test('undo brings back the section and the note', function () {
    ($this->arrange)(['p-0'], [['title' => 'A', 'problems' => ['p-1', 'p-2', 'p-3']]]);
    $this->putJson("{$this->url}/note", ['problem' => 'p-2', 'note' => 'Think of a stack'])->assertOk();
    $pivot = $this->sheet->problems()->firstWhere('problem_handle', 'p-2')->pivot;
    $list = "/my-lists/sheet/{$this->sheet->id}";
    $undo = fn (?int $section) => $this->postJson("{$list}/restore", ['problems' => ['p-2'], 'position' => $pivot->position, 'note' => $pivot->note, 'section' => $section])->assertOk();

    $this->deleteJson($list, ['problems' => ['p-2']]);
    $undo($pivot->section_id);
    expect(($this->shown)())->toBe(['-:p-0', 'A:p-1', 'A:p-2', 'A:p-3'])
        ->and($this->sheet->problems()->firstWhere('problem_handle', 'p-2')->pivot->note)->toBe('Think of a stack');

    $this->deleteJson($list, ['problems' => ['p-2']]);
    $undo(null);
    expect(($this->shown)()[1])->toBe('-:p-2');
});

test('only the owner changes a sheet', function () {
    $this->actingAs($this->other);
    $this->put($this->url, ['title' => 'Hacked', 'visibility' => 'public'])->assertForbidden();
    ($this->arrange)(['p-3', 'p-2', 'p-1', 'p-0'], [])->assertForbidden();
    $this->putJson("{$this->url}/note", ['problem' => 'p-0', 'note' => 'x'])->assertForbidden();
    expect(($this->shown)()[0])->toBe('-:p-0')->and($this->sheet->fresh()->title)->toBe('Basics');
});

test('the page shows notes to all and to each what they solved', function () {
    $this->putJson("{$this->url}/note", ['problem' => 'p-1', 'note' => 'Start small'])->assertOk();
    $this->putJson("{$this->url}/note", ['problem' => 'p-4', 'note' => 'Not in it'])->assertNotFound();
    $submit = fn (int $index, string $result) => Submission::factory()->create([
        'owner_id' => $this->other->user_handle, 'problem_id' => $this->problems[$index]->id, 'result' => $result,
    ]);
    $submit(0, 'succeeded');
    $submit(1, 'failed');

    $this->actingAs($this->other)->get($this->url)->assertInertia(fn ($page) => $page
        ->where('states', ['p-0' => 'solved', 'p-1' => 'attempted'])->where('sheet.problems.1.pivot.note', 'Start small'));
    $this->actingAs($this->owner)->get($this->url)->assertInertia(fn ($page) => $page->has('states', 0));

    $this->putJson("{$this->url}/note", ['problem' => 'p-1', 'note' => ''])->assertOk();
    expect($this->sheet->problems()->firstWhere('problem_handle', 'p-1')->pivot->note)->toBeNull();
});

test('a copy has everything and belongs to who made it', function () {
    ($this->arrange)(['p-3'], [['title' => 'A', 'problems' => ['p-1']], ['title' => 'B', 'problems' => ['p-2', 'p-0']]]);
    $this->putJson("{$this->url}/note", ['problem' => 'p-2', 'note' => 'Hint']);

    $this->actingAs($this->other)->post("{$this->url}/copy", ['title' => 'My basics'])->assertSessionHasNoErrors();
    $copy = Sheet::firstWhere('title', 'My basics');
    expect($copy->only(['owner_id', 'visibility', 'description']))->toBe(['owner_id' => $this->other->user_handle, 'visibility' => 'private', 'description' => 'Start here'])
        ->and(($this->shown)($copy))->toBe(['-:p-3', 'A:p-1', 'B:p-2', 'B:p-0'])
        ->and($copy->problems()->firstWhere('problem_handle', 'p-2')->pivot->note)->toBe('Hint')
        ->and($copy->share_token)->not->toBe($this->sheet->share_token);

    // They are apart from now on
    ($this->arrange)(['p-0', 'p-1', 'p-2', 'p-3'], []);
    $this->actingAs($this->owner)->delete($this->url);
    expect(($this->shown)($copy))->toBe(['-:p-3', 'A:p-1', 'B:p-2', 'B:p-0']);
});

test('a private sheet is copied only by those who have its link', function () {
    $this->sheet->setVisibility('private');
    $this->sheet->save();
    $copy = fn (array $data) => $this->actingAs($this->other)->post("{$this->url}/copy", ['title' => 'C'] + $data);

    $copy([])->assertForbidden();
    $copy(['token' => 'wrong'])->assertForbidden();
    $copy(['token' => $this->sheet->share_token])->assertRedirect();
    expect(Sheet::count())->toBe(2);
});

test('sheets are offered for weeks and contests with the problems that fit there', function () {
    $private = fn (User $owner, string $title) => tap(Sheet::create(['title' => $title, 'visibility' => 'private', 'owner_id' => $owner->user_handle]))
        ->addProblems($this->problems->take(1)->pluck('id'));
    $private($this->other, 'Basics hidden');
    $private($this->owner, 'Basics mine');
    Sheet::create(['title' => 'Basics empty', 'visibility' => 'public', 'owner_id' => $this->owner->user_handle]);

    expect($this->getJson('/sheet-picker?q=basics')->assertOk()->json('*.title'))->toEqualCanonicalizing(['Basics', 'Basics mine']);
    expect($this->actingAs($this->other)->getJson('/sheet-picker')->json('*.title'))->toBe(['Basics hidden', 'Basics']);

    Problem::query()->update(['website' => 'Codeforces']);
    $this->problems[1]->fresh()->update(['website' => 'LeetCode']);
    $this->getJson("{$this->url}/problems")->assertOk()->assertJsonPath('problems.*.problem_handle', ['p-0', 'p-2', 'p-3'])->assertJsonPath('left_out', 1);
    $this->getJson('/sheet/'.Sheet::firstWhere('title', 'Basics mine')->id.'/problems')->assertForbidden();
});
