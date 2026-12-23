<?php

namespace App\Services\Sources;

use App\Models\LinkedAccount;
use Illuminate\Http\Client\Response;

/** Reads the public numbers of a user on another site. Only numbers and titles: no names, places or pictures. */
class ProfileReader
{
    public function __construct(private SourceApi $api) {}

    /** @return array<string, int|string> Only what the site gives: somebody without a contest has no rating */
    public function read(LinkedAccount $account): array
    {
        return array_filter(match ($account->website) {
            'Codeforces' => $this->codeforces($account->handle),
            'AtCoder' => $this->atcoder($account->handle),
            'HackerEarth' => $this->hackerearth($account->handle),
        }, fn ($value) => $value !== null);
    }

    private function codeforces(string $handle): array
    {
        $response = $this->api->codeforces('user.info', ['handles' => $handle]);
        if ($response->status() === 400 && str_contains((string) $response->json('comment'), 'not found')) {
            throw new UnknownAccount;
        }
        $user = $response->throw()->json('result.0');

        return ['rating' => $user['rating'] ?? null, 'best_rating' => $user['maxRating'] ?? null, 'title' => $user['rank'] ?? null];
    }

    /** The rating is on the page of the user, the rest comes from AtCoder Problems. */
    private function atcoder(string $handle): array
    {
        $page = $this->found($this->api->atcoderUser($handle))->body();
        $number = fn (string $label) => preg_match("~<th[^>]*>{$label}\\b.*?</th>\\s*<td[^>]*>\\s*(?:<[^>]*>\\s*)*(\\d+)~s", $page, $match) ? (int) $match[1] : null;

        // It knows only those who solved something. Its first place is 0.
        $solved = $this->api->atcoder('atcoder-api/v3/user/ac_rank', ['user' => $handle]);
        $solved = $solved->notFound() ? ['count' => 0] : $solved->throw()->json();

        return [
            'rating' => $number('Rating'),
            'best_rating' => $number('Highest Rating'),
            'contests' => $number('Rated Matches'),
            'solved' => $solved['count'],
            'place' => isset($solved['rank']) ? $solved['rank'] + 1 : null,
        ];
    }

    private function hackerearth(string $handle): array
    {
        $numbers = $this->found($this->api->hackerearth("user/profile/{$handle}/metrics/"))->json();

        return [
            // 0 is what they show for nobody's rating
            'rating' => $numbers['contest_rating'] ?: null,
            'solved' => $numbers['problem_solved'],
            'submissions' => $numbers['solutions_submitted'],
            'points' => $numbers['points'],
        ];
    }

    private function found(Response $response): Response
    {
        return $response->notFound() ? throw new UnknownAccount : $response->throw();
    }
}
