<?php

namespace App\Services\Arena;

class CSharpSandbox extends CompiledSandbox
{
    /** .NET takes 66 MB for itself. */
    public const LEAST_MEMORY = 128;

    protected const RUNNER = 'run-csharp.mjs';

    protected const NEEDS = ['csharp-compiler/JudgeCompiler.dll', 'csharp/options.rsp', 'csharp/System.Console.dll', 'csharp/JudgeLaunch.dll', 'dotnet-wasm/runtimes/browser-wasm/native/dotnet.js'];

    protected const READS = ['csharp', 'dotnet-wasm'];

    public static function isReady(): bool
    {
        return parent::isReady() && config('services.languages.dotnet');
    }

    public function __construct(private CSharpCompiler $compiler) {}

    protected function prepare(string $code): array
    {
        $command = [config('services.languages.dotnet').'/dotnet.exe', $this->tools('csharp-compiler/JudgeCompiler.dll'), $this->tools('csharp/options.rsp')];
        // 768 MB for its objects, and it opens nothing that other programs could connect to
        $environment = ['DOTNET_GCHeapHardLimit' => '0x30000000', 'DOTNET_EnableDiagnostics' => '0'] + $this->emptyEnvironment();

        return ['program' => $this->compiler->compile(['code' => $code], $command, $environment, self::COMPILE_TIME), 'tools' => $this->tools()];
    }
}
