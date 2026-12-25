<?php

use App\Models\Conversation;
use App\Models\Group;
use App\Models\GroupEvent;
use App\Models\Problem;
use App\Models\Submission;
use App\Models\Training;
use App\Models\TrainingWeek;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-10 12:00'));
    $this->people = collect(['owner', 'coach', 'ali', 'mona', 'stranger'])
        ->mapWithKeys(fn ($handle) => [$handle => User::factory()->create(['user_handle' => $handle, 'name' => ucfirst($handle)])]);
    $this->group = Group::create(['name' => 'Team', 'membership' => 'apply', 'owner_id' => 'owner', 'is_public' => true]);
    foreach (['owner' => 'admin', 'coach' => 'coach', 'ali' => 'member', 'mona' => 'member'] as $handle => $role) {
        $this->group->people()->attach($handle, ['role' => $role, 'status' => 'active']);
    }
    $this->problems = Problem::factory()->count(6)->sequence(fn ($s) => ['problem_handle' => "p-{$s->index}", 'title' => "Problem {$s->index}"])
        ->create(['testcases' => json_encode([['input' => '1', 'output' => '1']])]);
    $this->as = fn (string $handle) => $this->actingAs($this->people[$handle]);
    $this->manage = "/groups/{$this->group->id}/manage/trainings";

    /** A level of weeks with two problems each. The first opened so many weeks ago. */
    $this->level = function (int $ago = 0, int $weeks = 3, array $more = []): Training {
        $training = $this->group->trainings()->create($more + ['level' => 1, 'title' => 'Basics', 'status' => 'open', 'coach_id' => 'coach']);
        foreach (range(0, $weeks - 1) as $index) {
            $training->weeks()->create(['title' => "Topic $index", 'opens_at' => now()->subWeeks($ago)->addWeeks($index)->subHour(), 'session_at' => now()->subWeeks($ago)->addWeeks($index)->addDay()])
                ->problems()->sync([$this->problems[$index * 2]->id => ['position' => 0], $this->problems[$index * 2 + 1]->id => ['position' => 1]]);
        }

        return $training;
    };
    $this->solve = fn (string $handle, int $problem, string $result = 'succeeded', $at = null) => Submission::factory()->create([
        'owner_id' => $handle, 'problem_id' => $this->problems[$problem]->id, 'status' => 'done', 'result' => $result, 'created_at' => $at ?? now(),
    ]);
    $this->props = fn ($response, string $key) => data_get($response->assertOk()->viewData('page')['props'], $key);
    $this->rows = fn (Training $training) => collect(($this->props)(($this->as)('coach')->get("{$this->manage}/{$training->id}"), 'students'))->keyBy('user_handle');
});

test('a coach makes a whole level, a member enrolls and solves, and the coach sees it', function () {
    ($this->as)('coach')->post($this->manage, [
        'level' => 1, 'title' => 'Basics', 'status' => 'open', 'coach_id' => 'coach', 'min_solved' => 50, 'min_attended' => 1,
        'weeks' => 3, 'opens_at' => '2026-11-10T08:00:00Z', 'session_at' => '2026-11-10T17:00:00Z', 'place' => 'Lab 3',
    ])->assertSessionHasNoErrors();
    $training = Training::sole();
    [$first, $second] = $training->weeks;
    expect($training->weeks)->toHaveCount(3)
        ->and($first->opens_at->toDateTimeString())->toBe('2026-11-10 10:00:00')
        ->and($second->session_at->toDateTimeString())->toBe('2026-11-17 19:00:00');

    $this->put("{$this->manage}/{$training->id}/weeks/{$first->id}", [
        'title' => 'Loops', 'opens_at' => '2026-11-10T08:00:00Z', 'session_at' => '2026-11-10T17:00:00Z', 'session_minutes' => 90, 'place' => 'Lab 3',
        'slides_url' => 'https://example.test/slides', 'recording_url' => '', 'problems' => ['p-1', 'p-0'],
    ])->assertSessionHasNoErrors();
    expect($first->problems()->pluck('problem_handle')->all())->toBe(['p-1', 'p-0']);

    // The sheet is for those who are enrolled
    $url = $training->card()['url'];
    ($this->as)('ali')->get($url)->assertInertia(fn ($page) => $page->component('trainings/Show')
        ->where('me', null)->where('can.enroll', true)->where('weeks.0.problems', null)->where('weeks.0.links', null)->where('weeks.0.count', 2));
    $this->post("$url/enroll")->assertSessionHasNoErrors();
    $this->post("$url/enroll")->assertSessionHasNoErrors();
    expect($training->enrolled()->count())->toBe(1);

    ($this->solve)('ali', 1, 'failed');
    ($this->solve)('ali', 1);
    ($this->solve)('ali', 0, 'failed');
    $this->get($url)->assertInertia(fn ($page) => $page->where('weeks.0.problems.0.mine', ['state' => 'solved', 'wrong' => 1])
        ->where('weeks.0.problems.1.mine', ['state' => 'tried', 'wrong' => 1])->where('weeks.0.links.slides_url', 'https://example.test/slides')
        ->where('weeks.0.mine.state', 'done')->where('weeks.1.problems', null)->where('weeks.1.mine.state', 'locked'));
    foreach (['/dashboard', '/trainings', "/groups/{$this->group->id}"] as $page) {
        $key = str_starts_with($page, '/groups') ? 'mine' : 'trainings';
        expect(($this->props)($this->get($page), $key))->toHaveCount(1);
    }

    ($this->as)('coach')->put("{$this->manage}/{$training->id}/weeks/{$first->id}/attendance", ['present' => ['ali', 'stranger']])->assertSessionHasNoErrors();
    $row = ($this->rows)($training)['ali'];
    expect($row['weeks'][0])->toMatchArray(['solved' => 1, 'total' => 2, 'state' => 'done', 'attended' => true])
        ->and($row['attended'])->toBe(1)->and($row['state'])->toBeNull()
        ->and(DB::table('training_attendances')->count())->toBe(1);
});

test('who falls behind and who is ready', function () {
    $training = ($this->level)(3, 3, ['min_solved' => 50]);
    $training->enrolled()->attach(['ali', 'mona']);
    foreach ([0, 2, 4] as $problem) {
        ($this->solve)('ali', $problem);
    }
    ($this->solve)('mona', 0);
    $rows = ($this->rows)($training);
    expect($rows['ali']['state'])->toBe('ready')->and($rows['mona']['state'])->toBe('behind')
        ->and(array_column($rows['mona']['weeks'], 'state'))->toBe(['done', 'behind', 'behind']);

    // The week that runs now is not late yet
    $now = ($this->level)(0, 2);
    $now->enrolled()->attach('mona');
    expect(($this->rows)($now)['mona'])->state->toBeNull()->weeks->toMatchArray([0 => ['id' => $now->weeks[0]->id, 'solved' => 1, 'total' => 2, 'state' => 'current', 'attended' => null]]);

    // Enough sheets, but too few sessions are left
    $training->update(['min_attended' => 3]);
    expect(($this->rows)($training)['ali']['state'])->toBeNull();
    $training->weeks[0]->update(['attendance_at' => now()]);
    expect(($this->rows)($training)['ali']['state'])->toBe('behind');
});

test('the final contest counts only when it was taken in its time', function () {
    $final = $this->group->events()->create(['type' => 'contest', 'title' => 'Final', 'user_id' => 'coach', 'starts_at' => now()->subHours(3), 'ends_at' => now()->subHour()]);
    $final->problems()->sync([$this->problems[5]->id => ['position' => 0]]);
    $training = ($this->level)(3, 1, ['min_solved' => 50, 'final_event_id' => $final->id]);
    $training->enrolled()->attach(['ali', 'mona']);
    foreach (['ali', 'mona'] as $handle) {
        ($this->solve)($handle, 0);
    }
    ($this->solve)('ali', 5, 'failed', now()->subHours(2));
    ($this->solve)('mona', 5, 'succeeded', now());
    $rows = ($this->rows)($training);
    expect($rows['ali']['state'])->toBe('ready')->and($rows['mona']['state'])->toBe('behind')->and($rows['mona']['final'])->toBeFalse();

    $final->delete();
    expect(($this->rows)($training->fresh())['mona']['state'])->toBe('ready');
});

test('students who are done move to the next level and are told', function () {
    $training = ($this->level)(3, 1);
    $next = ($this->level)(0, 1, ['level' => 2, 'title' => 'More', 'status' => 'coach']);
    $draft = ($this->level)(0, 1, ['level' => 3, 'title' => 'Secret', 'status' => 'draft']);
    $training->enrolled()->attach(['ali', 'mona']);
    ($this->level)(0, 1, ['level' => 4, 'title' => 'Far']);
    $url = "{$this->manage}/{$training->id}";
    expect(array_column(($this->props)(($this->as)('coach')->get($url), 'next'), 'id'))->toBe([$next->id]);

    ($this->as)('coach')->post("$url/finish", ['handles' => ['ali'], 'to' => $draft->id])->assertNotFound();
    $this->post("$url/finish", ['handles' => ['ali', 'stranger'], 'to' => $next->id])->assertSessionHasNoErrors();
    expect(($this->rows)($training)['ali']['state'])->toBe('finished')
        ->and($next->enrolled()->allRelatedIds()->all())->toBe(['ali'])
        ->and($this->people['ali']->notifications()->sole()->type)->toBe('training');

    $this->post("$url/finish", ['handles' => ['mona']])->assertSessionHasNoErrors();
    $this->post("$url/finish", ['handles' => ['mona']])->assertSessionHasNoErrors();
    expect($this->people['mona']->notifications()->sole()->type)->toBe('training_done');
    // Finished is not left by a click, and a coach can bring somebody back
    ($this->as)('mona')->delete($training->card()['url'].'/enroll');
    expect(($this->rows)($training)['mona']['state'])->toBe('finished');
    $this->post("$url/students", ['user_handle' => '@mona'])->assertSessionHasNoErrors();
    expect(($this->rows)($training)['mona']['state'])->not->toBe('finished');
    ($this->as)('ali')->get('/trainings')->assertInertia(fn ($page) => $page->has('trainings', 1)->has('finished', 1));
    $this->get('/notifications')->assertOk();
});

test('enrolling follows the state of the level', function () {
    $training = ($this->level)();
    $url = $training->card()['url'];
    foreach (['coach' => 403, 'closed' => 403, 'draft' => 404] as $status => $answer) {
        $training->update(['status' => $status]);
        ($this->as)('ali')->post("$url/enroll")->assertStatus($answer);
    }
    $this->get($url)->assertNotFound();
    ($this->as)('coach')->get($url)->assertOk();
    $this->post("{$this->manage}/{$training->id}/students", ['user_handle' => 'stranger'])->assertSessionHasErrors('user_handle');

    $training->update(['status' => 'open']);
    ($this->as)('stranger')->post("$url/enroll")->assertForbidden();
    ($this->as)('ali')->post("$url/enroll");
    $this->delete("$url/enroll");
    expect($training->enrolled()->count())->toBe(0);
});

test('who left the community is not followed, and is back with everything when they return', function () {
    $training = ($this->level)(1);
    $training->enrolled()->attach(['ali', 'mona']);
    $this->group->people()->detach('ali');
    expect(($this->rows)($training)->keys()->all())->toBe(['mona'])
        ->and(($this->props)(($this->as)('ali')->get('/trainings'), 'trainings'))->toBe([]);

    $this->group->people()->attach('ali', ['role' => 'member', 'status' => 'active']);
    expect(($this->rows)($training)->keys()->all())->toBe(['ali', 'mona']);
});

test('attendance is marked from the day of the session, and only for the students', function () {
    $training = ($this->level)(1, 3);
    $training->enrolled()->attach(['ali', 'mona']);
    [$past, $today, $later] = $training->weeks;
    $url = fn (TrainingWeek $week) => "{$this->manage}/{$training->id}/weeks/{$week->id}";
    ($this->as)('coach')->get($url($later).'/attendance')->assertNotFound();
    $this->put($url($later).'/attendance', ['present' => []])->assertStatus(422);
    $this->put($url($past).'/attendance', ['present' => ['ali', 'mona']]);
    $this->put($url($past).'/attendance', ['present' => ['mona']]);
    expect($past->attendees()->allRelatedIds()->all())->toBe(['mona']);

    // A session that moves to a later day starts over
    $this->put($url($past), ['title' => '', 'opens_at' => '2026-11-03', 'session_at' => '2026-12-01T17:00:00Z', 'session_minutes' => 60, 'problems' => []])->assertSessionHasNoErrors();
    expect($past->fresh()->attendance_at)->toBeNull()->and($past->attendees()->count())->toBe(0);
});

test('a message goes to each chosen student in private', function () {
    $training = ($this->level)();
    $training->enrolled()->attach(['ali', 'mona', 'coach']);
    $this->people['mona']->blocked()->attach('coach');
    ($this->as)('coach')->post("{$this->manage}/{$training->id}/message", ['handles' => ['ali', 'mona', 'coach', 'stranger'], 'content' => 'Come back'])
        ->assertSessionHas('success', 'Message sent.');
    $chat = Conversation::sole();
    expect($chat->messages()->sole()->content)->toBe('Come back')->and([$chat->first_id, $chat->second_id])->toContain('ali', 'coach');
    $this->post("{$this->manage}/{$training->id}/message", ['handles' => ['stranger'], 'content' => 'x'])->assertStatus(422);
});

test('wrong values are refused', function () {
    $training = ($this->level)();
    $week = $training->weeks[0];
    $other = Group::create(['name' => 'Other', 'membership' => 'open', 'owner_id' => 'owner']);
    $event = GroupEvent::create(['group_id' => $other->id, 'type' => 'contest', 'title' => 'X', 'user_id' => 'owner', 'starts_at' => now(), 'ends_at' => now()->addHour()]);
    $good = ['level' => 1, 'title' => 'A', 'status' => 'open', 'min_solved' => 50, 'min_attended' => 0];
    ($this->as)('coach');
    foreach ([['coach_id' => 'ali'], ['status' => 'x'], ['min_solved' => 101], ['final_event_id' => $event->id]] as $bad) {
        $this->put("{$this->manage}/{$training->id}", $bad + $good)->assertSessionHasErrors(array_keys($bad));
    }
    $sheet = ['opens_at' => '2026-11-10', 'session_minutes' => 60, 'problems' => ['p-0']];
    foreach ([['slides_url' => 'javascript:alert(1)'], ['opens_at' => ''], ['problems' => ['p-0', 'p-0']], ['problems' => ['none']]] as $bad) {
        $this->put("{$this->manage}/{$training->id}/weeks/{$week->id}", $bad + $sheet)->assertInvalid();
    }
    $this->post($this->manage, $good + ['weeks' => 2, 'opens_at' => '2026-11-10', 'session_at' => '2026-11-01'])->assertSessionHasErrors('session_at');
    // A week or a level of another community is not reached through this one
    $foreign = $other->trainings()->create(['level' => 1, 'title' => 'F', 'status' => 'open']);
    $this->get("{$this->manage}/{$foreign->id}")->assertNotFound();
    $this->get("{$this->manage}/{$training->id}/weeks/{$foreign->weeks()->create(['opens_at' => now()])->id}/edit")->assertNotFound();
});

test('the overview tells the coach what is missing', function () {
    $training = ($this->level)(1, 3);
    $training->enrolled()->attach('ali');
    $training->weeks[1]->problems()->detach();
    ($this->as)('coach')->get("/groups/{$this->group->id}/manage")->assertInertia(fn ($page) => $page
        ->has('unmarked', 1)->where('unmarked.0.id', $training->weeks[0]->id)
        ->has('unprepared', 1)->where('unprepared.0.id', $training->weeks[1]->id)
        ->where('session.id', $training->weeks[1]->id)->where('session.students', 1));
});

test('the public page lists the levels but not drafts, and not their sheets', function () {
    ($this->level)();
    ($this->level)(0, 1, ['title' => 'Secret', 'status' => 'draft']);
    $page = $this->get("/c/{$this->group->slug}")->assertOk();
    expect(($this->props)($page, 'trainings'))->toHaveCount(1)->and(($this->props)($page, 'trainings.0.weeks_count'))->toBe(3);
    $page->assertDontSee('Problem 0')->assertDontSee('Secret');
    ($this->as)('ali')->get("/groups/{$this->group->id}?tab=training")->assertInertia(fn ($page) => $page->has('trainings', 1));
    ($this->as)('coach')->get("/groups/{$this->group->id}?tab=training")->assertInertia(fn ($page) => $page->has('trainings', 2));
});

test('deleting a level takes its rows and keeps the solutions', function () {
    $training = ($this->level)();
    $training->enrolled()->attach('ali');
    ($this->solve)('ali', 0);
    ($this->as)('coach')->delete("{$this->manage}/{$training->id}")->assertSessionHasNoErrors();
    expect(DB::table('training_weeks')->count() + DB::table('training_week_problem')->count() + DB::table('training_enrollments')->count())->toBe(0)
        ->and(Submission::count())->toBe(1);
});
