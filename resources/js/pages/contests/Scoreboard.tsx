import { type Contest, LatestResults, type Row, ScoreTable } from '@/components/contest';
import { SelectField } from '@/components/field';
import { Button } from '@/components/ui/button';
import ContestLayout from '@/layouts/contest-layout';
import { t } from '@/lib/i18n';
import { Link, router, usePage } from '@inertiajs/react';
import { Eye, EyeOff, Presentation } from 'lucide-react';
import { useState } from 'react';

interface ScoreboardProps {
    contest: Contest;
    rows: Row[];
    /** A coach asked for the results that the others do not see */
    real: boolean;
}

/** The teams of one community, with their places among themselves. */
function among(rows: Row[], community: number): Row[] {
    const teams = rows.filter((row) => row.community_id === community);

    return teams.map((row) => ({ ...row, rank: 1 + teams.findIndex((other) => other.solved === row.solved && other.penalty === row.penalty) }));
}

export default function Scoreboard({ contest, rows, real }: ScoreboardProps) {
    const [level, setLevel] = useState<number | null>(null);
    const levels = Array.from(new Set(rows.map((row) => row.level).filter((value) => value !== null))).sort((a, b) => a - b);
    const asked = Number(new URLSearchParams(usePage().url.split('?')[1]).get('community'));
    const [community, setCommunity] = useState<number | null>(asked || null);
    const names = new Map(rows.filter((row) => row.community_id !== null).map((row) => [row.community_id!, row.community!]));
    const shown = community !== null ? among(rows, community) : level === null ? rows : rows.filter((row) => row.level === level);
    const publish = () => confirm(t('Show the final results to everybody now? This cannot be taken back.')) && router.post(`${contest.url}/reveal`);

    return (
        <ContestLayout contest={contest} title={t('Scoreboard')} updates={['rows']} every={15}>
            <div className="grid grid-cols-1 gap-5 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    {levels.length > 1 ? (
                        <div role="group" aria-label={t('Level')} className="flex flex-wrap gap-1">
                            {[null, ...levels].map((value) => (
                                <Button
                                    key={value ?? 'all'}
                                    size="sm"
                                    variant={value === level ? 'default' : 'outline'}
                                    aria-pressed={value === level}
                                    onClick={() => setLevel(value)}
                                >
                                    {value !== null ? t('Level {n}', { n: value }) : contest.for_teams ? t('All teams') : t('Everybody')}
                                </Button>
                            ))}
                        </div>
                    ) : names.size > 1 || community !== null ? (
                        <SelectField
                            label={t('Community')}
                            className="w-full max-w-64"
                            value={community ?? ''}
                            options={[
                                { value: '', label: t('All communities') },
                                ...Array.from(names, ([value, label]) => ({ value, label })).sort((a, b) => a.label.localeCompare(b.label)),
                            ]}
                            onChange={(value) => setCommunity(Number(value) || null)}
                        />
                    ) : (
                        <span />
                    )}
                    <div className="flex flex-wrap gap-2">
                        {contest.isCoach && contest.frozen && (
                            <Button asChild variant="outline" size="sm">
                                <Link href={real ? `${contest.url}/scoreboard` : `${contest.url}/scoreboard?real=1`} preserveScroll>
                                    {real ? <EyeOff /> : <Eye />}
                                    {real ? t('What everybody sees') : t('The real order (coaches only)')}
                                </Link>
                            </Button>
                        )}
                        <Button asChild variant="outline" size="sm">
                            <a href={`${contest.url}/screen`} target="_blank" rel="noopener">
                                <Presentation /> {t('Projector view')}
                            </a>
                        </Button>
                    </div>
                </div>

                {contest.isCoach && contest.frozen && contest.state === 'ended' && (
                    <section className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-4">
                        <p className="max-w-prose text-sm">
                            {t(
                                'Show the hidden results one by one on the projector, or to everybody at once. After three days everybody sees them anyway.',
                            )}
                        </p>
                        <div className="flex flex-wrap gap-2">
                            <Button asChild size="sm">
                                <a href={`${contest.url}/screen`} target="_blank" rel="noopener">
                                    {t('Show them one by one')}
                                </a>
                            </Button>
                            <Button size="sm" variant="outline" onClick={publish}>
                                {t('Show the results to everybody')}
                            </Button>
                        </div>
                    </section>
                )}
                {real && (
                    <p
                        role="note"
                        className="rounded-lg border border-amber-600/40 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100"
                    >
                        {t('Only coaches see this page. Do not show it on a screen.')}
                    </p>
                )}

                {rows.length === 0 ? (
                    <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">
                        {contest.state === 'upcoming'
                            ? t('The scoreboard opens when the contest starts.')
                            : contest.for_teams
                              ? t('No team is in this contest yet.')
                              : t('Nobody has tried a problem yet.')}
                    </p>
                ) : (
                    <>
                        <ScoreTable contest={contest} rows={shown} all={rows} />
                        <ul className="text-muted-foreground flex flex-wrap gap-x-6 gap-y-1 text-xs">
                            <li>{t('A balloon with a number: solved, and after how many minutes')}</li>
                            <li>
                                <bdi dir="ltr">+n</bdi> {t('wrong tries before it was solved')}
                            </li>
                            <li>
                                <bdi dir="ltr">-n</bdi> {t('wrong tries, not solved')}
                            </li>
                            {contest.frozen && !real && (
                                <li>
                                    <bdi dir="ltr">?</bdi> {t('sent after the freeze')}
                                </li>
                            )}
                            <li>{t('Penalty: the minutes, and 20 more for each wrong try before a solution')}</li>
                        </ul>
                        <section className="rounded-lg border p-4">
                            <h2 className="mb-1 font-semibold">{t('Latest results')}</h2>
                            <LatestResults rows={rows} count={6} />
                            {rows.every((row) => row.solved === 0) && <p className="text-muted-foreground text-sm">{t('Nothing is solved yet.')}</p>}
                        </section>
                    </>
                )}
            </div>
        </ContestLayout>
    );
}
