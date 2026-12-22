<?php

namespace App\Services\Arena;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Turns a player's prompt into Python code with any OpenAI-compatible server
 * (LM Studio, Ollama or a paid API). The problem statement is never sent, so the
 * code can only be as good as the prompt.
 */
class CodeWriter
{
    private const RULES = <<<'TEXT'
    You turn instructions into a Python 3 program that reads standard input and prints to standard output.
    Follow the instructions exactly. If something is missing or unclear, do the simplest literal thing and do not
    guess what the task might have wanted. Use only the standard library.
    Reply with one ```python code block and nothing else.
    TEXT;

    /** @return array{code: string, model: string, prompt_tokens: ?int, completion_tokens: ?int, ms: int} */
    public function write(string $prompt): array
    {
        $config = config('services.arena_ai');
        $start = hrtime(true);

        $response = Http::baseUrl(rtrim($config['url'], '/'))
            ->when($config['key'], fn ($http, $key) => $http->withToken($key))
            ->connectTimeout(5)
            ->timeout($config['timeout'])
            ->post('chat/completions', array_filter([
                'model' => $config['model'],
                'temperature' => $config['temperature'],
                'max_tokens' => $config['max_tokens'],
                'reasoning_effort' => $config['reasoning_effort'],
                'messages' => [
                    ['role' => 'system', 'content' => self::RULES],
                    ['role' => 'user', 'content' => $prompt],
                ],
            ], fn ($value) => $value !== null && $value !== ''))
            ->throw();

        $code = $this->extractCode((string) $response->json('choices.0.message.content'));

        if ($code === '') {
            throw new RuntimeException('The model did not return any code.');
        }

        return [
            'code' => $code,
            'model' => (string) $response->json('model', $config['model']),
            'prompt_tokens' => $response->json('usage.prompt_tokens'),
            'completion_tokens' => $response->json('usage.completion_tokens'),
            'ms' => intdiv(hrtime(true) - $start, 1_000_000),
        ];
    }

    private function extractCode(string $reply): string
    {
        // Some models print their reasoning before the answer
        $reply = preg_replace('/<think>.*?<\/think>/s', '', $reply);

        if (preg_match('/```(?:python|py)?[ \t]*\R(.*?)(?:```|\z)/si', $reply, $match)) {
            return trim($match[1]);
        }

        return trim($reply);
    }
}
