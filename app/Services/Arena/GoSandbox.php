<?php

namespace App\Services\Arena;

class GoSandbox extends CompiledSandbox
{
    public const TIME_FACTOR = 3;

    protected const RUNNER = 'run-wasi.mjs';

    protected const NEEDS = ['limit.exe', 'go/bin/go.exe'];

    protected const COMPLAINS_IN_ERRORS = true;

    protected function prepare(string $code): array
    {
        $program = $this->compile(
            ['main.go' => $code, 'go.mod' => "module solution\n\ngo 1.27\n"],
            fn (string $folder) => [
                [$this->tools('go/bin/go.exe'), 'build', '-trimpath', '-buildvcs=false', '-ldflags=-s -w', '-o', 'main.wasm', 'main.go'],
                [
                    'GOOS' => 'wasip1', 'GOARCH' => 'wasm', 'GOROOT' => $this->tools('go'),
                    'GOCACHE' => $this->tools('go-cache'), 'GOPATH' => $this->tools('go-path'),
                    // No C, no packages from the internet, no other version of Go, no settings of the user
                    'CGO_ENABLED' => '0', 'GOPROXY' => 'off', 'GOTOOLCHAIN' => 'local', 'GOENV' => 'off', 'GOWORK' => 'off', 'GOTELEMETRY' => 'off', 'GOFLAGS' => '',
                ],
            ],
            'main.wasm',
        );

        return ['program' => base64_encode($program)];
    }

    /** Go writes the name of the package above what is wrong. */
    protected function clean(string $text, string $folder): string
    {
        return preg_replace(['/^# .*\R/m', '/^\.[\\\\\/]/m'], '', parent::clean($text, $folder));
    }
}
