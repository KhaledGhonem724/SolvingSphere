/** How everything here writes to stdout, also what is larger than a pipe holds. */
import { writeSync } from 'node:fs';

const pause = Atomics.wait.bind(null, new Int32Array(new SharedArrayBuffer(4)), 0, 0);

/** Returns when all of it is written. */
export function print(data) {
    while (data.length) {
        try {
            // It may write only a part
            data = data.subarray(writeSync(1, data));
        } catch (e) {
            // On Linux the pipe is full until somebody reads, once anything has looked at process.stdout. Pyodide does.
            if (e.code !== 'EAGAIN') throw e;
            pause(1);
        }
    }
}

export const printRow = (row) => print(Buffer.from(JSON.stringify(row) + '\n'));
