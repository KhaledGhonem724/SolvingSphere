import { indentWithTab } from '@codemirror/commands';
import { python } from '@codemirror/lang-python';
import { indentUnit } from '@codemirror/language';
import { EditorState } from '@codemirror/state';
import { oneDark } from '@codemirror/theme-one-dark';
import { EditorView, keymap } from '@codemirror/view';
import { basicSetup } from 'codemirror';
import { useEffect, useRef } from 'react';

export interface CodeEditorProps {
    value: string;
    onChange?: (value: string) => void;
    readOnly?: boolean;
    label: string;
}

export default function CodeEditorCore({ value, onChange, readOnly = false, label }: CodeEditorProps) {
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
                    python(),
                    indentUnit.of('    '),
                    // Tab indents. Escape then Tab leaves the editor, for keyboard users
                    keymap.of([indentWithTab]),
                    document.documentElement.classList.contains('dark') ? oneDark : [],
                    EditorState.readOnly.of(readOnly),
                    EditorView.editable.of(!readOnly),
                    EditorView.contentAttributes.of({ 'aria-label': label, ...(readOnly && { tabindex: '0' }) }),
                    EditorView.theme({
                        '&': { fontSize: '14px', maxHeight: '32rem' },
                        '.cm-scroller': { overflow: 'auto', fontFamily: 'ui-monospace, Consolas, monospace' },
                        ...(!readOnly && { '.cm-content, .cm-gutter': { minHeight: '20rem' } }),
                    }),
                    EditorView.updateListener.of((update) => {
                        if (update.docChanged) latest.current.onChange?.(update.state.doc.toString());
                    }),
                ],
            }),
        });
        view.current = editor;
        return () => editor.destroy();
    }, [readOnly, label]);

    // The value can also change from outside, for example when the form is reset
    useEffect(() => {
        const editor = view.current;
        if (editor && editor.state.doc.toString() !== value) {
            editor.dispatch({ changes: { from: 0, to: editor.state.doc.length, insert: value } });
        }
    }, [value]);

    return <div ref={host} dir="ltr" className="overflow-hidden rounded-md border" />;
}
