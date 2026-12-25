<?php

use App\Models\Problem;
use App\Models\Roadmap;
use App\Models\Topic;
use App\Models\User;
use App\Services\Arena\Languages;
use App\Services\BeginnersPath;
use App\Support\Markdown;
use Database\Seeders\ExercismSeeder;
use Illuminate\Support\Facades\Validator;

/** The programs of a lesson, each with the input and the output written under it. */
function lessonPrograms(string $lesson): array
{
    preg_match_all('/^```(\w+)\n(.*?)^```$/ms', BeginnersPath::lesson($lesson), $blocks, PREG_SET_ORDER);
    [$programs, $waiting, $input] = [[], [], ''];
    foreach ($blocks as [, $kind, $text]) {
        if ($kind === 'input') {
            $input = $text;
        } elseif ($kind === 'output') {
            foreach ($waiting as [$language, $code]) {
                $programs[$language][] = [$code, $input, $text];
            }
            $waiting = [];
        } else {
            $waiting[] = [$kind, $text];
        }
    }

    // Every program must say what it prints
    return $waiting ? throw new LogicException("A program in {$lesson} has no output.") : $programs;
}

/** Every problem of the path, except those left out. */
function pathProblems(array $without = []): void
{
    $seeded = array_column(ExercismSeeder::problems(), 'title', 'slug');
    foreach (array_diff(array_merge(...array_column(BeginnersPath::content()['stations'], 'problems')), $without) as $index => $name) {
        Problem::factory()->create(['problem_handle' => "path-{$index}", 'title' => $seeded[$name] ?? $name] + (isset($seeded[$name])
            ? ['website' => Problem::EXERCISM, 'link' => ExercismSeeder::LINK.$name]
            : ['website' => Problem::OWN_SITE, 'link' => '']));
    }
}

beforeEach(function () {
    [$this->user, $this->other] = User::factory()->count(2)->create();
    $this->make = fn () => $this->artisan('app:beginners-path', ['user_handle' => $this->user->user_handle]);
});

test('the draft has every station with its lesson and problems, for its owner only', function () {
    pathProblems();
    ($this->make)()->expectsOutputToContain('10 stations are ready')->assertSuccessful();

    $roadmap = Roadmap::sole();
    $stations = BeginnersPath::content()['stations'];
    expect($roadmap->owner_id)->toBe($this->user->user_handle)->and($roadmap->visibility)->toBe('private')
        ->and($roadmap->topics->pluck('title')->all())->toBe(array_column($stations, 'title'))
        ->and($roadmap->topics->pluck('visibility')->unique()->all())->toBe(['private'])
        ->and($roadmap->topics->map(fn (Topic $topic) => $topic->problems()->count())->all())->toBe(array_map(fn ($station) => count($station['problems']), $stations));

    $this->actingAs($this->user)->get("/roadmaps/{$roadmap->id}")->assertOk();
    foreach ($roadmap->topics as $index => $topic) {
        $this->get("/topics/{$topic->id}")->assertOk()->assertInertia(fn ($page) => $page
            ->where('html', Markdown::html(BeginnersPath::lesson($stations[$index]['lesson'])))
            ->where('topic.resources', $stations[$index]['resources']));
    }

    // Others only with the link, and nothing of it is in the lists
    $this->actingAs($this->other)->get("/roadmaps/{$roadmap->id}")->assertForbidden();
    $this->get('/topics')->assertDontSee($stations[0]['title']);
    $this->get("/roadmaps/shared/{$roadmap->share_token}")->assertOk()->assertInertia(fn ($page) => $page->has('path.stations', 10));

    // When its owner opens it to everybody, the stations open from it too
    $this->actingAs($this->user)->put("/roadmaps/{$roadmap->id}", ['title' => $roadmap->title, 'visibility' => 'public'])->assertSessionHasNoErrors();
    $this->actingAs($this->other);
    foreach ($this->get("/roadmaps/{$roadmap->id}")->assertOk()->inertiaPage()['props']['path']['stations'] as $station) {
        $this->get($station['url'])->assertOk();
    }
});

test('it is made once, and not at all when a problem is missing', function () {
    pathProblems(without: ['knapsack', 'One list or two?']);
    ($this->make)()->expectsOutput('These problems are not on this site: One list or two?, knapsack')->assertFailed();
    expect(Roadmap::count() + Topic::count())->toBe(0);
    $this->artisan('app:beginners-path', ['user_handle' => 'nobody'])->assertFailed();

    Problem::query()->delete();
    pathProblems();
    ($this->make)()->assertSuccessful();
    ($this->make)()->expectsOutputToContain('already has this roadmap')->assertFailed();
    expect(Roadmap::count())->toBe(1)->and(Topic::count())->toBe(10);
});

test('the content fits what the pages accept', function () {
    $stations = BeginnersPath::content()['stations'];
    $problems = array_merge(...array_column($stations, 'problems'));
    expect($problems)->toBe(array_unique($problems));

    $ours = file_get_contents(database_path('seeders/ProblemTypesSeeder.php'));
    $exercism = array_column(ExercismSeeder::problems(), 'slug');
    foreach ($problems as $name) {
        expect(in_array($name, $exercism, true) || str_contains($ours, "'{$name}'"))->toBeTrue($name);
    }

    foreach ($stations as $station) {
        expect(Validator::make($station + ['text' => BeginnersPath::lesson($station['lesson'])], [
            'title' => 'required|string|max:255', 'description' => 'required|string|max:255', 'text' => 'required|max:50000',
            'resources' => 'required|array', 'resources.*.type' => 'in:video,article', 'resources.*.title' => 'required|max:200', 'resources.*.url' => 'required|url:https',
        ])->errors()->all())->toBe([]);
        expect(Markdown::html(BeginnersPath::lesson($station['lesson'])))->toContain('<h2>')->toContain('<pre>');
    }
});

/** Runs one program after the other in one sandbox, because it is slow to open. */
const RUN_ALL = <<<'PY'
import io, json, sys
programs, screen = json.load(sys.stdin), sys.stdout
results = []
for code, given in programs:
    sys.stdin, sys.stdout = io.StringIO(given), io.StringIO()
    exec(compile(code, 'lesson', 'exec'), {'__name__': '__main__'})
    results.append(sys.stdout.getvalue())
screen.write(json.dumps(results))
PY;

test('every program in the lessons prints what the lesson says', function (string $language) {
    if (! in_array($language, Languages::available(), true)) {
        $this->markTestSkipped("The tools of {$language} are not on this computer.");
    }

    $programs = array_merge(...array_map(fn ($station) => lessonPrograms($station['lesson'])[$language] ?? [], BeginnersPath::content()['stations']));
    expect(count($programs))->toBeGreaterThan(15);

    $run = fn (string $code, string $input) => tap(Languages::sandbox($language)->run($code, [$input], 10, 256)[0], fn ($run) => expect($run['error'])->toBeNull($code.$run['error']))['output'];
    $outputs = $language === 'python'
        ? json_decode($run(RUN_ALL, json_encode(array_map(fn ($program) => array_slice($program, 0, 2), $programs))), true)
        : array_map(fn ($program) => $run($program[0], $program[1]), $programs);
    foreach ($programs as $index => [$code, , $output]) {
        expect(trim($outputs[$index]))->toBe(trim($output), $code);
    }
})->with(['python', 'cpp']);
