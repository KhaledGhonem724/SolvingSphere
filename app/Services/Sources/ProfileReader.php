<?php

namespace App\Services\Sources;

use App\Models\LinkedAccount;
use Illuminate\Http\Client\Response;

/** Reads the public numbers of a user on another site. Only numbers and titles are kept: no names, places or pictures. */
class ProfileReader
{
    public function __construct(private SourceApi $api) {}

    /** Whether the profile of the user there has this text anywhere. Only the owner of an account can put it there. */
    public function shows(LinkedAccount $account, string $text): bool
    {
        return str_contains($this->page($account)->body(), $text);
    }

    /** @return array<string, int|string> Only what the site gives: somebody without a contest has no rating */
    public function read(LinkedAccount $account): array
    {
        return array_filter(match ($account->website) {
            'Codeforces' => $this->codeforces($this->page($account)->json('result.0')),
            'AtCoder' => $this->atcoder($this->page($account)->body(), $account->handle),
            'HackerEarth' => $this->hackerearth($account->handle),
        }, fn ($value) => $value !== null);
    }

    private function page(LinkedAccount $account): Response
    {
        $page = match ($account->website) {
            'Codeforces' => $this->api->codeforces('user.info', ['handles' => $account->handle]),
            'AtCoder' => $this->api->atcoderUser($account->handle),
            'HackerEarth' => $this->api->hackerearth("user/profile/{$account->handle}/"),
        };
        if ($account->website === 'Codeforces' && $page->status() === 400 && str_contains((string) $page->json('comment'), 'not found')) {
            throw new UnknownAccount;
        }

        return $this->found($page);
    }

    private function codeforces(array $user): array
    {
        return ['rating' => $user['rating'] ?? null, 'best_rating' => $user['maxRating'] ?? null, 'title' => $user['rank'] ?? null];
    }

    /** The rating is on the page of the user, the rest comes from AtCoder Problems. */
    private function atcoder(string $page, string $handle): array
    {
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
