/** What the runners of the compiled languages share. See run-python.mjs for stdin and stdout. */
import { readFileSync, writeSync } from 'node:fs';
import { registerHooks } from 'node:module';

export const MAX_OUTPUT = 5 * 1024 * 1024;

export const now = performance.now.bind(performance);
export const memoryUsage = process.memoryUsage.bind(process);
const exit = process.exit.bind(process);

export const readJob = () => JSON.parse(readFileSync(0, 'utf8'));

export function emit(row) {
    // writeSync may write only part of a large line to a pipe
    let data = Buffer.from(JSON.stringify(row) + '\n');
    while (data.length) data = data.subarray(writeSync(1, data));
}

/** The code is wrong: say why, and stop. */
export function compileError(text) {
    emit({ compile_error: text.trim().slice(0, 4000) || 'Unknown error' });
    exit(0);
}

export const quit = () => exit(0);

/**
 * Nothing needs these after the start, and an escape from WebAssembly would. No module can be loaded after it.
 * @param replacements  Harmless values for names that a runtime still uses
 */
export function lockDown(replacements = {}) {
    registerHooks({
        resolve() {
            throw new Error('not available');
        },
    });
    for (const name of ['fetch', 'WebSocket', 'EventSource', 'XMLHttpRequest', 'require', 'process', 'Worker', 'console', 'navigator']) {
        try {
            Object.defineProperty(globalThis, name, { value: replacements[name], writable: false, configurable: false });
        } catch {
            delete globalThis[name];
        }
    }
}

/** Runs every input, one after the other. After a crash the tests that are left do not run. */
export async function runAll(inputs, run) {
    emit({ ready: true });
    for (const [index, input] of inputs.entries()) {
        const start = now();
        const { crashed, ...row } = await run(Buffer.from(input));
        emit({ index, ms: Math.round(now() - start), ...row, error: row.error?.slice(0, 500) ?? null });
        if (crashed) break;
    }
    quit();
}
