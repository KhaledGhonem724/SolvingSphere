<?php

namespace App\Services;

use App\Models\Problem;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\UriInterface;
use RuntimeException;

/** Reads a public HackerEarth problem: its text, tags, limits and sample tests. */
class HackerEarthImporter
{
    private const URL = '~^https://(?:www\.)?hackerearth\.com/(?:practice/[\w/-]+/practice-problems|problem)/(?:algorithm|approximate)/([\w-]+)/?$~';

    /** The problem's handle on HackerEarth, or null when the link is not one of its problems. */
    public static function handle(string $url): ?string
    {
        return preg_match(self::URL, strtok($url, '?#') ?: '', $match) ? $match[1] : null;
    }

    /** @return array{problem: array<string, ?string>, tags: list<string>} */
    public function fetch(string $url): array
    {
        $handle = self::handle($url) ?? throw new RuntimeException('Not a HackerEarth problem link.');
        $url = strtok($url, '?#');

        $data = $this->problemData(
            Http::connectTimeout(5)->timeout(15)
                ->retry(2, 500)
                ->withOptions(['allow_redirects' => [
                    'max' => 3,
                    'protocols' => ['https'],
                    'on_redirect' => function ($request, $response, UriInterface $to) {
                        // Never let a redirect send the server to another host
                        if (! in_array($to->getHost(), ['www.hackerearth.com', 'hackerearth.com'], true)) {
                            throw new RuntimeException('Unexpected redirect.');
                        }
                    },
                ]])
                ->get($url)->throw()
        );

        $input = $data['extra']['sample_input'] ?? null;
        $output = $data['extra']['sample_output'] ?? null;
        $samples = is_string($input) && is_string($output) && trim($output) !== '' ? [compact('input', 'output')] : [];

        return [
            'problem' => [
                'problem_handle' => $handle,
                'link' => $url,
                'website' => 'HackerEarth',
                'title' => trim($data['title']),
                'timelimit' => ($data['time_limit'] ?? '?').' Sec',
                'memorylimit' => ($data['memory_limit'] ?? '?').' MB',
                'difficulty' => self::difficulty($data),
                'statement' => (string) ($data['description'] ?? ''),
                // Many have only a dash there
                'notes' => mb_strlen(strip_tags($data['sample_explanation'] ?? '')) > 2 ? $data['sample_explanation'] : null,
                'testcases' => json_encode($samples, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ],
            'tags' => self::tags($data['tags'] ?? ''),
        ];
    }

    /** Their levels run from V-E (very easy) to H. Old problems only have a tag. */
    public static function difficulty(array $data): ?string
    {
        $level = match ($data['level'] ?? null) {
            'V-E', 'E' => 'easy',
            'E-M', 'M' => 'medium',
            'M-H', 'H', 'V-H' => 'hard',
            default => null,
        };

        return $level ?? collect(self::tags($data['tags'] ?? ''))->map(fn ($tag) => strtolower($tag))
            ->first(fn ($tag) => in_array($tag, Problem::DIFFICULTIES, true));
    }

    /** @return list<string> without repeats such as "Easy, easy" and their editors' own labels */
    public static function tags(string $tags): array
    {
        return collect(explode(',', $tags))->map(fn ($tag) => trim($tag))->filter()
            ->reject(fn ($tag) => in_array(strtolower($tag), ['approved', 'open'], true))
            ->unique(fn ($tag) => strtolower($tag))->values()->all();
    }

    /** The page is built by Next.js, which ships its data as JSON strings inside script tags. */
    private function problemData(Response $page): array
    {
        preg_match_all('/self\.__next_f\.push\(\[1,("(?:[^"\\\\]++|\\\\.)*+")\]\)/s', $page->body(), $match);
        $payload = implode('', array_map(fn ($chunk) => (string) json_decode($chunk), $match[1]));

        // One balanced {...} object; braces inside strings do not count
        $object = '(\{(?:[^{}"]++|"(?:[^"\\\\]++|\\\\.)*+"|(?1))*+\})';
        $data = preg_match('/"problem_data":'.$object.'/s', $payload, $match) ? json_decode($match[1], true) : null;

        if (! is_array($data) || ! is_string($data['title'] ?? null)) {
            throw new RuntimeException('No problem data found on the page.');
        }

        // Long values are replaced by a reference such as "$61" to another part of the page: "61:T", the length in bytes, a comma, the text
        array_walk_recursive($data, function (&$value) use ($payload) {
            if (is_string($value) && preg_match('/^\$([0-9a-f]+)$/D', $value, $id)) {
                $value = preg_match("/(?<![0-9a-f]){$id[1]}:T([0-9a-f]+),/", $payload, $part, PREG_OFFSET_CAPTURE)
                    ? substr($payload, $part[0][1] + strlen($part[0][0]), hexdec($part[1][0])) : null;
            }
        });

        return $data;
    }
}
