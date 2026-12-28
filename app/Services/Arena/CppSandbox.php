<?php

namespace App\Services\Arena;

/** The compiler itself runs inside WebAssembly here, in a process that never runs what it makes. */
class CppSandbox extends CompiledSandbox
{
    public const TIME_FACTOR = 2;

    protected const RUNNER = 'run-wasi.mjs';

    protected const NEEDS = ['clang/gen/bundle.js', 'cpp/libjudge.a', 'cpp/standard.pch'];

    protected const LANGUAGE = 'cpp';

    /** Bytes. It is in the memory of the program, so what the program did not use of it is not counted. */
    private const STACK = 64 * 1024 * 1024;

    public function __construct(private CppCompiler $compiler) {}

    protected function prepare(string $code): array
    {
        $read = fn (string $folder) => '--allow-fs-read='.$folder.DIRECTORY_SEPARATOR;
        $command = [
            $this->node(), '--permission', ...$this->options(0),
            $read(base_path('sandbox')), $read($this->tools('clang')), $read($this->tools('cpp')), '--allow-fs-read='.base_path('package.json'),
            base_path('sandbox/compile-cpp.mjs'), $this->tools(), (string) self::STACK,
        ];

        return ['program' => $this->compiler->compile(['code' => $code, 'language' => static::LANGUAGE], $command, $this->emptyEnvironment(), self::COMPILE_TIME), 'stack' => self::STACK];
    }
}
