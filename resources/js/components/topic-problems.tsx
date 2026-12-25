import DifficultyBadge from '@/components/arena/difficulty-badge';
import { ArrangedList } from '@/components/arranged-list';
import InputError from '@/components/input-error';
import { type RowsProps } from '@/components/list-problems';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { reasonOf } from '@/lib/api';
import { t } from '@/lib/i18n';
import { arrangeTopic, setTopicLink } from '@/lib/lists';
import { type Layout } from '@/lib/sheet-layout';
import { type Level, type ListedProblem, type ProblemState } from '@/types';
import { Link } from '@inertiajs/react';
import { Link2, Plus } from 'lucide-react';
import { type FormEvent, useState } from 'react';

const LEVELS: Array<Level | 'none'> = ['easy', 'medium', 'hard', 'none'];
const NAMES = { easy: 'Easy problems', medium: 'Medium problems', hard: 'Hard problems', none: 'Without a level' };

/** The level the owner chose for this topic, or else the difficulty of the problem */
const levelOf = ({ pivot, difficulty }: ListedProblem) => pivot.level ?? LEVELS.find((level) => level === difficulty) ?? 'none';

/** From easy to hard. Those without a level come last, and only when there are any. */
export const levelsOf = (problems: ListedProblem[]): Layout =>
    LEVELS.map((level) => ({
        id: null,
        title: level,
        problems: problems.filter((one) => levelOf(one) === level).map((one) => one.problem_handle),
    })).filter((group) => group.title !== 'none' || group.problems.length > 0);

interface TopicProblemsProps extends RowsProps {
    topic: number;
    /** By handle */
    states: Record<string, ProblemState>;
}

/** The problems of a topic by level. Its owner drags them to another place or level. */
export function TopicProblems({ topic, states, ...rows }: TopicProblemsProps) {
    return (
        <ArrangedList
            {...rows}
            states={states}
            saved={levelsOf(rows.problems)}
            send={(layout) => arrangeTopic(topic, Object.fromEntries(layout.map((group) => [group.title, group.problems])))}
            header={(level, _, inside) => (
                <div className="flex min-w-0 items-center justify-between gap-3">
                    <h3 className="font-semibold">{t(NAMES[level.title as Level | 'none'])}</h3>
                    {inside.length > 0 && (
                        <span className="text-muted-foreground shrink-0 text-xs tabular-nums">
                            {t('Solved: {n} of {total}', {
                                n: inside.filter((problem) => states[problem.problem_handle] === 'solved').length,
                                total: inside.length,
                            })}
                        </span>
                    )}
                </div>
            )}
            hideWhenEmpty
            emptyGroup={t('Drag problems here to give them this level.')}
            showDifficulty={(problem, level) => problem.difficulty !== level.title}
            details={(problem) => <ExtraLink topic={topic} problem={problem} canEdit={rows.canEdit} onSaved={rows.refresh} />}
        />
    );
}

export interface Suggestion {
    problem_handle: string;
    title: string;
    website: string;
    difficulty: Level;
}

interface SuggestionsProps extends Pick<RowsProps, 'add'> {
    /** What the topic is about, when that is known */
    subject: { id: number; name: string } | null;
    suggestions: Suggestion[];
}

/** Other problems about the same thing, for the owner to add with one click. */
export function Suggestions({ subject, suggestions, add }: SuggestionsProps) {
    const [adding, setAdding] = useState<string[]>([]);
    const choose = async (handle: string) => {
        setAdding((now) => [...now, handle]);
        await add(handle);
        setAdding((now) => now.filter((other) => other !== handle));
    };

    return (
        <section className="grid min-w-0 grid-cols-1 gap-3">
            <h2 className="text-lg font-semibold">{t('Suggested problems')}</h2>
            {suggestions.length === 0 ? (
                <p className="text-muted-foreground text-sm">
                    {subject
                        ? t('There are no other problems about {name} yet.', { name: subject.name })
                        : t('Press "Edit" and choose what the topic is about, and problems about it appear here.')}
                </p>
            ) : (
                <>
                    <p className="text-muted-foreground text-sm">
                        {t('They are about {name}, and only you see them here.', { name: subject?.name ?? '' })}
                    </p>
                    <ul className="grid min-w-0 divide-y rounded-lg border">
                        {suggestions.map((problem) => (
                            <li key={problem.problem_handle} className="flex min-w-0 items-center gap-3 px-3 py-2">
                                <div className="flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-1">
                                    <Link href={`/problems/${problem.problem_handle}`} className="max-w-full font-medium break-words hover:underline">
                                        <bdi>{problem.title}</bdi>
                                    </Link>
                                    <DifficultyBadge difficulty={problem.difficulty} />
                                </div>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={adding.includes(problem.problem_handle)}
                                    onClick={() => choose(problem.problem_handle)}
                                    aria-label={t('Add {name}', { name: problem.title })}
                                >
                                    <Plus /> {t('Add')}
                                </Button>
                            </li>
                        ))}
                    </ul>
                </>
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
                <a
                    href={link}
                    target="_blank"
                    rel="noopener noreferrer"
                    dir="ltr"
                    className="text-muted-foreground max-w-full truncate hover:underline"
                >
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
