<?php

namespace App\Services\Arena;

/** The languages an answer may be written in. One whose tools are not on this computer is not offered. */
class Languages
{
    /** @var array<string, class-string<Sandbox>> */
    private const ALL = [
        'python' => PythonSandbox::class,
        'javascript' => JavaScriptSandbox::class,
        'cpp' => CppSandbox::class,
        'c' => CSandbox::class,
        'java' => JavaSandbox::class,
        'csharp' => CSharpSandbox::class,
        'go' => GoSandbox::class,
    ];

    /** @return list<string> */
    public static function available(): array
    {
        // It looks at many files, and one page asks for it several times
        return once(fn () => array_keys(array_filter(self::ALL, fn ($sandbox) => $sandbox::isReady())));
    }

    public static function sandbox(string $language): Sandbox
    {
        return app(self::ALL[$language]);
    }

    /** How many times the limit of a problem a program gets, because it runs inside a sandbox. */
    public static function timeFactor(string $language): float
    {
        return (self::ALL[$language] ?? PythonSandbox::class)::TIME_FACTOR;
    }

    /** The memory that the language takes for itself, in megabytes. */
    public static function leastMemory(string $language): int
    {
        return (self::ALL[$language] ?? PythonSandbox::class)::LEAST_MEMORY;
    }
}
