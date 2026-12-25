<?php

use App\Models\Announcement;
use App\Models\Badge;
use App\Models\Blog;
use App\Models\Problem;
use App\Models\PromptAttempt;
use App\Models\PromptProblem;
use App\Models\Submission;
use App\Models\User;
use App\Services\UserStats;
use Database\Seeders\BadgeSeeder;
use Database\Seeders\PromptProblemSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    [$this->user, $this->other] = User::factory()->count(2)->create(['max_streak' => 0]);
    $this->actingAs($this->user);
    $this->solve = fn (Problem $problem, User $user, string $result = 'succeeded', string $status = 'done') => Submission::factory()->create([
        'problem_id' => $problem->id, 'owner_id' => $user->user_handle, 'result' => $result, 'status' => $status,
    ]);
});

test('the profile counts only what the user really did', function () {
    [$a, $b] = Problem::factory()->count(2)->create();
    ($this->solve)($a, $this->user);
    ($this->solve)($a, $this->user);
    ($this->solve)($b, $this->user, 'failed');
    ($this->solve)($b, $this->user, 'succeeded', 'error');
    ($this->solve)($b, $this->other);

    $this->seed(PromptProblemSeeder::class);
    $arena = PromptProblem::take(2)->get();
    foreach ([[$arena[0], 1, 3, 3, 90], [$arena[0], 2, 1, 3, 20], [$arena[1], 1, 1, 3, 30]] as [$problem, $number, $passed, $total, $score]) {
        PromptAttempt::create([
            'prompt_problem_id' => $problem->id, 'owner_id' => $this->user->user_handle, 'number' => $number, 'prompt' => 'p',
            'status' => 'done', 'passed' => $passed, 'total' => $total, 'score' => $score,
        ]);
    }

    Blog::factory()->create(['owner_id' => $this->user->user_handle, 'score' => 4]);
    Blog::factory()->create(['owner_id' => $this->other->user_handle, 'score' => 50]);

    $this->get('/profile')->assertOk()->assertInertia(fn ($page) => $page
        ->where('statistics.solved_problems', 1)
        ->where('statistics.arena_solved', 1)
        ->where('statistics.technical_score', 22)
        ->where('statistics.social_score', 4));
});

test('a new user has no numbers and no badges, only goals', function () {
    $this->seed(BadgeSeeder::class);

    $this->get('/profile')->assertInertia(fn ($page) => $page
        ->where('statistics.solved_problems', 0)->where('statistics.technical_score', 0)
        ->has('badges', 6)->where('badges.0.earned', false)->where('badges.5.earned', false));
});

test('a reached badge is given once', function () {
    $this->seed(BadgeSeeder::class);
    $problem = Problem::factory()->create();
    ($this->solve)($problem, $this->user);

    app(UserStats::class)->award($this->user);
    app(UserStats::class)->award($this->user);

    expect(Badge::whereHas('users')->pluck('title')->all())->toBe(['First Solve'])
        ->and(Badge::where('title', 'First Solve')->sole()->users()->count())->toBe(1);

    $this->get('/profile')->assertInertia(fn ($page) => $page->where('badges.0.title', 'First Solve')->where('badges.0.earned', true));
});

test('days in a row go on when the clock changes in Egypt', function () {
    $visit = function (string $time) {
        $this->travelTo(Carbon::parse($time));
        $this->actingAs($this->user->fresh())->get('/profile')->assertOk();

        return $this->user->fresh()->current_streak;
    };

    // On Friday, April 24 the clock goes from 00:00 straight to 01:00
    expect($visit('2026-04-23 20:00'))->toBe(1)
        ->and($visit('2026-04-24 10:00'))->toBe(2)
        ->and($visit('2026-04-24 18:00'))->toBe(2)
        ->and($visit('2026-04-25 00:30'))->toBe(3)
        ->and($visit('2026-04-27 10:00'))->toBe(1);
});

test('a new day starts at midnight in Egypt', function () {
    $this->travelTo(Carbon::parse('2026-12-24 21:30', 'UTC'));
    expect(today()->toDateString())->toBe('2026-12-24');

    $this->travelTo(Carbon::parse('2026-12-24 22:30', 'UTC'));
    expect(today()->toDateString())->toBe('2026-12-25');
});

test('users see announcements for everyone but not those for admins', function () {
    foreach (['everyone', 'admins'] as $audience) {
        Announcement::create(['user_id' => $this->other->user_handle, 'title' => $audience, 'content' => 'x', 'audience' => $audience]);
    }

    $this->get('/dashboard')->assertInertia(fn ($page) => $page->has('announcements', 1)->where('announcements.0.title', 'everyone'));
});

test('page props never carry the role or its authorities on the user', function () {
    $this->get('/profile')->assertInertia(fn ($page) => $page->missing('auth.user.role')->where('auth.authorities', []));
});
