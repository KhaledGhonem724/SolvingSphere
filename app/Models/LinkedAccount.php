<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The name a user has on another site, used only to read their numbers and which problems they solved there.
 * Anyone can type any name, so nothing is read before the user shows that it is theirs: they put a code in their profile
 * there, which only the owner can do. We never ask for the password of another site.
 */
class LinkedAccount extends Model
{
    /** The sites that show anyone the numbers of a user, and what a name there looks like. */
    public const HANDLES = [
        'Codeforces' => '/^[A-Za-z0-9_.-]{3,24}$/D',
        'AtCoder' => '/^[A-Za-z0-9_]{3,16}$/D',
        'HackerEarth' => '/^[A-Za-z0-9_][A-Za-z0-9_.-]{0,49}$/D',
    ];

    /** Those that also tell which problems it were. The others only tell how many. */
    public const LISTS_SOLVED = ['Codeforces', 'AtCoder'];

    private const PAGES = [
        'Codeforces' => 'https://codeforces.com/profile/',
        'AtCoder' => 'https://atcoder.jp/users/',
        'HackerEarth' => 'https://www.hackerearth.com/@',
    ];

    protected $fillable = ['user_id', 'website', 'handle', 'status', 'error', 'cursor', 'synced_at', 'profile'];

    protected $casts = ['synced_at' => 'datetime', 'cursor' => 'integer', 'profile' => 'array'];

    /** Where the code goes on each site: the page, and the box on it. */
    private const PROOF = [
        'Codeforces' => ['https://codeforces.com/settings/social', 'Organization'],
        'AtCoder' => ['https://atcoder.jp/settings', 'Affiliation'],
        'HackerEarth' => ['https://www.hackerearth.com/', 'Bio'],
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_handle');
    }

    /** The numbers are kept once the user has shown that the account is theirs, even when there are none yet. */
    public function proven(): bool
    {
        return $this->profile !== null;
    }

    /** What the user puts in their profile there. It is different for every user and name, so nobody can use the code of another. */
    public function code(): string
    {
        $about = json_encode([$this->user_id, $this->website, $this->handle]);

        return 'SOLVING-'.strtoupper(substr(hash_hmac('sha256', $about, 'linked-account:'.config('app.key')), 0, 10));
    }

    /** Every site with the account of this user there, if there is one, for the pages. */
    public static function overview(string $user): array
    {
        $linked = self::where('user_id', $user)->get()->keyBy('website');

        return array_map(function ($website) use ($linked) {
            $account = $linked->get($website);
            $lists = in_array($website, self::LISTS_SOLVED, true);

            $proof = $account && ! $account->proven() ? ['code' => $account->code(), 'page' => self::PROOF[$website][0], 'box' => self::PROOF[$website][1]] : null;

            return ['website' => $website, 'lists_solved' => $lists, 'proof' => $proof] + ($account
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
