<?php

use App\Models\Badge;
use App\Models\Blog;
use App\Models\Group;
use App\Models\Problem;
use App\Models\Sheet;
use App\Models\Submission;
use App\Models\User;
use App\Services\HackerEarthImporter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    [$this->user, $this->other] = User::factory()->count(2)->create(['max_streak' => 0]);
    $this->samples = json_encode([['input' => '1', 'output' => '1']]);
});

test('home lists problems that were tried but not solved', function () {
    [$solved, $tried, $foreign] = Problem::factory()->count(3)->create();
    $submit = fn (Problem $problem, User $user, string $result) => Submission::factory()->create([
        'problem_id' => $problem->id, 'owner_id' => $user->user_handle, 'result' => $result,
    ]);
    $submit($solved, $this->user, 'failed');
    $submit($solved, $this->user, 'succeeded');
    $submit($tried, $this->user, 'failed');
    $submit($foreign, $this->other, 'failed');

    $this->actingAs($this->user)->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page->component('Home')
        ->has('unfinished', 1)->where('unfinished.0.url', "/problems/{$tried->problem_handle}")
        ->has('week', 7)->where('week.6.count', 3)
        ->where('daily', null));
});

test('the problem of the day is the same for everyone and can be judged', function () {
    Problem::factory()->create();
    $problem = Problem::factory()->create(['testcases' => $this->samples, 'difficulty' => 'easy']);

    foreach ([$this->user, $this->other] as $user) {
        $this->actingAs($user)->get('/dashboard')->assertInertia(fn ($page) => $page
            ->where('daily.problem_handle', $problem->problem_handle)->where('daily.difficulty', 'easy')->where('daily.solved', false));
    }
});

test('home shows what was shared in the user\'s groups only', function () {
    $sheet = Sheet::create(['title' => 'Week 1', 'description' => 'D', 'visibility' => 'private', 'owner_id' => $this->user->user_handle]);
    $this->actingAs($this->user)->post('/groups', ['name' => 'G', 'membership' => 'open']);
    $this->post('/groups/'.Group::sole()->id.'/items', ['type' => 'sheets', 'id' => $sheet->id])->assertSessionHasNoErrors();

    $this->get('/dashboard')->assertInertia(fn ($page) => $page->has('groupNews', 1)->where('groupNews.0.title', 'Week 1')->where('groupNews.0.group', 'G'));
    $this->actingAs($this->other)->get('/dashboard')->assertInertia(fn ($page) => $page->has('groupNews', 0));
});

test('search finds what the visitor may open and nothing else', function () {
    Problem::factory()->create(['title' => 'Magic sum']);
    Blog::factory()->create(['title' => 'Magic visible', 'owner_id' => $this->user->user_handle]);
    Blog::factory()->create(['title' => 'Magic hidden', 'owner_id' => $this->user->user_handle, 'status' => 'hidden']);
    Sheet::create(['title' => 'Magic private', 'description' => 'D', 'visibility' => 'private', 'owner_id' => $this->user->user_handle]);
    $this->actingAs($this->user)->post('/groups', ['name' => 'Magic secret', 'membership' => 'invite']);
    $titles = fn () => collect($this->getJson('/search?q=magic')->assertOk()->json())->pluck('title')->sort()->values()->all();

    expect($titles())->toBe(['Magic private', 'Magic secret', 'Magic sum', 'Magic visible']);
    $this->actingAs($this->other);
    expect($titles())->toBe(['Magic sum', 'Magic visible']);
    auth()->logout();
    expect($titles())->toBe(['Magic sum', 'Magic visible']);

    $this->getJson('/search?q=%25%25')->assertExactJson([]);
    $this->getJson('/search?q=m')->assertExactJson([]);
});

test('problems are filtered by difficulty', function () {
    Problem::factory()->create(['title' => 'E', 'difficulty' => 'easy']);
    Problem::factory()->create(['title' => 'H', 'difficulty' => 'hard']);

    $this->get('/problems?difficulty=hard')->assertInertia(fn ($page) => $page->has('problems.data', 1)->where('problems.data.0.title', 'H'));
});

test('the difficulty comes from the level, or from a tag on old problems', function (array $data, ?string $expected) {
    expect(HackerEarthImporter::difficulty($data))->toBe($expected);
})->with([
    [['level' => 'V-E'], 'easy'],
    [['level' => 'E-M', 'tags' => 'Easy'], 'medium'],
    [['level' => 'H'], 'hard'],
    [['tags' => ',Graphs,Medium'], 'medium'],
    [['tags' => 'Graphs'], null],
]);

test('a solution sent from the problem page comes back to it with the result', function () {
    $problem = Problem::factory()->create(['problem_handle' => 'echo', 'testcases' => $this->samples]);

    $this->actingAs($this->user)->post("/problems/{$problem->problem_handle}/submissions/create", ['code' => 'print(1)', 'language' => 'python'])
        ->assertRedirect("/problems/{$problem->problem_handle}");
    $this->get("/problems/{$problem->problem_handle}")->assertInertia(fn ($page) => $page
        ->where('userSubmission.result', 'succeeded')->where('userSubmission.code', 'print(1)')->has('mySubmissions', 1));
    // Other people do not get the code
    $this->actingAs($this->other)->get("/problems/{$problem->problem_handle}")
        ->assertInertia(fn ($page) => $page->where('userSubmission', null)->has('problem.submissions', 1)->missing('problem.submissions.0.code'));
});

test('a hint says when the AI is switched off and is not counted', function () {
    $submission = Submission::factory()->create([
        'problem_id' => Problem::factory()->create()->id, 'owner_id' => $this->user->user_handle, 'result' => 'failed', 'ai_response' => null,
    ]);
    Http::fake(fn () => throw new ConnectionException('refused'));

    try {
        $this->actingAs($this->user)->post("/submissions/{$submission->id}/ai-hint");
    } catch (ConnectionException) {
        // the sync queue used in tests rethrows
    }

    expect($submission->fresh()->hint_status)->toBe('offline')->and($submission->fresh()->hint_requested_at)->toBeNull();
});

test('the page and its errors follow the chosen language', function () {
    $this->get('/problems')->assertSee('<html lang="en" dir="ltr"', false);
    $this->withUnencryptedCookie('locale', 'xx')->get('/problems')->assertSee('lang="en"', false);
    $this->withUnencryptedCookie('locale', 'ar')->get('/problems')->assertSee('<html lang="ar" dir="rtl"', false);

    $this->withUnencryptedCookie('locale', 'ar')->post('/login', ['email' => ''])->assertSessionHasErrors(['email' => 'اكتب البريد الإلكتروني.']);
});
