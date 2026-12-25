<?php

namespace App\Services\Arena;

class CSharpSandbox extends CompiledSandbox
{
    /** .NET takes 66 MB for itself. */
    public const LEAST_MEMORY = 128;

    protected const RUNNER = 'run-csharp.mjs';

    protected const NEEDS = ['limit.exe', 'csharp/options.rsp', 'csharp/compiler.txt', 'csharp/System.Console.dll', 'csharp/JudgeLaunch.dll', 'dotnet-wasm/runtimes/browser-wasm/native/dotnet.js'];

    protected const READS = ['csharp', 'dotnet-wasm'];

    public static function isReady(): bool
    {
        return parent::isReady() && config('services.languages.dotnet');
    }

    protected function prepare(string $code): array
    {
        $program = $this->compile(
            ['Main.cs' => $code],
            fn (string $folder) => [
                [
                    config('services.languages.dotnet').'/dotnet.exe', trim(file_get_contents($this->tools('csharp/compiler.txt'))),
                    '/noconfig', '@'.$this->tools('csharp/options.rsp'), '/target:exe', '/out:main.dll', '/utf8output', '/preferreduilang:en', 'Main.cs',
                ],
                ['DOTNET_CLI_TELEMETRY_OPTOUT' => '1', 'DOTNET_GCHeapHardLimit' => '0x30000000'],
            ],
            'main.dll',
        );

        return ['program' => base64_encode($program), 'tools' => $this->tools()];
    }
}
