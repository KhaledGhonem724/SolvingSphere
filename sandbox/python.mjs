/** How Python starts, for a program and for the picture of its memory. */
import { constants } from 'node:fs';
import { loadPyodide } from 'pyodide';

/** Common modules, loaded before the import machinery is trimmed. They are in the picture too. */
export const MODULES =
    'math, collections, heapq, bisect, itertools, functools, re, string, random, decimal, fractions, operator, typing, dataclasses, datetime, json, copy, io, traceback, sqlite3';

export function start(options = {}) {
    // Pyodide asks for the fs constants through process.binding, which Node's permission model blocks.
    process.binding = () => ({ fs: constants });

    return loadPyodide({ jsglobals: Object.create(null), env: { HOME: '/home', _: 'python' }, ...options });
}
