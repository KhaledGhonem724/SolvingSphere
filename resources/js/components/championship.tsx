import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime, t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';

export type Round = 'qualifier' | 'final';
export type Stage = 'open' | 'qualifier' | 'results' | 'final_ahead' | 'final' | 'ended';

export const ROUND: Record<Round, string> = { qualifier: 'Qualifier', final: 'Final' };

const STAGE: Record<Stage, string> = {
    open: 'Teams can enter',
    qualifier: 'The qualifier is running',
    results: 'Waiting for the results of the qualifier',
    final_ahead: 'The teams of the final are known',
    final: 'The final is running',
    ended: 'Ended',
};

export const StageBadge = ({ stage }: { stage: Stage }) => (
    <Badge variant={stage === 'qualifier' || stage === 'final' ? 'destructive' : stage === 'open' ? 'default' : 'outline'}>{t(STAGE[stage])}</Badge>
);

export interface ChampionshipRow {
    id: number;
    title: string;
    url: string;
    stage: Stage;
    teams: number;
    qualifier_at: string;
    final_at: string;
}

/** On the page of all contests. */
export function Championships({ rows }: { rows: ChampionshipRow[] }) {
    if (rows.length === 0) return null;

    return (
        <section className="grid grid-cols-1 gap-3">
            <h2 className="font-semibold">{t('Championships of the communities')}</h2>
            <ul className="divide-y rounded-lg border">
                {rows.map((row) => (
                    <li key={row.id} className="flex flex-wrap items-center gap-x-4 gap-y-3 p-4">
                        <div className="min-w-0 flex-1 basis-60">
                            <p className="flex flex-wrap items-center gap-2">
                                <Link href={row.url} className="font-semibold break-words hover:underline">
                                    <bdi>{row.title}</bdi>
                                </Link>
                                <StageBadge stage={row.stage} />
                            </p>
                            <p className="text-muted-foreground mt-0.5 text-sm">
                                {[
                                    `${t('Qualifier')}: ${formatDateTime(row.qualifier_at)}`,
                                    `${t('Final')}: ${formatDateTime(row.final_at)}`,
                                    t('Teams: {n}', { n: row.teams }),
                                ].join(' · ')}
                            </p>
                        </div>
                        <Button asChild size="sm" variant={row.stage === 'open' ? 'default' : 'outline'}>
                            <Link href={row.url} aria-label={`${t('Open')}: ${row.title}`}>
                                {t('Open')}
                            </Link>
                        </Button>
                    </li>
                ))}
            </ul>
        </section>
    );
}

export interface ChampionshipNotice {
    id: number;
    title: string;
    url: string;
    starts_at: string;
    state: 'upcoming' | 'running' | 'ended';
    /** Teams of this community that are in */
    entries_count: number;
}

/** In a community: where its captains find it. */
export function ChampionshipNotices({ rows }: { rows: ChampionshipNotice[] }) {
    return rows.map((row) => (
        <p key={row.id} className="flex max-w-3xl flex-wrap items-center justify-between gap-x-4 gap-y-3 rounded-lg border p-4 text-sm">
            <span className="min-w-0 flex-1 basis-60">
                <span className="block font-semibold break-words">
                    <bdi>{row.title}</bdi>
                </span>
                <span className="text-muted-foreground">
                    {[
                        row.state === 'upcoming' && `${t('Qualifier')}: ${formatDateTime(row.starts_at)}`,
                        t('Teams of this community in it: {n}', { n: row.entries_count }),
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                </span>
            </span>
            <Button asChild size="sm" variant="outline">
                <Link href={row.url}>{row.state === 'ended' ? t('Results') : t('Open the championship')}</Link>
            </Button>
        </p>
    ));
}
