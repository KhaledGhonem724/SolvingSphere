<?php

namespace App\Services\Sources;

use App\Models\LinkedAccount;
use App\Models\ExternalProblem;
use App\Models\ExternalSolve;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Reads which problems a user solved on another site. Those lists are public there. */
class SolveSync
{
    private const CODEFORCES_PAGE = 5000;

    private const ATCODER_PAGE = 500;

    /** One sync stops after this many requests. The next one goes on from there. */
    private const PAGES = 15;

    public function __construct(private SourceApi $api) {}

    /** False when there is more to read. */
    public function run(LinkedAccount $account): bool
    {
        return match ($account->website) {
            'Codeforces' => $this->codeforces($account),
            'AtCoder' => $this->atcoder($account),
        };
    }

    /** The newest come first, so every sync starts at the top and ends at what the last one has seen. */
    private function codeforces(LinkedAccount $account): bool
    {
        $newest = 0;
        for ($page = 0; $page < self::PAGES; $page++) {
            $response = $this->api->codeforces('user.status', [
                'handle' => $account->handle, 'from' => $page * self::CODEFORCES_PAGE + 1, 'count' => self::CODEFORCES_PAGE,
            ]);
            if ($response->status() === 400 && str_contains((string) $response->json('comment'), 'not found')) {
                throw new UnknownAccount;
            }
            $tries = collect($response->throw()->json('result'));
            $newest = max($newest, (int) $tries->max('id'));

            $this->save($account, $tries->where('verdict', 'OK')->filter(fn ($try) => isset($try['problem']['contestId']))->map(fn ($try) => [
                'code' => $try['problem']['contestId'].$try['problem']['index'],
                'title' => $try['problem']['name'],
                'at' => $try['creationTimeSeconds'],
            ]));

            if ($tries->count() < self::CODEFORCES_PAGE || $tries->min('id') <= $account->cursor) {
                break;
            }
        }
        $account->cursor = $newest ?: $account->cursor;

        return true;
    }

    /** The oldest come first, from a given second on. */
    private function atcoder(LinkedAccount $account): bool
    {
        for ($page = 0; $page < self::PAGES; $page++) {
            $tries = collect($this->api->atcoder('atcoder-api/v3/user/submissions', [
                'user' => $account->handle, 'from_second' => $account->cursor,
            ])->throw()->json());

            $this->save($account, $tries->where('result', 'AC')->map(fn ($try) => [
                'code' => $try['problem_id'], 'title' => null, 'at' => $try['epoch_second'],
            ]));

            // Not one second later: more of the same second may be on the next page
            $last = (int) $tries->max('epoch_second');
            if ($tries->count() < self::ATCODER_PAGE) {
                $account->cursor = max($account->cursor, $last);

                return true;
            }
            $account->cursor = $last > $account->cursor ? $last : $last + 1;
        }

        return false;
    }

    /** @param Collection<int, array{code: string, title: ?string, at: int}> $solved */
    private function save(LinkedAccount $account, Collection $solved): void
    {
        // The first time each problem was solved
        foreach ($solved->sortBy('at')->unique('code')->chunk(500) as $chunk) {
            $ids = ExternalProblem::where('website', $account->website)->whereIn('code', $chunk->pluck('code'))->pluck('id', 'code');
            $twins = $this->twins($chunk->reject(fn ($solve) => $ids->has($solve['code'])));

            $rows = $chunk->map(fn ($solve) => [
                'user_id' => $account->user_id,
                'external_problem_id' => $ids[$solve['code']] ?? $twins[$solve['code']] ?? null,
                'verified' => true,
                'solved_at' => Carbon::createFromTimestamp($solve['at'], config('app.timezone')),
            ])->whereNotNull('external_problem_id')->unique('external_problem_id');

            // One that the user had marked by hand becomes a verified one
            ExternalSolve::upsert($rows->values()->all(), ['user_id', 'external_problem_id'], ['verified', 'solved_at']);
        }
    }

    /**
     * Codeforces puts one problem in two contests held together, and its list has only one of them.
     *
     * @return array<string, int> Ids by the code that is missing from the list
     */
    private function twins(Collection $missing): array
    {
        $titles = $missing->pluck('title')->filter();
        if ($titles->isEmpty()) {
            return [];
        }
        $same = ExternalProblem::where('website', 'Codeforces')->whereIn('title', $titles)->get(['id', 'code', 'title'])->groupBy('title');

        return $missing->mapWithKeys(fn ($solve) => [
            $solve['code'] => $same->get($solve['title'])?->first(fn ($other) => abs((int) $other->code - (int) $solve['code']) <= 2)?->id,
        ])->filter()->all();
    }
}
