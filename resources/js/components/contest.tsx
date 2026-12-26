import { type Round } from '@/components/championship';
import { Balloon, BALLOONS, type Community, letterOf } from '@/components/community';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { router } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

export interface Cell {
    /** pending: sent after the freeze, and the result is not shown yet */
    state: 'none' | 'tried' | 'solved' | 'pending';
    /** Wrong tries before it was solved, or before the freeze */
    wrong: number;
    minutes: number | null;
    /** How many tries have a hidden result */
    hidden: number;
    /** Nobody solved this problem earlier */
    first: boolean;
}

export interface Row {
    key: string;
    rank: number;
    name: string;
    /** The players of a team */
    people: string[];
    /** Whose team it is, in a contest of the whole site */
    community: string | null;
    community_id: number | null;
    solved: number;
    penalty: number;
    cells: Cell[];
    /** The highest training level of its people */
    level: number | null;
}

/** What the server sends to every page of a contest. */
export interface Contest {
    id: number;
    title: string;
    url: string;
    starts_at: string;
    ends_at: string;
    for_teams: boolean;
    /** When it is one of the two contests of a championship */
    championship_id: number | null;
    round: Round | null;
    state: 'upcoming' | 'running' | 'ended';
    now: string;
    freezes_at: string | null;
    frozen: boolean;
    /** Null when it is for the whole site */
    community: Community | null;
    isCoach: boolean;
    plays: boolean;
    /** Empty until the contest starts */
    /** Before the start a secret one has a title only for those who prepare it, and "workshop" is where it is */
    problems: Array<{ problem_handle: string; title: string | null; workshop?: number | null }>;
    /** My side, with my own results. The place is the public one. */
    me: { key: string; name: string; rank: number | null; solved: number; cells: Cell[] } | null;
    /** Questions without an answer, for coaches */
    waiting: number;
    /** When the last answer that I may read came */
    answered_at: string | null;
}

/** The color of the community, or that of the site. */
export const colorOf = ({ community }: Contest) => community?.color ?? 'var(--primary)';

/** The time of the server, second by second. The clock of this computer may be wrong. */
export function useServerTime(now: string): number {
    const [ahead, setAhead] = useState(() => new Date(now).getTime() - Date.now());
    const [time, setTime] = useState(() => new Date(now).getTime());
    useEffect(() => setAhead(new Date(now).getTime() - Date.now()), [now]);
    useEffect(() => {
        const tick = () => setTime(Date.now() + ahead);
        tick();
        const timer = setInterval(tick, 1000);
        return () => clearInterval(timer);
    }, [ahead]);

    return time;
}

/** 01:05:09, or with the days before it. */
export function clock(milliseconds: number): string {
    const seconds = Math.max(0, Math.ceil(milliseconds / 1000));
    const two = (value: number) => String(value).padStart(2, '0');
    const days = Math.floor(seconds / 86400);
    const time = [Math.floor(seconds / 3600) % 24, Math.floor(seconds / 60) % 60, seconds % 60].map(two).join(':');

    // The marks keep the time apart from an Arabic word before it
    return days > 0 ? t('{n} d {time}', { n: days, time: `\u2066${time}\u2069` }) : time;
}

/** Asks for the named props again while the contest runs, and for the whole page when it starts and ends. */
export function useContestUpdates(contest: Contest, props: string[], seconds: number) {
    const { state, frozen, now, starts_at, ends_at } = contest;
    const only = ['contest', ...props].join();
    const pause = state === 'running' ? seconds : 30;
    const over = state === 'ended' && !frozen;

    useEffect(() => {
        if (over) return;
        const timer = setInterval(() => !document.hidden && router.reload({ only: only.split(',') }), pause * 1000);
        return () => clearInterval(timer);
    }, [over, only, pause]);

    useEffect(() => {
        if (state === 'ended') return;
        const wait = new Date(state === 'upcoming' ? starts_at : ends_at).getTime() - new Date(now).getTime();
        // Browsers cannot wait longer than 24 days
        if (wait > 2 ** 31 - 5000) return;
        // Not everybody in the same second
        const timer = setTimeout(() => router.reload(), Math.max(wait, 0) + 500 + Math.random() * 2500);
        return () => clearTimeout(timer);
    }, [state, now, starts_at, ends_at]);
}

/** What stands in one cell, in words for those who do not see it. */
const inWords = (cell: Cell) =>
    ({
        none: '',
        solved: [
            t('Solved after {n} minutes', { n: cell.minutes ?? 0 }),
            cell.wrong > 0 && t('Wrong tries: {n}', { n: cell.wrong }),
            cell.first && t('First to solve it'),
        ]
            .filter(Boolean)
            .join(t(',') + ' '),
        tried: t('Not solved. Wrong tries: {n}', { n: cell.wrong }),
        pending: t('Tries with a hidden result: {n}', { n: cell.hidden }),
    })[cell.state];

export function ScoreCell({ cell, problem, large }: { cell: Cell; problem: number; large?: boolean }) {
    if (cell.state === 'none') return null;

    return (
        <span className="inline-grid justify-items-center" title={inWords(cell)}>
            <span className="sr-only">{inWords(cell)}</span>
            <span aria-hidden dir="ltr" className="flex items-center gap-1 whitespace-nowrap tabular-nums">
                {cell.state === 'solved' && (
                    <>
                        <span
                            className={cn('rounded-[50%]', large ? 'h-5 w-4' : 'h-3.5 w-3')}
                            style={{ backgroundColor: BALLOONS[problem % BALLOONS.length] }}
                        />
                        <span className="font-medium">{cell.minutes}</span>
                        {cell.wrong > 0 && <span className="text-muted-foreground text-[0.8em]">+{cell.wrong}</span>}
                    </>
                )}
                {cell.state === 'tried' && <span className="text-amber-700 dark:text-amber-400">-{cell.wrong}</span>}
                {cell.state === 'pending' && (
                    <span className="rounded bg-sky-100 px-1.5 text-sky-900 dark:bg-sky-950 dark:text-sky-200">
                        ?{cell.wrong + cell.hidden > 1 && <span className="text-[0.8em]"> {cell.wrong + cell.hidden}</span>}
                    </span>
                )}
            </span>
            {cell.first && (
                <span aria-hidden className="text-[0.7em] leading-tight text-green-700 dark:text-green-400">
                    {t('first')}
                </span>
            )}
        </span>
    );
}

interface ScoreTableProps {
    contest: Contest;
    rows: Row[];
    /** How many solved each problem, when only some of the rows are here */
    all?: Row[];
    large?: boolean;
    /** The cell whose hidden result comes next */
    next?: { key: string; problem: number } | null;
}

export function ScoreTable({ contest, rows, all = rows, large, next }: ScoreTableProps) {
    const solvers = useMemo(
        () => contest.problems.map((_, problem) => all.filter((row) => row.cells[problem]?.state === 'solved').length),
        [contest.problems, all],
    );
    const cell = large ? 'px-3 py-2.5' : 'px-2 py-2.5 sm:px-3';

    return (
        <div className="relative overflow-x-auto rounded-lg border">
            <table className={cn('w-full', large ? 'text-2xl' : 'text-sm')}>
                <thead className="bg-muted/60">
                    <tr>
                        <th scope="col" className={cn(cell, 'w-0 text-start font-medium')}>
                            #
                        </th>
                        <th scope="col" className={cn(cell, 'text-start font-medium')}>
                            {contest.for_teams ? t('Team') : t('Name')}
                        </th>
                        <th scope="col" className={cn(cell, 'w-0 text-center font-medium')}>
                            {t('Solved')}
                        </th>
                        <th scope="col" className={cn(cell, 'w-0 text-center font-medium')}>
                            {t('Penalty')}
                        </th>
                        {contest.problems.map((problem, index) => (
                            <th
                                key={problem.problem_handle}
                                scope="col"
                                title={problem.title ?? undefined}
                                className={cn(cell, 'w-0 border-s text-center font-medium')}
                            >
                                <span className="inline-grid justify-items-center gap-1">
                                    <Balloon index={index} className={large ? 'size-10 text-lg' : 'size-6'} />
                                    <span className="sr-only">
                                        {letterOf(index)}: {problem.title}
                                    </span>
                                    <span className="text-muted-foreground text-xs tabular-nums" title={t('Solved it: {n}', { n: solvers[index] })}>
                                        {solvers[index]}
                                    </span>
                                </span>
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row) => {
                        const mine = row.key === contest.me?.key && !large;
                        return (
                            <tr key={row.key} className={cn('border-t', mine && 'bg-accent', next?.key === row.key && 'bg-amber-200/20')}>
                                <td
                                    className={cn(cell, 'border-s-4 font-semibold tabular-nums')}
                                    style={{ borderInlineStartColor: mine || next?.key === row.key ? colorOf(contest) : 'transparent' }}
                                >
                                    {row.rank}
                                </td>
                                <td className={cn(cell, 'min-w-36')}>
                                    <span className="flex flex-wrap items-center gap-2 font-semibold break-words">
                                        <bdi>{row.name}</bdi>
                                        {mine && (
                                            <span className="bg-primary text-primary-foreground rounded px-1.5 text-xs font-medium">
                                                {contest.for_teams ? t('Your team') : t('You')}
                                            </span>
                                        )}
                                    </span>
                                    {large && row.community && (
                                        <span className="text-muted-foreground block text-base break-words">
                                            <bdi>{row.community}</bdi>
                                        </span>
                                    )}
                                    {row.people.length > 0 && !large && (
                                        <span className="text-muted-foreground block text-xs">
                                            {row.community && (
                                                <>
                                                    <bdi>{row.community}</bdi>
                                                    {' · '}
                                                </>
                                            )}
                                            <People names={row.people} />
                                        </span>
                                    )}
                                </td>
                                <td className={cn(cell, 'text-center font-bold tabular-nums')}>{row.solved}</td>
                                <td className={cn(cell, 'text-muted-foreground text-center tabular-nums')}>{row.penalty}</td>
                                {row.cells.map((one, index) => (
                                    <td
                                        key={index}
                                        className={cn(
                                            cell,
                                            'border-s text-center',
                                            next?.key === row.key && next.problem === index && 'bg-amber-300/60 dark:bg-amber-500/50',
                                        )}
                                    >
                                        <ScoreCell cell={one} problem={index} large={large} />
                                    </td>
                                ))}
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}

/** Names one after the other. Each keeps its own direction. */
export function People({ names }: { names: string[] }) {
    return names.map((name, index) => (
        <span key={index}>
            {index > 0 && t(',') + ' '}
            <bdi>{name}</bdi>
        </span>
    ));
}

/** The last solved problems, the newest first. */
export function LatestResults({ rows, count, className }: { rows: Row[]; count: number; className?: string }) {
    const latest = rows
        .flatMap((row) => row.cells.map((cell, problem) => ({ row, cell, problem })))
        .filter(({ cell }) => cell.state === 'solved')
        .sort((a, b) => (b.cell.minutes ?? 0) - (a.cell.minutes ?? 0))
        .slice(0, count);
    if (latest.length === 0) return null;

    return (
        <ul className={cn('divide-y', className)}>
            {latest.map(({ row, cell, problem }) => (
                <li key={`${row.key}-${problem}`} className="flex flex-wrap items-center gap-x-4 gap-y-1 py-2.5 text-sm">
                    <span className="text-muted-foreground w-16 tabular-nums">{t('{n} min', { n: cell.minutes ?? 0 })}</span>
                    <bdi className="min-w-32 font-medium">{row.name}</bdi>
                    <span className="flex items-center gap-2">
                        <Balloon index={problem} className="size-6" />
                        <span className="sr-only">{letterOf(problem)}</span>
                        <span className="text-green-700 dark:text-green-400">{cell.first ? t('First to solve it') : t('Solved')}</span>
                    </span>
                </li>
            ))}
        </ul>
    );
}
