<?php

use App\Models\PromptProblem;
use App\Services\Arena\PythonSandbox;
use App\Services\Arena\Scorer;
use Database\Seeders\PromptProblemSeeder;

dataset('arena problems', function () {
    foreach (json_decode(file_get_contents(__DIR__.'/../../database/data/prompt_problems.json'), true) as $problem) {
        yield $problem['slug'] => [$problem];
    }
});

test('the reference solution passes every test in the sandbox', function (array $problem) {
    $tests = [...$problem['samples'], ...$problem['hidden']];
    $scorer = new Scorer;

    foreach ((new PythonSandbox)->run($problem['solution'], array_column($tests, 'input')) as $i => $result) {
        expect($result['error'])->toBeNull()
            ->and($scorer->matches($result['output'], $tests[$i]['expected']))->toBeTrue();
    }
})->with('arena problems');

test('the seeder loads 20 problems and can run twice', function () {
    $this->seed(PromptProblemSeeder::class);
    $this->seed(PromptProblemSeeder::class);

    expect(PromptProblem::count())->toBe(20)
        ->and(PromptProblem::has('tests', '<', 3)->count())->toBe(0)
        ->and(PromptProblem::whereHas('tests', fn ($q) => $q->where('is_sample', true))->count())->toBe(20);
});
