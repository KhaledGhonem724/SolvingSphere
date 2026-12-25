import { GroupEvents, type GroupEventSummary } from '@/components/group-events';
import { levelName, type Session, SessionLine, type TrainingCard } from '@/components/training';
import { Button } from '@/components/ui/button';
import ManageLayout, { type ManagedCommunity } from '@/layouts/manage-layout';
import { formatDate, t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';

interface Week {
    id: number;
    title: string | null;
    opens_at: string;
    training: TrainingCard;
    session: Session | null;
}

interface OverviewProps {
    community: ManagedCommunity;
    members: number;
    /** The owner, the admins and the coaches */
    coaches: number;
    /** Sessions that ended, and nobody marked who came */
    unmarked: Week[];
    /** Weeks without problems that opened or open soon */
    unprepared: Week[];
    /** The next one, or the one of today */
    session: (Week & { students: number; canMark: boolean }) | null;
    events: GroupEventSummary[];
}

export default function ManageOverview({ community, members, coaches, unmarked, unprepared, session, events }: OverviewProps) {
    const inside = `/groups/${community.id}`;
    const weekUrl = (week: Week) => `${inside}/manage/trainings/${week.training.id}/weeks/${week.id}`;
    const about = (week: Week) => (week.title ? `${levelName(week.training)}, ${week.title}` : levelName(week.training));
    const todo = [
        ...(community.requests > 0
            ? [
                  {
                      text: t('Waiting for your answer: {n}', { n: community.requests }),
                      action: 'Review the requests',
                      href: `${inside}/manage/requests`,
                  },
              ]
            : []),
        ...unmarked.map((week) => ({
            text: t('Who came on {date}? {week}', { date: formatDate(week.session!.starts_at), week: about(week) }),
            action: 'Mark attendance',
            href: `${weekUrl(week)}/attendance`,
        })),
        ...unprepared.map((week) => ({
            text: t('The week of {date} has no problems: {week}', { date: formatDate(week.opens_at), week: about(week) }),
            action: 'Add problems',
            href: `${weekUrl(week)}/edit`,
        })),
    ];

    return (
        <ManageLayout community={community} title={t('Overview')}>
            <section className="grid gap-3">
                <h2 className="text-lg font-semibold">{t('Needs you')}</h2>
                {todo.length === 0 ? (
                    <p className="text-muted-foreground rounded-lg border p-4 text-sm">{t('Nothing is waiting for you.')}</p>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {todo.map((item) => (
                            <li key={item.href} className="flex flex-wrap items-center justify-between gap-3 p-4 text-sm">
                                <p className="min-w-0 flex-1 basis-60 font-medium break-words">{item.text}</p>
                                <Button asChild size="sm" variant="outline">
                                    <Link href={item.href} aria-label={`${t(item.action)}: ${item.text}`}>
                                        {t(item.action)}
                                    </Link>
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
            {session?.session && (
                <section className="flex flex-wrap items-center justify-between gap-4 rounded-lg border p-4 text-sm">
                    <div className="grid min-w-0 gap-1">
                        <h2 className="text-lg font-semibold">{t('Next session')}</h2>
                        <p className="font-medium break-words">{about(session)}</p>
                        <SessionLine session={session.session} title={about(session)} className="text-muted-foreground" />
                        <p className="text-muted-foreground">{t('Students: {n}', { n: session.students })}</p>
                    </div>
                    {session.canMark && session.students > 0 && (
                        <Button asChild>
                            <Link href={`${weekUrl(session)}/attendance`}>{t('Mark attendance')}</Link>
                        </Button>
                    )}
                </section>
            )}
            <p className="text-sm">
                {t('Members: {n}', { n: members })} · {t('Coaches and admins: {n}', { n: coaches })}
            </p>
            <section className="grid gap-3">
                <h2 className="text-lg font-semibold">{t('Running and coming')}</h2>
                <GroupEvents url={inside} events={events} isCoach />
            </section>
        </ManageLayout>
    );
}
