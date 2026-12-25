import DifficultyBadge from '@/components/arena/difficulty-badge';
import { Balloon, letterOf } from '@/components/community';
import { Markdown } from '@/components/markdown';
import {
    levelName,
    type MyProblem,
    problemState,
    type Session,
    SessionLine,
    StudentBadge,
    type StudentState,
    TRAINING_STATUSES,
    type TrainingCard,
    WeekBar,
    weekName,
    type WeekState,
} from '@/components/training';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatDateTime, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { Check, ChevronDown, CircleCheck, Lock, X } from 'lucide-react';

interface Week {
    id: number;
    title: string | null;
    opens_at: string;
    isOpen: boolean;
    isCurrent: boolean;
    session: Session | null;
    /** For students of the level when the week is open, and for coaches */
    links: { slides_url: string | null; recording_url: string | null } | null;
    problems: Array<{ problem_handle: string; title: string; difficulty: string | null; website: string | null; mine: MyProblem | null }> | null;
    count: number;
    mine?: { solved: number; total: number; state: WeekState; attended: boolean | null } | null;
}

interface ShowProps {
    group: { id: number; name: string; color: string };
    training: TrainingCard & { html: string | null; coach: string | null };
    weeks: Week[];
    asked: { solved: number; attended: number; sessions: number; final: { id: number; title: string; starts_at: string; ends_at: string } | null };
    /** Null for those who are not enrolled */
    me: { state: StudentState; finished_at: string | null; attended: number; final: boolean | null; weeks: Array<{ state: WeekState }> } | null;
    can: { enroll: boolean; manage: boolean };
}

export default function TrainingShow({ group, training, weeks, asked, me, can }: ShowProps) {
    const inside = `/groups/${group.id}`;
    const name = levelName(training);
    const current = weeks.findIndex((week) => week.isCurrent);
    const next = me
        ? [weeks[current], ...weeks].flatMap((week) => week?.problems ?? []).find((problem) => problem.mine && problem.mine.state !== 'solved')
        : undefined;

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Communities'), href: '/communities' },
                { title: group.name, href: `${inside}?tab=training` },
                { title: name, href: training.url },
            ]}
        >
            <Head title={`${name}: ${group.name}`} />
            <div className="grid w-full max-w-6xl gap-6 p-4">
                <header className="flex flex-wrap items-start justify-between gap-x-10 gap-y-4 rounded-lg border p-4 sm:p-6">
                    <div className="grid min-w-0 flex-1 basis-72 gap-2">
                        <h1 className="text-2xl font-bold break-words">{name}</h1>
                        <p className="text-muted-foreground text-sm">
                            {training.coach && (
                                <>
                                    {t('Coach: {name}', { name: training.coach })}
                                    {' · '}
                                </>
                            )}
                            {t('Weeks: {n}', { n: weeks.length })}
                        </p>
                        <div className="flex flex-wrap items-center gap-2">
                            {me ? (
                                <>
                                    <Badge variant="secondary">
                                        <CircleCheck aria-hidden /> {t('You are enrolled')}
                                    </Badge>
                                    <StudentBadge state={me.state} />
                                </>
                            ) : (
                                <span className="text-sm">{t(TRAINING_STATUSES[training.status])}</span>
                            )}
                        </div>
                    </div>
                    {me ? (
                        <div className="grid w-full max-w-sm gap-2 text-sm">
                            <p className="flex justify-between gap-3">
                                <span className="font-medium">{t('Progress')}</span>
                                {current >= 0 && (
                                    <span className="text-muted-foreground">{t('Week {n} of {total}', { n: current + 1, total: weeks.length })}</span>
                                )}
                            </p>
                            <WeekBar weeks={me.weeks.map((week) => week.state)} />
                        </div>
                    ) : (
                        can.enroll && (
                            <Button size="lg" onClick={() => router.post(`${training.url}/enroll`, {}, { preserveScroll: true })}>
                                {t('Enroll')}
                            </Button>
                        )
                    )}
                    {can.manage && (
                        <Button asChild variant="outline">
                            <Link href={`${inside}/manage/trainings/${training.id}`}>{t('Follow the students')}</Link>
                        </Button>
                    )}
                </header>
                {training.html && <Markdown html={training.html} className="max-w-3xl" />}

                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <section className="grid min-w-0 gap-3">
                        <h2 className="text-lg font-semibold">{t('Weeks')}</h2>
                        {!me && !can.manage && (
                            <p className="text-muted-foreground text-sm">{t('The problems of each week open for those who are enrolled.')}</p>
                        )}
                        {weeks.length === 0 ? (
                            <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">{t('This level has no weeks yet.')}</p>
                        ) : (
                            <ol className="divide-y rounded-lg border">
                                {weeks.map((week, index) => (
                                    <WeekItem key={week.id} week={week} number={index + 1} training={training} color={group.color} />
                                ))}
                            </ol>
                        )}
                    </section>

                    <aside className="grid gap-4 rounded-lg border p-4 text-sm sm:p-6 lg:sticky lg:top-4">
                        <h2 className="text-lg font-semibold">{t('To finish this level')}</h2>
                        <ul className="divide-y">
                            {asked.solved > 0 && (
                                <Condition
                                    text={t('Solve {n}% of every sheet', { n: asked.solved })}
                                    done={me?.weeks.every((week) => week.state === 'done')}
                                    note={
                                        me &&
                                        (me.weeks.some((week) => week.state === 'behind')
                                            ? t('Weeks to complete: {n}', { n: me.weeks.filter((week) => week.state === 'behind').length })
                                            : t('On track'))
                                    }
                                />
                            )}
                            {asked.attended > 0 && (
                                <Condition
                                    text={t('Attend {n} of {total} sessions', { n: asked.attended, total: asked.sessions })}
                                    done={me ? me.attended >= asked.attended : undefined}
                                    note={me && t('{n} of {total}', { n: me.attended, total: asked.attended })}
                                />
                            )}
                            {asked.final && (
                                <Condition
                                    text={
                                        <>
                                            {t('Take the final contest')}:{' '}
                                            <Link href={`${inside}/events/${asked.final.id}`} className="font-medium underline underline-offset-4">
                                                <bdi>{asked.final.title}</bdi>
                                            </Link>
                                        </>
                                    }
                                    done={me?.final ?? undefined}
                                    note={formatDate(asked.final.starts_at)}
                                />
                            )}
                            {!asked.solved && !asked.attended && !asked.final && (
                                <li className="text-muted-foreground">{t('The coach decides who finished.')}</li>
                            )}
                        </ul>
                        {me?.state === 'ready' && <p>{t('You did everything. Your coach moves you to the next level.')}</p>}
                        {me?.finished_at && <p>{t('You finished it on {date}.', { date: formatDate(me.finished_at) })}</p>}
                        {next && !me?.finished_at && (
                            <Button asChild>
                                <Link href={`/problems/${next.problem_handle}`}>{t('Continue the sheet')}</Link>
                            </Button>
                        )}
                        {me && !me.finished_at && (
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() =>
                                    confirm(t('Leave this training? Your solutions stay.')) &&
                                    router.delete(`${training.url}/enroll`, { preserveScroll: true })
                                }
                            >
                                {t('Leave the training')}
                            </Button>
                        )}
                    </aside>
                </div>
            </div>
        </AppLayout>
    );
}

function Condition({ text, note, done }: { text: React.ReactNode; note?: string | null; done?: boolean }) {
    return (
        <li className="flex items-baseline justify-between gap-4 py-3 first:pt-0">
            <span className="min-w-0 break-words">{text}</span>
            {done ? (
                <span className="inline-flex items-center gap-1 font-medium whitespace-nowrap text-green-700 dark:text-green-400">
                    <Check className="size-4" aria-hidden /> {t('Done')}
                </span>
            ) : (
                <span className="text-muted-foreground whitespace-nowrap">{note}</span>
            )}
        </li>
    );
}

function WeekItem({ week, number, training, color }: { week: Week; number: number; training: TrainingCard; color: string }) {
    const { mine, session, links, problems } = week;
    const hasDetails = !!session || !!problems;
    const summary = (
        <>
            <span
                style={week.isCurrent ? { backgroundColor: color, color: '#fff' } : undefined}
                className={cn(
                    'inline-flex size-7 shrink-0 items-center justify-center rounded-full text-sm font-semibold tabular-nums',
                    mine?.state === 'done' ? 'bg-green-100 text-green-900 dark:bg-green-950 dark:text-green-200' : 'bg-muted',
                )}
            >
                {number}
            </span>
            <span className="flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-1">
                <span className={cn('min-w-0 flex-1 basis-32 font-medium break-words', !week.isOpen && 'text-muted-foreground')}>
                    <span className="sr-only">{t('Week {n}', { n: number })}: </span>
                    <bdi>{week.title ?? t('Week {n}', { n: number })}</bdi>
                </span>
                <span className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                    {week.isCurrent && <span className="font-medium">{t('This week')}</span>}
                    {!week.isOpen ? (
                        <span className="text-muted-foreground inline-flex items-center gap-1">
                            <Lock className="size-4" aria-hidden /> {t('Opens: {date}', { date: formatDate(week.opens_at) })}
                        </span>
                    ) : mine ? (
                        <span className={cn('font-medium', mine.state === 'behind' && 'text-red-700 dark:text-red-400')}>
                            {t('Solved {n} of {total}', { n: mine.solved, total: mine.total })}
                        </span>
                    ) : (
                        <span className="text-muted-foreground">{t('Problems: {n}', { n: week.count })}</span>
                    )}
                    {typeof mine?.attended === 'boolean' &&
                        (mine.attended ? (
                            <span className="inline-flex items-center gap-1 text-green-700 dark:text-green-400">
                                <Check className="size-4" aria-hidden /> {t('Attended')}
                            </span>
                        ) : (
                            <span className="text-muted-foreground inline-flex items-center gap-1">
                                <X className="size-4" aria-hidden /> {t('Missed')}
                            </span>
                        ))}
                </span>
            </span>
        </>
    );
    const row = 'flex items-center gap-3 p-4';
    if (!hasDetails) return <li className={row}>{summary}</li>;

    return (
        <li>
            <details open={week.isCurrent} className="group">
                <summary className={cn(row, 'hover:bg-accent cursor-pointer list-none [&::-webkit-details-marker]:hidden')}>
                    {summary}
                    <ChevronDown className="text-muted-foreground size-4 shrink-0 transition-transform group-open:rotate-180" aria-hidden />
                </summary>
                <div className="grid gap-4 border-t p-4 text-sm">
                    {session && <SessionLine session={session} title={`${training.title}: ${weekName(number, week.title)}`} />}
                    {links && (links.slides_url || links.recording_url) && (
                        <p className="flex flex-wrap gap-4">
                            {links.slides_url && <OutsideLink href={links.slides_url}>{t('Slides')}</OutsideLink>}
                            {links.recording_url && <OutsideLink href={links.recording_url}>{t('Recording')}</OutsideLink>}
                        </p>
                    )}
                    {problems && problems.length === 0 && (
                        <p className="text-muted-foreground">{t('The coach has not added the problems of this week yet.')}</p>
                    )}
                    {!!problems?.length && (
                        <ol className="divide-y rounded-md border">
                            {problems.map((problem, index) => (
                                <li key={problem.problem_handle}>
                                    <Link
                                        href={`/problems/${problem.problem_handle}`}
                                        className="hover:bg-accent flex flex-wrap items-center gap-x-4 gap-y-2 p-3"
                                    >
                                        <Balloon index={index} full={!problem.mine || problem.mine.state === 'solved'} />
                                        <span className="sr-only">{letterOf(index)}</span>
                                        <span className="min-w-0 flex-1 basis-40 break-words">
                                            <bdi className="font-medium">{problem.title}</bdi>
                                            {problem.website && <span className="text-muted-foreground block text-xs">{problem.website}</span>}
                                        </span>
                                        {problem.difficulty && <DifficultyBadge difficulty={problem.difficulty} />}
                                        {problem.mine && (
                                            <span
                                                className={cn(
                                                    'text-end sm:min-w-28',
                                                    {
                                                        solved: 'text-green-700 dark:text-green-400',
                                                        tried: 'text-amber-700 dark:text-amber-400',
                                                        none: 'text-muted-foreground',
                                                    }[problem.mine.state],
                                                )}
                                            >
                                                {problemState(problem.mine)}
                                            </span>
                                        )}
                                    </Link>
                                </li>
                            ))}
                        </ol>
                    )}
                    {!week.isOpen && problems && (
                        <p className="text-muted-foreground text-xs">
                            {t('Students see this from {date}.', { date: formatDateTime(week.opens_at) })}
                        </p>
                    )}
                </div>
            </details>
        </li>
    );
}

const OutsideLink = ({ href, children }: { href: string; children: React.ReactNode }) => (
    <a href={href} target="_blank" rel="noopener noreferrer" className="font-medium underline underline-offset-4">
        {children}
    </a>
);
