import { AnnouncementList, type Announcement } from '@/components/announcement-list';
import DifficultyBadge from '@/components/arena/difficulty-badge';
import { ROUND, type Round } from '@/components/championship';
import { eventTime, type GroupEventSummary } from '@/components/group-events';
import { ProgressBar } from '@/components/progress-bar';
import { MyTrainingCard, type MyTraining } from '@/components/training';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatDays, formatWeekday, t, timeAgo } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type RoadmapPath } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Check, Flame, X } from 'lucide-react';
import { type ReactNode } from 'react';

interface HomeProps {
    unfinished: Array<{ title: string; url: string; type: 'problem' | 'arena'; tried_at: string }>;
    reviews: Array<{ problem_handle: string; title: string; difficulty: string | null }>;
    daily: { problem_handle: string; title: string; difficulty: string | null; tags: string[]; solved: boolean } | null;
    week: Array<{ date: string; count: number }>;
    stats: { solved_problems: number; arena_solved: number; technical_score: number; current_streak: number };
    /** Roadmaps that were started and are not finished */
    paths: Array<RoadmapPath & { id: number; title: string; url: string }>;
    groupNews: Array<{ type: 'sheet' | 'topic' | 'blog'; title: string; group: string; url: string; created_at: string }>;
    events: Array<GroupEventSummary & { group: string | null; url: string; solved_count: number | null; plays: boolean; round: Round | null }>;
    trainings: MyTraining[];
    announcements: Announcement[];
}

const SHARED = {
    sheet: 'New sheet in {group}',
    topic: 'New topic in {group}',
    blog: 'New blog in {group}',
};

function Section({ title, children, className }: { title: ReactNode; children: ReactNode; className?: string }) {
    return (
        <Card className={cn('gap-3', className)}>
            <CardHeader>
                <CardTitle>
                    <h2>{title}</h2>
                </CardTitle>
            </CardHeader>
            <CardContent>{children}</CardContent>
        </Card>
    );
}

function Row({ href, title, note }: { href: string; title: string; note: string }) {
    return (
        <li>
            <Link href={href} className="hover:bg-accent -mx-2 block rounded-md px-2 py-2">
                <span className="block truncate text-sm font-medium">
                    <bdi>{title}</bdi>
                </span>
                <span className="text-muted-foreground text-xs">{note}</span>
            </Link>
        </li>
    );
}

/** A roadmap the user is on, and its next step */
function PathCard({ path }: { path: HomeProps['paths'][number] }) {
    return (
        <Section
            title={
                <Link href={path.url} className="hover:underline">
                    <bdi>{path.title}</bdi>
                </Link>
            }
        >
            <div className="flex flex-wrap items-center justify-between gap-4">
                <div className="grid min-w-52 flex-1 gap-2">
                    <p className="flex justify-between gap-3 text-sm">
                        <span className="min-w-0 break-words">
                            {t('Station {n} of {total}', { n: path.next!.number, total: path.total })}: <bdi>{path.next!.station}</bdi>
                        </span>
                        <span className="text-muted-foreground tabular-nums">{path.percent}%</span>
                    </p>
                    <ProgressBar label={t('Your progress')} value={path.percent} />
                </div>
                <Button asChild>
                    <Link href={path.next!.url}>{t('Go on from here')}</Link>
                </Button>
            </div>
        </Section>
    );
}

export default function Home({ unfinished, reviews, daily, week, stats, groupNews, events, trainings, paths, announcements }: HomeProps) {
    const { user } = usePage().props.auth;
    const numbers = [
        ['Problems solved', stats.solved_problems],
        ['Arena problems solved', stats.arena_solved],
        ['Technical score', stats.technical_score],
    ] as const;

    return (
        <AppLayout breadcrumbs={[{ title: t('Home'), href: '/dashboard' }]}>
            <Head title={t('Home')} />
            <div className="grid gap-4 p-4 lg:grid-cols-3">
                <div className="flex flex-wrap items-end justify-between gap-4 lg:col-span-3">
                    <h1 className="text-2xl font-bold">{t('Hello, {name}', { name: user.name })}</h1>
                    <dl className="flex gap-6">
                        {numbers.map(([label, value]) => (
                            <div key={label} className="flex flex-col-reverse">
                                <dt className="text-muted-foreground text-xs">{t(label)}</dt>
                                <dd className="text-xl font-semibold">{value}</dd>
                            </div>
                        ))}
                    </dl>
                </div>

                <div className="grid content-start gap-4 lg:col-span-2">
                    {trainings.map((training) => (
                        <MyTrainingCard key={training.id} training={training} showCommunity />
                    ))}
                    {paths.map((path) => (
                        <PathCard key={path.id} path={path} />
                    ))}
                    {reviews.length > 0 && (
                        <Section title={t('Review today')}>
                            <p className="text-muted-foreground mb-2 text-sm">{t('You solved these before. Solve them again without looking.')}</p>
                            <ul className="divide-y">
                                {reviews.map((problem) => (
                                    <li key={problem.problem_handle} className="flex items-center gap-2 py-2">
                                        <Link
                                            href={`/problems/${problem.problem_handle}`}
                                            className="min-w-0 flex-1 truncate text-sm font-medium hover:underline"
                                        >
                                            <bdi>{problem.title}</bdi>
                                        </Link>
                                        {problem.difficulty && <DifficultyBadge difficulty={problem.difficulty} />}
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            title={t('Stop reviewing')}
                                            aria-label={`${t('Stop reviewing')}: ${problem.title}`}
                                            onClick={() => router.delete(`/reviews/${problem.problem_handle}`, { preserveScroll: true })}
                                        >
                                            <X />
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        </Section>
                    )}

                    <Section title={t('Continue where you left off')}>
                        {unfinished.length === 0 ? (
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <p className="text-muted-foreground text-sm">{t('Nothing is waiting for you. Pick a new problem.')}</p>
                                <Button asChild size="sm">
                                    <Link href="/problems?state=todo">{t('Browse problems')}</Link>
                                </Button>
                            </div>
                        ) : (
                            <ul className="grid gap-x-6 sm:grid-cols-2">
                                {unfinished.map((item) => (
                                    <Row
                                        key={item.url}
                                        href={item.url}
                                        title={item.title}
                                        note={`${item.type === 'arena' ? t('Prompt Arena') : t('Problem')} · ${timeAgo(item.tried_at)}`}
                                    />
                                ))}
                            </ul>
                        )}
                    </Section>

                    {daily && (
                        <Section title={t('Problem of the day')}>
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="min-w-0 space-y-2">
                                    <p className="text-lg font-semibold">
                                        <bdi>{daily.title}</bdi>
                                    </p>
                                    <div className="flex flex-wrap items-center gap-2">
                                        {daily.difficulty && <DifficultyBadge difficulty={daily.difficulty} />}
                                        {daily.tags.map((tag) => (
                                            <Badge key={tag} variant="secondary">
                                                {tag}
                                            </Badge>
                                        ))}
                                    </div>
                                </div>
                                <div className="flex items-center gap-3">
                                    {daily.solved && (
                                        <span className="flex items-center gap-1 text-sm text-green-700 dark:text-green-400">
                                            <Check className="size-4" /> {t('Solved')}
                                        </span>
                                    )}
                                    <Button asChild variant={daily.solved ? 'outline' : 'default'}>
                                        <Link href={`/problems/${daily.problem_handle}`}>{daily.solved ? t('Open') : t('Solve it')}</Link>
                                    </Button>
                                </div>
                            </div>
                        </Section>
                    )}

                    {announcements.length > 0 && (
                        <section className="grid gap-3">
                            <h2 className="font-semibold">{t('Announcements')}</h2>
                            <AnnouncementList announcements={announcements} />
                        </section>
                    )}
                </div>

                <div className="grid content-start gap-4">
                    <Section title={t('Your streak')}>
                        <p className="flex items-center gap-2 text-2xl font-bold">
                            <Flame className="size-6 text-orange-500" aria-hidden />
                            {formatDays(stats.current_streak)}
                        </p>
                        <p className="text-muted-foreground mt-3 mb-2 text-xs">{t('Tries in the last 7 days')}</p>
                        <ol className="grid grid-cols-7 gap-1 text-center">
                            {week.map((day) => (
                                <li key={day.date}>
                                    <span
                                        className={cn(
                                            'flex h-8 items-center justify-center rounded-md text-xs font-medium',
                                            day.count > 0 ? 'bg-green-700 text-white' : 'bg-muted text-foreground/80',
                                        )}
                                    >
                                        {day.count}
                                    </span>
                                    <span className="text-muted-foreground text-[10px]">{formatWeekday(day.date)}</span>
                                </li>
                            ))}
                        </ol>
                    </Section>

                    {events.length > 0 && (
                        <Section title={t('Assignments and contests')}>
                            <ul>
                                {events.map((event) => (
                                    <Row
                                        key={event.id}
                                        href={event.url}
                                        title={event.title}
                                        note={[
                                            event.round && t(ROUND[event.round]),
                                            event.group ?? (event.plays ? t('You are registered') : t('Open to everybody')),
                                            eventTime(event),
                                            event.solved_count === null
                                                ? t('Problems: {n}', { n: event.problems_count })
                                                : t('Solved {n} of {total}', { n: event.solved_count, total: event.problems_count }),
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    />
                                ))}
                            </ul>
                        </Section>
                    )}
                    <Section title={t('From your communities')}>
                        {groupNews.length === 0 ? (
                            <p className="text-muted-foreground text-sm">
                                {t('Nothing shared yet.')}{' '}
                                <Link href="/communities" className="underline">
                                    {t('Find a community')}
                                </Link>
                            </p>
                        ) : (
                            <ul>
                                {groupNews.map((news) => (
                                    <Row
                                        key={`${news.type}-${news.url}-${news.title}`}
                                        href={news.url}
                                        title={news.title}
                                        note={`${t(SHARED[news.type], { group: news.group })} · ${timeAgo(news.created_at)}`}
                                    />
                                ))}
                            </ul>
                        )}
                    </Section>
                </div>
            </div>
        </AppLayout>
    );
}
