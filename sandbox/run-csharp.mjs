/**
 * Runs one untrusted C# program, already compiled, against many inputs, in .NET inside WebAssembly.
 *
 * Start it only through App\Services\Arena\CSharpSandbox, which adds the outer
 * layers: Node's permission model (no writes, no processes) and a hard timeout.
 */
import { readdirSync, readFileSync } from 'node:fs';
import { pathToFileURL } from 'node:url';
import { lockDown, MAX_OUTPUT, readJob, runAll } from './common.mjs';

const { program, inputs, megabytes, tools } = readJob();
const dotnetFolder = `${tools}/dotnet-wasm/runtimes/browser-wasm`;

// The memory of .NET with the program. When it cannot grow, the program gets an OutOfMemoryException.
const limit = megabytes * 1024 * 1024;
let memory = null;
const grow = WebAssembly.Memory.prototype.grow;
WebAssembly.Memory.prototype.grow = function (pages) {
    // eslint-disable-next-line @typescript-eslint/no-this-alias -- the memory itself is what is kept
    memory = this;
    if (this.buffer.byteLength + pages * 65536 > limit) throw new RangeError('memory limit');
    return grow.call(this, pages);
};

const script = (name, behavior) => {
    const url = pathToFileURL(`${dotnetFolder}/native/${name}`).href;
    return { name, behavior, resolvedUrl: url, moduleUrl: url };
};
const file = (name, behavior, path) => {
    const data = readFileSync(path);
    return { name, behavior, resolvedUrl: name, buffer: data.buffer.slice(data.byteOffset, data.byteOffset + data.byteLength) };
};
const libraries = readdirSync(`${dotnetFolder}/lib/net9.0`).filter((name) => name.endsWith('.dll') && name !== 'System.Console.dll');

/** What .NET says itself about the program */
let complaint = '';

const { dotnet } = await import(pathToFileURL(`${dotnetFolder}/native/dotnet.js`));
const runtime = await dotnet
    .withConfig({
        mainAssemblyName: 'JudgeLaunch.dll',
        globalizationMode: 'invariant',
        assets: [
            script('dotnet.native.js', 'js-module-native'),
            script('dotnet.runtime.js', 'js-module-runtime'),
            file('dotnet.native.wasm', 'dotnetwasm', `${dotnetFolder}/native/dotnet.native.wasm`),
            file('System.Private.CoreLib.dll', 'assembly', `${dotnetFolder}/native/System.Private.CoreLib.dll`),
            ...libraries.map((name) => file(name, 'assembly', `${dotnetFolder}/lib/net9.0/${name}`)),
            // With a Console that can read
            file('System.Console.dll', 'assembly', `${tools}/csharp/System.Console.dll`),
            file('JudgeLaunch.dll', 'assembly', `${tools}/csharp/JudgeLaunch.dll`),
        ],
    })
    .withModuleConfig({ out() {}, err: (line) => (complaint += line.slice(0, 100)) })
    .create();
// These files are only in the memory of .NET
const files = runtime.Module.FS;
files.writeFile('/program', Buffer.from(program, 'base64'));
// It writes the exit code here
lockDown({ process: {} });

await runAll(inputs, async (input) => {
    files.writeFile('/input', input);
    files.writeFile('/output', '');
    files.writeFile('/error', '');

    let error = null;
    complaint = '';
    let crashed = false;
    try {
        const code = await runtime.runMain('JudgeLaunch.dll', []);
        if (code) error = `Stopped with code ${code}`;
    } catch (e) {
        // A program ends like this with Environment.Exit, and when its calls are too deep
        crashed = e?.name !== 'ExitStatus';
        if (crashed) error = e instanceof RangeError ? 'StackOverflowException' : 'The program crashed';
        else if (/StackOverflow/.test(complaint)) error = 'StackOverflowException';
        else if (e.status) error = `Stopped with code ${e.status}`;
    }
    const text = (name) => Buffer.from(files.readFile(name)).toString();
    let output = text('/output');
    error = text('/error') || error;
    if (output.length > MAX_OUTPUT) {
        output = '';
        error = 'Error: too much output';
    }
    return { output, error, mb: Math.ceil((memory ?? { buffer: runtime.Module.HEAPU8.buffer }).buffer.byteLength / 1024 / 1024), crashed };
});
