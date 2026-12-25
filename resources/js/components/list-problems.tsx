import { SelectField } from '@/components/field';
import InputError from '@/components/input-error';
import { ProblemPicker } from '@/components/problem-picker';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { ApiError, reasonOf } from '@/lib/api';
import { t } from '@/lib/i18n';
import { addToList, type ListType, pasteInList, removeFromList, restoreInList } from '@/lib/lists';
import { type ListedProblem } from '@/types';
import { router } from '@inertiajs/react';
import { ClipboardList, Search, Undo2 } from 'lucide-react';
import { type FormEvent, type ReactNode, useEffect, useId, useRef, useState } from 'react';

interface ListProblemsProps {
    type: ListType;
    id: number;
    problems: ListedProblem[];
    /** Whether the visitor may change it */
    canEdit: boolean;
    /** The parts of a sheet that a problem can be added to */
    sections?: Array<{ id: number; title: string }>;
    /** Shows the problems */
    children: (rows: RowsProps) => ReactNode;
}

export interface RowsProps {
    /** Those that are not being taken out */
    problems: ListedProblem[];
    canEdit: boolean;
    add: (handle: string) => Promise<void>;
    remove: (handle: string) => void;
    /** Brings the page up to date after a change */
    refresh: () => Promise<void>;
}

/** The problems of a sheet or topic. Its owner adds and takes out here, and each change is saved at once. */
export function ListProblems({ type, id, problems, canEdit, sections = [], children }: ListProblemsProps) {
    const list = { type, id };
    const [adding, setAdding] = useState<'search' | 'paste' | null>(canEdit && problems.length === 0 ? 'search' : null);
    const [removed, setRemoved] = useState<ListedProblem | null>(null);
    const [error, setError] = useState('');
    // Null adds at the end
    const [chosenSection, setSection] = useState<number | null>(null);
    const section = sections.find((other) => other.id === chosenSection)?.id;
    // What is chosen but not on the page yet, so that the buttons answer at once
    const [pending, setPending] = useState<Record<string, boolean>>({});
    const chosen = problems.map((problem) => problem.problem_handle).filter((handle) => pending[handle] !== false);
    chosen.push(...Object.keys(pending).filter((handle) => pending[handle] && !chosen.includes(handle)));

    const refresh = () =>
        new Promise<void>((resolve) =>
            router.reload({ only: [type, 'states', ...(type === 'topic' ? ['subject', 'suggestions'] : [])], onFinish: () => resolve() }),
        );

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

    const add = (handle: string) => save(handle, true, () => addToList(list, [handle], section));

    const remove = (handle: string) => {
        const problem = problems.find((other) => other.problem_handle === handle);
        setRemoved(problem ?? null);
        return save(handle, false, () => removeFromList(list, [handle]));
    };

    const undo = () => {
        if (!removed) return;
        const { problem_handle, pivot } = removed;
        setRemoved(null);
        const { position, external_link, section_id, note, level } = pivot;
        void save(problem_handle, true, () => restoreInList(list, problem_handle, { position, external_link, section: section_id, note, level }));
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

            {adding && sections.length > 0 && (
                <SelectField
                    label={t('Add to the section')}
                    className="max-w-xs"
                    options={[...sections].reverse().map((other) => ({ value: other.id, label: other.title }))}
                    value={section ?? sections[sections.length - 1].id}
                    onChange={(value) => setSection(Number(value))}
                />
            )}
            {adding === 'search' && (
                <ProblemPicker chosen={chosen} onToggle={(problem, on) => (on ? add(problem.problem_handle) : remove(problem.problem_handle))} />
            )}
            {adding === 'paste' && <PasteLinks list={list} section={section} onAdded={refresh} />}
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

            {children({ problems: shown, canEdit, add, remove, refresh })}
        </section>
    );
}

/** Numbers and bullets of a copied list are not problems */
const linesOf = (text: string) =>
    text.split(/[\s,]+/).filter((part, index, all) => part && !/^(\d+[.)]|[-•*–]+)$/.test(part) && all.indexOf(part) === index);
/** As many as the server takes in a minute */
const MOST = 40;

type Result = { line: string; text: string; kind: 'added' | 'known' | 'failed' };

/** Many problems at once, from any site we know. They go one by one, because some sites are slow to answer. */
function PasteLinks({ list, section, onAdded }: { list: { type: ListType; id: number }; section?: number; onAdded: () => Promise<void> }) {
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
                const { title, added } = await pasteInList(list, line, section);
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
