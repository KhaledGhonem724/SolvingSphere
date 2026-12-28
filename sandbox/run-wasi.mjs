/**
 * Runs one untrusted program, already compiled for WASI, against many inputs.
 *
 * Start it only through a class of App\Services\Arena, which adds the outer
 * layers: Node's permission model (no writes, no processes) and a hard timeout.
 */
import { lockDown, readJob, runAll } from './common.mjs';
import { limitMemory, runWasi } from './wasi.mjs';

// Of a language whose stack is in the memory of the program, which is not counted as a whole
const { program, inputs, megabytes, stack = 0 } = readJob();
const limited = limitMemory(Buffer.from(program, 'base64'), megabytes + stack / 1024 / 1024);
const module = limited && new WebAssembly.Module(limited);
lockDown();

await runAll(inputs, (input) => (module ? runWasi(module, input, stack) : { output: '', error: 'out of memory', mb: null }));
