/**
 * Prepares the tools of the compiled languages. Run it once after the tools are in place, and again after a change in languages/:
 *
 *     node sandbox/build-languages.mjs C:/solvingsphere-tools C:/dotnet
 *
 * docs/languages.md says what must be in the folder of the tools first.
 */
import { execFileSync } from 'node:child_process';
import { copyFileSync, mkdirSync, readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { STANDARD_HEADER } from './languages/cpp/standard-header.mjs';

const [tools, dotnet, ...only] = process.argv.slice(2);
const here = join(dirname(fileURLToPath(import.meta.url)), 'languages');
const run = (program, args, options) => execFileSync(program, args, { stdio: ['ignore', 'inherit', 'inherit'], ...options });
const make = (folder) => (mkdirSync(folder, { recursive: true }), folder);
const tree = (folder) =>
    Object.fromEntries(
        readdirSync(folder, { withFileTypes: true }).map((entry) => [
            entry.name,
            entry.isDirectory() ? tree(join(folder, entry.name)) : readFileSync(join(folder, entry.name), 'utf8'),
        ]),
    );

const steps = {
    /**
     * The C++ library of the toolchain can not catch exceptions and was compiled without optimization, which makes cin very slow.
     * This compiles most of it again, and makes a ready bits/stdc++.h.
     */
    async cpp() {
        const { runClang, runLLVM } = await import(pathToFileURL(join(tools, 'clang/gen/bundle.js')));
        const say = { stdout() {}, stderr: (data) => data && process.stderr.write(data) };
        console.log = () => {};
        const llvm = tree(join(tools, 'cpp/llvm'));
        const own = tree(join(here, 'cpp'));
        const abi =
            'cxa_exception cxa_exception_storage cxa_personality cxa_handlers cxa_default_handlers cxa_aux_runtime cxa_virtual private_typeinfo abort_message stdlib_exception stdlib_stdexcept stdlib_typeinfo';
        const library =
            'algorithm any bind chrono error_category functional hash ios ios.instantiations iostream locale memory memory_resource optional ostream random regex ryu/d2fixed ryu/d2s ryu/f2s stdexcept string strstream system_error valarray variant vector';
        const sources = [
            ...abi.split(' ').map((name) => `llvm/libcxxabi/src/${name}.cpp`),
            ...library.split(' ').map((name) => `llvm/libcxx/src/${name}.cpp`),
            'llvm/libunwind/src/Unwind-wasm.c',
            'own/judge.cpp',
            'own/tag.s',
        ];
        const folders = ['libcxxabi/include', 'libcxxabi/src', 'libunwind/include', 'libunwind/src', 'libcxx/src/include', 'libcxx/src'];
        const flags =
            '-O2 -fwasm-exceptions -fvisibility=hidden -fdeclspec -DNDEBUG -D_LIBCXXABI_BUILDING_LIBRARY -D_LIBCPP_BUILDING_LIBRARY -DLIBCXX_BUILDING_LIBCXXABI -D_LIBCXXABI_HAS_NO_THREADS -D_LIBUNWIND_HAS_NO_THREADS -D_LIBUNWIND_HIDE_SYMBOLS';
        const objects = {};
        for (const source of sources) {
            const object = `${source.split('/').at(-1)}.o`;
            const cpp = source.endsWith('.cpp');
            const command = [cpp ? 'clang++' : 'clang', cpp ? '-std=c++23' : '-std=gnu17', '-w', ...flags.split(' ')];
            const files = await runClang(
                [...command, ...folders.map((folder) => `-Illvm/${folder}`), '-c', source, '-o', object],
                { llvm, own },
                say,
            );
            objects[object] = files[object];
        }
        const { 'libjudge.a': archive } = await runLLVM(['ar', 'rcs', 'libjudge.a', ...Object.keys(objects)], objects, say);
        writeFileSync(join(tools, 'cpp/libjudge.a'), archive);

        // The options must be the same as in compile-cpp.mjs
        const command = [
            'clang++',
            '-std=gnu++20',
            '-O2',
            '-w',
            '-fwasm-exceptions',
            '-Iinclude',
            '-x',
            'c++-header',
            'include/bits/stdc++.h',
            '-o',
            'standard.pch',
        ];
        const { 'standard.pch': header } = await runClang(command, { include: { bits: { 'stdc++.h': STANDARD_HEADER } } }, say);
        writeFileSync(join(tools, 'cpp/standard.pch'), header);
    },

    /**
     * limit.exe keeps the compilers that run on this computer from filling its memory. And the library of Go is compiled here once,
     * so that GoSandbox needs only the compiler and the linker: "go build" would keep all that it makes in a cache that only grows.
     */
    async go() {
        const root = join(tools, 'go');
        const go = join(root, 'bin/go.exe');
        const cache = make(join(tools, 'go-cache'));
        const env = {
            ...process.env,
            GOROOT: root,
            GOCACHE: cache,
            GOPATH: join(tools, 'go-path'),
            GOTOOLCHAIN: 'local',
            GOENV: 'off',
            GOFLAGS: '',
            CGO_ENABLED: '0',
        };
        run(go, ['build', '-ldflags=-s -w', '-o', join(tools, 'limit.exe'), join(here, 'limit/main.go')], { env });

        const folder = make(join(tools, 'go-library'));
        const packages = execFileSync(go, ['list', '-export', '-trimpath', '-f', '{{if .Export}}{{.ImportPath}} {{.Export}}{{end}}', 'std'], {
            env: { ...env, GOOS: 'wasip1', GOARCH: 'wasm' },
        });
        const lines = packages
            .toString()
            .trim()
            .split(/\r?\n/)
            .map((line) => {
                const [name, file] = [line.slice(0, line.indexOf(' ')), line.slice(line.indexOf(' ') + 1)];
                const copy = join(folder, `${name.replaceAll('/', '.')}.a`);
                copyFileSync(file, copy);
                return `packagefile ${name}=${copy.replaceAll('\\', '/')}`;
            });
        writeFileSync(join(folder, 'link.txt'), lines.join('\n'));
        // What a program may import
        writeFileSync(join(folder, 'compile.txt'), lines.filter((line) => !/^packagefile ([^=]*\/)?(internal|vendor)[/=]/.test(line)).join('\n'));
        rmSync(cache, { recursive: true, force: true });
    },

    async java() {
        const bin = join(tools, 'jdk/bin');
        const folder = make(join(tools, 'java-compiler'));
        const out = make(join(folder, 'classes'));
        const jars = readdirSync(join(tools, 'teavm')).map((name) => join(tools, 'teavm', name));
        const sources = readdirSync(join(here, 'java'), { recursive: true }).filter((name) => name.endsWith('.java') && !name.startsWith('stub'));
        const all = sources.map((name) => join(here, 'java', name));
        run(join(bin, 'javac'), ['-nowarn', '-cp', jars.join(';'), '-sourcepath', join(here, 'java/stub'), '-implicit:none', '-d', out, ...all]);
        run(join(bin, 'jar'), ['cf', join(folder, 'judge.jar'), '-C', out, '.']);

        const runtime = execFileSync(join(bin, 'jshell'), ['-s', '-'], {
            input: `try (var jar = new java.util.jar.JarFile("${join(tools, 'teavm/teavm-core.jar').replaceAll('\\', '/')}")) { System.out.print(new String(jar.getInputStream(jar.getEntry("org/teavm/backend/wasm/wasm-gc-module-runtime.js")).readAllBytes(), "UTF-8")); }\n/exit\n`,
        });
        writeFileSync(join(make(join(tools, 'java')), 'runtime.mjs'), runtime);

        // A picture of the compiler after it has compiled once, so it starts faster. The options must be the same as in JavaSandbox.
        const picture = join(folder, 'compiler.jsa');
        rmSync(picture, { force: true });
        // Ours come first: some take the place of a class of TeaVM
        const classPath = [join(folder, 'judge.jar'), ...jars].map((path) => path.replaceAll('\\', '/')).join(';');
        writeFileSync(join(folder, 'classpath.txt'), classPath);
        const trial = readFileSync(join(here, 'java/stub/Main.java')).toString('base64');
        const options = [
            '-Xlog:cds=off',
            '-XX:+UseSerialGC',
            '-Xms128m',
            '-Xmx768m',
            '-XX:MinHeapFreeRatio=10',
            '-XX:MaxHeapFreeRatio=30',
            '-XX:MaxMetaspaceSize=256m',
            '-XX:ReservedCodeCacheSize=160m',
        ];
        const said = execFileSync(
            join(bin, 'java'),
            [`-XX:ArchiveClassesAtExit=${picture}`, ...options, '-cp', classPath, 'JudgeCompiler', tmpdir()],
            {
                input: JSON.stringify({ id: 'trial', files: { 'Main.java': trial } }) + '\n',
                maxBuffer: 64 * 1024 * 1024,
            },
        );
        if (!JSON.parse(said.toString()).wasm) throw new Error(`The compiler of Java does not work: ${said.toString().slice(0, 500)}`);
    },

    async csharp() {
        const folder = make(join(tools, 'csharp'));
        const newest = (path) =>
            join(
                path,
                readdirSync(path)
                    .filter((name) => name.startsWith('9.'))
                    .sort((a, b) => a.localeCompare(b, 'en', { numeric: true }))
                    .at(-1),
            );
        const pack = join(newest(join(dotnet, 'packs/Microsoft.NETCore.App.Ref')), 'ref/net9.0');
        const compiler = join(newest(join(dotnet, 'sdk')), 'Roslyn/bincore/csc.dll');

        // The public key that the real System.Console is known by
        const real = readFileSync(join(pack, 'System.Console.dll'));
        const at = real.indexOf(Buffer.from('0024000004800000', 'hex'));
        writeFileSync(join(folder, 'key.snk'), real.subarray(at, at + 160));

        const options = [
            '/nologo',
            '/nostdlib+',
            '/optimize+',
            '/debug-',
            '/deterministic',
            '/langversion:latest',
            '/nullable:disable',
            '/warn:0',
            '/publicsign+',
            `/keyfile:"${join(folder, 'key.snk')}"`,
        ];
        const references = readdirSync(pack)
            .filter((name) => name.endsWith('.dll'))
            .map((name) => `/r:"${join(pack, name)}"`);
        const compile = (name, target, lines) => {
            writeFileSync(join(folder, `${name}.rsp`), lines.join('\n'));
            const source = join(here, 'csharp', `${name === 'System.Console' ? 'Console' : name}.cs`);
            run(join(dotnet, 'dotnet'), [
                compiler,
                '/noconfig',
                `@${join(folder, `${name}.rsp`)}`,
                `/target:${target}`,
                `/out:${join(folder, `${name}.dll`)}`,
                source,
            ]);
        };
        // "options.rsp" is what CSharpSandbox compiles with. A key given here also makes the compiler ignore any key file that the code asks for.
        writeFileSync(join(folder, 'options.rsp'), [...options, ...references].join('\n'));
        writeFileSync(join(folder, 'compiler.txt'), compiler);
        compile('System.Console', 'library', [...options, ...references.filter((line) => !line.endsWith('System.Console.dll"'))]);
        compile('JudgeLaunch', 'exe', [...options, ...references]);

        // The compiler that stays started is the same one, with a program of ours around it
        const warm = make(join(tools, 'csharp-compiler'));
        const parts = ['Microsoft.CodeAnalysis.dll', 'Microsoft.CodeAnalysis.CSharp.dll'];
        for (const name of parts) copyFileSync(join(dirname(compiler), name), join(warm, name));
        const settings = JSON.parse(readFileSync(compiler.replace(/dll$/, 'runtimeconfig.json'), 'utf8'));
        // One program at a time needs little memory and no threads for it
        Object.assign(settings.runtimeOptions.configProperties, { 'System.GC.Server': false, 'System.GC.Concurrent': false });
        writeFileSync(join(warm, 'JudgeCompiler.runtimeconfig.json'), JSON.stringify(settings, null, 2));
        run(join(dotnet, 'dotnet'), [
            compiler,
            '/noconfig',
            ...['/nologo', '/nostdlib+', '/optimize+', '/debug-', '/deterministic', '/langversion:latest', '/target:exe'],
            ...references.map((line) => line.replaceAll('"', '')),
            ...parts.map((name) => `/r:${join(warm, name)}`),
            `/out:${join(warm, 'JudgeCompiler.dll')}`,
            join(here, 'csharp/JudgeCompiler.cs'),
        ]);
    },
};

const log = console.log.bind(console);
for (const [name, step] of Object.entries(steps)) {
    if (only.length && !only.includes(name)) continue;
    const start = performance.now();
    await step();
    log(`${name}: ready in ${((performance.now() - start) / 1000).toFixed(1)} s`);
}
