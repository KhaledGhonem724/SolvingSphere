/**
 * Compiles one untrusted C or C++ program and runs it against many inputs.
 * The compiler is itself a WebAssembly program with files that are only in memory, so it reads nothing of this computer.
 *
 * Start it only through App\Services\Arena\CppSandbox, which adds the outer
 * layers: Node's permission model (no writes, no processes) and a hard timeout.
 */
import { readFileSync } from 'node:fs';
import { pathToFileURL } from 'node:url';
import { compileError, lockDown, readJob, runAll } from './common.mjs';
import { STANDARD_HEADER } from './languages/cpp/standard-header.mjs';
import { limitMemory, runWasi } from './wasi.mjs';

const STACK = 64 * 1024 * 1024;
const { code, inputs, megabytes, language, tools } = readJob();

// It tells the progress of reading its own files, which is not for stdout
console.log = () => {};
const { runClang } = await import(pathToFileURL(`${tools}/clang/gen/bundle.js`));

const link = [`-Wl,-z,stack-size=${STACK}`, '-Wl,--stack-first', '-o', 'main.wasm'];

/** @returns What the compiler said when it failed, or the program */
async function compile(command, files) {
    const said = [];
    const listen = (data) => data && said.push(Buffer.from(data));
    try {
        return { wasm: (await runClang([...command, ...link], files, { stdout: listen, stderr: listen }))['main.wasm'] };
    } catch (e) {
        const text = Buffer.concat(said).toString();
        if (!text) throw e;
        return { text };
    }
}

let result;
if (language === 'c') {
    result = await compile(['clang', '-std=gnu17', '-O2', '-w', 'main.c', '-lm'], { 'main.c': code });
} else {
    const command = ['clang++', '-std=gnu++20', '-O2', '-w', '-fwasm-exceptions', '-Iinclude', 'main.cpp', 'libjudge.a', '-Wl,--wrap=__main_void'];
    const files = {
        'main.cpp': code,
        'libjudge.a': readFileSync(`${tools}/cpp/libjudge.a`),
        include: { bits: { 'stdc++.h': STANDARD_HEADER } },
    };
    // Reading the headers takes seconds, so all of them together are ready beforehand
    const ready = { 'standard.pch': readFileSync(`${tools}/cpp/standard.pch`) };
    result = await compile([...command, '-include-pch', 'standard.pch'], { ...files, ...ready });
    // A name of the program can be the name of something in a header that it does not include
    if (result.text && !code.includes('bits/stdc++.h')) result = await compile(command, files);
}
if (result.text) compileError(result.text);

const limited = limitMemory(Buffer.from(result.wasm), megabytes + STACK / 1024 / 1024);
const module = limited && new WebAssembly.Module(limited);
lockDown();

await runAll(inputs, (input) => (module ? runWasi(module, input, STACK) : { output: '', error: 'out of memory', mb: null }));
