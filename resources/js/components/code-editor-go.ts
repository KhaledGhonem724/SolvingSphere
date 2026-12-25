import { StreamLanguage } from '@codemirror/language';

const KEYWORDS = new Set(
    'break case chan const continue default defer else fallthrough for func go goto if import interface map package range return select struct switch type var'.split(
        ' ',
    ),
);
const ATOMS = new Set('true false nil iota'.split(' '));
const TYPES = new Set(
    'any bool byte complex64 complex128 error float32 float64 int int8 int16 int32 int64 rune string uint uint8 uint16 uint32 uint64 uintptr'.split(
        ' ',
    ),
);

/** Colors and indents for Go, which CodeMirror has no small package for. */
export const go = () =>
    StreamLanguage.define<{ depth: number; inside: '`' | '*/' | null }>({
        name: 'go',
        startState: () => ({ depth: 0, inside: null }),
        token(stream, state) {
            if (state.inside) {
                const kind = state.inside === '`' ? 'string' : 'comment';
                if (stream.skipTo(state.inside)) {
                    stream.match(state.inside);
                    state.inside = null;
                } else stream.skipToEnd();
                return kind;
            }
            if (stream.eatSpace()) return null;
            if (stream.match('//')) {
                stream.skipToEnd();
                return 'comment';
            }
            if (stream.match('/*')) {
                state.inside = '*/';
                return 'comment';
            }
            if (stream.match('`')) {
                state.inside = '`';
                return 'string';
            }
            if (stream.match(/^"(?:[^"\\]|\\.)*"?/) || stream.match(/^'(?:[^'\\]|\\.)*'?/)) return 'string';
            if (stream.match(/^(?:0[xXbBoO][\da-fA-F_]+|\d[\d_]*(?:\.\d*)?(?:[eE][+-]?\d+)?)/)) return 'number';
            const word = stream.match(/^[A-Za-z_]\w*/) as RegExpMatchArray | null;
            if (word) return KEYWORDS.has(word[0]) ? 'keyword' : ATOMS.has(word[0]) ? 'atom' : TYPES.has(word[0]) ? 'typeName' : 'variableName';
            const char = stream.next()!;
            if ('{(['.includes(char)) state.depth++;
            else if ('})]'.includes(char)) state.depth = Math.max(0, state.depth - 1);
            return null;
        },
        indent: (state, textAfter, context) => (state.inside ? null : Math.max(0, state.depth - (/^[})\]]/.test(textAfter) ? 1 : 0)) * context.unit),
        languageData: { commentTokens: { line: '//', block: { open: '/*', close: '*/' } }, indentOnInput: /^\s*[})\]]$/ },
    });
