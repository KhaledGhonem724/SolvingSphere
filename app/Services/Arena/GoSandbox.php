<?php

namespace App\Services\Arena;

class GoSandbox extends CompiledSandbox
{
    public const TIME_FACTOR = 3;

    protected const RUNNER = 'run-wasi.mjs';

    protected const NEEDS = ['limit.exe', 'go/pkg/tool/windows_amd64/compile.exe', 'go-library/compile.txt', 'go-library/link.txt'];

    /** The linker does. */
    protected const COMPLAINS_IN_ERRORS = true;

    protected function prepare(string $code): array
    {
        $tool = fn (string $name) => $this->tools("go/pkg/tool/windows_amd64/{$name}.exe");
        $library = fn (string $list) => $this->tools("go-library/{$list}.txt");
        // Not "go build", which keeps what it makes and can use packages from the internet
        $program = $this->compile(
            ['main.go' => $code, 'link.txt' => file_get_contents($library('link'))."\npackagefile main=main.a\n"],
            fn (string $folder) => [
                [
                    $tool('compile'), '-o', 'main.a', '-p', 'main', '-lang=go1.27', '-complete', '-pack', '-trimpath', $folder, '-importcfg', $library('compile'), 'main.go', '+',
                    $tool('link'), '-o', 'main.wasm', '-importcfg', 'link.txt', '-buildmode=exe', '-s', '-w', 'main.a',
                ],
                ['GOOS' => 'wasip1', 'GOARCH' => 'wasm', 'GOROOT' => $this->tools('go')],
            ],
            'main.wasm',
        );

        return ['program' => base64_encode($program)];
    }
}
