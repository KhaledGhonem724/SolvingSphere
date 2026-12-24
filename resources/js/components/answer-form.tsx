import CodeEditor from '@/components/code-editor';
import { SelectField, TextareaField } from '@/components/field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { copyText } from '@/lib/clipboard';
import { t } from '@/lib/i18n';
import { LANGUAGES } from '@/lib/problems';
import { useForm } from '@inertiajs/react';
import { RotateCcw, Send } from 'lucide-react';
import { type FormEvent, type ReactNode, useState } from 'react';

interface AnswerFormProps {
    /** Where the answer goes */
    url: string;
    type: string;
    languages: string[];
    /** What one test may use in each language. Null for a quiz. */
    limits: Record<string, { seconds: number; mb: number }> | null;
    details: { starter?: string; options?: string[]; several?: boolean } | null;
    /** The last answer, to continue from. Null when there is none, or when it would spoil a review. */
    last: { code: string; language: string } | null;
    draftKey: string;
    /** Set for a problem of another site. The user sends the code there, and we wait for its result when there is one. */
    elsewhere?: { website: string; url: string; result: boolean };
}

export default function AnswerForm(props: AnswerFormProps) {
    if (props.type === 'choice') return <ChoiceForm {...props} />;
    if (props.type === 'output') return <OutputForm {...props} />;
    return <CodeForm {...props} />;
}

function SendButton({ processing, empty, children }: { processing: boolean; empty: boolean; children: ReactNode }) {
    return (
        <Button type="submit" disabled={processing || empty} className="justify-self-end">
            <Send className="rtl:-scale-x-100" />
            {processing ? t('Submitting') : children}
        </Button>
    );
}

function CodeForm({ url, languages, limits, details, last, draftKey, elsewhere }: AnswerFormProps) {
    const [copied, setCopied] = useState<boolean | null>(null);
    const preferred = localStorage.getItem('code-language') ?? '';
    const [first] = [last?.language, preferred, languages[0]].filter((language) => language && languages.includes(language));
    // Drafts from before there were other languages have no language in their name
    const storageKey = (language: string) => `draft:${draftKey}${language === 'python' ? '' : `:${language}`}`;
    const start = (language: string) =>
        localStorage.getItem(storageKey(language)) ?? (last?.language === language ? last.code : (details?.starter ?? ''));

    const { data, setData, post, processing, errors } = useForm({ code: start(first!), language: first! });
    // Not a form field, but the server can complain about it
    const problemError = (errors as Record<string, string>).problem_handle;

    const limit = limits?.[data.language];

    const remember = (key: string, value: string) => {
        try {
            localStorage.setItem(key, value);
        } catch {
            // Storage is full or blocked: the draft is only a convenience
        }
    };
    const write = (code: string) => {
        setData('code', code);
        remember(storageKey(data.language), code);
    };
    const choose = (language: string) => {
        remember('code-language', language);
        setData({ language, code: start(language) });
    };

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        if (elsewhere) {
            setCopied(await copyText(data.code));
            window.open(elsewhere.url, '_blank', 'noopener');
            if (!elsewhere.result) return;
        }
        post(url, { preserveScroll: true, onSuccess: () => localStorage.removeItem(storageKey(data.language)) });
    };

    return (
        <form onSubmit={submit} className="grid gap-3">
            {languages.length > 1 && (
                <SelectField
                    label={t('Language')}
                    options={languages.map((language) => ({ value: language, label: LANGUAGES[language] }))}
                    value={data.language}
                    onChange={choose}
                    className="max-w-48"
                />
            )}
            <CodeEditor key={data.language} language={data.language} label={t('Your solution')} value={data.code} onChange={write} />
            {!elsewhere && (
                <p className="text-muted-foreground text-sm">
                    {t(LANGUAGE_HELP[data.language])} {limit && t('Each test may take {s} seconds and {mb} MB.', { s: limit.seconds, mb: limit.mb })}
                </p>
            )}
            <p role="status" className="text-sm empty:hidden">
                {copied === true && t('The code is copied. Paste it there, choose the language and send it.')}
                {copied === false && t('The browser did not let us copy. Select the code and copy it yourself.')}
                {elsewhere && copied !== null && (
                    // Some browsers do not open a page by themselves
                    <>
                        {' '}
                        <a href={elsewhere.url} target="_blank" rel="noopener noreferrer" className="font-medium underline">
                            {t('Open on {site}', { site: elsewhere.website })}
                        </a>
                    </>
                )}
            </p>
            <InputError message={errors.code ?? errors.language ?? problemError} />
            <div className="flex flex-wrap justify-end gap-2">
                {details?.starter && data.code !== details.starter && (
                    <Button type="button" variant="outline" onClick={() => confirm(t('Go back to the first code?')) && write(details.starter!)}>
                        <RotateCcw />
                        {t('Start again')}
                    </Button>
                )}
                <SendButton processing={processing} empty={!data.code.trim()}>
                    {elsewhere ? t('Copy the code and send it on {site}', { site: elsewhere.website }) : t('Submit solution')}
                </SendButton>
            </div>
        </form>
    );
}

export const LANGUAGE_HELP: Record<string, string> = {
    python: 'Read with input() and print the answer. Only the standard library is available.',
    javascript: 'Read a line with readline(), or everything with require("fs").readFileSync(0, "utf8"). Print with console.log().',
    cpp: 'C++20. Read with cin and print with cout. <bits/stdc++.h> works here.',
    c: 'C17. Read with scanf() and print with printf().',
    java: 'Java 21. Write public static void main in a class. Read with Scanner or BufferedReader(System.in).',
    csharp: 'C# 13. Read with Console.ReadLine() and print with Console.WriteLine(). Calls can be about 10,000 deep, and there are no threads.',
    go: 'Write package main with func main(). Only the standard library is available.',
    sql: 'Write one SELECT query, for SQLite. The names of the columns do not matter.',
};

function OutputForm({ url }: AnswerFormProps) {
    const { data, setData, post, processing, errors } = useForm({ code: '', language: 'text' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post(url, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="grid gap-3">
            <TextareaField
                label={t('What does this code print?')}
                error={errors.code}
                value={data.code}
                onChange={(e) => setData('code', e.target.value)}
                rows={4}
                dir="ltr"
                spellCheck={false}
                className="[&_textarea]:font-mono"
            />
            <SendButton processing={processing} empty={!data.code.trim()}>
                {t('Check the answer')}
            </SendButton>
        </form>
    );
}

function ChoiceForm({ url, details }: AnswerFormProps) {
    const [picked, setPicked] = useState<number[]>([]);
    const { transform, post, processing, errors } = useForm({ answers: [] as number[] });
    const several = !!details?.several;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        transform(() => ({ answers: picked }));
        post(url, { preserveScroll: true });
    };
    const toggle = (index: number) =>
        setPicked((now) => (!several ? [index] : now.includes(index) ? now.filter((item) => item !== index) : [...now, index]));

    return (
        <form onSubmit={submit} className="grid gap-3">
            <fieldset className="grid gap-2">
                <legend className="mb-2 text-sm font-medium">{several ? t('Choose every right answer') : t('Choose the right answer')}</legend>
                {details?.options?.map((option, index) => (
                    <label
                        key={option}
                        className="hover:bg-accent has-checked:border-primary has-checked:bg-accent flex cursor-pointer items-start gap-3 rounded-md border p-3 text-sm"
                    >
                        <input
                            type={several ? 'checkbox' : 'radio'}
                            name="answer"
                            checked={picked.includes(index)}
                            onChange={() => toggle(index)}
                            className="accent-primary mt-0.5 size-4 shrink-0"
                        />
                        <bdi className="min-w-0 break-words">{option}</bdi>
                    </label>
                ))}
            </fieldset>
            <InputError message={errors.answers} />
            <SendButton processing={processing} empty={picked.length === 0}>
                {t('Check the answer')}
            </SendButton>
        </form>
    );
}
