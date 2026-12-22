<?php

namespace App\Services\Arena;

use App\Services\Ai\ChatClient;
use RuntimeException;

/**
 * Turns a player's prompt into Python code. The problem statement is never sent,
 * so the code can only be as good as the prompt.
 */
class CodeWriter
{
    private const RULES = <<<'TEXT'
    You turn instructions into a Python 3 program that reads standard input and prints to standard output.
    Follow the instructions exactly. If something is missing or unclear, do the simplest literal thing and do not
    guess what the task might have wanted. Use only the standard library.
    Reply with one ```python code block and nothing else.
    TEXT;

    public function __construct(private ChatClient $ai) {}

    /** @return array{code: string, model: string, prompt_tokens: ?int, completion_tokens: ?int, ms: int} */
    public function write(string $prompt): array
    {
        $answer = $this->ai->ask(self::RULES, $prompt);
        $code = $this->extractCode($answer['content']);

        if ($code === '') {
            throw new RuntimeException('The model did not return any code.');
        }

        return ['code' => $code] + $answer;
    }

    private function extractCode(string $reply): string
    {
        if (preg_match('/```(?:python|py)?[ \t]*\R(.*?)(?:```|\z)/si', $reply, $match)) {
            return trim($match[1]);
        }

        return $reply;
    }
}
