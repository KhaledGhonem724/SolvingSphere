import InputError from '@/components/input-error';
import { ProblemPicker } from '@/components/problem-picker';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { ApiError, reasonOf } from '@/lib/api';
import { t } from '@/lib/i18n';
import { addToList, type ListType, pasteInList, removeFromList, restoreInList, setTopicLink } from '@/lib/lists';
import { type ListedProblem } from '@/types';
import { Link, router } from '@inertiajs/react';
import { ClipboardList, Link2, Search, Undo2, X } from 'lucide-react';
import { type FormEvent, useEffect, useId, useRef, useState } from 'react';

interface ListProblemsProps {
    type: ListType;
    id: number;
    problems: ListedProblem[];
    /** Whether the visitor may change it */
    canEdit: boolean;
}

/** The problems of a sheet or topic. Its owner adds and takes out here, and each change is saved at once. */
export function ListProblems({ type, id, problems, canEdit }: ListProblemsProps) {
    const list = { type, id };
    const [adding, setAdding] = useState<'search' | 'paste' | null>(canEdit && problems.length === 0 ? 'search' : null);
    const [removed, setRemoved] = useState<ListedProblem | null>(null);
    const [error, setError] = useState('');
    // What is chosen but not on the page yet, so that the buttons answer at once
    const [pending, setPending] = useState<Record<string, boolean>>({});
    const chosen = problems.map((problem) => problem.problem_handle).filter((handle) => pending[handle] !== false);
    chosen.push(...Object.keys(pending).filter((handle) => pending[handle] && !chosen.includes(handle)));

    const refresh = () => new Promise<void>((resolve) => router.reload({ only: [type], onFinish: () => resolve() }));

    const save = async (handle: string, add: boolean, change: () => Promise<unknown>) => {
        setError('');
        setPending((now) => ({ ...now, [handle]: add }));
        try {
            await change();
            await refresh();
        } catch (reason) {
            setError(reasonOf(reason));
        }
        setPending((now) => Object.fromEntries(Object.entries(now).filter(([other]) => other !== handle)));
    };

    const add = (handle: string) => save(handle, true, () => addToList(list, [handle]));

    const remove = (handle: string) => {
        const problem = problems.find((other) => other.problem_handle === handle);
        setRemoved(problem ?? null);
        return save(handle, false, () => removeFromList(list, [handle]));
    };

    const undo = () => {
        if (!removed) return;
        const { problem_handle, pivot } = removed;
        setRemoved(null);
        // A topic keeps its extra link too
        void save(problem_handle, true, () =>
            restoreInList(list, problem_handle, { position: pivot.position, ...(type === 'topic' && { external_link: pivot.external_link }) }),
        );
    };

    const shown = problems.filter((problem) => pending[problem.problem_handle] !== false);

    return (
        <section className="grid min-w-0 grid-cols-1 gap-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-lg font-semibold">
                    {t('Problems')} <span className="text-muted-foreground text-sm font-normal">({shown.length})</span>
                </h2>
                {canEdit && (
                    <div className="flex flex-wrap gap-2">
                        <Button
                            variant={adding === 'search' ? 'secondary' : 'default'}
                            size="sm"
                            aria-expanded={adding === 'search'}
                            onClick={() => setAdding(adding === 'search' ? null : 'search')}
                        >
                            <Search /> {t('Add problems')}
                        </Button>
                        <Button
                            variant={adding === 'paste' ? 'secondary' : 'outline'}
                            size="sm"
                            aria-expanded={adding === 'paste'}
                            onClick={() => setAdding(adding === 'paste' ? null : 'paste')}
                        >
                            <ClipboardList /> {t('Paste links')}
                        </Button>
                    </div>
                )}
            </div>

            {adding === 'search' && (
                <ProblemPicker chosen={chosen} onToggle={(problem, on) => (on ? add(problem.problem_handle) : remove(problem.problem_handle))} />
            )}
            {adding === 'paste' && <PasteLinks list={list} onAdded={refresh} />}
            <InputError role="alert" message={error && t(error)} />
            <div role="status">
                {removed && (
                    <p className="bg-muted flex flex-wrap items-center justify-between gap-2 rounded-md px-3 py-2 text-sm">
                        <span>{t('{name} was taken out.', { name: removed.title })}</span>
                        <Button variant="outline" size="sm" onClick={undo} disabled={removed.problem_handle in pending}>
                            <Undo2 /> {t('Undo')}
                        </Button>
                    </p>
                )}
            </div>

            {shown.length > 0 ? (
                <ol className="grid min-w-0 divide-y rounded-lg border">
                    {shown.map((problem, index) => (
                        <li key={problem.id} className="flex min-w-0 items-start gap-3 px-3 py-2">
                            <span className="text-muted-foreground w-6 shrink-0 pt-1.5 text-end text-sm tabular-nums">{index + 1}</span>
                            <div className="grid min-w-0 flex-1 gap-1 py-1">
                                <Link
                                    href={`/problems/${problem.problem_handle}`}
                                    className="w-fit max-w-full font-medium break-words hover:underline"
                                >
                                    <bdi>{problem.title}</bdi>
                                </Link>
                                {type === 'topic' && <ExtraLink topic={id} problem={problem} canEdit={canEdit} onSaved={refresh} />}
                            </div>
                            {canEdit && (
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    title={t('Remove')}
                                    aria-label={t('Take out {name}', { name: problem.title })}
                                    onClick={() => remove(problem.problem_handle)}
                                >
                                    <X />
                                </Button>
                            )}
                        </li>
                    ))}
                </ol>
            ) : (
                <p className="text-muted-foreground rounded-lg border p-8 text-center text-sm">{t('No problems added yet.')}</p>
            )}
        </section>
    );
}

interface ExtraLinkProps {
    topic: number;
    problem: ListedProblem;
    canEdit: boolean;
    onSaved: () => Promise<void>;
}

/** Another page about a problem of a topic, such as an explanation. */
function ExtraLink({ topic, problem, canEdit, onSaved }: ExtraLinkProps) {
    const link = problem.pivot.external_link ?? '';
    const [value, setValue] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        setSaving(true);
        setError('');
        try {
            await setTopicLink(topic, problem.problem_handle, value!.trim());
            await onSaved();
            setValue(null);
        } catch (reason) {
            setError(reasonOf(reason));
        }
        setSaving(false);
    };

    if (value !== null) {
        return (
            <form onSubmit={submit} className="grid gap-2">
                <div className="flex flex-wrap gap-2">
                    <Input
                        type="url"
                        dir="ltr"
                        className="min-w-48 flex-1"
                        value={value}
                        onChange={(e) => setValue(e.target.value)}
                        aria-label={t('Link to an explanation')}
                        aria-invalid={!!error}
                        placeholder="https://"
                        autoFocus
                    />
                    <Button type="submit" size="sm" disabled={saving}>
                        {t('Save')}
                    </Button>
                    <Button type="button" variant="ghost" size="sm" onClick={() => setValue(null)}>
                        {t('Cancel')}
                    </Button>
                </div>
                <InputError role="alert" message={error && t(error)} />
            </form>
        );
    }

    return (
        <div className="flex min-w-0 flex-wrap items-center gap-x-3 text-sm">
            {link && (
                <a href={link} target="_blank" rel="noopener noreferrer" dir="ltr" className="text-muted-foreground break-all hover:underline">
                    {link}
                </a>
            )}
            {canEdit && (
                <button
                    type="button"
                    onClick={() => setValue(link)}
                    className="text-muted-foreground flex items-center gap-1 text-xs hover:underline"
                >
                    <Link2 className="size-3" aria-hidden />
                    {t(link ? 'Change the link' : 'Add a link to an explanation')}
                </button>
            )}
        </div>
    );
}

/** Numbers and bullets of a copied list are not problems */
const linesOf = (text: string) =>
    text.split(/[\s,]+/).filter((part, index, all) => part && !/^(\d+[.)]|[-•*–]+)$/.test(part) && all.indexOf(part) === index);
/** As many as the server takes in a minute */
const MOST = 40;

type Result = { line: string; text: string; kind: 'added' | 'known' | 'failed' };

/** Many problems at once, from any site we know. They go one by one, because some sites are slow to answer. */
function PasteLinks({ list, onAdded }: { list: { type: ListType; id: number }; onAdded: () => Promise<void> }) {
    const id = useId();
    const [text, setText] = useState('');
    const [results, setResults] = useState<Result[]>([]);
    const [left, setLeft] = useState(0);
    const [error, setError] = useState('');
    const stopped = useRef(false);
    const lines = linesOf(text);

    useEffect(() => {
        stopped.current = false;
        return () => {
            stopped.current = true;
        };
    }, []);

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        setResults([]);
        setError('');
        const waiting = [...lines];
        while (waiting.length > 0 && !stopped.current) {
            const line = waiting[0];
            setLeft(waiting.length);
            try {
                const { title, added } = await pasteInList(list, line);
                setResults((now) => [...now, { line, text: title, kind: added ? 'added' : 'known' }]);
            } catch (reason) {
                // Not the fault of this link, so it and the rest stay in the box
                if (!(reason instanceof ApiError) || reason.status !== 422) {
                    setError(reasonOf(reason));
                    break;
                }
                setResults((now) => [...now, { line, text: reasonOf(reason), kind: 'failed' }]);
            }
            waiting.shift();
            setText(waiting.join('\n'));
        }
        if (stopped.current) return;
        setLeft(0);
        await onAdded();
    };

    const added = results.filter((result) => result.kind === 'added').length;

    return (
        <form onSubmit={submit} className="grid min-w-0 gap-3 rounded-lg border p-3">
            <label htmlFor={id} className="text-sm font-medium">
                {t('Links of problems, one on each line')}
            </label>
            <Textarea
                id={id}
                dir="ltr"
                rows={5}
                value={text}
                onChange={(e) => setText(e.target.value)}
                readOnly={left > 0}
                placeholder={'https://codeforces.com/problemset/problem/4/A\nhttps://atcoder.jp/contests/abs/tasks/abc086_a'}
                aria-describedby={`${id}-help`}
            />
            <p id={`${id}-help`} className="text-muted-foreground text-xs">
                {t('From here, Codeforces, AtCoder, HackerEarth, LeetCode or HackerRank. What is not here yet is brought from its site.')}
            </p>
            {lines.length > MOST && <InputError message={t('At most {n} at once.', { n: MOST })} />}
            <Button type="submit" className="justify-self-start" disabled={left > 0 || lines.length === 0 || lines.length > MOST}>
                {left > 0 ? t('Adding, {n} left', { n: left }) : t('Add them')}
            </Button>
            <InputError role="alert" message={error && t(error)} />
            {results.length > 0 && (
                <div className="grid gap-2 text-sm">
                    <p role="status">{left === 0 && t('Problems added: {n}', { n: added })}</p>
                    <ul className="grid gap-1">
                        {results.map((result) => (
                            <li key={result.line} className={result.kind === 'failed' ? 'text-red-700 dark:text-red-400' : undefined}>
                                {result.kind === 'failed' ? (
                                    <>
                                        <bdi className="break-all">{result.line}</bdi>: {t(result.text)}
                                    </>
                                ) : (
                                    <>
                                        <bdi>{result.text}</bdi>{' '}
                                        <span className="text-muted-foreground">
                                            {t(result.kind === 'added' ? 'Added' : 'It was already in the list')}
                                        </span>
                                    </>
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </form>
    );
}
