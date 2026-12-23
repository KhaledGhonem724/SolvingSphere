<?php

namespace App\Services\Arena;

/** The compiler itself runs inside WebAssembly here, in the process that then runs the program. */
class CppSandbox extends CompiledSandbox
{
    public const TIME_FACTOR = 2;

    protected const RUNNER = 'run-cpp.mjs';

    protected const NEEDS = ['clang/gen/bundle.js', 'cpp/libjudge.a', 'cpp/standard.pch'];

    protected const READS = ['clang', 'cpp'];

    protected const LANGUAGE = 'cpp';

    protected function prepare(string $code): array
    {
        return ['code' => $code, 'language' => static::LANGUAGE, 'tools' => $this->tools()];
    }
}
