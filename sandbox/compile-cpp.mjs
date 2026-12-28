/**
 * Compiles C and C++ programs, one after the other, for as long as somebody asks. It runs none of them.
 * The compiler is itself a WebAssembly program with files that are only in memory. Each program gets a new instance of it with a
 * memory of its own, so nothing of one is there for the next. Only the compiler itself stays ready, which is most of the work.
 *
 * stdin:  one JSON line for each program: {"id": "...", "code": "...", "language": "cpp"}
 * stdout: one JSON line for each: the same id, with {"wasm": "base64"}, {"compile_error": "..."} or {"failed": "..."}
 *
 * Start it only through App\Services\Arena\CppCompiler, which adds Node's permission model and a time limit.
 */
import { readFileSync } from 'node:fs';
import { registerHooks } from 'node:module';
import { createInterface } from 'node:readline';
import { pathToFileURL } from 'node:url';
import { emit, quit } from './common.mjs';
import { STANDARD_HEADER } from './languages/cpp/standard-header.mjs';

const [tools, stack] = process.argv.slice(2);
/** Without work it ends, and is started again when there is some. */
const IDLE = 10 * 60 * 1000;

// It tells the progress of reading its own files, which is not for stdout
console.log = () => {};
const bundle = pathToFileURL(`${tools}/clang/gen/bundle.js`).href;

/**
 * Its files in memory are copied as a whole for each few kilobytes that are written. A program with a global array has the array in
 * such a file, and "int a[2000][2000]" took 9 seconds. This leaves room at the end, and like the original never writes into the
 * first data of a file, which other programs use too. With another version of the compiler it changes nothing.
 */
const SLOW =
    /const offset = Number\(this\.offset\);\s*const newData = new Uint8Array\(Math\.max\(this\.file\.data\.length, offset \+ contents\.length\)\);\s*newData\.set\(this\.file\.data\);\s*newData\.subarray\(offset\)\.set\(contents\);\s*this\.file\.data = newData;/;
const FAST = `const offset = Number(this.offset);
        const [file, end] = [this.file, offset + contents.length];
        if (file.data.buffer !== file.room?.buffer || file.room.length < end) {
            file.room = new Uint8Array(2 * Math.max(file.data.length, end));
            file.room.set(file.data);
        }
        if (offset > file.data.length) file.room.fill(0, file.data.length, offset);
        file.room.set(contents, offset);
        file.data = file.room.subarray(0, Math.max(file.data.length, end));`;
registerHooks({
    load(url, context, next) {
        const module = next(url, context);
        return url === bundle
            ? {
                  ...module,
                  source: Buffer.from(module.source)
                      .toString()
                      .replace(SLOW, () => FAST),
              }
            : module;
    },
});
const { runClang } = await import(bundle);

const link = [`-Wl,-z,stack-size=${stack}`, '-Wl,--stack-first', '-o', 'main.wasm'];
const library = readFileSync(`${tools}/cpp/libjudge.a`);
// Reading the headers takes seconds, so all of them together are ready beforehand
const ready = readFileSync(`${tools}/cpp/standard.pch`);

/** @returns What the compiler said when it failed, or the program */
async function run(command, files) {
    const said = [];
    const listen = (data) => data && said.push(Buffer.from(data));
    try {
        return { wasm: (await runClang([...command, ...link], files, { stdout: listen, stderr: listen, decodeASCII: false }))['main.wasm'] };
    } catch (e) {
        const text = Buffer.concat(said).toString();
        if (!text) throw e;
        return { text };
    }
}

async function compile({ code, language }) {
    if (language === 'c') return run(['clang', '-std=gnu17', '-O2', '-w', 'main.c', '-lm'], { 'main.c': code });

    const command = ['clang++', '-std=gnu++20', '-O2', '-w', '-fwasm-exceptions', '-Iinclude', 'main.cpp', 'libjudge.a', '-Wl,--wrap=__main_void'];
    const files = { 'main.cpp': code, 'libjudge.a': library, include: { bits: { 'stdc++.h': STANDARD_HEADER } } };
    const result = await run([...command, '-include-pch', 'standard.pch'], { ...files, 'standard.pch': ready });
    // A name of the program can be the name of something in a header that it does not include
    return result.text && !code.includes('bits/stdc++.h') ? run(command, files) : result;
}

let idle = setTimeout(quit, IDLE);
for await (const line of createInterface({ input: process.stdin })) {
    clearTimeout(idle);
    const { id, ...program } = JSON.parse(line);
    try {
        const { text, wasm } = await compile(program);
        emit({ id, ...(wasm ? { wasm: Buffer.from(wasm).toString('base64') } : { compile_error: text.trim().slice(0, 4000) || 'Unknown error' }) });
    } catch (e) {
        // What state it is in now is not known, so the next program gets a new process
        emit({ id, failed: String(e?.message ?? e).slice(0, 500) });
        quit();
    }
    idle = setTimeout(quit, IDLE);
}
quit();
