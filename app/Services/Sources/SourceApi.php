<?php

namespace App\Services\Sources;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/** The public data of Codeforces, AtCoder, AtCoder Problems and HackerEarth. They want slow visitors, so requests wait for each other. */
class SourceApi
{
    private const CODEFORCES = 'https://codeforces.com/api/';

    /** Not made by AtCoder, but by a volunteer: github.com/kenkoooo/AtCoderProblems */
    private const ATCODER = 'https://kenkoooo.com/atcoder/';

    private const ATCODER_USERS = 'https://atcoder.jp/users/';

    /** What the pages of their practice section read, open to everyone */
    private const HACKEREARTH = 'https://www.hackerearth.com/api/community/';

    public function codeforces(string $method, array $query = []): Response
    {
        return $this->get('codeforces', self::CODEFORCES.$method, $query);
    }

    public function atcoder(string $path, array $query = []): Response
    {
        return $this->get('atcoder', self::ATCODER.$path, $query);
    }

    /** The page of a user, as a visitor sees it. The pages under it, such as the history, are not for programs: see their robots.txt. */
    public function atcoderUser(string $handle): Response
    {
        return $this->get('atcoder-users', self::ATCODER_USERS.$handle, ['lang' => 'en']);
    }

    public function hackerearth(string $path, array $query = []): Response
    {
        return $this->get('hackerearth', self::HACKEREARTH.$path, $query, 1);
    }

    /** The page of one problem, as a visitor sees it. */
    public function page(string $website, string $link): Response
    {
        return $this->get("page:{$website}", $link, $website === 'Codeforces' ? ['locale' => 'en'] : [], 1, 'text/html');
    }

    private function get(string $site, string $url, array $query, int $pause = 2, string $type = 'application/json'): Response
    {
        return Cache::lock("source-api:{$site}", 90)->block(60, function () use ($url, $query, $pause, $type) {
            try {
                return Http::connectTimeout(10)->timeout(45)->withoutRedirecting()->accept($type)->get($url, $query);
            } finally {
                // Codeforces allows one request in two seconds, AtCoder Problems one in a second
                Sleep::for($pause)->seconds();
            }
        });
    }
}
