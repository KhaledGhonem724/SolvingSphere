/**
 * Prints a picture of the memory of Python right after its start, 30 MB. A program that starts from it is there in a tenth of
 * a second instead of two. It is made once, before any code of a user, and is the same for all of them.
 *
 * App\Services\Arena\PythonSandbox starts it when there is no picture yet.
 */
import { writeSync } from 'node:fs';
import { MODULES, start } from './python.mjs';

const python = await start({ _makeSnapshot: true });
python.runPython(`import ${MODULES}`);
let picture = python.makeMemorySnapshot();
while (picture.length) picture = picture.subarray(writeSync(1, picture));
