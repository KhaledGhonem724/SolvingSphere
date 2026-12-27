import { ROUND } from '@/components/championship';
import { Balloon, letterOf } from '@/components/community';
import { clock, colorOf, type Contest, useContestUpdates, useServerTime } from '@/components/contest';
import { FlashMessage } from '@/components/flash-message';
import { Badge } from '@/components/ui/badge';
import PublicLayout from '@/layouts/public-layout';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, Link, usePage } from '@inertiajs/react';
import { Check, Snowflake, Trophy } from 'lucide-react';
import { type ReactNode, useEffect, useRef } from 'react';

interface ContestLayoutProps {
    contest: Contest;
    title: string;
    /** More props that change while the contest runs */
    updates?: string[];
    /** Seconds between two looks for news */
    every?: number;
    /** The problem that is open: the page has no menu of the site then, only that of the contest */
    problem?: number;
    children: ReactNode;
}

const seenKey = (contest: Contest) => `contest-seen:${contest.id}`;
/** The answers up to now are read. */
export const markRead = (contest: Contest) => contest.answered_at && localStorage.setItem(seenKey(contest), contest.answered_at);

export default function ContestLayout({ contest, title, updates = [], every = 20, problem, children }: ContestLayoutProps) {
    useContestUpdates(contest, updates, every);
    const time = useServerTime(contest.now);
    // On a phone the open tab can be outside the row
    const nav = useRef<HTMLElement>(null);
    useEffect(() => nav.current?.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest', inline: 'center' }), []);
    const { url: address, props } = usePage();
    const path = address.split('?')[0];
    const { state, me, url, community } = contest;
    const focused = problem !== undefined;
    const color = colorOf(contest);
    const { round, championship_id } = contest;
    const home = round
        ? { title: contest.title, href: `/championships/${championship_id}` }
        : community
          ? { title: community.name, href: `/groups/${community.id}?tab=events` }
          : { title: t('Contests'), href: '/contests' };

    const left = new Date(state === 'upcoming' ? contest.starts_at : contest.ends_at).getTime() - time;
    const freeze = contest.freezes_at && state === 'running' && !contest.frozen ? new Date(contest.freezes_at).getTime() - time : null;
    const unread =
        !contest.isCoach &&
        !!contest.answered_at &&
        contest.answered_at > (localStorage.getItem(seenKey(contest)) ?? '') &&
        !path.endsWith('/questions');

    const tabs: Array<{ title: string; href: string; active?: boolean; count?: number; news?: boolean }> = [
        { title: 'Problems', href: url, active: path === url || focused },
        { title: 'Scoreboard', href: `${url}/scoreboard` },
        { title: contest.isCoach ? 'All solutions' : contest.for_teams ? 'Solutions of my team' : 'My solutions', href: `${url}/submissions` },
        { title: 'Questions', href: `${url}/questions`, count: contest.waiting, news: unread },
        ...(state === 'ended' || contest.isCoach ? [{ title: 'Explanations and practice', href: `${url}/explanations` }] : []),
        ...(state !== 'upcoming' && contest.isCoach
            ? [{ title: 'Similar solutions', href: `${url}/similar`, active: path.startsWith(`${url}/similar`) }]
            : []),
    ];

    const page = (
        <div className="grid grid-cols-1 content-start">
            <Head title={`${title}: ${contest.title}`} />
            <header className={cn('grid gap-x-8 gap-y-3 border-b px-4 pt-4', !props.auth.user && 'pb-4')}>
                <div className="flex flex-wrap items-center justify-between gap-x-8 gap-y-3">
                    <div className="grid min-w-0 gap-1">
                        {focused && (
                            <Link href={home.href} className="text-muted-foreground text-sm hover:underline">
                                <bdi>{home.title}</bdi>
                            </Link>
                        )}
                        <h1 className="flex flex-wrap items-center gap-3 text-xl font-bold break-words sm:text-2xl">
                            <bdi>{contest.title}</bdi>
                            {round && <Badge variant="secondary">{t(ROUND[round])}</Badge>}
                            <StateBadge state={state} />
                        </h1>
                    </div>
                    {state !== 'ended' && (
                        <p className="flex items-baseline gap-2">
                            <span role="timer" dir="auto" className="text-2xl font-bold tabular-nums">
                                {clock(left)}
                            </span>
                            <span className="text-muted-foreground text-sm">{state === 'upcoming' ? t('until it starts') : t('time left')}</span>
                        </p>
                    )}
                    {me && (
                        <p className="flex items-center gap-2 rounded-md border px-3 py-2 text-sm font-medium">
                            <Trophy className="size-4" style={{ color }} aria-hidden />
                            <span>
                                <bdi>{me.name}</bdi>
                                {me.rank && <> · {t('Place {n}', { n: me.rank })}</>}
                                {state !== 'upcoming' && <> · {t('Solved: {n}', { n: me.solved })}</>}
                            </span>
                        </p>
                    )}
                </div>
                {(contest.frozen || freeze !== null) && (
                    <p className="text-muted-foreground flex items-center gap-2 text-sm">
                        <Snowflake className="size-4 shrink-0 text-sky-600 dark:text-sky-400" aria-hidden />
                        {!contest.frozen
                            ? t('The scoreboard freezes in {time}', { time: clock(freeze ?? 0) })
                            : state === 'ended'
                              ? t('The last results are hidden until a coach shows them.')
                              : t('The scoreboard is frozen: the results since {n} minutes before the end are hidden.', {
                                    n: Math.round((new Date(contest.ends_at).getTime() - new Date(contest.freezes_at!).getTime()) / 60000),
                                })}
                    </p>
                )}
                {/* Visitors see the first page only, which has a way in */}
                <nav ref={nav} aria-label={t('Pages of the contest')} hidden={!props.auth.user} className="-mx-1 flex gap-1 overflow-x-auto px-1">
                    {tabs.map((tab) => {
                        const active = tab.active ?? path === tab.href;
                        return (
                            <Link
                                key={tab.href}
                                href={tab.href}
                                aria-current={active ? 'page' : undefined}
                                style={active ? { borderColor: color } : undefined}
                                className={cn(
                                    'flex items-center gap-2 border-b-2 px-3 py-2 text-sm whitespace-nowrap',
                                    active ? 'font-semibold' : 'text-muted-foreground hover:text-foreground border-transparent',
                                )}
                            >
                                {t(tab.title)}
                                {!!tab.count && <Badge className="tabular-nums">{tab.count}</Badge>}
                                {tab.news && <Badge variant="destructive">{t('New answer')}</Badge>}
                            </Link>
                        );
                    })}
                </nav>
            </header>
            {focused && <Strip contest={contest} problem={problem} />}
            {children}
        </div>
    );

    return focused ? (
        <main className="bg-background min-h-screen">
            <FlashMessage />
            {page}
        </main>
    ) : (
        <PublicLayout
            breadcrumbs={[
                ...(community ? [{ title: t('Communities'), href: '/communities' }] : round ? [{ title: t('Contests'), href: '/contests' }] : []),
                home,
                { title: round ? t(ROUND[round]) : contest.title, href: url },
            ]}
        >
            {page}
        </PublicLayout>
    );
}

export function StateBadge({ state }: { state: Contest['state'] }) {
    if (state !== 'running') return <Badge variant="outline">{state === 'ended' ? t('Ended') : t('Not started')}</Badge>;

    return (
        <Badge variant="destructive" className="gap-1.5">
            <span className="size-2 rounded-full bg-current motion-safe:animate-pulse" aria-hidden />
            {t('Live')}
        </Badge>
    );
}

/** One balloon for each problem: full when my side solved it. */
function Strip({ contest, problem }: { contest: Contest; problem: number }) {
    return (
        <nav aria-label={t('Problems')} className="flex flex-wrap items-center gap-3 border-b px-4 py-3">
            {contest.problems.map(({ problem_handle, title }, index) => {
                const state = contest.me?.cells[index]?.state;
                const words = state === 'solved' ? t('Solved') : state === 'tried' ? t('Not solved yet') : null;
                return (
                    <Link
                        key={problem_handle}
                        href={`${contest.url}/problems/${problem_handle}`}
                        aria-current={index === problem ? 'page' : undefined}
                        aria-label={[`${letterOf(index)}: ${title}`, words].filter(Boolean).join(' · ')}
                        title={title ?? undefined}
                        className={cn('relative rounded-full', index === problem && 'ring-foreground ring-offset-background ring-2 ring-offset-2')}
                    >
                        <Balloon index={index} full={state === 'solved'} className="size-10 text-base" />
                        {state === 'solved' && (
                            <span className="bg-background absolute -end-1 -bottom-1 rounded-full border p-0.5 text-green-700 dark:text-green-400">
                                <Check className="size-3" aria-hidden />
                            </span>
                        )}
                        {state === 'tried' && (
                            <span
                                aria-hidden
                                className="bg-background absolute -end-1 -bottom-1 min-w-5 rounded-full border px-1 text-center text-xs text-amber-700 dark:text-amber-400"
                            >
                                {contest.me?.cells[index].wrong}
                            </span>
                        )}
                    </Link>
                );
            })}
        </nav>
    );
}
