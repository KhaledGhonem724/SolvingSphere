import { type Contest, People } from '@/components/contest';
import { type Choice, ContestFacts, ContestProblems, ContestTools } from '@/components/contest-page';
import { ContestRegistration, type MyEntry } from '@/components/contest-registration';
import { Markdown } from '@/components/markdown';
import { Button } from '@/components/ui/button';
import ContestLayout from '@/layouts/contest-layout';
import { t } from '@/lib/i18n';
import { Link, router, usePage } from '@inertiajs/react';

interface OpenProps {
    contest: Contest;
    html: string;
    /** Teams, or people in a contest that each plays alone */
    count: number;
    /** The last ones that came. Empty for visitors */
    entries: Array<{ id: number; name: string; players: string[]; community: string | null }>;
    entry: MyEntry | null;
    choices: Choice[];
}

/** A contest of the whole site. Visitors see it too. */
export default function OpenContest({ contest, html, count, entries, entry, choices }: OpenProps) {
    const user = usePage().props.auth.user;
    const { url, state, for_teams, isCoach } = contest;
    const remove = (id: number) => confirm(t('Take it out of the contest?')) && router.delete(`${url}/entry/${id}`, { preserveScroll: true });

    return (
        <ContestLayout contest={contest} title={t('Problems')}>
            <div className="grid grid-cols-1 items-start gap-6 p-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="grid grid-cols-1 gap-6">
                    <ContestRegistration contest={contest} entry={entry} choices={choices} />
                    {state === 'ended' && user && (
                        <Button asChild className="justify-self-start">
                            <Link href={`${url}/scoreboard`}>{t('See the scoreboard')}</Link>
                        </Button>
                    )}
                    {html && <Markdown html={html} className="max-w-3xl" />}
                    <ContestProblems contest={contest} />
                </div>

                <aside className="grid grid-cols-1 gap-4">
                    <ContestFacts contest={contest} />
                    <section className="grid gap-2 rounded-lg border p-4">
                        <h2 className="font-semibold">
                            {for_teams ? t('Teams in the contest: {n}', { n: count }) : t('Registered: {n}', { n: count })}
                        </h2>
                        {entries.length > 0 && (
                            <ul className="max-h-96 divide-y overflow-y-auto text-sm">
                                {entries.map((row) => (
                                    <li key={row.id} className="flex items-center justify-between gap-3 py-2">
                                        <span className="min-w-0">
                                            <span className="block font-medium break-words">
                                                <bdi>{row.name}</bdi>
                                            </span>
                                            {for_teams && (
                                                <span className="text-muted-foreground text-xs">
                                                    {row.community && (
                                                        <>
                                                            <bdi>{row.community}</bdi>
                                                            {' · '}
                                                        </>
                                                    )}
                                                    <People names={row.players} />
                                                </span>
                                            )}
                                        </span>
                                        {isCoach && state !== 'ended' && (
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                aria-label={`${t('Take out')}: ${row.name}`}
                                                onClick={() => remove(row.id)}
                                            >
                                                {t('Take out')}
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                        {user && count > entries.length && (
                            <p className="text-muted-foreground text-xs">{t('The last {n} are shown.', { n: entries.length })}</p>
                        )}
                        {!user && count > 0 && <p className="text-muted-foreground text-xs">{t('Sign in to see who plays, and the scoreboard.')}</p>}
                    </section>
                    <ContestTools contest={contest} />
                </aside>
            </div>
        </ContestLayout>
    );
}
