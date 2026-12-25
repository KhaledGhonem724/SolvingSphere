<?php

namespace App\Services\Arena;

/** javac, then TeaVM, which turns the classes into WebAssembly. */
class JavaSandbox extends CompiledSandbox
{
    public const TIME_FACTOR = 3;

    protected const RUNNER = 'run-java.mjs';

    protected const NEEDS = ['limit.exe', 'jdk/bin/java.exe', 'java/judge.jar', 'java/classpath.txt', 'java/compiler.jsa', 'java/runtime.mjs'];

    protected const OPTIONS = [...parent::OPTIONS, '--experimental-wasm-exnref'];

    /** From the library of TeaVM only: the compiler shows the code nothing that reaches JavaScript. */
    protected const MAKES_FUNCTIONS = true;

    protected const READS = ['java'];

    protected function prepare(string $code): array
    {
        // Any package will do, but the program must be where the judge finds it
        $code = preg_replace('/^(\s*)package\s+[\w.]+\s*;/', '$1', $code);
        $files = ['Main.java' => $code];
        // The main class has another name on some sites
        if (preg_match('/\bpublic\s+(?:(?:final|abstract|strictfp)\s+)*class\s+(\w+)/', $code, $match) && $match[1] !== 'Main' && ! preg_match('/\bclass\s+Main\b/', $code)) {
            $files = [
                "{$match[1]}.java" => $code,
                'Main.java' => "public class Main { public static void main(String[] args) throws Throwable { {$match[1]}.main(args); } }",
            ];
        }

        $program = $this->compile(
            $files,
            fn (string $folder) => [
                [
                    // The options until JudgeBuild must be the same as in build-languages.mjs
                    $this->tools('jdk/bin/java.exe'), '-XX:SharedArchiveFile='.$this->tools('java/compiler.jsa'), '-Xlog:cds=off', '-Xshare:auto',
                    '-XX:TieredStopAtLevel=1', '-XX:+UseSerialGC', '-Xmx768m', '-cp', trim(file_get_contents($this->tools('java/classpath.txt'))),
                    'JudgeBuild', $folder, ...array_keys($files),
                ],
                [],
            ],
            'main.wasm',
        );

        return ['program' => base64_encode($program), 'tools' => $this->tools()];
    }

    protected function options(int $megabytes): array
    {
        // The objects of Java live in the memory of Node itself
        return [...parent::options($megabytes), "--max-old-space-size={$megabytes}"];
    }
}
