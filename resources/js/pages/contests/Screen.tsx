import { ROUND } from '@/components/championship';
import { letterOf } from '@/components/community';
import { type Cell, clock, type Contest, type Row, ScoreTable, useContestUpdates, useServerTime } from '@/components/contest';
import { Button } from '@/components/ui/button';
import { StateBadge } from '@/layouts/contest-layout';
import { t } from '@/lib/i18n';
import { Head, router } from '@inertiajs/react';
import { Snowflake } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';

/** One hidden result. "to" is where its row stands afterwards. */
interface Step {
    key: string;
    problem: number;
    cell: Cell;
    solved: number;
    penalty: number;
    to: number;
}

interface ScreenProps {
    contest: Contest;
    rows: Row[];
    /** The hidden results in the order to show them: only for a coach, after the end */
    steps: Step[];
}

const SECONDS_ON_A_PAGE = 12;
/** One row and the space around the table, in pixels */
const [ROW, AROUND] = [66, 250];

/** The scoreboard after some steps. Equal results share a place: 1, 2, 2, 4. */
function after(rows: Row[], steps: Step[]): Row[] {
    const list = [...rows];
    for (const { key, problem, cell, solved, penalty, to } of steps) {
        const [row] = list.splice(
            list.findIndex((one) => one.key === key),
            1,
        );
        list.splice(to, 0, { ...row, solved, penalty, cells: row.cells.map((old, index) => (index === problem ? cell : old)) });
    }
    list.forEach((row, index) => {
        const above = list[index - 1];
        const same = above && above.solved === row.solved && above.penalty === row.penalty;
        list[index] = { ...row, rank: same ? above.rank : index + 1 };
    });

    return list;
}

export default function Screen({ contest, rows, steps }: ScreenProps) {
    const { state, community } = contest;
    const revealing = steps.length > 0;
    useContestUpdates(revealing ? { ...contest, frozen: false } : contest, ['rows'], 10);
    const time = useServerTime(contest.now);

    // A page that is opened again goes on where it was
    const place = `contest-reveal:${contest.id}`;
    const [done, setDone] = useState(() => Math.min(Number(sessionStorage.getItem(place)) || 0, steps.length));
    const go = useCallback((by: number) => setDone((now) => Math.min(Math.max(now + by, 0), steps.length)), [steps.length]);
    useEffect(() => sessionStorage.setItem(place, String(done)), [place, done]);
    useEffect(() => {
        if (!revealing) return;
        const press = (event: KeyboardEvent) => {
            if (event.target instanceof HTMLButtonElement && event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') return;
            const by = { ' ': 1, Enter: 1, PageDown: 1, ArrowRight: 1, PageUp: -1, ArrowLeft: -1 }[event.key];
            if (by) {
                event.preventDefault();
                go(by);
            }
        };
        window.addEventListener('keydown', press);
        return () => window.removeEventListener('keydown', press);
    }, [revealing, go]);

    // Dark, whatever the reader chose: a white wall is hard to read. The colors are set on the whole document.
    useEffect(() => {
        const { classList } = document.documentElement;
        const wasDark = classList.contains('dark');
        classList.add('dark');
        return () => void classList.toggle('dark', wasDark);
    }, []);

    const board = useMemo(() => after(rows, steps.slice(0, done)), [rows, steps, done]);
    const next = steps[done] ?? null;

    // As many rows as fit, one page after the other. While results are shown, the page follows the row that is next.
    const [height, setHeight] = useState(window.innerHeight);
    useEffect(() => {
        const measure = () => setHeight(window.innerHeight);
        window.addEventListener('resize', measure);
        return () => window.removeEventListener('resize', measure);
    }, []);
    // The community of a team takes a second line
    const tall = rows.some((row) => row.community) ? 24 : 0;
    const fits = Math.max(3, Math.floor((height - AROUND) / (ROW + tall)));
    const pages = Math.max(1, Math.ceil(board.length / fits));
    const turn = Math.floor(time / 1000 / SECONDS_ON_A_PAGE) % pages;
    const at = next ? board.findIndex((row) => row.key === next.key) : 0;
    const from = revealing ? Math.max(0, Math.min(at - Math.floor(fits / 2), board.length - fits)) : turn * fits;

    const freeze = contest.freezes_at && !contest.frozen ? new Date(contest.freezes_at).getTime() - time : 0;
    const left = new Date(state === 'upcoming' ? contest.starts_at : contest.ends_at).getTime() - time;

    return (
        <main className="bg-background text-foreground flex min-h-screen flex-col gap-5 p-6">
            <Head title={`${t('Projector view')}: ${contest.title}`} />
            <header className="flex flex-wrap items-center justify-between gap-x-10 gap-y-3">
                <div className="flex items-center gap-5">
                    {community?.logo && <img src={community.logo} alt="" className="size-16 rounded-lg bg-white object-contain p-1" />}
                    <div>
                        <p className="text-muted-foreground text-xl">
                            {community ? <bdi>{community.name}</bdi> : <span dir="ltr">SolvingSphere</span>}
                        </p>
                        <h1 className="flex flex-wrap items-center gap-4 text-4xl font-bold">
                            <bdi>{contest.title}</bdi>
                            {contest.round && <span className="text-muted-foreground text-2xl">{t(ROUND[contest.round])}</span>}
                            <StateBadge state={state} />
                        </h1>
                    </div>
                </div>
                {state !== 'ended' && (
                    <p className="text-end">
                        <span role="timer" dir="auto" className="block text-6xl font-bold tabular-nums">
                            {clock(left)}
                        </span>
                        <span className="text-muted-foreground text-xl">{state === 'upcoming' ? t('until it starts') : t('time left')}</span>
                    </p>
                )}
            </header>

            {state !== 'upcoming' && (contest.frozen || freeze > 0) && !(revealing && !next) && (
                <p className="flex items-center gap-3 text-xl text-sky-200">
                    <Snowflake className="size-6 shrink-0" aria-hidden />
                    {freeze > 0
                        ? t('The scoreboard freezes in {time}', { time: clock(freeze) })
                        : revealing
                          ? t('Hidden results left: {n}', { n: steps.length - done })
                          : t('The scoreboard is frozen')}
                </p>
            )}

            {board.length === 0 ? (
                <p className="text-muted-foreground m-auto text-3xl">
                    {state === 'upcoming' ? t('The scoreboard opens when the contest starts.') : t('Nothing is solved yet.')}
                </p>
            ) : (
                <ScoreTable contest={contest} rows={board.slice(from, from + fits)} all={board} large next={next} />
            )}

            <footer className="mt-auto flex flex-wrap items-center justify-between gap-4 text-lg">
                {revealing ? (
                    <>
                        <p aria-live="polite">
                            {next ? (
                                <>
                                    <bdi className="font-semibold">{board[at].name}</bdi> ·{' '}
                                    {t('Problem {letter}', { letter: letterOf(next.problem) })}
                                </>
                            ) : (
                                <span className="font-semibold">{t('These are the final results.')}</span>
                            )}
                        </p>
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" disabled={done === 0} onClick={() => go(-1)}>
                                {t('Back')}
                            </Button>
                            {next ? (
                                <Button onClick={() => go(1)}>{t('Show the next result')}</Button>
                            ) : (
                                <Button onClick={() => router.post(`${contest.url}/reveal`)}>{t('Show the results to everybody')}</Button>
                            )}
                        </div>
                    </>
                ) : (
                    pages > 1 && <p className="text-muted-foreground tabular-nums">{t('Page {n} of {total}', { n: turn + 1, total: pages })}</p>
                )}
            </footer>
        </main>
    );
}
