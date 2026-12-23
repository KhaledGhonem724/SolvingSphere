import { indentWithTab } from '@codemirror/commands';
import { cpp } from '@codemirror/lang-cpp';
import { java } from '@codemirror/lang-java';
import { javascript } from '@codemirror/lang-javascript';
import { python } from '@codemirror/lang-python';
import { sql, SQLite } from '@codemirror/lang-sql';
import { indentUnit } from '@codemirror/language';
import { EditorState, type Extension } from '@codemirror/state';
import { oneDark } from '@codemirror/theme-one-dark';
import { EditorView, keymap } from '@codemirror/view';
import { basicSetup } from 'codemirror';
import { useEffect, useRef } from 'react';
import { go } from './code-editor-go';

const LANGUAGES: Record<string, () => Extension> = {
    python,
    javascript,
    cpp,
    c: cpp,
    java,
    // Close enough for the colors
    csharp: java,
    go,
    sql: () => sql({ dialect: SQLite }),
};

export interface CodeEditorProps {
    value: string;
    onChange?: (value: string) => void;
    readOnly?: boolean;
    label: string;
    language?: string;
    /** A lower box, for short code */
    small?: boolean;
}

export default function CodeEditorCore({ value, onChange, readOnly = false, label, language = 'python', small = false }: CodeEditorProps) {
    const host = useRef<HTMLDivElement>(null);
    const view = useRef<EditorView | null>(null);
    const latest = useRef({ value, onChange });
    latest.current = { value, onChange };

    useEffect(() => {
        const editor = new EditorView({
            parent: host.current!,
            state: EditorState.create({
                doc: latest.current.value,
                extensions: [
                    basicSetup,
                    LANGUAGES[language]?.() ?? [],
                    indentUnit.of(language === 'go' ? '\t' : ' '.repeat(language === 'javascript' || language === 'sql' ? 2 : 4)),
                    // Tab indents. Escape then Tab leaves the editor, for keyboard users
                    keymap.of([indentWithTab]),
                    document.documentElement.classList.contains('dark') ? oneDark : [],
                    EditorState.readOnly.of(readOnly),
                    EditorView.editable.of(!readOnly),
                    EditorView.contentAttributes.of({ 'aria-label': label, ...(readOnly && { tabindex: '0' }) }),
                    EditorView.theme({
                        '&': { fontSize: '14px', maxHeight: '32rem' },
                        '.cm-scroller': { overflow: 'auto', fontFamily: 'ui-monospace, Consolas, monospace' },
                        ...(!readOnly && { '.cm-content, .cm-gutter': { minHeight: small ? '8rem' : '20rem' } }),
                    }),
                    EditorView.updateListener.of((update) => {
                        if (update.docChanged) latest.current.onChange?.(update.state.doc.toString());
                    }),
                ],
            }),
        });
        view.current = editor;
        return () => editor.destroy();
    }, [readOnly, label, language, small]);

    // The value can also change from outside, for example when the form is reset
    useEffect(() => {
        const editor = view.current;
        if (editor && editor.state.doc.toString() !== value) {
            editor.dispatch({ changes: { from: 0, to: editor.state.doc.length, insert: value } });
        }
    }, [value]);

    return <div ref={host} dir="ltr" className="overflow-hidden rounded-md border" />;
}
