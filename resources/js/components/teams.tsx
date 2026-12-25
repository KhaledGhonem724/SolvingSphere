import { People } from '@/components/contest';
import { InputField, SelectField } from '@/components/field';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Trophy, UserPlus } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface Person {
    user_handle: string;
    name: string;
}

interface Played {
    event_id: number;
    title: string;
    place: number;
    /** How many teams played */
    teams: number;
    /** The points after it */
    rating: number;
}

interface TeamDetail {
    id: number;
    name: string;
    captain_id: string | null;
    coach: Person | null;
    /** Its captain or a coach */
    canRun: boolean;
    people: Array<Person & { status: 'active' | 'invited'; reserve: boolean }>;
    /** Null before the first contest */
    rating: number | null;
    contests: Played[];
    /** The strongest first */
    skills: Array<{ name: string; solved: number; total: number; percent: number; next: string | null }>;
}

export interface TeamsData {
    /** The id of my team */
    mine: number | null;
    shown: TeamDetail | null;
    teams: Array<{ id: number; rank: number; name: string; people: string[]; free: number; rating: number; contests: number; last: Played | null }>;
    invitations: Array<{ id: number; name: string; people: string[] }>;
    seeking: Array<Person & { note: string | null; level: number | null; strong: string | null; invited: boolean }>;
    /** Null for somebody who is not a member */
    looking: { on: boolean; note: string | null } | null;
    /** Members without a team, for coaches */
    free: Person[];
    coaches: Person[];
}

const PLACES = 4;
const keep = { preserveScroll: true };

export function Teams({ url, data, color, isCoach }: { url: string; data: TeamsData; color: string; isCoach: boolean }) {
    const { mine, shown, teams, invitations, seeking, looking } = data;
    const [creating, setCreating] = useState(false);
    const canCreate = isCoach || (looking !== null && mine === null);
    // An invitation can be refused because the person got into a team meanwhile
    const problem = usePage().props.errors.team;

    return (
        <div className="grid grid-cols-1 gap-6">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-xl font-semibold">{t('Teams')}</h2>
                {canCreate && !creating && <Button onClick={() => setCreating(true)}>{t('Create a team')}</Button>}
            </div>
            {creating && <CreateForm url={url} free={data.free} mustChoose={isCoach && mine !== null} close={() => setCreating(false)} />}

            {invitations.map((team) => (
                <section
                    key={team.id}
                    className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-4"
                    style={{ borderColor: color }}
                >
                    <div className="text-sm">
                        <p className="font-semibold">{t('The team "{name}" invites you', { name: team.name })}</p>
                        <p className="text-muted-foreground">
                            <People names={team.people} />
                        </p>
                        <InputError message={problem} />
                    </div>
                    <div className="flex gap-2">
                        {mine === null && (
                            <Button size="sm" onClick={() => router.post(`${url}/teams/${team.id}/accept`, {}, keep)}>
                                {t('Join the team')}
                            </Button>
                        )}
                        <LeaveButton url={url} team={team.id} label={t('Decline')} />
                    </div>
                </section>
            ))}

            {shown && <TeamCard key={shown.id} url={url} team={shown} isMine={shown.id === mine} data={data} color={color} isCoach={isCoach} />}

            <div className="grid grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <section className="grid gap-3">
                    <h2 className="text-lg font-semibold">{t('All teams')}</h2>
                    {teams.length === 0 ? (
                        <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">{t('There are no teams yet.')}</p>
                    ) : (
                        <>
                            <div className="relative overflow-x-auto rounded-lg border">
                                <table className="w-full text-sm">
                                    <thead className="bg-muted">
                                        <tr>
                                            {['#', 'Team', 'Rating', 'Contests', 'Last result'].map((head) => (
                                                <th key={head} scope="col" className="p-3 text-start font-medium">
                                                    {t(head)}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {teams.map((team) => (
                                            <tr key={team.id} className={cn('border-t', team.id === mine && 'bg-accent')}>
                                                <td className="p-3 font-semibold tabular-nums">{team.contests > 0 ? team.rank : '–'}</td>
                                                <td className="min-w-40 p-3">
                                                    <Link
                                                        href={`${url}?tab=teams&team=${team.id}`}
                                                        preserveScroll
                                                        aria-current={team.id === shown?.id ? 'true' : undefined}
                                                        className="font-semibold hover:underline"
                                                    >
                                                        <bdi>{team.name}</bdi>
                                                    </Link>
                                                    <span className="text-muted-foreground block text-xs">
                                                        <People names={team.people} />
                                                    </span>
                                                </td>
                                                <td className="p-3 font-semibold tabular-nums">{team.contests > 0 ? team.rating : '–'}</td>
                                                <td className="p-3 tabular-nums">{team.contests}</td>
                                                <td className="p-3">
                                                    {team.last ? (
                                                        <Link href={`${url}/events/${team.last.event_id}/scoreboard`} className="hover:underline">
                                                            {t('Place {n}', { n: team.last.place })}
                                                            <span className="text-muted-foreground block text-xs">{team.last.title}</span>
                                                        </Link>
                                                    ) : (
                                                        <span className="text-muted-foreground">{t('Has not played yet')}</span>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            <p className="text-muted-foreground text-xs">
                                {t('Every team starts with 1500 points. To do better than a stronger team gives more points.')}
                            </p>
                        </>
                    )}
                </section>

                <section className="grid gap-3">
                    <h2 className="text-lg font-semibold">{t('Looking for a team')}</h2>
                    {looking && mine === null && <LookingForm url={url} looking={looking} />}
                    {seeking.length === 0 ? (
                        <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">{t('Nobody is looking for a team now.')}</p>
                    ) : (
                        <ul className="divide-y rounded-lg border text-sm">
                            {seeking.map((person) => (
                                <li key={person.user_handle} className="flex items-center justify-between gap-3 p-4">
                                    <div className="min-w-0">
                                        <bdi className="font-semibold">{person.name}</bdi>
                                        <p className="text-muted-foreground text-xs">
                                            {[
                                                person.level !== null && t('Level {n}', { n: person.level }),
                                                person.strong && t('Strong in: {topic}', { topic: t(person.strong) }),
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </p>
                                        {person.note && (
                                            <p dir="auto" className="mt-1 break-words">
                                                {person.note}
                                            </p>
                                        )}
                                    </div>
                                    {shown?.canRun && shown.people.length < PLACES && !person.invited && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            aria-label={t('Invite {name} to {team}', { name: person.name, team: shown.name })}
                                            onClick={() => router.post(`${url}/teams/${shown.id}/members`, { user_handle: person.user_handle }, keep)}
                                        >
                                            {t('Invite')}
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </div>
    );
}

function LeaveButton({ url, team, label, question }: { url: string; team: number; label: string; question?: string }) {
    const handle = usePage().props.auth.user.user_handle;

    return (
        <Button
            size="sm"
            variant="outline"
            onClick={() => (!question || confirm(question)) && router.delete(`${url}/teams/${team}/members/${handle}`, keep)}
        >
            {label}
        </Button>
    );
}

function CreateForm({ url, free, mustChoose, close }: { url: string; free: Person[]; mustChoose: boolean; close: () => void }) {
    const { data, setData, transform, post, processing, errors } = useForm({ name: '', captain_id: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        transform((form) => ({ name: form.name, captain_id: form.captain_id || null }) as never);
        post(`${url}/teams`, { ...keep, onSuccess: close });
    };

    return (
        <form onSubmit={submit} className="grid max-w-xl gap-4 rounded-lg border p-4">
            <InputField
                label={t('Name of the team')}
                dir="auto"
                autoFocus
                required
                maxLength={60}
                value={data.name}
                onChange={(e) => setData('name', e.target.value)}
                error={errors.name}
            />
            {free.length > 0 && (
                <SelectField
                    label={t('Captain')}
                    empty={mustChoose ? '' : t('Me')}
                    required={mustChoose}
                    value={data.captain_id}
                    options={free.map((person) => ({ value: person.user_handle, label: person.name }))}
                    onChange={(value) => setData('captain_id', value)}
                    error={errors.captain_id}
                />
            )}
            {free.length === 0 && <InputError message={errors.captain_id} />}
            <div className="flex gap-2">
                <Button type="submit" disabled={processing}>
                    {t('Create')}
                </Button>
                <Button type="button" variant="ghost" onClick={close}>
                    {t('Cancel')}
                </Button>
            </div>
        </form>
    );
}

function LookingForm({ url, looking }: { url: string; looking: { on: boolean; note: string | null } }) {
    const { data, setData, put, processing, errors } = useForm({ looking: true, note: looking.note ?? '' });
    if (looking.on) {
        return (
            <p className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-4 text-sm">
                {t('You are on this list.')}
                <Button size="sm" variant="outline" onClick={() => router.put(`${url}/seeking`, { looking: false }, keep)}>
                    {t('Take me off')}
                </Button>
            </p>
        );
    }

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                put(`${url}/seeking`, keep);
            }}
            className="grid gap-3 rounded-lg border p-4"
        >
            <InputField
                label={t('About you (optional)')}
                dir="auto"
                maxLength={150}
                placeholder={t('For example: free on Saturdays')}
                value={data.note}
                onChange={(e) => setData('note', e.target.value)}
                error={errors.note ?? errors.looking}
            />
            <Button type="submit" size="sm" disabled={processing} className="justify-self-start">
                {t('I am looking for a team')}
            </Button>
        </form>
    );
}

interface TeamCardProps {
    url: string;
    team: TeamDetail;
    isMine: boolean;
    data: TeamsData;
    color: string;
    isCoach: boolean;
}

function TeamCard({ url, team, isMine, data, color, isCoach }: TeamCardProps) {
    const { auth, errors } = usePage().props;
    const myHandle = auth.user.user_handle;
    const inside = `${url}/teams/${team.id}`;
    const save = (change: Record<string, string | null>) => router.patch(inside, change, keep);
    const active = team.people.filter((person) => person.status === 'active');
    const empty = PLACES - team.people.length;
    const weakest = team.skills.length > 1 ? team.skills[team.skills.length - 1] : null;

    return (
        <section className="grid grid-cols-1 gap-6 rounded-lg border p-4 sm:p-6">
            <header className="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 border-b pb-4">
                <h2 className="flex flex-wrap items-center gap-3 text-lg font-semibold">
                    <bdi>{team.name}</bdi>
                    {isMine && <Badge variant="secondary">{t('My team')}</Badge>}
                </h2>
                <div className="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
                    {team.rating !== null && (
                        <span className="flex items-center gap-2">
                            <Trophy className="size-4" style={{ color }} aria-hidden />
                            {t('Rating: {n}', { n: team.rating })}
                        </span>
                    )}
                    {isCoach ? (
                        <label className="flex items-center gap-2">
                            {t('Coach')}
                            <select
                                className="border-input bg-background h-8 rounded-md border px-2"
                                value={team.coach?.user_handle ?? ''}
                                onChange={(e) => save({ coach_id: e.target.value || null })}
                            >
                                <option value="">{t('Nobody')}</option>
                                {data.coaches.map((coach) => (
                                    <option key={coach.user_handle} value={coach.user_handle}>
                                        {coach.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                    ) : (
                        team.coach && (
                            <span className="text-muted-foreground">
                                {t('Coach')}: <bdi className="text-foreground font-medium">{team.coach.name}</bdi>
                            </span>
                        )
                    )}
                </div>
            </header>

            <div className="grid grid-cols-1 gap-8 lg:grid-cols-2">
                <div className="grid content-start gap-4">
                    <h3 className="text-sm font-medium">{t('Members: {n} of {total}', { n: active.length, total: PLACES })}</h3>
                    <ul className="divide-y rounded-lg border text-sm">
                        {team.people.map((person) => (
                            <li key={person.user_handle} className="flex min-h-14 flex-wrap items-center justify-between gap-x-4 gap-y-1 p-3">
                                <span className="flex flex-wrap items-center gap-2">
                                    <bdi className="font-medium">{person.name}</bdi>
                                    {person.user_handle === team.captain_id && <Badge variant="secondary">{t('Captain')}</Badge>}
                                    {person.reserve && <Badge variant="outline">{t('Reserve')}</Badge>}
                                    {person.status === 'invited' && <span className="text-muted-foreground">{t('Invited')}</span>}
                                </span>
                                {team.canRun && (
                                    <span className="flex flex-wrap gap-1">
                                        {person.status === 'active' && person.user_handle !== team.captain_id && (
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    confirm(t('Make {name} the captain?', { name: person.name })) &&
                                                    save({ captain_id: person.user_handle })
                                                }
                                            >
                                                {t('Make captain')}
                                            </Button>
                                        )}
                                        {person.status === 'active' && !person.reserve && active.length > 1 && (
                                            <Button size="sm" variant="ghost" onClick={() => save({ reserve_id: person.user_handle })}>
                                                {t('Make reserve')}
                                            </Button>
                                        )}
                                        {person.user_handle !== myHandle && (
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                aria-label={`${t('Remove')} ${person.name}`}
                                                onClick={() =>
                                                    confirm(t('Take {name} out of the team?', { name: person.name })) &&
                                                    router.delete(`${inside}/members/${person.user_handle}`, keep)
                                                }
                                            >
                                                {t('Remove')}
                                            </Button>
                                        )}
                                    </span>
                                )}
                            </li>
                        ))}
                        {empty > 0 && (
                            <li className="text-muted-foreground flex min-h-14 items-center gap-2 p-3">
                                <UserPlus className="size-4" aria-hidden />
                                {empty === 1 && !team.people.some((person) => person.reserve)
                                    ? t('The place of the reserve is empty')
                                    : t('Empty places: {n}', { n: empty })}
                            </li>
                        )}
                    </ul>
                    {team.canRun && empty > 0 && <InviteForm inside={inside} free={data.free} />}
                    <div className="flex flex-wrap gap-2">
                        {isMine && (
                            <LeaveButton
                                url={url}
                                team={team.id}
                                label={t('Leave the team')}
                                question={active.length === 1 ? t('Leave? The team has nobody else, so it is deleted.') : t('Leave this team?')}
                            />
                        )}
                        {team.canRun && (
                            <>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => {
                                        const name = prompt(t('Name of the team'), team.name)?.trim();
                                        if (name && name !== team.name) save({ name });
                                    }}
                                >
                                    {t('Rename')}
                                </Button>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => confirm(t('Delete this team? The results of its contests stay.')) && router.delete(inside)}
                                >
                                    {t('Delete')}
                                </Button>
                            </>
                        )}
                    </div>
                    <InputError message={errors.name ?? errors.reserve_id ?? errors.captain_id ?? errors.coach_id} />
                </div>

                <div className="grid content-start gap-4">
                    <h3 className="text-sm font-medium">{t('Strength by topic')}</h3>
                    {team.skills.length === 0 ? (
                        <p className="text-muted-foreground text-sm">
                            {t('This appears when the sheets and contests of the community have problems with topics.')}
                        </p>
                    ) : (
                        <>
                            <ul className="grid gap-3 text-sm">
                                {team.skills.map((skill) => (
                                    <li
                                        key={skill.name}
                                        className="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_3rem] items-center gap-4"
                                        title={t('{n} of {total}', { n: skill.solved, total: skill.total })}
                                    >
                                        <span className={cn(skill === weakest && 'font-semibold')}>{t(skill.name)}</span>
                                        <span className="bg-muted h-2.5 overflow-hidden rounded-full" aria-hidden>
                                            <span
                                                className={cn('block h-full rounded-full', skill !== weakest && 'bg-foreground/75')}
                                                style={{ width: `${skill.percent}%`, backgroundColor: skill === weakest ? color : undefined }}
                                            />
                                        </span>
                                        <span className="text-end font-medium tabular-nums">{skill.percent}%</span>
                                    </li>
                                ))}
                            </ul>
                            <p className="text-muted-foreground text-xs">
                                {t('The part of the problems of our sheets and contests that somebody in the team solved.')}
                            </p>
                            {isMine && weakest && weakest.percent < 100 && weakest.next && (
                                <p className="border-t pt-4 text-sm">
                                    {t('Your weakest topic: {topic}.', { topic: t(weakest.name) })}{' '}
                                    <Link href={`/problems/${weakest.next}`} className="font-medium underline underline-offset-4">
                                        {t('Solve a problem of it')}
                                    </Link>
                                </p>
                            )}
                        </>
                    )}
                    {team.contests.length > 0 && (
                        <div className="grid gap-2 border-t pt-4">
                            <h3 className="text-sm font-medium">{t('Last contests')}</h3>
                            <ul className="divide-y text-sm">
                                {team.contests.map((played) => (
                                    <li key={played.event_id} className="flex flex-wrap justify-between gap-x-4 py-2">
                                        <Link href={`${url}/events/${played.event_id}/scoreboard`} className="hover:underline">
                                            <bdi>{played.title}</bdi>
                                        </Link>
                                        <span className="text-muted-foreground tabular-nums">
                                            {t('Place {n} of {total}', { n: played.place, total: played.teams })} ·{' '}
                                            {t('Rating: {n}', { n: played.rating })}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </div>
            </div>
        </section>
    );
}

/** A captain writes a username. A coach may choose from those who have no team. */
function InviteForm({ inside, free }: { inside: string; free: Person[] }) {
    const { data, setData, post, processing, errors, reset } = useForm({ user_handle: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        post(`${inside}/members`, { ...keep, onSuccess: () => reset() });
    };

    return (
        <form onSubmit={submit} className="flex flex-wrap items-end gap-2">
            {free.length > 0 ? (
                <SelectField
                    label={t('Invite a member')}
                    className="min-w-48 flex-1"
                    empty={t('Choose')}
                    required
                    value={data.user_handle}
                    options={free.map((person) => ({ value: person.user_handle, label: person.name }))}
                    onChange={(value) => setData('user_handle', value)}
                    error={errors.user_handle}
                />
            ) : (
                <InputField
                    label={t('Invite a member by username')}
                    className="min-w-48 flex-1"
                    dir="ltr"
                    required
                    value={data.user_handle}
                    onChange={(e) => setData('user_handle', e.target.value.trim())}
                    error={errors.user_handle}
                />
            )}
            <Button type="submit" disabled={processing}>
                {t('Invite')}
            </Button>
        </form>
    );
}
