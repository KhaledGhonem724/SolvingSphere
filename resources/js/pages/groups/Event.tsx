import DifficultyBadge from '@/components/arena/difficulty-badge';
import { EventBadges, eventTime, type GroupEventSummary } from '@/components/group-events';
import { Markdown } from '@/components/markdown';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Check, Clock, X } from 'lucide-react';
import { useEffect } from 'react';

interface Cell {
    state: 'none' | 'tried' | 'solved' | 'late';
    /** Wrong tries before it was solved */
    wrong: number;
    minutes: number | null;
}

interface Result {
    rank: number;
    user_handle: string;
    name: string;
    solved: number;
    penalty: number;
    cells: Cell[];
}

interface EventProps {
    group: { id: number; name: string };
    event: Omit<GroupEventSummary, 'problems_count'> & { html: string };
    problems: Array<{ problem_handle: string; title: string; difficulty: string | null }>;
    canSeeProblems: boolean;
    results: Result[];
    isCoach: boolean;
}

export default function GroupEvent({ group, event, problems, canSeeProblems, results, isCoach }: EventProps) {
    const url = `/groups/${group.id}/events/${event.id}`;
    const myHandle = usePage().props.auth.user.user_handle;
    const mine = results.find((row) => row.user_handle === myHandle);
    const isContest = event.type === 'contest';

    // Open pages follow a contest while it runs, and open it when it starts
    useEffect(() => {
        if (event.state === 'running' && isContest) {
            const timer = setInterval(() => document.hidden || router.reload(), 30000);
            return () => clearInterval(timer);
        }
        const wait = new Date(event.starts_at).getTime() - Date.now();
        // Browsers cannot wait longer than 24 days
        if (event.state === 'upcoming' && wait < 2 ** 31 - 2000) {
            const timer = setTimeout(() => router.reload(), Math.max(wait, 0) + 1000);
            return () => clearTimeout(timer);
        }
    }, [event.state, event.starts_at, isContest]);

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Communities'), href: '/communities' },
                { title: group.name, href: `/groups/${group.id}?tab=events` },
                { title: event.title, href: url },
            ]}
        >
            <Head title={event.title} />
            <div className="grid grid-cols-1 gap-6 p-4">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="grid min-w-0 gap-2">
                        <EventBadges {...event} />
                        <h1 className="text-2xl font-bold break-words">
                            <bdi>{event.title}</bdi>
                        </h1>
                        <p className="text-muted-foreground text-sm">{eventTime(event)}</p>
                    </div>
                    {isCoach && (
                        <div className="flex gap-2">
                            <Button asChild variant="outline">
                                <Link href={`${url}/edit`}>{t('Edit')}</Link>
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() => confirm(t('Delete this and its results table? Solutions are kept.')) && router.delete(url)}
                            >
                                {t('Delete')}
                            </Button>
                        </div>
                    )}
                </header>
                {event.html && <Markdown html={event.html} className="max-w-3xl" />}

                {!canSeeProblems ? (
                    <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">
                        {t('The problems appear here when the contest starts.')}
                    </p>
                ) : (
                    <>
                        <section className="grid max-w-3xl grid-cols-1 gap-3">
                            <h2 className="text-lg font-semibold">{t('Problems')}</h2>
                            <ol className="divide-y rounded-lg border">
                                {problems.map((problem, index) => (
                                    <li key={problem.problem_handle}>
                                        <Link
                                            href={`/problems/${problem.problem_handle}`}
                                            className="hover:bg-accent flex items-center gap-3 p-3 text-sm"
                                        >
                                            <span className="text-muted-foreground tabular-nums">{index + 1}</span>
                                            <bdi className="min-w-0 flex-1 font-medium break-words">{problem.title}</bdi>
                                            {mine && <CellMark cell={mine.cells[index]} isContest={isContest} />}
                                            {problem.difficulty && <DifficultyBadge difficulty={problem.difficulty} />}
                                        </Link>
                                    </li>
                                ))}
                            </ol>
                        </section>

                        <section className="grid grid-cols-1 gap-3">
                            <h2 className="text-lg font-semibold">{t('Results')}</h2>
                            {results.length === 0 ? (
                                <p className="text-muted-foreground text-sm">{t('Nobody has tried a problem yet.')}</p>
                            ) : (
                                <div className="relative overflow-x-auto rounded-lg border">
                                    <table className="w-full text-sm">
                                        <thead className="bg-muted">
                                            <tr>
                                                <HeadCell>#</HeadCell>
                                                <HeadCell>{t('Name')}</HeadCell>
                                                <HeadCell>{t('Solved')}</HeadCell>
                                                {isContest && <HeadCell>{t('Penalty')}</HeadCell>}
                                                {problems.map((problem, index) => (
                                                    <th
                                                        key={problem.problem_handle}
                                                        scope="col"
                                                        title={problem.title}
                                                        className="p-3 text-start font-medium tabular-nums"
                                                    >
                                                        {index + 1}
                                                    </th>
                                                ))}
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {results.map((row) => (
                                                <tr key={row.user_handle} className={cn('border-t', row === mine && 'bg-accent font-medium')}>
                                                    <td className="p-3 tabular-nums">{row.rank}</td>
                                                    <td className="p-3">
                                                        <bdi>{row.name}</bdi>
                                                    </td>
                                                    <td className="p-3 font-semibold tabular-nums">{row.solved}</td>
                                                    {isContest && <td className="p-3 tabular-nums">{row.penalty}</td>}
                                                    {row.cells.map((cell, index) => (
                                                        <td key={index} className="p-3">
                                                            <CellMark cell={cell} isContest={isContest} />
                                                        </td>
                                                    ))}
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                            {isContest && (
                                <p className="text-muted-foreground text-xs">
                                    {t('Penalty: minutes until each solution, plus 20 for each wrong try before it. The lower one wins a tie.')}
                                </p>
                            )}
                        </section>
                    </>
                )}
            </div>
        </AppLayout>
    );
}

const HeadCell = ({ children }: { children: React.ReactNode }) => (
    <th scope="col" className="p-3 text-start font-medium">
        {children}
    </th>
);

const MARKS = {
    solved: { icon: Check, label: 'Solved', color: 'text-green-700 dark:text-green-400' },
    late: { icon: Clock, label: 'Solved late', color: 'text-amber-700 dark:text-amber-400' },
    tried: { icon: X, label: 'Not solved yet', color: 'text-red-700 dark:text-red-400' },
};

function CellMark({ cell, isContest }: { cell: Cell; isContest: boolean }) {
    if (cell.state === 'none') return <span className="text-muted-foreground">–</span>;
    const { icon: Icon, label, color } = MARKS[cell.state];

    return (
        <span className={cn('inline-flex items-center gap-1 text-xs whitespace-nowrap tabular-nums', color)} title={t(label)}>
            <Icon className="size-4" aria-hidden />
            <span className="sr-only">{t(label)}</span>
            {isContest && cell.minutes !== null && <span>{t('{n} min', { n: cell.minutes })}</span>}
            {isContest && cell.wrong > 0 && <bdi dir="ltr">(-{cell.wrong})</bdi>}
        </span>
    );
}
