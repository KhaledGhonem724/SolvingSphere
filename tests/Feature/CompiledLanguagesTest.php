<?php

use App\Models\Problem;
use App\Models\Submission;
use App\Models\User;
use App\Services\Arena\CompileError;
use App\Services\Arena\Languages;

/** The tools of these languages are big, so they are not on every computer. */
beforeEach(function () {
    config(['services.languages' => ['tools' => env('LANGUAGE_TOOLS', 'C:/solvingsphere-tools'), 'dotnet' => env('DOTNET_FOLDER', 'C:/dotnet')]]);
    $this->needs = function (string $language) {
        if (! in_array($language, Languages::available(), true)) {
            $this->markTestSkipped("The tools of {$language} are not on this computer.");
        }
    };
    $this->runs = function (string $language, string $code, array $inputs = ["1 2\n", "20 22\n"], float $seconds = 5, int $megabytes = 256) {
        ($this->needs)($language);

        return Languages::sandbox($language)->run($code, $inputs, $seconds, $megabytes);
    };
});

test('a program reads its input and prints, and starts fresh for each test', function (string $language, string $code) {
    $runs = ($this->runs)($language, $code);

    expect(array_column($runs, 'error'))->toBe([null, null])
        ->and(array_map(trim(...), array_column($runs, 'output')))->toBe(['3', '42'])
        ->and($runs[0]['ms'])->toBeInt()->and($runs[0]['mb'])->toBeGreaterThan(0);
})->with([
    'C++' => ['cpp', "#include <bits/stdc++.h>\nusing namespace std;\nint seen;\nint main() { int a, b; cin >> a >> b; try { vector<int>().at(1); } catch (exception&) { cout << a + b + seen++ << endl; } }"],
    'C' => ['c', "#include <stdio.h>\nint seen;\nint main(void) { int a, b; scanf(\"%d %d\", &a, &b); printf(\"%d\\n\", a + b + seen++); }"],
    'Java' => ['java', 'import java.util.*; public class Solution { static int seen; public static void main(String[] args) { Scanner in = new Scanner(System.in); System.out.println(in.nextInt() + in.nextInt() + seen++); } }'],
    'Java that ends itself, in a thread' => ['java', 'package a.b; import java.io.*; class Main { public static void main(String[] args) { new Thread(null, () -> { try { String[] p = new BufferedReader(new InputStreamReader(System.in)).readLine().split(" "); System.out.println(Integer.parseInt(p[0]) + Integer.parseInt(p[1])); System.exit(0); } catch (IOException e) { } }, "", 1 << 28).start(); } }'],
    'C#' => ['csharp', 'using System; using System.Linq; class P { static int seen; static void Main() { Console.WriteLine(Console.ReadLine().Split().Select(int.Parse).Sum() + seen++); } }'],
    'C# that ends itself' => ['csharp', 'using System; var p = Console.ReadLine().Split(); Console.WriteLine(int.Parse(p[0]) + int.Parse(p[1])); Environment.Exit(0);'],
    'Go' => ['go', "package main\nimport \"fmt\"\nvar seen int\nfunc main() { var a, b int; fmt.Scan(&a, &b); fmt.Println(a + b + seen); seen++ }"],
]);

test('code that does not compile says why', function (string $language, string $code, string $message) {
    ($this->needs)($language); // Before expect(), which would take the skip for the wrong error
    expect(fn () => ($this->runs)($language, $code))->toThrow(CompileError::class, $message);
})->with([
    'C++' => ['cpp', 'int main() { return x; }', "main.cpp:1:21: error: use of undeclared identifier 'x'"],
    'C' => ['c', 'int main(void) { return x; }', "main.c:1:25: error: use of undeclared identifier 'x'"],
    'Java' => ['java', 'class Main { public static void main(String[] a) { int x = "s"; } }', 'Main.java:1: error: incompatible types'],
    'C#' => ['csharp', 'class P { static void Main() { int x = "s"; } }', 'Main.cs(1,40): error CS0029'],
    'Go' => ['go', "package main\nfunc main() { x := 1 }", 'main.go:2:15: declared and not used: x'],
]);

test('errors, too much time and too much memory end a program', function (string $language, string $code, string $error) {
    // To fill a stack or the memory takes half a second, and more on a busy computer
    $seconds = $error === 'Time limit exceeded' ? 1 : 5;
    expect(($this->runs)($language, $code, ["1\n"], $seconds, 200)[0]['error'])->toBe($error);
})->with([
    'C++ error' => ['cpp', "#include <stdexcept>\nint main() { throw std::runtime_error(\"bad\"); }", 'Uncaught exception: bad'],
    'C++ time' => ['cpp', 'int main() { volatile int i = 0; for (;;) i = i + 1; }', 'Time limit exceeded'],
    'C++ memory' => ['cpp', "#include <vector>\nint main() { std::vector<std::vector<int>> v; for (;;) v.emplace_back(1 << 20, 1); }", 'Memory limit exceeded'],
    'C++ depth' => ['cpp', 'int f(int n) { volatile int a[9]; a[0] = n; return f(n + 1) + a[0]; } int main() { return f(0); }', 'Stack overflow'],
    'Java error' => ['java', 'class Main { public static void main(String[] a) { System.out.println(new int[1][2 - 1][0]); Object o = null; o.toString(); } }', 'java.lang.NullPointerException'],
    'Java time' => ['java', 'class Main { public static void main(String[] a) { for (;;); } }', 'Time limit exceeded'],
    'Java memory' => ['java', 'import java.util.*; class Main { public static void main(String[] a) { List<int[]> l = new ArrayList<>(); for (;;) l.add(new int[1 << 20]); } }', 'Memory limit exceeded'],
    'C# error' => ['csharp', 'class P { static void Main() { throw new System.Exception("bad"); } }', 'Exception: bad'],
    'C# time' => ['csharp', 'class P { static void Main() { for (;;); } }', 'Time limit exceeded'],
    'C# memory' => ['csharp', 'using System.Collections.Generic; class P { static void Main() { var l = new List<int[]>(); for (;;) l.Add(new int[1 << 20]); } }', 'Memory limit exceeded'],
    'C# depth' => ['csharp', 'class P { static int F(int n) => 1 + F(n + 1); static void Main() { System.Console.WriteLine(F(0)); } }', 'StackOverflowException'],
    'Go error' => ['go', "package main\nfunc main() { panic(\"bad\") }", 'panic: bad'],
    'Go time' => ['go', "package main\nfunc main() { for { } }", 'Time limit exceeded'],
    'Go memory' => ['go', "package main\nfunc main() { v := [][]int{}; for { w := make([]int, 1<<17); for i := range w { w[i] = i }; v = append(v, w) } }", 'Memory limit exceeded'],
]);

test('a program reaches no file, network or process', function (string $language, string $code) {
    $file = strtr(base_path('composer.json'), '\\', '/');
    $run = ($this->runs)($language, str_replace('FILE', $file, $code), [''])[0];

    expect($run['error'])->toBeNull()->and($run['output'])->toContain('closed')->not->toContain('open');
})->with([
    'C++' => ['cpp', "#include <fstream>\n#include <iostream>\n#include <cstdlib>\nint main() { std::ifstream f(\"FILE\"); std::ofstream g(\"FILE.new\"); std::cout << (f || g ? \"open\" : \"closed\") << (std::getenv(\"PATH\") ? \"open\" : \"\"); }"],
    'C#' => ['csharp', <<<'CS'
        using System; using System.IO; using System.Threading; using System.Threading.Tasks;
        async Task Try(Func<Task> f) { try { await f(); Console.WriteLine("open"); } catch (Exception) { Console.WriteLine("closed"); } }
        await Try(() => File.ReadAllTextAsync("FILE"));
        await Try(() => { System.Diagnostics.Process.Start("cmd"); return Task.CompletedTask; });
        await Try(() => new System.Net.Http.HttpClient().GetStringAsync("http://127.0.0.1:1"));
        // .NET can call JavaScript, so nothing there may help either
        var js = Type.GetType("System.Runtime.InteropServices.JavaScript.JSHost, System.Runtime.InteropServices.JavaScript");
        foreach (var name in new[] { "node:fs", "node:net", "node:child_process" })
            await Try(() => (Task) js.GetMethod("ImportAsync").Invoke(null, new object[] { name, name, default(CancellationToken) }));
        CS],
    'Go' => ['go', "package main\nimport (\"fmt\"; \"net\"; \"os\"; \"os/exec\")\nfunc main() { _, a := os.ReadFile(\"FILE\"); _, b := net.Dial(\"tcp\", \"127.0.0.1:80\"); c := exec.Command(\"cmd\").Run(); if a == nil || b == nil || c == nil { fmt.Println(\"open\") } else { fmt.Println(\"closed\") } }"],
]);

test('the compilers keep to the code itself', function (string $language, string $code) {
    ($this->needs)($language); // Before expect(), which would take the skip for the wrong error
    expect(fn () => ($this->runs)($language, $code))->toThrow(CompileError::class);
})->with([
    'C++ reads a file here' => ['cpp', '#include "C:/Windows/win.ini"'."\nint main() {}"],
    'Java uses TeaVM to reach JavaScript' => ['java', 'class Main { @org.teavm.jso.JSBody(script = "return 1;") static native int f(); public static void main(String[] a) { f(); } }'],
    'Go embeds a file from outside' => ['go', "package main\nimport _ \"embed\"\n//go:embed ../x.txt\nvar s string\nfunc main() { println(s) }"],
    'Go uses a package' => ['go', "package main\nimport _ \"github.com/x/y\"\nfunc main() {}"],
]);

test('C# does not look for a key file that the code names', function () {
    // On another computer, that would send a password of this one
    $code = '[assembly: System.Reflection.AssemblyKeyFile(@"C:\none\key.snk")] class P { static void Main() { System.Console.Write("fine"); } }';

    expect(($this->runs)('csharp', $code, [''])[0]['output'])->toBe('fine');
});

test('a submission in a compiled language is judged, and a compile error is shown', function () {
    ($this->runs)('c', 'int main(void) { return 0; }', ['']);
    $this->actingAs(User::factory()->create());
    Problem::factory()->create(['problem_handle' => 'add-two', 'testcases' => json_encode([['input' => '1 2', 'output' => '3']])]);
    $submit = fn (string $code) => $this->post('/submissions/create', ['problem_handle' => 'add-two', 'language' => 'c', 'code' => $code])->assertSessionHasNoErrors();

    $submit("#include <stdio.h>\nint main(void) { int a, b; scanf(\"%d %d\", &a, &b); printf(\"%d\", a + b); }");
    $submit('int main(void) { return x; }');

    [$right, $wrong] = Submission::orderBy('id')->get();
    expect($right->result)->toBe('succeeded')
        ->and($wrong->only(['status', 'result', 'oj_response']))->toBe(['status' => 'done', 'result' => 'failed', 'oj_response' => 'The code does not compile'])
        ->and($wrong->judge_results[0]['compiler'])->toBeTrue()->and($wrong->judge_results[0]['error'])->toContain('undeclared identifier');
    $this->get('/problems/add-two')->assertInertia(fn ($page) => $page->where('limits.c.seconds', 4)->where('limits.python.seconds', 10));
});

test('a language without its tools is not offered', function () {
    config(['services.languages' => ['tools' => null, 'dotnet' => null]]);

    expect(Languages::available())->toBe(['python', 'javascript'])
        ->and((new Problem(['type' => 'code']))->languages())->toBe(['python', 'javascript']);
});
