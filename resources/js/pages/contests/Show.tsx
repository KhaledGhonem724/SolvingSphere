import { type Contest, People } from '@/components/contest';
import {
    type Choice,
    ContestFacts,
    ContestProblems,
    ContestTools,
    type Entry as EnteredTeam,
    EnterForm,
    NotPlaying,
} from '@/components/contest-page';
import { Markdown } from '@/components/markdown';
import { Button } from '@/components/ui/button';
import ContestLayout from '@/layouts/contest-layout';
import { t } from '@/lib/i18n';
import { Link, router } from '@inertiajs/react';

interface Entry extends EnteredTeam {
    id: number;
    name: string;
}

interface ShowProps {
    contest: Contest;
    html: string;
    /** The teams that are in it */
    teams: Entry[];
    /** Mine among them */
    entry: number | null;
    /** The teams I may enter */
    choices: Choice[];
    hasTeam: boolean;
}

export default function ShowContest({ contest, html, teams, entry, choices, hasTeam }: ShowProps) {
    const { url, state, isCoach } = contest;

    return (
        <ContestLayout contest={contest} title={t('Problems')}>
            <div className="grid grid-cols-1 items-start gap-6 p-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="grid grid-cols-1 gap-6">
                    {html && <Markdown html={html} className="max-w-3xl" />}
                    <NotPlaying contest={contest} />
                    <ContestProblems contest={contest} />
                </div>

                <aside className="grid grid-cols-1 gap-4">
                    <ContestFacts contest={contest} />
                    {contest.for_teams && (
                        <>
                            {choices.length > 0 && <EnterForm key={teams.length} url={url} teams={teams} choices={choices} isCoach={isCoach} />}
                            {state === 'upcoming' && !isCoach && choices.length === 0 && entry === null && (
                                <p className="rounded-lg border p-4 text-sm">
                                    {hasTeam
                                        ? t('The captain of your team can enter it in this contest.')
                                        : t('You need a team to play this contest.')}{' '}
                                    <Link href={`/groups/${contest.community?.id}?tab=teams`} className="font-medium underline">
                                        {t('Teams')}
                                    </Link>
                                </p>
                            )}
                            <section className="grid gap-2 rounded-lg border p-4">
                                <h2 className="font-semibold">{t('Teams in the contest: {n}', { n: teams.length })}</h2>
                                <ul className="divide-y text-sm">
                                    {teams.map((team) => (
                                        <li key={team.id} className="flex items-center justify-between gap-3 py-2">
                                            <span className="min-w-0">
                                                <span className="block font-medium break-words">{team.name}</span>
                                                <span className="text-muted-foreground text-xs">
                                                    <People names={team.players.map((player) => player.name)} />
                                                </span>
                                            </span>
                                            {choices.some((choice) => choice.id === team.team_id) && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    aria-label={`${t('Withdraw')}: ${team.name}`}
                                                    onClick={() =>
                                                        confirm(t('Take this team out of the contest?')) &&
                                                        router.delete(`${url}/entry/${team.id}`, { preserveScroll: true })
                                                    }
                                                >
                                                    {t('Withdraw')}
                                                </Button>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        </>
                    )}
                    <ContestTools contest={contest} />
                </aside>
            </div>
        </ContestLayout>
    );
}
