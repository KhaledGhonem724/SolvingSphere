import { ROUND, type Round } from '@/components/championship';
import { type Cell, clock, ScoreCell, useServerTime } from '@/components/contest';
import { TextareaField } from '@/components/field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { router, useForm } from '@inertiajs/react';
import { type FormEvent, useEffect } from 'react';

export type Level = 'easy' | 'right' | 'hard';
/** What a tester says about one problem */
export interface Note {
    level: Level | null;
    text: string;
}
export type TrialCell = Pick<Cell, 'wrong' | 'minutes'> & { state: 'none' | 'tried' | 'solved' };

/** What the server sends to every page of a trial. */
export interface Trial {
    id: number;
    title: string;
    round: Round | null;
    url: string;
    contest_url: string;
    /** over: the time is up, and the problems can still be read. closed: the contest itself began */
    state: 'waiting' | 'running' | 'over' | 'closed';
    now: string;
    ends_at: string | null;
    /** Of the contest */
    starts_at: string;
    contest_ends_at: string;
    html: string;
    /** Empty until the trial starts */
    problems: Array<{ problem_handle: string; title: string; here: boolean; cell: TrialCell; note: Note | null }>;
}

export const LEVELS: Record<Level, string> = { easy: 'Too easy', right: 'Fits well', hard: 'Too hard' };

/** A cell of the scoreboard, for a person who plays alone. */
export const TrialScore = ({ cell, problem }: { cell: TrialCell; problem: number }) => (
    <ScoreCell cell={{ ...cell, hidden: 0, first: false }} problem={problem} />
);

export function TrialHeader({ trial, children }: { trial: Trial; children?: React.ReactNode }) {
    const time = useServerTime(trial.now);
    const left = trial.state === 'running' ? new Date(trial.ends_at!).getTime() - time : null;
    const isUp = left !== null && left <= 0;
    useEffect(() => {
        if (isUp) router.reload();
    }, [isUp]);

    return (
        <header className="flex flex-wrap items-center justify-between gap-x-8 gap-y-3">
            <div className="grid min-w-0 gap-1">
                <h1 className="flex flex-wrap items-center gap-3 text-xl font-bold break-words sm:text-2xl">
                    <bdi>{trial.title}</bdi>
                    {trial.round && <Badge variant="secondary">{t(ROUND[trial.round])}</Badge>}
                    <Badge>{t('Secret trial')}</Badge>
                </h1>
                {children}
            </div>
            {left !== null && (
                <p className="flex items-baseline gap-2">
                    <span role="timer" dir="auto" className="text-2xl font-bold tabular-nums">
                        {clock(Math.max(0, left))}
                    </span>
                    <span className="text-muted-foreground text-sm">{t('time left')}</span>
                </p>
            )}
            {trial.state === 'over' && <Badge variant="outline">{t('The time is up')}</Badge>}
        </header>
    );
}

export function NoteForm({ url, note }: { url: string; note: Note | null }) {
    const { data, setData, put, processing, errors, isDirty } = useForm({ level: note?.level ?? null, text: note?.text ?? '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        put(`${url}/note`, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="grid gap-4 rounded-lg border p-4">
            <div>
                <h3 className="font-semibold">{t('Your note to the author')}</h3>
                <p className="text-muted-foreground text-sm">{t('Was the text clear? Do you know a problem like it? Did a wrong solution pass?')}</p>
            </div>
            <fieldset className="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                <legend className="mb-2 font-medium">{t('How hard is it for this contest?')}</legend>
                {(Object.keys(LEVELS) as Level[]).map((level) => (
                    <label key={level} className="flex cursor-pointer items-center gap-2">
                        <input
                            type="radio"
                            name="level"
                            className="accent-primary size-4"
                            checked={data.level === level}
                            onChange={() => setData('level', level)}
                        />
                        {t(LEVELS[level])}
                    </label>
                ))}
            </fieldset>
            <TextareaField
                label={t('Note')}
                dir="auto"
                rows={4}
                maxLength={3000}
                value={data.text}
                onChange={(e) => setData('text', e.target.value)}
                error={errors.text}
            />
            <Button type="submit" size="sm" variant="outline" disabled={processing || !isDirty} className="justify-self-start">
                {t('Save the note')}
            </Button>
        </form>
    );
}
