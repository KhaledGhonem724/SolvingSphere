/**
 * Runs one untrusted JavaScript program against many inputs, in QuickJS inside WebAssembly.
 * The program gets an engine of its own: nothing of Node is reachable from it.
 *
 * stdin and stdout: the same as run-python.mjs.
 *
 * Start it only through App\Services\Arena\JavaScriptSandbox, which adds the outer
 * layers: Node's permission model (no writes, no processes) and a hard timeout.
 */
import variant from '@jitl/quickjs-wasmfile-release-sync';
import { readFileSync, writeSync } from 'node:fs';
import { newQuickJSWASMModuleFromVariant } from 'quickjs-emscripten-core';

const MAX_OUTPUT = 5 * 1024 * 1024;
const { code, inputs, megabytes } = JSON.parse(readFileSync(0, 'utf8'));

const emit = (row) => {
    // writeSync may write only part of a large line to a pipe
    let data = Buffer.from(JSON.stringify(row) + '\n');
    while (data.length) data = data.subarray(writeSync(1, data));
};

const now = performance.now.bind(performance);

// The memory of the whole engine. When it cannot grow, the program gets the error of its own language.
const limit = megabytes * 1024 * 1024;
let memory = null;
const grow = WebAssembly.Memory.prototype.grow;
WebAssembly.Memory.prototype.grow = function (pages) {
    // eslint-disable-next-line @typescript-eslint/no-this-alias -- the memory itself is what is kept
    memory = this;
    if (this.buffer.byteLength + pages * 65536 > limit) throw new RangeError('memory limit');
    return grow.call(this, pages);
};

// Nothing needs these after the start, and an escape from WebAssembly would.
function lockDown() {
    for (const name of ['fetch', 'WebSocket', 'EventSource', 'XMLHttpRequest', 'require', 'process', 'Worker']) {
        try {
            Object.defineProperty(globalThis, name, { value: undefined, writable: false, configurable: false });
        } catch {
            delete globalThis[name];
        }
    }
}

// Runs inside the engine: the usual ways to read the input and print, in a browser style and in a Node style.
const PRELUDE = `(input, write) => {
    const lines = input.split(/\\r?\\n/);
    if (lines.at(-1) === '') lines.pop();
    let next = 0;
    const show = (value, deep = false) => {
        if (typeof value === 'string') return deep ? JSON.stringify(value) : value;
        if (Object.is(value, -0)) return '-0';
        if (typeof value === 'bigint') return value + 'n';
        if (value instanceof Error) return String(value);
        if (Array.isArray(value)) return value.length ? '[ ' + value.map((item) => show(item, true)).join(', ') + ' ]' : '[]';
        if (value && typeof value === 'object') return JSON.stringify(value);
        return String(value);
    };
    const print = (...values) => write(values.map((value) => show(value)).join(' ') + '\\n');
    const modules = {
        fs: { readFileSync: () => input, writeFileSync: (file, text) => write(String(text)), writeSync: (file, text) => write(String(text)) },
        os: { EOL: '\\n' },
    };
    Object.assign(globalThis, {
        input,
        print,
        readline: () => (next < lines.length ? lines[next++] : null),
        console: { log: print, info: print, debug() {}, warn() {}, error() {} },
        process: { stdout: { write: (text) => write(String(text)) }, argv: [], env: {} },
        require: (name) => {
            const module = modules[String(name).replace(/^node:/, '')];
            if (!module) throw new Error('module not available: ' + name);
            return module;
        },
    });
}`;

function run(input) {
    const runtime = engine.newRuntime({ memoryLimitBytes: limit, maxStackSizeBytes: 1000 * 1024 });
    const context = runtime.newContext();
    let output = '';
    let full = false;

    const write = context.newFunction('write', (text) => {
        const more = context.getString(text);
        full ||= output.length + more.length > MAX_OUTPUT;
        if (full) throw new Error('too much output');
        output += more;
    });
    const message = (handle) => {
        const error = context.dump(handle);
        handle.dispose();
        return error?.name ? `${error.name}: ${error.message}` : `Uncaught ${JSON.stringify(error)}`;
    };

    const prelude = context.unwrapResult(context.evalCode(PRELUDE));
    const text = context.newString(input);
    context.unwrapResult(context.callFunction(prelude, context.undefined, text, write)).dispose();

    let error = null;
    const result = context.evalCode(code, 'solution.js', { type: 'global' });
    if (result.error) error = message(result.error);
    else result.value.dispose();
    // What waits in promises, for programs with async functions
    if (error === null) {
        const jobs = runtime.executePendingJobs();
        if (jobs.error) error = message(jobs.error);
    }

    for (const handle of [text, prelude, write, context, runtime]) handle.dispose();
    return { output, error: full ? 'Error: too much output' : (error?.slice(0, 500) ?? null) };
}

const engine = await newQuickJSWASMModuleFromVariant(variant);
lockDown();

emit({ ready: true });

// After a crash the engine is in an unknown state, so the tests that are left do not run
let crash = null;
for (const [index, input] of inputs.entries()) {
    const start = now();
    let row = crash;
    try {
        row ??= run(input);
    } catch (e) {
        row = crash = { output: '', error: e instanceof RangeError ? 'RangeError: too much recursion' : 'The program crashed' };
    }
    emit({ index, ...row, ms: Math.round(now() - start), mb: Math.ceil((memory?.buffer.byteLength ?? 16 * 1024 * 1024) / 1024 / 1024) });
}
