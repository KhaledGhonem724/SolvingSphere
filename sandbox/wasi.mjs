/**
 * Runs programs compiled for WASI. They get only the few system calls below:
 * read the input, print, ask for the time, sleep and stop. There are no files and no network.
 */
import { MAX_OUTPUT } from './common.mjs';

const [BADF, INVAL, NOSYS, SPIPE] = [8, 28, 52, 70];
const PAGE = 65536;

class Exit extends Error {
    constructor(code) {
        super('exit');
        this.code = code;
    }
}
class TooMuchOutput extends Error {}

const realTime = Date.now.bind(Date);
const steadyTime = performance.now.bind(performance);

function system(input) {
    let memory;
    let read = 0;
    let size = 0;
    const [out, err] = [[], []];
    const view = () => new DataView(memory.buffer);
    const bytes = () => new Uint8Array(memory.buffer);
    const clock = (id) => (id === 0 ? realTime() : steadyTime());
    const bed = new Int32Array(new SharedArrayBuffer(4));

    const nothing = (count, sizeAt) => {
        view().setUint32(count, 0, true);
        view().setUint32(sizeAt, 0, true);
        return 0;
    };
    const calls = {
        args_sizes_get: nothing,
        environ_sizes_get: nothing,
        args_get: () => 0,
        environ_get: () => 0,
        clock_res_get(id, at) {
            view().setBigUint64(at, 1000000n, true);
            return 0;
        },
        clock_time_get(id, precision, at) {
            view().setBigUint64(at, BigInt(Math.round(clock(id) * 1000)) * 1000n, true);
            return 0;
        },
        fd_read(fd, parts, count, doneAt) {
            if (fd !== 0) return BADF;
            const data = view();
            let total = 0;
            for (let i = 0; i < count; i++) {
                const part = input.subarray(read, read + data.getUint32(parts + 8 * i + 4, true));
                bytes().set(part, data.getUint32(parts + 8 * i, true));
                read += part.length;
                total += part.length;
            }
            data.setUint32(doneAt, total, true);
            return 0;
        },
        fd_write(fd, parts, count, doneAt) {
            if (fd !== 1 && fd !== 2) return BADF;
            const data = view();
            let total = 0;
            for (let i = 0; i < count; i++) {
                const at = data.getUint32(parts + 8 * i, true);
                const length = data.getUint32(parts + 8 * i + 4, true);
                total += length;
                if (fd === 1) {
                    size += length;
                    if (size > MAX_OUTPUT) throw new TooMuchOutput();
                    out.push(bytes().slice(at, at + length));
                } else if (err.length < 100) {
                    err.push(bytes().slice(at, at + Math.min(length, 500)));
                }
            }
            data.setUint32(doneAt, total, true);
            return 0;
        },
        fd_fdstat_get(fd, at) {
            if (fd > 2) return BADF;
            bytes().fill(0, at, at + 24);
            // A character device with every right
            view().setUint8(at, 2);
            view().setBigUint64(at + 8, 0xffffffffffffffffn, true);
            return 0;
        },
        fd_close: () => 0,
        fd_seek: () => SPIPE,
        fd_fdstat_set_flags: () => 0,
        fd_prestat_get: () => BADF,
        sched_yield: () => 0,
        random_get(at, length) {
            // In parts, because the browser function behind it takes 64 KB at most
            for (let i = 0; i < length; i += PAGE) crypto.getRandomValues(bytes().subarray(at + i, at + Math.min(length, i + PAGE)));
            return 0;
        },
        poll_oneoff(waits, events, count, doneAt) {
            const data = view();
            let [shortest, chosen] = [Infinity, -1];
            for (let i = 0; i < count && shortest > 0; i++) {
                const wait = waits + 48 * i;
                let time = 0;
                if (data.getUint8(wait + 8) === 0) {
                    time = Number(data.getBigUint64(wait + 24, true)) / 1e6;
                    if (data.getUint16(wait + 40, true) & 1) time = Math.max(0, time - clock(data.getUint32(wait + 16, true)));
                }
                if (time < shortest) [shortest, chosen] = [time, wait];
            }
            if (chosen < 0) return INVAL;
            if (shortest > 0) Atomics.wait(bed, 0, 0, shortest);
            bytes().fill(0, events, events + 32);
            data.setBigUint64(events, data.getBigUint64(chosen, true), true);
            data.setUint8(events + 10, data.getUint8(chosen + 8));
            data.setUint32(doneAt, 1, true);
            return 0;
        },
        proc_exit(code) {
            throw new Exit(code);
        },
    };

    return {
        calls: new Proxy(calls, { get: (all, name) => all[name] ?? (() => NOSYS) }),
        use: (instance) => (memory = instance.exports.memory),
        output: () => Buffer.concat(out).toString(),
        complaint: () => Buffer.concat(err).toString().trim().split('\n')[0],
    };
}

/** Writes the most memory that a program may use into the program itself, because it grows its memory alone. */
export function limitMemory(wasm, megabytes) {
    const number = (at) => {
        let [value, shift, byte] = [0, 0, 0];
        do {
            byte = wasm[at++];
            value += (byte & 127) * 2 ** shift;
            shift += 7;
        } while (byte & 128);
        return [value, at];
    };
    const encode = (value) => {
        const out = [];
        do {
            out.push(value % 128 | (value >= 128 ? 128 : 0));
            value = Math.floor(value / 128);
        } while (value);
        return out;
    };
    const most = (megabytes * 1024 * 1024) / PAGE;

    for (let at = 8; at < wasm.length; ) {
        const start = at;
        const id = wasm[at];
        const [size, body] = number(at + 1);
        at = body + size;
        if (id !== 5) continue;
        const [, flagsAt] = number(body);
        const [least] = number(flagsAt + 1);
        if (least > most) return null;
        const section = [1, 1, ...encode(least), ...encode(most)];
        return Buffer.concat([wasm.subarray(0, start), Buffer.from([5, ...encode(section.length), ...section]), wasm.subarray(at)]);
    }
    throw new Error('The program has no memory');
}

/**
 * @param {number} stack  Bytes at the start of the memory that are the stack. Only what was used of it is counted.
 */
export function runWasi(module, input, stack = 0) {
    const sys = system(input);
    let error = null;
    let crashed = false;
    let memory;
    try {
        const instance = new WebAssembly.Instance(module, { wasi_snapshot_preview1: sys.calls });
        memory = sys.use(instance);
        instance.exports._start();
    } catch (e) {
        if (e instanceof Exit) error = e.code ? sys.complaint() || `Stopped with code ${e.code}` : null;
        else if (e instanceof TooMuchOutput) error = 'Error: too much output';
        else if (e instanceof RangeError) error = memory ? 'Stack overflow' : 'out of memory';
        else error = sys.complaint() || (e instanceof WebAssembly.RuntimeError ? `Runtime error: ${e.message}` : 'Uncaught exception');
    }

    let used = memory?.buffer.byteLength ?? 0;
    if (memory && stack) {
        const words = new Float64Array(memory.buffer, 0, stack / 8);
        let first = 0;
        // Not equal to 0 also finds NaN
        while (first < words.length && words[first] === 0) first++;
        used -= first * 8;
        // The program went on under the stack, where there is no memory
        if (error?.startsWith('Runtime error: memory access') && first * 8 < PAGE) error = 'Stack overflow';
    }
    return { output: sys.output(), error, mb: Math.ceil(used / 1024 / 1024), crashed };
}
