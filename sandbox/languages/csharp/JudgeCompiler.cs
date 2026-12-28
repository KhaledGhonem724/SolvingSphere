// Compiles C# programs, one after the other, for as long as somebody asks. It runs none of them.
//
// To start the compiler is most of the work of one program, so it stays started, with the library of .NET read. Each program
// is a compilation of its own: nothing of one is there for the next. The code comes and the result goes without any file.
//
// Arguments: the options.rsp that build-languages.mjs makes
// stdin:     one JSON line for each program: {"id": "...", "code": "..."}
// stdout:    one JSON line for each: the same id, with {"wasm": "base64"}, {"compile_error": "..."} or {"failed": "..."}.
//            It is a .dll for .NET, and "wasm" only has the name that the other compilers use.
//
// Start it only through App\Services\Arena\CSharpSandbox, which limits its memory and its time.
using System;
using System.Collections.Generic;
using System.Globalization;
using System.IO;
using System.Linq;
using System.Text;
using System.Text.Encodings.Web;
using System.Text.Json;
using System.Threading;
using Microsoft.CodeAnalysis;
using Microsoft.CodeAnalysis.CSharp;
using Microsoft.CodeAnalysis.Text;

static class JudgeCompiler
{
    /// Without work it ends, and is started again when there is some.
    const int Idle = 10 * 60 * 1000;

    const int MostText = 4000;

    static readonly JsonSerializerOptions Plain = new() { Encoder = JavaScriptEncoder.UnsafeRelaxedJsonEscaping };

    static CSharpCommandLineArguments options;
    static CSharpCompilation empty;

    static int Main(string[] args)
    {
        var utf8 = new UTF8Encoding(false);
        using var questions = new StreamReader(Console.OpenStandardInput(), utf8);
        using var answers = new StreamWriter(Console.OpenStandardOutput(), utf8) { NewLine = "\n" };
        // Nothing but answers goes there
        Console.SetOut(TextWriter.Null);

        // The same as "csc" with these arguments, and so are the results
        options = CSharpCommandLineParser.Default.Parse(
            ["/noconfig", "@" + args[0], "/target:exe", "/out:main.dll", "/preferreduilang:en", "Main.cs"], AppContext.BaseDirectory, null);
        empty = CSharpCompilation.Create(
            options.CompilationName,
            references: options.MetadataReferences.Select(one => MetadataReference.CreateFromFile(one.Reference, one.Properties)),
            options: options.CompilationOptions.WithStrongNameProvider(new DesktopStrongNameProvider(options.KeyFileSearchPaths)));

        using var idle = new Timer(_ => Environment.Exit(0), null, Idle, Timeout.Infinite);
        while (questions.ReadLine() is { } line)
        {
            idle.Change(Timeout.Infinite, Timeout.Infinite);
            var question = JsonDocument.Parse(line).RootElement;
            var answer = new Dictionary<string, string> { ["id"] = question.GetProperty("id").GetString() };
            var isBroken = false;
            try
            {
                var (program, errors) = Compile(question.GetProperty("code").GetString());
                if (program != null) answer["wasm"] = Convert.ToBase64String(program);
                else answer["compile_error"] = errors.Length > MostText ? errors[..MostText] : errors;
            }
            catch (Exception e)
            {
                // What state it is in now is not known, so the next program gets a new process
                isBroken = true;
                answer["failed"] = e.GetType().Name + ": " + e.Message;
            }
            answers.WriteLine(JsonSerializer.Serialize(answer, Plain));
            answers.Flush();
            if (isBroken) return 0;
            idle.Change(Idle, Timeout.Infinite);
        }
        return 0;
    }

    static (byte[] program, string errors) Compile(string code)
    {
        var text = SourceText.From(code, Encoding.UTF8, options.ChecksumAlgorithm);
        var compilation = empty.AddSyntaxTrees(CSharpSyntaxTree.ParseText(text, options.ParseOptions, "Main.cs"));

        // Step by step, as csc does it: what is wrong in one step says nothing useful about the next
        var errors = Errors(compilation.GetParseDiagnostics()) ?? Errors(compilation.GetDeclarationDiagnostics());
        if (errors != null) return (null, errors);

        using var program = new MemoryStream();
        using var resources = compilation.CreateDefaultWin32Resources(versionResource: true, noManifest: options.NoWin32Manifest, null, null);
        var result = compilation.Emit(program, win32Resources: resources, options: options.EmitOptions.WithOutputNameOverride(options.OutputFileName));

        return result.Success ? (program.ToArray(), null) : (null, Errors(result.Diagnostics) ?? "Unknown error");
    }

    static string Errors(IEnumerable<Diagnostic> all)
    {
        var errors = all.Where(one => one.Severity == DiagnosticSeverity.Error)
            .Select(one => CSharpDiagnosticFormatter.Instance.Format(one, CultureInfo.InvariantCulture)).ToList();
        return errors.Count == 0 ? null : string.Join("\n", errors);
    }
}
