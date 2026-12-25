<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;

/** Talks to any OpenAI-compatible server (LM Studio, Ollama or a paid API). */
class ChatClient
{
    /** @return array{content: string, model: string, prompt_tokens: ?int, completion_tokens: ?int, ms: int} */
    public function ask(string $rules, string $message): array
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
                    ['role' => 'system', 'content' => $rules],
                    ['role' => 'user', 'content' => $message],
                ],
            ], fn ($value) => $value !== null && $value !== ''))
            ->throw();

        return [
            // Some models print their reasoning before the answer
            'content' => trim(preg_replace('/<think>.*?<\/think>/s', '', (string) $response->json('choices.0.message.content'))),
            'model' => (string) $response->json('model', $config['model']),
            'prompt_tokens' => $response->json('usage.prompt_tokens'),
            'completion_tokens' => $response->json('usage.completion_tokens'),
            'ms' => intdiv(hrtime(true) - $start, 1_000_000),
        ];
    }
}
