import { type Contest } from '@/components/contest';
import { type Choice, EnterForm, type Person } from '@/components/contest-page';
import { InputField } from '@/components/field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { copyText } from '@/lib/clipboard';
import { t } from '@/lib/i18n';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { CircleCheck } from 'lucide-react';
import { type FormEvent, type ReactNode, useState } from 'react';

/** What I play with in a contest of the whole site */
export interface MyEntry {
    id: number;
    name: string;
    /** Null when the team is for this contest only */
    team_id: number | null;
    community: string | null;
    players: Person[];
    isMine: boolean;
    /** Others join with it, while there is a place */
    code: string | null;
    canChange: boolean;
}

interface RegistrationProps {
    contest: Contest;
    entry: MyEntry | null;
    /** Teams of communities that I am captain of */
    choices: Choice[];
}

/** The way into a contest of the whole site, and what a player sees of it afterwards. */
export function ContestRegistration({ contest, entry, choices }: RegistrationProps) {
    const { props, url } = usePage();
    const code = new URLSearchParams(url.split('?')[1]).get('code') ?? '';
    const isOver = contest.state === 'ended';

    if (entry) {
        return contest.for_teams ? <MyTeam contest={contest} entry={entry} choices={choices} /> : <Alone contest={contest} entry={entry} />;
    }
    if (isOver) return null;
    if (contest.round) return <TeamsOfCommunities contest={contest} choices={choices} />;
    if (!props.auth.user) {
        return (
            <Panel title={code ? t('You are invited to a team') : t('Registration is open')}>
                <p className="text-muted-foreground text-sm">{t('Sign in or create an account, and you come back to this page.')}</p>
                <Button asChild className="justify-self-start">
                    <Link href={`${contest.url}/register${code ? `?code=${encodeURIComponent(code)}` : ''}`}>{t('Register for the contest')}</Link>
                </Button>
            </Panel>
        );
    }
    if (!contest.for_teams) return <RegisterAlone contest={contest} />;
    if (code) return <JoinForm key={code} contest={contest} code={code} />;

    return (
        <div className="grid gap-4">
            <Late contest={contest} />
            <div className="grid items-start gap-4 md:grid-cols-2">
                {choices.length > 0 && <EnterForm url={contest.url} teams={[]} choices={choices} isCoach={false} />}
                <NewTeam contest={contest} />
                <JoinForm contest={contest} code="" />
            </div>
        </div>
    );
}

const Panel = ({ title, children }: { title: ReactNode; children: ReactNode }) => (
    <section className="grid content-start gap-3 rounded-lg border p-4">
        <h2 className="flex items-center gap-2 font-semibold">{title}</h2>
        {children}
    </section>
);

const Late = ({ contest }: { contest: Contest }) =>
    contest.state === 'running' && (
        <p className="text-muted-foreground text-sm">{t('It started already. You can still enter, but the minutes count from the start.')}</p>
    );

const Done = ({ children }: { children: ReactNode }) => (
    <>
        <CircleCheck className="size-5 shrink-0 text-green-700 dark:text-green-400" aria-hidden />
        <span className="min-w-0 break-words">{children}</span>
    </>
);

/** The way into a championship. */
function TeamsOfCommunities({ contest, choices }: { contest: Contest; choices: Choice[] }) {
    const { user } = usePage().props.auth;
    if (contest.round === 'final') {
        return (
            <Panel title={t('Only teams from the qualifier play here')}>
                <p className="text-muted-foreground text-sm">
                    {t('They enter by themselves when the results of the qualifier are shown.')}{' '}
                    <Link href={`/championships/${contest.championship_id}`} className="underline underline-offset-4">
                        {t('See the championship')}
                    </Link>
                </p>
            </Panel>
        );
    }
    if (choices.length > 0) {
        return (
            <div className="grid max-w-xl gap-4">
                <Late contest={contest} />
                <EnterForm url={contest.url} teams={[]} choices={choices} isCoach={false} />
            </div>
        );
    }

    return (
        <Panel title={t('Captains enter their teams here')}>
            <p className="text-muted-foreground text-sm">
                {t(
                    'To play, be in a team of a community. Communities that take people only by invitation cannot take part, because everybody sees the names.',
                )}
            </p>
            <Button asChild size="sm" className="justify-self-start">
                <Link href={user ? '/communities' : `${contest.url}/register`}>{user ? t('Find a community') : t('Sign in')}</Link>
            </Button>
        </Panel>
    );
}

function RegisterAlone({ contest }: { contest: Contest }) {
    const { post, processing, errors } = useForm({});

    return (
        <Panel title={t('Registration is open')}>
            <p className="text-muted-foreground text-sm">{t('You play alone, and your name is on the scoreboard.')}</p>
            <Late contest={contest} />
            <InputError message={(errors as Record<string, string>).entry} />
            <Button className="justify-self-start" disabled={processing} onClick={() => post(`${contest.url}/entry`, { preserveScroll: true })}>
                {t('Register for the contest')}
            </Button>
        </Panel>
    );
}

function Alone({ contest, entry }: { contest: Contest; entry: MyEntry }) {
    const cancel = () => confirm(t('Cancel your registration?')) && router.delete(`${contest.url}/entry/${entry.id}`, { preserveScroll: true });

    return (
        <Panel title={<Done>{contest.state === 'ended' ? t('You took part in this contest.') : t('You are registered.')}</Done>}>
            {entry.canChange && (
                <Button variant="outline" size="sm" className="justify-self-start" onClick={cancel}>
                    {t('Cancel my registration')}
                </Button>
            )}
        </Panel>
    );
}

function NewTeam({ contest }: { contest: Contest }) {
    const { data, setData, post, processing, errors } = useForm({ name: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        post(`${contest.url}/entry`, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit}>
            <Panel title={t('A new team for this contest')}>
                <p className="text-muted-foreground text-sm">{t('You get a link for two more people. They need no community.')}</p>
                <InputField
                    label={t('Name of the team')}
                    dir="auto"
                    value={data.name}
                    maxLength={60}
                    onChange={(e) => setData('name', e.target.value)}
                    error={errors.name ?? (errors as Record<string, string>).entry}
                    required
                />
                <Button type="submit" size="sm" disabled={processing} className="justify-self-start">
                    {t('Create the team')}
                </Button>
            </Panel>
        </form>
    );
}

function JoinForm({ contest, code }: { contest: Contest; code: string }) {
    const { data, setData, post, processing, errors } = useForm({ code });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        post(`${contest.url}/entry/join`, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit}>
            <Panel title={code ? t('You are invited to a team') : t('Join a team with its code')}>
                {code && <Late contest={contest} />}
                <InputField
                    label={t('Code of the team')}
                    dir="ltr"
                    autoComplete="off"
                    value={data.code}
                    maxLength={20}
                    onChange={(e) => setData('code', e.target.value)}
                    error={errors.code ?? (errors as Record<string, string>).entry}
                    required
                />
                <div className="flex flex-wrap gap-2">
                    <Button type="submit" size="sm" disabled={processing}>
                        {t('Join the team')}
                    </Button>
                    {code && (
                        <Button asChild variant="ghost" size="sm">
                            <Link href={contest.url}>{t('Other ways to enter')}</Link>
                        </Button>
                    )}
                </div>
            </Panel>
        </form>
    );
}

function MyTeam({ contest, entry, choices }: { contest: Contest; entry: MyEntry; choices: Choice[] }) {
    const { user_handle: me } = usePage().props.auth.user;
    const [copied, setCopied] = useState<boolean | null>(null);
    const isFinal = contest.round === 'final';
    const link = `${window.location.origin}${contest.url}?code=${entry.code}`;
    const remove = (player: Person) =>
        confirm(player.user_handle === me ? t('Leave the team and this contest?') : t('Take {name} out of the team?', { name: player.name })) &&
        router.delete(`${contest.url}/entry/${entry.id}/players/${encodeURIComponent(player.user_handle)}`, { preserveScroll: true });
    const withdraw = () =>
        confirm(isFinal ? t('Give your place in the final to the next team? This cannot be taken back.') : t('Take this team out of the contest?')) &&
        router.delete(`${contest.url}/entry/${entry.id}`, { preserveScroll: true });

    return (
        <div className="grid items-start gap-4 md:grid-cols-2">
            <Panel
                title={
                    <Done>
                        {t('Your team')}: <bdi>{entry.name}</bdi>
                    </Done>
                }
            >
                {entry.community && (
                    <p className="text-muted-foreground text-sm">
                        <bdi>{entry.community}</bdi>
                    </p>
                )}
                <ul className="divide-y text-sm">
                    {entry.players.map((player) => (
                        <li key={player.user_handle} className="flex min-h-10 items-center justify-between gap-3 py-1">
                            <bdi className="min-w-0 break-words">{player.name}</bdi>
                            {entry.canChange && (player.user_handle === me || (entry.isMine && entry.team_id === null)) && (
                                <Button size="sm" variant="ghost" onClick={() => remove(player)}>
                                    {player.user_handle === me ? t('Leave') : t('Take out')}
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
                {entry.isMine && entry.canChange && (
                    <Button variant="outline" size="sm" className="justify-self-start" onClick={withdraw}>
                        {isFinal ? t('Give the place up') : t('Withdraw')}
                    </Button>
                )}
            </Panel>
            {entry.code && (
                <Panel title={t('Invite to the team')}>
                    <p className="text-muted-foreground text-sm">
                        {t('Free places: {n}. Whoever has this code plays in your team.', { n: 3 - entry.players.length })}
                    </p>
                    <p dir="ltr" className="bg-muted rounded-md px-3 py-2 text-center font-mono text-lg font-semibold tracking-widest select-all">
                        {entry.code}
                    </p>
                    <div className="flex flex-wrap items-center gap-3">
                        <Button size="sm" variant="outline" onClick={async () => setCopied(await copyText(link))}>
                            {t('Copy the link')}
                        </Button>
                        <span role="status" className="text-muted-foreground text-sm">
                            {copied === true && t('Copied')}
                            {copied === false && t('The browser did not let us copy. Select the code and copy it yourself.')}
                        </span>
                    </div>
                </Panel>
            )}
            {choices.length > 0 && (
                <EnterForm
                    key={entry.players.map((player) => player.user_handle).join()}
                    url={contest.url}
                    teams={[entry]}
                    choices={choices}
                    isCoach={false}
                />
            )}
        </div>
    );
}
