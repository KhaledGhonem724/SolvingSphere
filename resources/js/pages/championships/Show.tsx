import { ROUND, type Round, type Stage, StageBadge } from '@/components/championship';
import { People } from '@/components/contest';
import { Markdown } from '@/components/markdown';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { StateBadge } from '@/layouts/contest-layout';
import PublicLayout from '@/layouts/public-layout';
import { formatDateTime, formatLength, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { CircleAlert, Trophy } from 'lucide-react';

type Seat = 'community' | 'wildcard';

interface Event {
    url: string;
    state: 'upcoming' | 'running' | 'ended';
    starts_at: string;
    ends_at: string;
    freezes_at: string | null;
    teams: number;
}

interface Team {
    key: string;
    name: string;
    solved: number;
    penalty: number;
    /** How it goes to the final, or would go now */
    seat: Seat | null;
    declined: boolean;
}

interface ShowProps {
    championship: {
        id: number;
        title: string;
        url: string;
        html: string;
        stage: Stage;
        places: number;
        wildcards: number;
        /** The teams of the final are chosen */
        isSettled: boolean;
        isStaff: boolean;
    };
    rounds: Record<Round, Event>;
    /** How many have a team in the qualifier */
    communities: number;
    mine: { name: string; declined: boolean; qualified: boolean } | null;
    /** Empty for visitors, and before the qualifier starts. My communities come first */
    standings: Array<{ id: number; name: string | null; isMine: boolean; count: number; teams: Team[] }>;
    isFrozen: boolean;
    finalists: Array<{ id: number; name: string; seat: Seat | null; players: string[]; community: string | null }>;
    winners: Array<{ key: string; rank: number; name: string; community: string | null; people: string[]; solved: number; penalty: number }>;
    missing: Array<keyof typeof MISSING>;
}

/** What the staff still has to do, and where. */
const MISSING = {
    qualifier_problems: { text: 'The qualifier has no problems yet.', where: 'edit' },
    final_problems: { text: 'The final has no problems yet.', where: 'edit' },
    final_known: { text: 'A problem of the final is not secret any more. Choose another one.', where: 'edit' },
    final_elsewhere: { text: 'A problem of the final is in another contest too.', where: 'edit' },
    final_review: { text: 'A problem of the final is not ready: its check or one of the two approvals is missing.', where: 'edit' },
    final_insiders: { text: 'Somebody who prepared a problem of the final plays in it. That problem does not count for their team.', where: 'edit' },
    reveal: { text: 'The last results of the qualifier are hidden. Show them, and the teams enter the final by themselves.', where: 'qualifier' },
    reveal_final: { text: 'The last results of the final are hidden.', where: 'final' },
} as const;

const SEAT: Record<Seat, string> = { community: 'From the community', wildcard: 'Extra place' };

export default function ChampionshipPage({ championship, rounds, communities, mine, standings, isFrozen, finalists, winners, missing }: ShowProps) {
    const user = usePage().props.auth.user;
    const { title, url, stage, places, wildcards, isSettled, isStaff } = championship;

    return (
        <PublicLayout
            breadcrumbs={[
                { title: t('Contests'), href: '/contests' },
                { title, href: url },
            ]}
        >
            <Head title={title} />
            <div className="mx-auto flex w-full max-w-7xl flex-col gap-8 px-4 py-6 sm:px-6">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0">
                        <h1 className="flex flex-wrap items-center gap-3 text-2xl font-bold break-words">
                            <bdi>{title}</bdi>
                            <StageBadge stage={stage} />
                        </h1>
                        <p className="text-muted-foreground mt-1 max-w-prose text-sm">
                            {[
                                t('The first {n} teams of each community go to the final, if they solved a problem.', { n: places }),
                                wildcards > 0 && t('The best {n} of the others go too, from all communities together.', { n: wildcards }),
                            ]
                                .filter(Boolean)
                                .join(' ')}
                        </p>
                    </div>
                    {isStaff && (
                        <div className="flex gap-2">
                            <Button asChild variant="outline" size="sm">
                                <Link href={`${url}/edit`}>{t('Edit')}</Link>
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    confirm(t('Delete this championship with both contests and their results? Solutions are kept.')) &&
                                    router.delete(url)
                                }
                            >
                                {t('Delete')}
                            </Button>
                        </div>
                    )}
                </header>

                {missing.length > 0 && (
                    <section className="grid gap-2 rounded-lg border border-amber-600/40 bg-amber-50 p-4 text-sm text-amber-950 dark:bg-amber-950 dark:text-amber-100">
                        <h2 className="font-semibold">{t('Still to do (only the staff sees this)')}</h2>
                        <ul className="grid gap-2">
                            {missing.map((key) => (
                                <li key={key} className="flex items-start gap-2">
                                    <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden />
                                    <Link
                                        href={MISSING[key].where === 'edit' ? `${url}/edit` : `${rounds[MISSING[key].where as Round].url}/scoreboard`}
                                        className="underline underline-offset-4"
                                    >
                                        {t(MISSING[key].text)}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {mine && (
                    <p className="flex items-center gap-3 rounded-lg border p-4 text-sm">
                        <Trophy className="text-primary size-5 shrink-0" aria-hidden />
                        <span>
                            <span className="font-semibold">
                                {t('Your team')}: <bdi>{mine.name}</bdi>
                            </span>
                            {' · '}
                            {mine.qualified
                                ? t('You are in the final.')
                                : mine.declined
                                  ? t('You gave your place in the final to the next team.')
                                  : isSettled
                                    ? t('You did not reach the final this time.')
                                    : t('You are in the qualifier.')}
                        </span>
                    </p>
                )}

                <div className="grid gap-4 md:grid-cols-2">
                    <RoundCard round="qualifier" event={rounds.qualifier} canEnter={!mine} communities={communities} />
                    <RoundCard round="final" event={rounds.final} waits={!isSettled} />
                </div>

                {championship.html && <Markdown html={championship.html} className="max-w-3xl" />}

                {winners.length > 0 && (
                    <section className="grid gap-3">
                        <h2 className="text-lg font-semibold">{t('Winners')}</h2>
                        <ol className="grid gap-3 sm:grid-cols-3">
                            {winners.map((row) => (
                                <li key={row.key} className="grid content-start gap-1 rounded-lg border p-4">
                                    <span className="text-muted-foreground flex items-center gap-2 text-sm">
                                        <Trophy
                                            className={cn(
                                                'size-5',
                                                { 1: 'text-amber-500', 2: 'text-slate-400', 3: 'text-orange-700 dark:text-orange-500' }[row.rank],
                                            )}
                                            aria-hidden
                                        />
                                        {t('Place {n}', { n: row.rank })}
                                    </span>
                                    <span className="font-semibold break-words">
                                        <bdi>{row.name}</bdi>
                                    </span>
                                    <span className="text-muted-foreground text-sm">
                                        {row.community && (
                                            <>
                                                <bdi>{row.community}</bdi>
                                                {' · '}
                                            </>
                                        )}
                                        <People names={row.people} />
                                    </span>
                                    <span className="text-sm">{`${t('Solved: {n}', { n: row.solved })} · ${t('Penalty')}: ${row.penalty}`}</span>
                                </li>
                            ))}
                        </ol>
                    </section>
                )}

                {finalists.length > 0 && (
                    <section className="grid grid-cols-1 gap-3">
                        <h2 className="text-lg font-semibold">{t('In the final: {n}', { n: finalists.length })}</h2>
                        <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {finalists.map((row) => (
                                <li key={row.id} className="grid content-start gap-1 rounded-lg border p-4">
                                    <span className="flex flex-wrap items-center justify-between gap-2">
                                        <bdi className="min-w-0 font-semibold break-words">{row.name}</bdi>
                                        {row.seat && <Badge variant={row.seat === 'community' ? 'secondary' : 'outline'}>{t(SEAT[row.seat])}</Badge>}
                                    </span>
                                    {row.community && (
                                        <span className="text-sm">
                                            <bdi>{row.community}</bdi>
                                        </span>
                                    )}
                                    <span className="text-muted-foreground text-xs">
                                        <People names={row.players} />
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {standings.length > 0 && (
                    <section className="grid grid-cols-1 gap-3">
                        <div>
                            <h2 className="text-lg font-semibold">{t('The qualifier in each community')}</h2>
                            {!isSettled && (
                                <p className="text-muted-foreground mt-1 text-sm">
                                    {isFrozen
                                        ? t('As it was at the freeze. The marks show who would go to the final now.')
                                        : t('The marks show who would go to the final now.')}
                                </p>
                            )}
                        </div>
                        <div className="grid items-start gap-4 lg:grid-cols-2">
                            {standings.map((community) => (
                                <Standing key={community.id} community={community} isSettled={isSettled} url={rounds.qualifier.url} />
                            ))}
                        </div>
                    </section>
                )}
                {!user && stage !== 'open' && (
                    <p className="text-muted-foreground text-sm">
                        <Link href="/login" className="underline underline-offset-4">
                            {t('Sign in to see the teams and the results.')}
                        </Link>
                    </p>
                )}
            </div>
        </PublicLayout>
    );
}

interface RoundCardProps {
    round: Round;
    event: Event;
    /** I have no team in it */
    canEnter?: boolean;
    communities?: number;
    /** Nobody knows yet who plays */
    waits?: boolean;
}

function RoundCard({ round, event, canEnter = false, communities, waits = false }: RoundCardProps) {
    const user = usePage().props.auth.user;
    const facts: Array<[string, string]> = [
        [t('Start'), formatDateTime(event.starts_at)],
        [t('Length'), formatLength(event.starts_at, event.ends_at)],
        ...(communities !== undefined ? [[t('Communities'), String(communities)] as [string, string]] : []),
        [t('Teams'), waits ? t('Known after the qualifier') : String(event.teams)],
    ];

    return (
        <section className="grid content-start gap-4 rounded-lg border p-4">
            <h2 className="flex flex-wrap items-center gap-3 text-lg font-semibold">
                {t(ROUND[round])}
                <StateBadge state={event.state} />
            </h2>
            <dl className="grid gap-2 text-sm">
                {facts.map(([name, value]) => (
                    <div key={name} className="flex flex-wrap justify-between gap-x-4">
                        <dt className="text-muted-foreground">{name}</dt>
                        <dd className="font-medium">{value}</dd>
                    </div>
                ))}
            </dl>
            <div className="flex flex-wrap gap-2">
                <Button asChild size="sm" variant={canEnter && event.state === 'upcoming' ? 'default' : 'outline'}>
                    <Link href={event.url}>
                        {canEnter && event.state === 'upcoming'
                            ? t('Enter your team')
                            : round === 'qualifier'
                              ? t('Open the qualifier')
                              : t('Open the final')}
                    </Link>
                </Button>
                {user && event.state !== 'upcoming' && (
                    <Button asChild size="sm" variant="outline">
                        <Link href={`${event.url}/scoreboard`}>{t('Scoreboard')}</Link>
                    </Button>
                )}
            </div>
        </section>
    );
}

function Standing({ community, isSettled, url }: { community: ShowProps['standings'][number]; isSettled: boolean; url: string }) {
    const name = community.name ?? t('Communities that are not public');

    return (
        <section className="rounded-lg border">
            <h3 className="flex flex-wrap items-center gap-2 border-b px-4 py-3 font-semibold">
                <bdi className="min-w-0 break-words">{name}</bdi>
                {community.isMine && <Badge variant="secondary">{t('Your community')}</Badge>}
            </h3>
            <ol className="divide-y text-sm">
                {community.teams.map((team) => (
                    <li key={team.key} className={cn('flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-2.5', team.seat && 'bg-accent/60')}>
                        <span className={cn('min-w-0 flex-1 basis-32 break-words', team.seat && 'font-semibold')}>
                            <bdi>{team.name}</bdi>
                        </span>
                        {team.seat && (
                            <Badge variant={isSettled ? 'default' : 'outline'}>
                                {team.seat === 'wildcard' ? t('Extra place') : isSettled ? t('In the final') : t('Would go')}
                            </Badge>
                        )}
                        {team.declined && <Badge variant="outline">{t('Gave the place up')}</Badge>}
                        <span className="text-muted-foreground tabular-nums">
                            {`${t('Solved: {n}', { n: team.solved })} · ${t('Penalty')}: ${team.penalty}`}
                        </span>
                    </li>
                ))}
            </ol>
            {community.count > community.teams.length && community.name && (
                <p className="border-t px-4 py-2 text-sm">
                    <Link href={`${url}/scoreboard?community=${community.id}`} className="underline underline-offset-4">
                        {t('All {n} teams', { n: community.count })}
                    </Link>
                </p>
            )}
        </section>
    );
}
