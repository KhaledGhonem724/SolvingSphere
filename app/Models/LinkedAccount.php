<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** The name a user has on another site, used only to read their numbers and which problems they solved there. */
class LinkedAccount extends Model
{
    /** The sites that show anyone the numbers of a user, and what a name there looks like. */
    public const HANDLES = [
        'Codeforces' => '/^[A-Za-z0-9_.-]{3,24}$/D',
        'AtCoder' => '/^[A-Za-z0-9_]{3,16}$/D',
        'HackerEarth' => '/^[A-Za-z0-9_][A-Za-z0-9_.-]{0,49}$/D',
    ];

    /** Those that also tell which problems it were. */
    public const LISTS_SOLVED = ['Codeforces', 'AtCoder'];

    private const PAGES = [
        'Codeforces' => 'https://codeforces.com/profile/',
        'AtCoder' => 'https://atcoder.jp/users/',
        'HackerEarth' => 'https://www.hackerearth.com/@',
    ];

    protected $fillable = ['user_id', 'website', 'handle', 'status', 'error', 'cursor', 'synced_at', 'profile'];

    protected $casts = ['synced_at' => 'datetime', 'cursor' => 'integer', 'profile' => 'array'];

    /** Every site with the account of this user there, if there is one, for the pages. */
    public static function overview(string $user): array
    {
        $linked = self::where('user_id', $user)->get()->keyBy('website');

        return array_map(function ($website) use ($linked) {
            $account = $linked->get($website);
            $lists = in_array($website, self::LISTS_SOLVED, true);

            return ['website' => $website, 'lists_solved' => $lists] + ($account
                ? $account->only(['handle', 'status', 'error', 'synced_at', 'profile'])
                    + ['url' => self::PAGES[$website].$account->handle, 'solved' => $lists ? $account->solves()->count() : null]
                : array_fill_keys(['handle', 'status', 'error', 'synced_at', 'profile', 'url', 'solved'], null));
        }, array_keys(self::HANDLES));
    }

    /** @return Builder<ExternalSolve> What was read from this account */
    public function solves(): Builder
    {
        return ExternalSolve::where('user_id', $this->user_id)->where('verified', true)
            ->whereIn('external_problem_id', ExternalProblem::where('website', $this->website)->select('id'));
    }
}
