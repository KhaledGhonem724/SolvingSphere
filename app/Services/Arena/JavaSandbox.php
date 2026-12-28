<?php

namespace App\Services\Arena;

/** javac, then TeaVM, which turns the classes into WebAssembly. */
class JavaSandbox extends CompiledSandbox
{
    public const TIME_FACTOR = 3;

    protected const RUNNER = 'run-java.mjs';

    protected const NEEDS = ['jdk/bin/java.exe', 'java-compiler/judge.jar', 'java-compiler/classpath.txt', 'java-compiler/compiler.jsa', 'java/runtime.mjs'];

    protected const OPTIONS = [...parent::OPTIONS, '--experimental-wasm-exnref'];

    /** From the library of TeaVM only: the compiler shows the code nothing that reaches JavaScript. */
    protected const MAKES_FUNCTIONS = true;

    protected const READS = ['java'];

    public function __construct(private JavaCompiler $compiler) {}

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

        $command = [
            // The options until JudgeCompiler must be the same as in build-languages.mjs
            $this->tools('jdk/bin/java.exe'), '-XX:SharedArchiveFile='.$this->tools('java-compiler/compiler.jsa'), '-Xlog:cds=off', '-Xshare:auto',
            // It needs about 100 MB, gets more for a big program, and gives that back
            '-XX:+UseSerialGC', '-Xms128m', '-Xmx768m', '-XX:MinHeapFreeRatio=10', '-XX:MaxHeapFreeRatio=30', '-XX:MaxMetaspaceSize=256m', '-XX:ReservedCodeCacheSize=160m',
            '-cp', trim(file_get_contents($this->tools('java-compiler/classpath.txt'))), 'JudgeCompiler', sys_get_temp_dir(),
        ];
        $program = $this->compiler->compile(['files' => array_map(base64_encode(...), $files)], $command, $this->emptyEnvironment(), self::COMPILE_TIME);

        return ['program' => $program, 'tools' => $this->tools()];
    }

    protected function options(int $megabytes): array
    {
        // The objects of Java live in the memory of Node itself
        return [...parent::options($megabytes), "--max-old-space-size={$megabytes}"];
    }
}
