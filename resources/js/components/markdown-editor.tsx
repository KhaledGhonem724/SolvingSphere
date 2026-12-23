import InputError from '@/components/input-error';
import { Markdown } from '@/components/markdown';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { Bold, Code, Link as LinkIcon, List } from 'lucide-react';
import { useId, useRef, useState } from 'react';

interface MarkdownEditorProps {
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    rows?: number;
    placeholder?: string;
    autoFocus?: boolean;
}

/** What each button writes around the selected text. */
const TOOLS = [
    { icon: Bold, label: 'Bold', before: '**', after: '**', sample: 'text' },
    { icon: Code, label: 'Code', before: '\n```python\n', after: '\n```\n', sample: 'print(1)' },
    { icon: LinkIcon, label: 'Link', before: '[', after: '](https://)', sample: 'text' },
    { icon: List, label: 'List', before: '\n- ', after: '\n', sample: 'text' },
];

async function preview(content: string): Promise<string> {
    const token = document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '';
    const response = await fetch('/markdown-preview', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(token) },
        body: JSON.stringify({ content }),
    });
    if (!response.ok) throw new Error(String(response.status));

    return (await response.json()).html;
}

export default function MarkdownEditor({ label, value, onChange, error, rows = 5, placeholder, autoFocus }: MarkdownEditorProps) {
    const id = useId();
    const input = useRef<HTMLTextAreaElement>(null);
    const [html, setHtml] = useState<string | null>(null);
    const [failed, setFailed] = useState(false);

    const show = () => {
        setFailed(false);
        preview(value)
            .then(setHtml)
            .catch(() => setFailed(true));
    };

    const insert = ({ before, after, sample }: (typeof TOOLS)[number]) => {
        const box = input.current;
        if (!box) return;
        const [start, end] = [box.selectionStart, box.selectionEnd];
        const text = value.slice(start, end) || sample;
        onChange(value.slice(0, start) + before + text + after + value.slice(end));
        // After React has written the new value
        requestAnimationFrame(() => {
            box.focus();
            box.setSelectionRange(start + before.length, start + before.length + text.length);
        });
    };

    return (
        <div className="grid gap-2">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <label htmlFor={id} className="text-sm font-medium">
                    {label}
                </label>
                <div className="flex items-center gap-1">
                    {html === null &&
                        TOOLS.map((tool) => (
                            <Button
                                key={tool.label}
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="size-8"
                                title={t(tool.label)}
                                aria-label={t(tool.label)}
                                onClick={() => insert(tool)}
                            >
                                <tool.icon />
                            </Button>
                        ))}
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={!value.trim()}
                        onClick={() => (html === null ? show() : setHtml(null))}
                    >
                        {html === null ? t('Preview') : t('Write')}
                    </Button>
                </div>
            </div>
            {html === null ? (
                <textarea
                    ref={input}
                    id={id}
                    // An empty box shows its hint in the direction of the page
                    dir={value ? 'auto' : undefined}
                    rows={rows}
                    value={value}
                    onChange={(e) => onChange(e.target.value)}
                    placeholder={placeholder}
                    autoFocus={autoFocus}
                    aria-invalid={!!error}
                    className="border-input focus-visible:border-ring focus-visible:ring-ring/50 aria-invalid:border-destructive placeholder:text-muted-foreground w-full rounded-md border bg-transparent px-3 py-2 text-sm outline-none focus-visible:ring-[3px]"
                />
            ) : (
                <div className="min-h-24 rounded-md border px-3 py-2">
                    <Markdown html={html} />
                </div>
            )}
            <InputError message={failed ? 'Could not load the preview. Try again.' : error} />
        </div>
    );
}
