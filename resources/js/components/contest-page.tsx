import { Balloon, letterOf } from '@/components/community';
import { type Contest, ScoreCell } from '@/components/contest';
import { SelectField } from '@/components/field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatLength, t } from '@/lib/i18n';
import { Link, router, useForm } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { type FormEvent, type ReactNode } from 'react';

/** What the first page of a contest has in a community and for the whole site. */

export interface Person {
    user_handle: string;
    name: string;
}

/** A team that somebody may enter */
export interface Choice {
    id: number;
    name: string;
    people: Array<Person & { reserve: boolean }>;
}

/** A team that is in the contest */
export interface Entry {
    team_id: number | null;
    players: Person[];
}

export function ContestProblems({ contest }: { contest: Contest }) {
    if (contest.problems.length === 0) {
        return (
            <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">
                {t('The problems appear here when the contest starts.')}
            </p>
        );
    }

    return (
        <section aria-label={t('Problems')} className="grid gap-3">
            {contest.state === 'upcoming' && (
                <p className="text-muted-foreground text-sm">
                    {contest.community
                        ? t('Only coaches see the problems before the start.')
                        : t('Only the staff sees the problems before the start.')}
                </p>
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
                                href={problem.workshop ? `/workshop/${problem.workshop}` : `${contest.url}/problems/${problem.problem_handle}`}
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
    );
}

/** Somebody may look and solve without a place in the contest. */
export function NotPlaying({ contest }: { contest: Contest }) {
    const { state, plays, isCoach, community, for_teams } = contest;
    if (state !== 'running' || plays || isCoach || (community && !for_teams)) return null;

    return (
        <p className="rounded-lg border p-4 text-sm">
            {community ? (
                t('You are not in a team of this contest. You can solve the problems, but they do not count here.')
            ) : (
                <>
                    {t('You are not registered. You can solve the problems, but they do not count here.')}{' '}
                    {contest.round !== 'final' && (
                        <Link href={contest.url} className="font-medium underline">
                            {t('Register for the contest')}
                        </Link>
                    )}
                </>
            )}
        </p>
    );
}

const Fact = ({ name, children }: { name: string; children: ReactNode }) => (
    <div className="flex flex-wrap justify-between gap-x-4">
        <dt className="text-muted-foreground">{name}</dt>
        <dd className="font-medium">{children}</dd>
    </div>
);

export function ContestFacts({ contest }: { contest: Contest }) {
    return (
        <dl className="grid gap-3 rounded-lg border p-4 text-sm">
            <Fact name={t('Start')}>{formatDateTime(contest.starts_at)}</Fact>
            <Fact name={t('Length')}>{formatLength(contest.starts_at, contest.ends_at)}</Fact>
            <Fact name={t('Who plays')}>{contest.for_teams ? t('Teams of three') : t('Each on their own')}</Fact>
            {contest.freezes_at && <Fact name={t('Scoreboard freezes')}>{formatDateTime(contest.freezes_at)}</Fact>}
        </dl>
    );
}

/** For those who run the contest. */
export function ContestTools({ contest }: { contest: Contest }) {
    if (!contest.isCoach) return null;
    const trial = (
        <Button asChild variant="outline" size="sm">
            <Link href={`/contest-trials/${contest.id}`}>{t('Secret trial')}</Link>
        </Button>
    );
    if (contest.championship_id) {
        return (
            <div className="flex flex-wrap gap-2">
                {trial}
                <Button asChild variant="outline" size="sm">
                    <Link href={`/championships/${contest.championship_id}/edit`}>{t('Edit the championship')}</Link>
                </Button>
            </div>
        );
    }

    return (
        <div className="flex flex-wrap gap-2">
            {trial}
            <Button asChild variant="outline" size="sm">
                <Link href={`${contest.url}/edit`}>{t('Edit')}</Link>
            </Button>
            <Button
                variant="outline"
                size="sm"
                onClick={() => confirm(t('Delete this and its results table? Solutions are kept.')) && router.delete(contest.url)}
            >
                {t('Delete')}
            </Button>
        </div>
    );
}

/** A captain has one team in a community, and a coach chooses among all of them. */
export function EnterForm({ url, teams, choices, isCoach }: { url: string; teams: Entry[]; choices: Choice[]; isCoach: boolean }) {
    const entered = (id: number) => teams.find((team) => team.team_id === id);
    const usual = (choice: Choice) =>
        entered(choice.id)?.players.map((player) => player.user_handle) ??
        choice.people.filter((person) => !person.reserve).map((person) => person.user_handle);
    const first = choices.find((choice) => !entered(choice.id)) ?? choices[0];
    const { data, setData, put, processing, errors } = useForm({ team_id: first.id, players: usual(first) });
    const chosen = choices.find((choice) => choice.id === data.team_id) ?? first;
    const isIn = !!entered(chosen.id);
    const canChoose = isCoach || choices.length > 1;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        put(`${url}/entry`, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="grid gap-4 rounded-lg border p-4">
            <h2 className="font-semibold">{isIn ? t('Who plays for {team}', { team: chosen.name }) : t('Enter a team')}</h2>
            {canChoose && (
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
                <legend className="mb-2 font-medium">{canChoose ? t('Players, three at most') : chosen.name}</legend>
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
