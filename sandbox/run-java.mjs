/**
 * Runs one untrusted Java program, already turned into WebAssembly by TeaVM, against many inputs.
 *
 * Start it only through App\Services\Arena\JavaSandbox, which adds the outer
 * layers: Node's permission model (no writes, no processes), the memory limit and a hard timeout.
 */
import { pathToFileURL } from 'node:url';
import { lockDown, MAX_OUTPUT, memoryUsage, readJob, runAll } from './common.mjs';

const { program, inputs, tools } = readJob();
const { load } = await import(pathToFileURL(`${tools}/java/runtime.mjs`));
const wasm = Buffer.from(program, 'base64');
lockDown();

const wait = setTimeout;

await runAll(inputs, async (input) => {
    const output = [];
    let read = 0;
    let error = null;
    let failed = '';
    let waiting = 0;
    let started = false;
    let end;
    const ended = new Promise((resolve) => (end = resolve));

    // A program ends when its main has ended and none of its threads waits for anything
    const check = () => started && waiting === 0 && end();
    const stop = (e) => {
        if (e instanceof RangeError) error ??= 'StackOverflowError';
        else if (/illegal cast|null|array|unreachable|memory/.test(e?.message ?? '')) error ??= `Runtime error: ${e.message}`;
        else error ??= 'The program crashed';
        end();
    };
    globalThis.setTimeout = (call, time) => {
        waiting++;
        return wait(() => {
            waiting--;
            try {
                call();
            } catch (e) {
                stop(e);
            }
            check();
        }, time);
    };
    globalThis.clearTimeout = () => {};

    const judge = {
        read: () => (read < input.length ? input[read++] : -1),
        write(byte) {
            if (output.length >= MAX_OUTPUT) {
                error ??= 'Error: too much output';
                end();
                throw new Error('too much output');
            }
            output.push(byte);
        },
        fail: (char) => (failed += String.fromCharCode(char)),
        done() {
            started = true;
            wait(check, 0);
        },
    };
    try {
        const java = await load(wasm, {
            onExit(code) {
                if (code) error ??= `Stopped with code ${code}`;
                end();
            },
            installImports: (imports) => Object.assign(imports, { judge, teavmConsole: { putcharStdout: judge.write, putcharStderr() {} } }),
        });
        java.exports.main([]);
    } catch (e) {
        stop(e);
    }
    await ended;

    return { output: Buffer.from(output).toString(), error: error ?? (failed || null), mb: Math.ceil(memoryUsage().heapUsed / 1024 / 1024) };
});
