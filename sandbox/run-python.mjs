/**
 * Runs one untrusted Python program against many inputs, inside WebAssembly.
 *
 * stdin:  {"code": "...", "inputs": ["...", ...], "megabytes": 256}
 * stdout: {"ready": true}, then one JSON line per finished input: {"index", "output", "error", "ms", "mb"}
 *         "mb" is the most memory so far, with the language itself in it
 *
 * Start it only through App\Services\Arena\PythonSandbox, which adds the outer
 * layers: Node's permission model (no writes, no processes) and a hard timeout.
 */
import { constants, readFileSync, writeSync } from 'node:fs';
import { loadPyodide } from 'pyodide';

const MAX_OUTPUT = 5 * 1024 * 1024;
const { code, inputs, megabytes } = JSON.parse(readFileSync(0, 'utf8'));
const now = performance.now.bind(performance);

const emit = (row) => {
    // writeSync may write only part of a large line to a pipe
    let data = Buffer.from(JSON.stringify(row) + '\n');
    while (data.length) data = data.subarray(writeSync(1, data));
};

// The memory of the whole engine. When it cannot grow, the program gets the error of its own language.
const limit = megabytes * 1024 * 1024;
const grow = WebAssembly.Memory.prototype.grow;
WebAssembly.Memory.prototype.grow = function (pages) {
    if (this.buffer.byteLength + pages * 65536 > limit) throw new RangeError('memory limit');
    return grow.call(this, pages);
};

// Pyodide asks for the fs constants through process.binding, which Node's permission model blocks.
process.binding = () => ({ fs: constants });

const python = await loadPyodide({ jsglobals: Object.create(null), env: { HOME: '/home', _: 'python' } });

// Programs print through a captured sys.stdout. Anything written straight to the
// file descriptors is dropped, so a program cannot forge a result line.
python.setStdout({ write: (data) => data.length });
python.setStderr({ write: (data) => data.length });
python.setStdin({ error: true });

// Close the bridges from Python back to JavaScript.
const run = python.runPython(`
def _make():
    import sys, io, traceback, builtins
    import pyodide.code, pyodide.ffi, _pyodide_core, importlib
    # Common modules, loaded before the import machinery is trimmed.
    import math, collections, heapq, bisect, itertools, functools, re, string, random, decimal, fractions, operator, typing, dataclasses, datetime, json, copy

    blocked = ('js', 'pyodide', '_pyodide', 'pyodide_js', '_pyodide_core', 'micropip', 'pyodide_http')
    for name in list(sys.modules):
        if name.split('.')[0] in blocked:
            del sys.modules[name]

    class Block:
        def find_spec(self, name, path=None, target=None):
            if name.split('.')[0] in blocked:
                raise ImportError('module not available: ' + name)
    sys.meta_path.insert(0, Block())

    class Full(Exception):
        pass

    class Out(io.StringIO):
        def write(self, text):
            if self.tell() + len(text) > ${MAX_OUTPUT}:
                raise Full('too much output')
            return super().write(text)

    def run(code, stdin):
        out = Out()
        sys.stdin, sys.stdout, sys.stderr = io.StringIO(stdin), out, io.StringIO()
        error = None
        try:
            exec(compile(code, 'solution.py', 'exec'), {'__name__': '__main__', '__builtins__': builtins})
        except SystemExit:
            pass
        except BaseException as e:
            error = ''.join(traceback.format_exception_only(type(e), e)).strip()[-500:]
        return out.getvalue(), error
    return run
_make()
`);

// Nothing below needs these, and an escape from WebAssembly would.
for (const name of ['fetch', 'WebSocket', 'EventSource', 'XMLHttpRequest', 'require', 'process', 'Worker']) {
    try {
        Object.defineProperty(globalThis, name, { value: undefined, writable: false, configurable: false });
    } catch {
        delete globalThis[name];
    }
}

emit({ ready: true });
inputs.forEach((input, index) => {
    const start = now();
    const result = run(code, input);
    const [output, error] = result.toJs();
    result.destroy();
    emit({ index, output, error: error ?? null, ms: Math.round(now() - start), mb: Math.ceil(python._module.HEAP8.length / 1024 / 1024) });
});
