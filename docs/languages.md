# C, C++, Java, C# and Go in the judge

Python and JavaScript need nothing. The other languages need tools in one folder, for example `C:/solvingsphere-tools`.
A language whose tools are not there is not offered.

```
LANGUAGE_TOOLS=C:/solvingsphere-tools
DOTNET_FOLDER=C:/dotnet
```

## What must be in the folder

| Folder | What | From |
| --- | --- | --- |
| `node/node.exe` | A copy of Node 22.15 or newer whose stack reserve is 512 MB (`SizeOfStackReserve` in its PE header) | nodejs.org |
| `clang` | The npm package `@yowasp/clang` 22 (clang inside WebAssembly) | npm |
| `cpp/llvm` | From LLVM 22.1.0: `libcxxabi/{src,include}`, `libunwind/{src,include}` and `libcxx/src` | github.com/llvm/llvm-project |
| `go` | Go 1.27 for Windows | go.dev |
| `jdk` | JDK 21 | adoptium.net |
| `teavm` | The jars of `teavm-tooling` and `teavm-classlib` 0.17.1 with what they need, without the version in their names | Maven Central |
| `dotnet-wasm` | The package `Microsoft.NETCore.App.Runtime.Mono.browser-wasm` 9.0 | nuget.org |

C# also needs the .NET SDK 9 in `DOTNET_FOLDER`. Then run this, which takes about two minutes:

```
node sandbox/build-languages.mjs C:/solvingsphere-tools C:/dotnet
```

Run it again after a change in `sandbox/languages/`, or after an update of a tool.

## How an answer runs

1. It is compiled. C and C++ are compiled inside WebAssembly. The compilers of the others run on this computer,
   that of C# without any file and the others in a new folder that is deleted at the end, with 20 seconds and a limit for the memory, and with options that keep the code from reading files or using packages.
2. The result is WebAssembly. It runs in a Node process that cannot write files or start programs, and that can read only the tools.
   The program gets its input and can print, and nothing else: no files, no network.

`app/Services/Arena/CompiledSandbox.php` and `sandbox/common.mjs` are where to start reading.

## What makes it fast

To start a language is most of the work of a small program. Four things save it, and each program still has a process of its own:

- **Python** starts from a picture of its memory after the start (`storage/app/private/python`, 30 MB). It is made once, when the first program runs after an update of Python, and holds nothing of any user. Without it, or when it is broken, Python starts in the usual way, which takes two seconds more.
- **The compiler of C and C++** stays started while a queue worker lives (`sandbox/compile-cpp.mjs`). It never runs what it compiles. Each program gets a new instance of the compiler, with a memory of its own and files that are only there. It takes about 350 MB for each worker, is started again after 200 programs, and ends after ten minutes without work.
- **The compiler of Java** stays started in the same way (`sandbox/languages/java/JudgeCompiler.java`). It also keeps in memory what TeaVM read again for each program: the files of its library, and the classes in them. TeaVM copies a class before it changes it, so all programs can share them. The classes and files of a program are gone when it is compiled. The first few programs after a start take up to 5 seconds.
- **The compiler of C#** stays started too (`sandbox/languages/csharp/JudgeCompiler.cs`). It is the one of the .NET SDK, called as a library: the code comes and the program goes without any file. It takes about 130 MB. To compile takes a hundredth of a second instead of 0.8. What is left, about 0.6 seconds, is the start of .NET inside WebAssembly for each program.

**Go** starts its compiler for each program, and that is fine. It is there in 0.03 seconds, and compiling and linking together take a quarter of a second. To keep it started would mean to change the compiler itself, for less than that.

What a compiler makes must stay the same, byte by byte, when something here changes. Keep the old one and compare them on programs that use much of the library, and on ones that do not compile.

## What is different from other judges

- C++ uses libc++ of clang: `<bits/stdc++.h>` works, `<ext/pb_ds/...>` does not exist.
- Java has the part of the library that TeaVM has. The page says so when something is missing.
- C# runs in an interpreter: it is slower, calls can be about 10,000 deep, and there are no threads.
