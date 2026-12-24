import { GroupEvents, type GroupEventSummary } from '@/components/group-events';
import { Button } from '@/components/ui/button';
import ManageLayout, { type ManagedCommunity } from '@/layouts/manage-layout';
import { t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';

interface OverviewProps {
    community: ManagedCommunity;
    members: number;
    /** The owner, the admins and the coaches */
    coaches: number;
    events: GroupEventSummary[];
}

export default function ManageOverview({ community, members, coaches, events }: OverviewProps) {
    const inside = `/groups/${community.id}`;

    return (
        <ManageLayout community={community} title={t('Overview')}>
            <section className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-4">
                <p className="text-sm font-medium">
                    {community.requests > 0 ? t('Waiting for your answer: {n}', { n: community.requests }) : t('No join requests are waiting.')}
                </p>
                {community.requests > 0 && (
                    <Button asChild size="sm">
                        <Link href={`${inside}/manage/requests`}>{t('Review the requests')}</Link>
                    </Button>
                )}
            </section>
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
