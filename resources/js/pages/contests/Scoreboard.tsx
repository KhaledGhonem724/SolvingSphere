import { type Contest, LatestResults, type Row, ScoreTable } from '@/components/contest';
import { Button } from '@/components/ui/button';
import ContestLayout from '@/layouts/contest-layout';
import { t } from '@/lib/i18n';
import { Link, router } from '@inertiajs/react';
import { Eye, EyeOff, Presentation } from 'lucide-react';
import { useState } from 'react';

interface ScoreboardProps {
    contest: Contest;
    rows: Row[];
    /** A coach asked for the results that the others do not see */
    real: boolean;
}

export default function Scoreboard({ contest, rows, real }: ScoreboardProps) {
    const [level, setLevel] = useState<number | null>(null);
    const levels = Array.from(new Set(rows.map((row) => row.level).filter((value) => value !== null))).sort((a, b) => a - b);
    const shown = level === null ? rows : rows.filter((row) => row.level === level);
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
