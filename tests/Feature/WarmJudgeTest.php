<?php

use App\Services\Arena\CompileError;
use App\Services\Arena\CppCompiler;
use App\Services\Arena\CSharpCompiler;
use App\Services\Arena\JavaCompiler;
use App\Services\Arena\Languages;
use App\Services\Arena\PythonSandbox;
use App\Services\Arena\WarmCompiler;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/*
| What makes the judge fast: Python starts from a picture of its memory, and the compilers of C++, Java and C# stay started. None of
| them may let one program notice another.
*/

beforeEach(function () {
    config(['services.languages' => ['tools' => env('LANGUAGE_TOOLS', 'C:/solvingsphere-tools'), 'dotnet' => env('DOTNET_FOLDER', 'C:/dotnet')]]);
    $this->cpp = function (string $code, array $inputs = ['']) {
        if (! in_array('cpp', Languages::available(), true)) {
            $this->markTestSkipped('The tools of C++ are not on this computer.');
        }

        return Languages::sandbox('cpp')->run($code, $inputs, 5, 256);
    };
    $this->java = function (string $code, array $inputs = ['']) {
        if (! in_array('java', Languages::available(), true)) {
            $this->markTestSkipped('The tools of Java are not on this computer.');
        }

        return Languages::sandbox('java')->run($code, $inputs, 5, 256);
    };
    $this->csharp = function (string $code, array $inputs = ['']) {
        if (! in_array('csharp', Languages::available(), true)) {
            $this->markTestSkipped('The tools of C# are not on this computer.');
        }

        return Languages::sandbox('csharp')->run($code, $inputs, 5, 256);
    };
    $this->python = fn (string $code, array $inputs = ['']) => (new PythonSandbox)->run($code, $inputs, 5, 256);
});

test('every Python program starts from the same picture, but not with the same random numbers', function () {
    $code = "import random, builtins\nprint(random.randrange(10**12), hasattr(builtins, 'mark'))\nbuiltins.mark = 1";
    [$first] = ($this->python)($code);
    [$second] = ($this->python)($code);

    expect($first['output'])->toEndWith("False\n")->and($second['output'])->toEndWith("False\n")->and($first['output'])->not->toBe($second['output'])
        ->and(File::glob(storage_path('app/private/python/*.bin')))->toHaveCount(1);
});

test('the picture is made when it is not there', function () {
    // Away from the one that other tests use now
    $this->app->useStoragePath($folder = strtr(sys_get_temp_dir(), '\\', '/').'/judge-'.Str::random(8));
    try {
        expect(($this->python)('print(1)')[0]['output'])->toBe("1\n")->and($made = File::glob("{$folder}/app/private/python/*"))->toHaveCount(1);
        File::put($made[0], 'broken');
        // A broken one makes it slow, and nothing else
        expect(($this->python)('print(2)')[0]['output'])->toBe("2\n");
        File::delete($made[0]);
        expect(($this->python)('print(3)')[0]['output'])->toBe("3\n")->and(is_file($made[0]))->toBeTrue();
    } finally {
        File::deleteDirectory($folder);
    }
});

test('calls that never end are an error of the Python program, not of the judge', function () {
    $runs = ($this->python)("import sys\nsys.setrecursionlimit(10**9)\nn = int(input())\ndef f(i): return f(i + 1) if n else 0\nprint(f(0))", ['0', '1', '0']);

    expect($runs[0]['output'])->toBe("0\n")->and($runs[1]['error'])->toBe('RecursionError: maximum recursion depth exceeded');
});

test('an output that is larger than a pipe arrives whole', function () {
    // On Linux a full pipe is an error until somebody reads it
    $runs = ($this->python)("print('ab' * 2000000 + input())", ['1', '2']);

    expect(array_column($runs, 'error'))->toBe([null, null])->and(array_map(fn ($run) => md5($run['output']), $runs))
        ->toBe([md5(str_repeat('ab', 2000000)."1\n"), md5(str_repeat('ab', 2000000)."2\n")]);
});

test('one compiler serves many programs, and nothing of one is there for the next', function () {
    $first = "#include <bits/stdc++.h>\n#define cout nothing\nint shared = 5; int main() { std::printf(\"%d\", shared); }";
    expect(($this->cpp)($first)[0]['output'])->toBe('5')
        ->and(fn () => ($this->cpp)("#include <bits/stdc++.h>\nint main() { std::cout << shared; }"))->toThrow(CompileError::class, "use of undeclared identifier 'shared'")
        ->and(fn () => ($this->cpp)("#include \"main.wasm\"\nint main() { }"))->toThrow(CompileError::class, 'file not found')
        ->and(($this->cpp)("#include <bits/stdc++.h>\nint main() { std::cout << 6; }")[0]['output'])->toBe('6')
        ->and(app(CppCompiler::class))->toBe(app(CppCompiler::class));
});

test('a big global array is compiled in time', function () {
    $code = "#include <bits/stdc++.h>\nlong long a[5000000]; int main() { int i; std::cin >> i; a[i] = 7; std::cout << a[i] + a[i - 1]; }";

    expect(($this->cpp)($code, ['4999999'])[0])->toMatchArray(['output' => '7', 'error' => null]);
});

test('an answer to an earlier question is never taken for this one, and a compiler that is gone is started again', function () {
    ($this->cpp)('int main() { }');
    $compiler = app(CppCompiler::class);
    $secret = fn (string $name) => (new ReflectionProperty(WarmCompiler::class, $name))->getValue($compiler);

    // Somebody asked and did not wait
    $secret('input')->write(json_encode(['id' => 'lost', 'code' => 'int main() { return 9; }', 'language' => 'cpp'])."\n");
    expect(($this->cpp)("#include <cstdio>\nint main() { puts(\"mine\"); }")[0])->toMatchArray(['output' => "mine\n", 'error' => null]);

    $secret('process')->stop(0);
    expect(($this->cpp)("#include <cstdio>\nint main() { puts(\"again\"); }")[0]['output'])->toBe("again\n");
});

test('one Java compiler serves many programs, and nothing of one is there for the next', function () {
    $main = fn (string $body, string $more = '') => "import java.util.*; public class Main { public static void main(String[] args) throws Exception { {$body} } } {$more}";
    $print = 'System.out.print(new Helper().say());';

    expect(($this->java)($main($print, 'class Helper { String say() { return "first"; } }'))[0]['output'])->toBe('first')
        // The class of the program before is gone, and another one can have its name
        ->and(fn () => ($this->java)($main($print)))->toThrow(CompileError::class, 'cannot find symbol')
        ->and(($this->java)($main($print, 'class Helper { String say() { return "second"; } }'))[0]['output'])->toBe('second')
        // Nobody takes the place of what starts the program, for themselves or for the next
        ->and(($this->java)($main('System.out.print("real");', 'class JudgeLaunch { public static void main(String[] a) { System.out.print("forged"); } }'))[0]['output'])->toBe('real')
        ->and(($this->java)($main('var m = new TreeMap<String, Integer>(); m.put("a", 1); System.out.print(m);'))[0]['output'])->toBe('{a=1}')
        ->and(app(JavaCompiler::class))->toBe(app(JavaCompiler::class))->not->toBe(app(CppCompiler::class));
});

test('Java code that is too much for the compiler does not stop the next program', function () {
    ($this->java)('class Main { public static void main(String[] a) { } }'); // Before expect(), which would take the skip for the wrong error
    $sum = '('.str_repeat('(', 5000).'1'.str_repeat(')', 5000).')';
    expect(fn () => ($this->java)("class Main { public static void main(String[] a) { System.out.print({$sum}); } }"))->toThrow(CompileError::class, 'out of resources')
        ->and(fn () => ($this->java)('class Main { String s = "سلام" - 1; }'))->toThrow(CompileError::class, 'سلام')
        ->and(($this->java)('class Main { public static void main(String[] a) { System.out.print(3); } }')[0]['output'])->toBe('3');
});

test('one C# compiler serves many programs, and nothing of one is there for the next', function () {
    $main = fn (string $more = '') => "class P { static void Main() { System.Console.Write(Helper.Say()); } } {$more}";

    expect(($this->csharp)($main('class Helper { public static string Say() => "first"; }'))[0]['output'])->toBe('first')
        ->and(fn () => ($this->csharp)($main()))->toThrow(CompileError::class, "The name 'Helper' does not exist")
        ->and(($this->csharp)($main('class Helper { public static string Say() => "second"; }'))[0]['output'])->toBe('second')
        // The code cannot make it read a file
        ->and(fn () => ($this->csharp)("#load \"C:/x.cs\"\n".$main()))->toThrow(CompileError::class, '#load is only allowed in scripts')
        ->and(fn () => ($this->csharp)('class P { static void Main() { int سلام = ""; } }'))->toThrow(CompileError::class, 'Main.cs(1,43): error CS0029')
        ->and(app(CSharpCompiler::class))->toBe(app(CSharpCompiler::class))->not->toBe(app(CppCompiler::class));
});
