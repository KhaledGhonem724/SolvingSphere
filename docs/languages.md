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

1. It is compiled. C and C++ are compiled inside WebAssembly. The compilers of the others run on this computer, in a new folder
   that is deleted at the end, with 20 seconds and 1500 MB, and with options that keep the code from reading files or using packages.
2. The result is WebAssembly. It runs in a Node process that cannot write files or start programs, and that can read only the tools.
   The program gets its input and can print, and nothing else: no files, no network.

`app/Services/Arena/CompiledSandbox.php` and `sandbox/common.mjs` are where to start reading.

## What is different from other judges

- C++ uses libc++ of clang: `<bits/stdc++.h>` works, `<ext/pb_ds/...>` does not exist.
- Java has the part of the library that TeaVM has. The page says so when something is missing.
- C# runs in an interpreter: it is slower, calls can be about 10,000 deep, and there are no threads.
