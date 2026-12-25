import render from 'katex/contrib/auto-render';
import 'katex/dist/katex.min.css';

/** What other sites draw and KaTeX does not know: marks such as _ in the words of a formula, and the packages they load. */
const known = (tex: string) =>
    tex
        .replace(/\\require\{\w+\}/g, '')
        .replace(
            /(\\text(?:tt|bf|it|rm|sf)?\{)([^{}$]*)\}/g,
            (_, start, words) => `${start}${words.replace(/(?<!\\)[_#]/g, '\\$&').replace(/\^/g, '\\textasciicircum ')}}`,
        );

/** Draws the TeX between \( \) and \[ \] in an element. What it cannot read stays as it was written. */
export function drawFormulas(element: HTMLElement) {
    render(element, {
        delimiters: [
            { left: '\\[', right: '\\]', display: true },
            { left: '\\(', right: '\\)', display: false },
        ],
        // The default list also has "pre", but AtCoder writes the format of the input as formulas in a "pre"
        ignoredTags: ['script', 'noscript', 'style', 'textarea', 'code', 'option'],
        preProcess: known,
        macros: { '\\mbox': '\\text' },
        throwOnError: false,
        errorColor: 'inherit',
        // The text comes from other sites
        trust: false,
        maxExpand: 200,
        maxSize: 20,
        strict: false,
    });
}
