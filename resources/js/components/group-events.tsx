import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Link, usePage } from '@inertiajs/react';

export interface GroupEventSummary {
    id: number;
    type: 'assignment' | 'contest';
    title: string;
    starts_at: string;
    ends_at: string;
    state: 'upcoming' | 'running' | 'ended';
    problems_count: number;
}

export interface RankingRow {
    rank: number;
    user_handle: string;
    name: string;
    problems: number;
    arena: number;
    total: number;
}

const STATES = { upcoming: 'Not started', running: 'Running', ended: 'Ended' };
export const EVENT_TYPES = { assignment: 'Assignment', contest: 'Contest' };

export function EventBadges({ type, state }: Pick<GroupEventSummary, 'type' | 'state'>) {
    return (
        <span className="flex flex-wrap gap-1">
            <Badge variant="secondary">{t(EVENT_TYPES[type])}</Badge>
            <Badge variant={state === 'running' ? 'default' : 'outline'}>{t(STATES[state])}</Badge>
        </span>
    );
}

/** When it starts or ends, whichever comes next. */
export const eventTime = ({ type, state, starts_at, ends_at }: Pick<GroupEventSummary, 'type' | 'state' | 'starts_at' | 'ends_at'>) => {
    if (state === 'upcoming') return t('Starts: {date}', { date: formatDateTime(starts_at) });
    if (state === 'ended') return t('Ended: {date}', { date: formatDateTime(ends_at) });
    return type === 'assignment' ? t('Due: {date}', { date: formatDateTime(ends_at) }) : t('Ends: {date}', { date: formatDateTime(ends_at) });
};

export function GroupEvents({ url, events, isCoach }: { url: string; events: GroupEventSummary[]; isCoach: boolean }) {
    return (
        <div className="grid w-full max-w-3xl grid-cols-1 gap-4">
            {isCoach && (
                <div className="flex flex-wrap gap-2">
                    <Button asChild>
                        <Link href={`${url}/events/create?type=assignment`}>{t('New assignment')}</Link>
                    </Button>
                    <Button asChild variant="outline">
                        <Link href={`${url}/events/create?type=contest`}>{t('New contest')}</Link>
                    </Button>
                </div>
            )}
            {events.length === 0 ? (
                <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">{t('No assignments or contests yet.')}</p>
            ) : (
                <ul className="divide-y rounded-lg border">
                    {events.map((event) => (
                        <li key={event.id}>
                            <Link
                                href={`${url}/events/${event.id}`}
                                className="hover:bg-accent flex flex-wrap items-center justify-between gap-2 p-4"
                            >
                                <span className="min-w-0">
                                    <bdi className="block font-medium break-words">{event.title}</bdi>
                                    <span className="text-muted-foreground text-xs">
                                        {eventTime(event)} · {t('Problems: {n}', { n: event.problems_count })}
                                    </span>
                                </span>
                                <EventBadges {...event} />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

const PERIODS = { week: 'Last 7 days', month: 'Last month', all: 'All time' };

export function GroupRanking({ url, rows, period }: { url: string; rows: RankingRow[]; period: keyof typeof PERIODS }) {
    const myHandle = usePage().props.auth.user.user_handle;

    return (
        <div className="grid w-full max-w-3xl grid-cols-1 gap-4">
            <nav aria-label={t('Period')} className="flex flex-wrap gap-2">
                {Object.entries(PERIODS).map(([value, label]) => (
                    <Button key={value} asChild size="sm" variant={value === period ? 'secondary' : 'ghost'}>
                        <Link href={`${url}?tab=ranking&period=${value}`} preserveScroll aria-current={value === period ? 'true' : undefined}>
                            {t(label)}
                        </Link>
                    </Button>
                ))}
            </nav>
            <div className="relative overflow-x-auto rounded-lg border">
                <table className="w-full text-sm">
                    <thead className="bg-muted text-start">
                        <tr>
                            {['#', 'Name', 'Problems', 'AI Arena', 'Total'].map((head) => (
                                <th key={head} scope="col" className="p-3 text-start font-medium">
                                    {t(head)}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => (
                            <tr key={row.user_handle} className={cn('border-t', row.user_handle === myHandle && 'bg-accent font-medium')}>
                                <td className="p-3 tabular-nums">{row.rank}</td>
                                <td className="p-3">
                                    <bdi>{row.name}</bdi>
                                </td>
                                <td className="p-3 tabular-nums">{row.problems}</td>
                                <td className="p-3 tabular-nums">{row.arena}</td>
                                <td className="p-3 font-semibold tabular-nums">{row.total}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <p className="text-muted-foreground text-xs">{t('Each problem counts once, on the day it was first solved.')}</p>
        </div>
    );
}
