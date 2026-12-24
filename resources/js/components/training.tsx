import { Balloon, letterOf } from '@/components/community';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { calendarLink } from '@/lib/dates';
import { formatDate, formatDateTime, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';

export type TrainingStatus = 'draft' | 'open' | 'coach' | 'closed';

export interface TrainingCard {
    id: number;
    level: number;
    title: string;
    status: TrainingStatus;
    /** Its page for students */
    url: string;
}

export interface TrainingOutline extends TrainingCard {
    weeks_count: number;
    topics: string[];
}

export interface Session {
    starts_at: string;
    ends_at: string;
    place: string | null;
}

/** locked: not open yet. behind: it is over and the student solved less than asked. */
export type WeekState = 'locked' | 'current' | 'done' | 'behind';
export type StudentState = 'finished' | 'ready' | 'behind' | null;

export interface MyProblem {
    state: 'none' | 'tried' | 'solved';
    /** Wrong tries, before it was solved when it is */
    wrong: number;
}

/** What I take now: from TrainingProgress::mine() */
export interface MyTraining extends TrainingCard {
    community: string;
    coach: string | null;
    state: StudentState;
    weeks: WeekState[];
    week: {
        number: number;
        title: string | null;
        problems: Array<MyProblem & { problem_handle: string; title: string; difficulty: string | null }>;
    } | null;
    /** When the first week opens, while none is open */
    opens_at: string | null;
    session: (Session & { number: number; title: string | null }) | null;
}

export const levelName = (training: Pick<TrainingCard, 'level' | 'title'>) => t('Level {n}: {title}', { n: training.level, title: training.title });
export const weekName = (number: number, title: string | null) =>
    title ? t('Week {n}: {title}', { n: number, title }) : t('Week {n}', { n: number });

export const TRAINING_STATUSES: Record<TrainingStatus, string> = {
    draft: 'Draft, only coaches see it',
    open: 'Open for enrollment',
    coach: 'A coach adds the students',
    closed: 'Enrollment closed',
};

export function StudentBadge({ state }: { state: StudentState }) {
    if (!state) return null;
    const [label, color] = {
        finished: ['Finished', 'bg-muted text-foreground'],
        ready: ['Ready to move up', 'bg-green-100 text-green-900 dark:bg-green-950 dark:text-green-200'],
        behind: ['Falling behind', 'bg-red-100 text-red-900 dark:bg-red-950 dark:text-red-200'],
    }[state];

    return <span className={cn('rounded px-2 py-0.5 text-xs font-medium whitespace-nowrap', color)}>{t(label)}</span>;
}

const WEEK_STATES: Record<WeekState, [label: string, color: string]> = {
    done: ['Done', 'bg-green-700 dark:bg-green-500'],
    current: ['Open now', 'bg-foreground'],
    behind: ['Not enough solved', 'bg-red-600 dark:bg-red-500'],
    locked: ['Not open yet', 'bg-muted-foreground/25'],
};

/** One piece for each week. */
export function WeekBar({ weeks }: { weeks: WeekState[] }) {
    return (
        <ol className="flex gap-1">
            {weeks.map((state, index) => {
                const label = `${t('Week {n}', { n: index + 1 })}: ${t(WEEK_STATES[state][0])}`;
                return (
                    <li key={index} title={label} className={cn('h-1.5 max-w-8 min-w-1 flex-1 rounded-full', WEEK_STATES[state][1])}>
                        <span className="sr-only">{label}</span>
                    </li>
                );
            })}
        </ol>
    );
}

export function SessionLine({ session, title, className }: { session: Session; title: string; className?: string }) {
    return (
        <p className={cn('flex flex-wrap gap-x-3 gap-y-1', className)}>
            <span>
                {formatDateTime(session.starts_at)}
                {session.place && (
                    <>
                        {' · '}
                        <bdi>{session.place}</bdi>
                    </>
                )}
            </span>
            {new Date(session.ends_at) > new Date() && (
                <a href={calendarLink({ ...session, title })} download="session.ics" className="font-medium underline underline-offset-4">
                    {t('Add to calendar')}
                </a>
            )}
        </p>
    );
}

/** What to do this week in one level: the sheet, the next session and how far I am. */
export function MyTrainingCard({ training, showCommunity }: { training: MyTraining; showCommunity?: boolean }) {
    const { week, session } = training;
    const solved = week?.problems.filter((problem) => problem.state === 'solved').length ?? 0;
    const left = week?.problems.map((problem, index) => ({ ...problem, index })).filter((problem) => problem.state !== 'solved') ?? [];

    return (
        <section className="grid gap-4 rounded-lg border p-4 sm:p-6">
            <header className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <h2 className="font-semibold break-words">
                        <Link href={training.url} className="hover:underline">
                            {levelName(training)}
                        </Link>
                    </h2>
                    {showCommunity && (
                        <p className="text-muted-foreground text-sm">
                            <bdi>{training.community}</bdi>
                        </p>
                    )}
                </div>
                <StudentBadge state={training.state} />
            </header>
            <WeekBar weeks={training.weeks} />

            {week ? (
                <div className="grid gap-3">
                    <p className="flex flex-wrap justify-between gap-2 text-sm">
                        <span className="font-medium">{weekName(week.number, week.title)}</span>
                        <span className="text-muted-foreground">{t('Solved {n} of {total}', { n: solved, total: week.problems.length })}</span>
                    </p>
                    {week.problems.length === 0 ? (
                        <p className="text-muted-foreground text-sm">{t('The coach has not added the problems of this week yet.')}</p>
                    ) : (
                        <ol className="flex flex-wrap gap-2" dir="ltr">
                            {week.problems.map((problem, index) => (
                                <li key={problem.problem_handle}>
                                    <Link
                                        href={`/problems/${problem.problem_handle}`}
                                        title={`${problem.title}: ${problemState(problem)}`}
                                        className="block rounded-full"
                                    >
                                        <Balloon index={index} full={problem.state === 'solved'} />
                                        <span className="sr-only">
                                            {letterOf(index)}: {problem.title}, {problemState(problem)}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ol>
                    )}
                    {left.length > 0 && (
                        <ul className="divide-y text-sm">
                            {left.slice(0, 3).map((problem) => (
                                <li key={problem.problem_handle} className="flex items-center justify-between gap-3 py-2">
                                    <span className="min-w-0 break-words">
                                        <span className="font-semibold">{letterOf(problem.index)}</span> <bdi>{problem.title}</bdi>
                                        {problem.state === 'tried' && <span className="text-muted-foreground"> · {problemState(problem)}</span>}
                                    </span>
                                    <Link
                                        href={`/problems/${problem.problem_handle}`}
                                        aria-label={`${t('Solve')} ${problem.title}`}
                                        className="font-medium underline underline-offset-4"
                                    >
                                        {t('Solve')}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            ) : (
                <p className="text-muted-foreground text-sm">
                    {training.opens_at
                        ? t('The first week opens on {date}.', { date: formatDate(training.opens_at) })
                        : t('This level has no weeks yet.')}
                </p>
            )}

            {session && (
                <div className="border-t pt-4 text-sm">
                    <h3 className="font-medium">
                        {t('Next session')}: {weekName(session.number, session.title)}
                    </h3>
                    <SessionLine
                        session={session}
                        title={`${training.title}: ${weekName(session.number, session.title)}`}
                        className="text-muted-foreground"
                    />
                </div>
            )}
        </section>
    );
}

export const problemState = ({ state, wrong }: MyProblem) =>
    state === 'solved' ? t('Solved') : state === 'tried' ? t('Wrong tries: {n}', { n: wrong }) : t('Not tried');

/** The levels of a community, for those who choose one. Without "canOpen" there is no page to go to yet. */
export function TrainingOutlines({
    trainings,
    canOpen,
}: {
    trainings: Array<TrainingOutline & { coach?: string | null; mine?: 'enrolled' | 'finished' | null }>;
    canOpen: boolean;
}) {
    return (
        <ul className="divide-y rounded-lg border">
            {trainings.map((training) => (
                <li key={training.id} className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 p-4 sm:p-6">
                    <div className="min-w-0 flex-1 basis-60">
                        <h3 className="flex flex-wrap items-center gap-2 font-semibold break-words">
                            {levelName(training)}
                            {training.mine && (
                                <Badge variant="secondary">{training.mine === 'finished' ? t('Finished') : t('You are enrolled')}</Badge>
                            )}
                        </h3>
                        <p className="text-muted-foreground mt-1 text-sm break-words">
                            {t('Weeks: {n}', { n: training.weeks_count })}
                            {training.topics.length > 0 && (
                                <>
                                    {' · '}
                                    <bdi>{training.topics.join(', ')}</bdi>
                                </>
                            )}
                            {training.coach && (
                                <>
                                    {' · '}
                                    {t('Coach')}: <bdi>{training.coach}</bdi>
                                </>
                            )}
                        </p>
                    </div>
                    <span
                        className={cn(
                            'text-sm',
                            training.status === 'open' ? 'font-medium text-green-700 dark:text-green-400' : 'text-muted-foreground',
                        )}
                    >
                        {t(TRAINING_STATUSES[training.status])}
                    </span>
                    {canOpen && (
                        <Button asChild size="sm" variant="outline">
                            <Link href={training.url} aria-label={`${t('Open')}: ${levelName(training)}`}>
                                {t('Open')}
                            </Link>
                        </Button>
                    )}
                </li>
            ))}
        </ul>
    );
}
