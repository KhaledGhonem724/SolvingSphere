<?php

namespace App\Services\Sources;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/** The public data of Codeforces and AtCoder Problems. Both ask for slow visitors, so requests wait for each other. */
class SourceApi
{
    private const CODEFORCES = 'https://codeforces.com/api/';

    /** Not made by AtCoder, but by a volunteer: github.com/kenkoooo/AtCoderProblems */
    private const ATCODER = 'https://kenkoooo.com/atcoder/';

    public function codeforces(string $method, array $query = []): Response
    {
        return $this->get('codeforces', self::CODEFORCES.$method, $query);
    }

    public function atcoder(string $path, array $query = []): Response
    {
        return $this->get('atcoder', self::ATCODER.$path, $query);
    }

    private function get(string $site, string $url, array $query): Response
    {
        return Cache::lock("source-api:{$site}", 90)->block(60, function () use ($url, $query) {
            try {
                return Http::connectTimeout(10)->timeout(45)->withoutRedirecting()->acceptJson()->get($url, $query);
            } finally {
                // Codeforces allows one request in two seconds, AtCoder Problems one in a second
                Sleep::for(2)->seconds();
            }
        });
    }
}
