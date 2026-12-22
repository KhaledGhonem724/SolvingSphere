import { type CodeEditorProps } from '@/components/code-editor-core';
import { lazy, Suspense } from 'react';

// Its own file, so only pages that show code download it
const Core = lazy(() => import('@/components/code-editor-core'));

/** Python editor with highlighting, line numbers and automatic indentation. */
export default function CodeEditor(props: CodeEditorProps) {
    return (
        <Suspense
            fallback={
                <textarea
                    dir="ltr"
                    aria-label={props.label}
                    readOnly={props.readOnly}
                    value={props.value}
                    onChange={(e) => props.onChange?.(e.target.value)}
                    className="min-h-80 w-full rounded-md border bg-transparent p-3 font-mono text-sm"
                />
            }
        >
            <Core {...props} />
        </Suspense>
    );
}
