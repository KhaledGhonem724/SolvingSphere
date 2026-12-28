import { type Community, type CommunityEvent } from '@/components/community';
import { formatDateTime, formatLength, t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';

export type CommunityContest = Pick<CommunityEvent, 'id' | 'title' | 'starts_at' | 'ends_at' | 'state'> & {
    community: Pick<Community, 'name' | 'slug' | 'membership'>;
};

/** The next contests of communities. Who is not in one goes to its page first. */
export function CommunityContests({ contests }: { contests: CommunityContest[] }) {
    if (contests.length === 0) return null;

    return (
        <section className="grid grid-cols-1 gap-3">
            <h2 className="font-semibold">{t('Contests of the communities')}</h2>
            <div className="relative overflow-x-auto rounded-lg border">
                <table className="w-full text-sm">
                    <thead className="bg-muted">
                        <tr>
                            {['Contest', 'Community name', 'Starts', 'Length', 'Who can enter'].map((head) => (
                                <th key={head} scope="col" className="p-3 text-start font-medium whitespace-nowrap">
                                    {t(head)}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {contests.map((contest) => (
                            <tr key={contest.id} className="border-t">
                                <td className="p-3 font-medium">
                                    <bdi>{contest.title}</bdi>
                                </td>
                                <td className="p-3">
                                    <Link href={`/c/${contest.community.slug}`} className="underline underline-offset-4">
                                        <bdi>{contest.community.name}</bdi>
                                    </Link>
                                </td>
                                <td className="p-3 whitespace-nowrap">
                                    {contest.state === 'running' ? t('Running') : formatDateTime(contest.starts_at)}
                                </td>
                                <td className="p-3 whitespace-nowrap">{formatLength(contest.starts_at, contest.ends_at)}</td>
                                <td className="p-3">{contest.community.membership === 'open' ? t('Everyone, after joining') : t('Members only')}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </section>
    );
}
