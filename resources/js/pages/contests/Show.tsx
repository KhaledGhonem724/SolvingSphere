import { Balloon, letterOf } from '@/components/community';
import { type Contest, People, ScoreCell } from '@/components/contest';
import { SelectField } from '@/components/field';
import InputError from '@/components/input-error';
import { Markdown } from '@/components/markdown';
import { Button } from '@/components/ui/button';
import ContestLayout from '@/layouts/contest-layout';
import { formatDateTime, formatLength, t } from '@/lib/i18n';
import { Link, router, useForm } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { type FormEvent } from 'react';

interface Person {
    user_handle: string;
    name: string;
}

interface Entry {
    id: number;
    team_id: number | null;
    name: string;
    players: Person[];
}

interface Choice {
    id: number;
    name: string;
    people: Array<Person & { reserve: boolean }>;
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
    const open = contest.problems.length > 0;

    return (
        <ContestLayout contest={contest} title={t('Problems')}>
            <div className="grid grid-cols-1 items-start gap-6 p-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="grid grid-cols-1 gap-6">
                    {html && <Markdown html={html} className="max-w-3xl" />}
                    {state === 'running' && contest.for_teams && !contest.plays && !isCoach && (
                        <p className="rounded-lg border p-4 text-sm">
                            {t('You are not in a team of this contest. You can solve the problems, but they do not count here.')}
                        </p>
                    )}
                    {!open ? (
                        <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">
                            {t('The problems appear here when the contest starts.')}
                        </p>
                    ) : (
                        <section className="grid gap-3">
                            {state === 'upcoming' && (
                                <p className="text-muted-foreground text-sm">{t('Only coaches see the problems before the start.')}</p>
                            )}
                            <ol className="divide-y rounded-lg border">
                                {contest.problems.map((problem, index) => {
                                    const cell = contest.me?.cells[index];
                                    if (problem.title === null) {
                                        return (
                                            <li key={problem.problem_handle} className="flex min-h-14 items-center gap-4 px-4 py-3">
                                                <Balloon index={index} full={false} className="size-9 text-sm" />
                                                <span className="text-muted-foreground flex items-center gap-2">
                                                    <Lock className="size-4" aria-hidden />
                                                    {t('A secret problem')}
                                                </span>
                                            </li>
                                        );
                                    }
                                    return (
                                        <li key={problem.problem_handle}>
                                            <Link
                                                href={
                                                    problem.workshop ? `/workshop/${problem.workshop}` : `${url}/problems/${problem.problem_handle}`
                                                }
                                                className="hover:bg-accent flex min-h-14 items-center gap-4 px-4 py-3"
                                            >
                                                <Balloon index={index} full={cell?.state === 'solved'} className="size-9 text-sm" />
                                                <span className="sr-only">{letterOf(index)}</span>
                                                <bdi className="min-w-0 flex-1 font-medium break-words">{problem.title}</bdi>
                                                {cell && (
                                                    <span className="text-sm">
                                                        <ScoreCell cell={cell} problem={index} />
                                                    </span>
                                                )}
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ol>
                        </section>
                    )}
                </div>

                <aside className="grid grid-cols-1 gap-4">
                    <dl className="grid gap-3 rounded-lg border p-4 text-sm">
                        <Fact name={t('Start')}>{formatDateTime(contest.starts_at)}</Fact>
                        <Fact name={t('Length')}>{formatLength(contest.starts_at, contest.ends_at)}</Fact>
                        <Fact name={t('Who plays')}>{contest.for_teams ? t('Teams of three') : t('Each on their own')}</Fact>
                        {contest.freezes_at && <Fact name={t('Scoreboard freezes')}>{formatDateTime(contest.freezes_at)}</Fact>}
                    </dl>
                    {contest.for_teams && (
                        <>
                            {choices.length > 0 && <EnterForm key={teams.length} url={url} teams={teams} choices={choices} isCoach={isCoach} />}
                            {state === 'upcoming' && !isCoach && choices.length === 0 && entry === null && (
                                <p className="rounded-lg border p-4 text-sm">
                                    {hasTeam
                                        ? t('The captain of your team can enter it in this contest.')
                                        : t('You need a team to play this contest.')}{' '}
                                    <Link href={`/groups/${contest.community.id}?tab=teams`} className="font-medium underline">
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
                    {isCoach && (
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline" size="sm">
                                <Link href={`${url}/edit`}>{t('Edit')}</Link>
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => confirm(t('Delete this and its results table? Solutions are kept.')) && router.delete(url)}
                            >
                                {t('Delete')}
                            </Button>
                        </div>
                    )}
                </aside>
            </div>
        </ContestLayout>
    );
}

const Fact = ({ name, children }: { name: string; children: React.ReactNode }) => (
    <div className="flex flex-wrap justify-between gap-x-4">
        <dt className="text-muted-foreground">{name}</dt>
        <dd className="font-medium">{children}</dd>
    </div>
);

/** A captain has one team here, and a coach chooses among all of them. */
function EnterForm({ url, teams, choices, isCoach }: { url: string; teams: Entry[]; choices: Choice[]; isCoach: boolean }) {
    const entered = (id: number) => teams.find((team) => team.team_id === id);
    const usual = (choice: Choice) =>
        entered(choice.id)?.players.map((player) => player.user_handle) ??
        choice.people.filter((person) => !person.reserve).map((person) => person.user_handle);
    const first = choices.find((choice) => !entered(choice.id)) ?? choices[0];
    const { data, setData, put, processing, errors } = useForm({ team_id: first.id, players: usual(first) });
    const chosen = choices.find((choice) => choice.id === data.team_id) ?? first;
    const isIn = !!entered(chosen.id);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        put(`${url}/entry`, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="grid gap-4 rounded-lg border p-4">
            <h2 className="font-semibold">{isIn ? t('Who plays for {team}', { team: chosen.name }) : t('Enter a team')}</h2>
            {isCoach && (
                <SelectField
                    label={t('Team')}
                    value={data.team_id}
                    options={choices.map((choice) => ({ value: choice.id, label: choice.name + (entered(choice.id) ? ' ✓' : '') }))}
                    onChange={(value) => {
                        const next = choices.find((choice) => choice.id === Number(value))!;
                        setData({ team_id: next.id, players: usual(next) });
                    }}
                />
            )}
            <fieldset className="grid gap-2 text-sm">
                <legend className="mb-2 font-medium">{isCoach ? t('Players, three at most') : chosen.name}</legend>
                {chosen.people.map((person) => (
                    <label key={person.user_handle} className="flex min-h-8 cursor-pointer items-center gap-3">
                        <input
                            type="checkbox"
                            className="accent-primary size-4"
                            checked={data.players.includes(person.user_handle)}
                            onChange={(e) =>
                                setData(
                                    'players',
                                    e.target.checked
                                        ? [...data.players, person.user_handle]
                                        : data.players.filter((handle) => handle !== person.user_handle),
                                )
                            }
                        />
                        <bdi>{person.name}</bdi>
                        {person.reserve && <span className="text-muted-foreground text-xs">{t('Reserve')}</span>}
                    </label>
                ))}
            </fieldset>
            <InputError message={errors.team_id ?? errors.players} />
            <Button type="submit" size="sm" disabled={processing || data.players.length === 0} className="justify-self-start">
                {isIn ? t('Save the players') : t('Enter the contest')}
            </Button>
        </form>
    );
}
