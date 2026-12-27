import { type ChampionshipRow, Championships } from '@/components/championship';
import { type CommunityContest, CommunityContests } from '@/components/community-contests';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { StateBadge } from '@/layouts/contest-layout';
import PublicLayout from '@/layouts/public-layout';
import { formatDateTime, formatLength, t } from '@/lib/i18n';
import { type Paginated } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';

interface Row {
    id: number;
    title: string;
    url: string;
    starts_at: string;
    ends_at: string;
    state: 'upcoming' | 'running' | 'ended';
    for_teams: boolean;
    /** Teams, or people in a contest that each plays alone */
    entries_count: number;
    problems_count: number;
    /** I am in it */
    plays: boolean;
}

interface IndexProps {
    /** Running and coming */
    ahead: Row[];
    championships: ChampionshipRow[];
    /** What I was asked to try before the others */
    trials: Array<{ id: number; title: string; starts_at: string; state: string }>;
    ended: Paginated<Row>;
    communities: CommunityContest[];
}

export default function ContestsIndex({ championships, trials, ahead, ended, communities }: IndexProps) {
    const canCreate = usePage().props.auth.authorities.includes('manage_contests');
    const about = t('Everybody can enter these contests: alone, with a team of a community, or with friends.');

    return (
        <PublicLayout breadcrumbs={[{ title: t('Contests'), href: '/contests' }]}>
            <Head title={t('Contests')}>
                <meta name="description" content={about} />
            </Head>
            <div className="mx-auto flex w-full max-w-7xl flex-col gap-8 px-4 py-6 sm:px-6">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold">{t('Contests')}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">{about}</p>
                    </div>
                    {canCreate && (
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <Link href="/championships/create">{t('New championship')}</Link>
                            </Button>
                            <Button asChild>
                                <Link href="/contests/create">{t('New contest')}</Link>
                            </Button>
                        </div>
                    )}
                </header>

                {trials.map((trial) => (
                    <p key={trial.id} className="flex flex-wrap items-center justify-between gap-x-4 gap-y-3 rounded-lg border p-4 text-sm">
                        <span className="min-w-0 flex-1 basis-60">
                            <span className="block font-semibold break-words">
                                {t('Secret trial')}: <bdi>{trial.title}</bdi>
                            </span>
                            <span className="text-muted-foreground">{t('Open until {time}', { time: formatDateTime(trial.starts_at) })}</span>
                        </span>
                        <Button asChild size="sm" variant={trial.state === 'over' ? 'outline' : 'default'}>
                            <Link href={`/trials/${trial.id}`}>{t('Open the trial')}</Link>
                        </Button>
                    </p>
                ))}
                <Championships rows={championships} />

                <section className="grid grid-cols-1 gap-3">
                    <h2 className="font-semibold">{t('Now and next')}</h2>
                    {ahead.length === 0 ? (
                        <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">{t('No contest is planned yet.')}</p>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {ahead.map((row) => (
                                <ContestRow key={row.id} row={row} />
                            ))}
                        </ul>
                    )}
                </section>

                <CommunityContests contests={communities} />

                {ended.data.length > 0 && (
                    <section className="grid grid-cols-1 gap-3">
                        <h2 className="font-semibold">{t('Earlier contests')}</h2>
                        <ul className="divide-y rounded-lg border">
                            {ended.data.map((row) => (
                                <ContestRow key={row.id} row={row} />
                            ))}
                        </ul>
                        <Pagination page={ended} />
                    </section>
                )}
            </div>
        </PublicLayout>
    );
}

function ContestRow({ row }: { row: Row }) {
    const { state, for_teams } = row;
    const facts = [
        formatDateTime(row.starts_at),
        formatLength(row.starts_at, row.ends_at),
        for_teams ? t('Teams of three') : t('Each on their own'),
        t('Problems: {n}', { n: row.problems_count }),
        for_teams ? t('Teams: {n}', { n: row.entries_count }) : t('Registered: {n}', { n: row.entries_count }),
    ];

    return (
        <li className="flex flex-wrap items-center gap-x-4 gap-y-3 p-4">
            <div className="min-w-0 flex-1 basis-60">
                <p className="flex flex-wrap items-center gap-2">
                    <Link href={row.url} className="font-semibold break-words hover:underline">
                        <bdi>{row.title}</bdi>
                    </Link>
                    {state !== 'ended' && <StateBadge state={state} />}
                    {row.plays && <Badge variant="secondary">{state === 'ended' ? t('You took part') : t('Registered')}</Badge>}
                </p>
                <p className="text-muted-foreground mt-0.5 text-sm">{facts.join(' · ')}</p>
            </div>
            <Button asChild size="sm" variant={state === 'ended' || row.plays ? 'outline' : 'default'}>
                <Link href={row.url} aria-label={`${state === 'ended' || row.plays ? t('Open') : t('Register for the contest')}: ${row.title}`}>
                    {state === 'ended' || row.plays ? t('Open') : t('Register for the contest')}
                </Link>
            </Button>
        </li>
    );
}
