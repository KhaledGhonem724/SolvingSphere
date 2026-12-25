import { type Community, type CommunityEvent, CommunityLogo, JoinButton, type MemberStatus, ProblemBalloons, TYPES } from '@/components/community';
import { CommunityArt } from '@/components/community-art';
import { type TrainingOutline, TrainingOutlines } from '@/components/training';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import PublicLayout from '@/layouts/public-layout';
import { formatDateTime, formatLength, t } from '@/lib/i18n';
import { Head, Link, router } from '@inertiajs/react';

type Contest = CommunityEvent & { problems_count: number };

interface ShowProps {
    group: Community & { tagline: string | null; description: string | null; art: 'balloons' | 'lighthouse'; members_count: number };
    me: { status: MemberStatus; canRead: boolean; canManage: boolean };
    trainings: TrainingOutline[];
    next: Contest | null;
    /** Running, or the last that ended. "top" is empty for people who may not see the names of the members. */
    last: (Contest & { people: number; for_teams: boolean; top: Array<{ rank: number; name: string; solved: number }> }) | null;
}

export default function CommunityShow({ group, me, trainings, next, last }: ShowProps) {
    const inside = `/groups/${group.id}`;
    const band = { variant: 'secondary', className: 'bg-white text-neutral-900 hover:bg-white/90' } as const;

    return (
        <PublicLayout
            breadcrumbs={[
                { title: t('Communities'), href: '/communities' },
                { title: group.name, href: `/c/${group.slug}` },
            ]}
        >
            <Head title={group.name}>
                <meta name="description" content={group.tagline ?? group.description?.slice(0, 150) ?? group.name} />
            </Head>

            <section style={{ backgroundColor: group.color }} className="text-white [[role=alert]+&]:mt-4 [[role=status]+&]:mt-4">
                <div className="mx-auto grid w-full max-w-7xl items-center gap-8 px-4 py-10 sm:px-6 lg:grid-cols-12 lg:py-14">
                    <div className="grid min-w-0 gap-5 lg:col-span-7">
                        <div className="flex items-center gap-3">
                            <span className="rounded-lg bg-white p-1.5">
                                <CommunityLogo community={group} className="size-12" />
                            </span>
                            <div className="min-w-0">
                                <p className="text-lg font-semibold break-words">
                                    <bdi>{group.name}</bdi>
                                </p>
                                <p className="text-sm">
                                    {t(TYPES[group.type])}
                                    {group.city && (
                                        <>
                                            {' · '}
                                            <bdi>{group.city}</bdi>
                                        </>
                                    )}
                                    {` · ${t('Members: {n}', { n: group.members_count })}`}
                                </p>
                            </div>
                            {group.status === 'hidden' && <Badge variant="secondary">{t('Hidden by staff')}</Badge>}
                        </div>
                        <h1 dir="auto" className="text-3xl leading-tight font-bold text-balance break-words md:text-4xl rtl:text-right">
                            {group.tagline || group.name}
                        </h1>
                        {group.description && (
                            <p dir="auto" className="max-w-2xl leading-relaxed break-words whitespace-pre-wrap rtl:text-right">
                                {group.description}
                            </p>
                        )}
                        <div className="flex flex-wrap items-center gap-3">
                            {me.status === 'requested' ? (
                                <p className="rounded-md bg-white px-4 py-2 text-sm font-medium text-neutral-900">
                                    {t('Request sent. A coach will answer it.')}
                                </p>
                            ) : (
                                <JoinButton community={group} status={me.status} size="lg" {...band} />
                            )}
                            {(me.status === 'requested' || me.status === 'invited') && (
                                <button
                                    type="button"
                                    onClick={() => router.delete(`${inside}/leave`)}
                                    className="px-2 py-2 text-sm font-medium underline underline-offset-4"
                                >
                                    {me.status === 'requested' ? t('Cancel request') : t('Decline')}
                                </button>
                            )}
                            {me.canRead && (
                                <Button asChild size="lg" {...band}>
                                    <Link href={inside}>{t('Open the community')}</Link>
                                </Button>
                            )}
                            {me.canManage && (
                                <Link href={`${inside}/manage`} className="px-2 py-2 text-sm font-medium underline underline-offset-4">
                                    {t('Manage')}
                                </Link>
                            )}
                        </div>
                    </div>
                    <CommunityArt art={group.art} color={group.color} className="mx-auto w-full max-w-72 sm:max-w-80 lg:col-span-5 lg:me-0" />
                </div>
            </section>

            <div className="mx-auto grid w-full max-w-7xl gap-10 px-4 py-10 sm:px-6">
                {trainings.length > 0 && (
                    <section className="grid gap-4">
                        <h2 className="text-xl font-semibold">{t('Training levels')}</h2>
                        <TrainingOutlines trainings={trainings} canOpen={me.canRead} />
                    </section>
                )}
                {(next || last) && (
                    <div className="grid gap-6 lg:grid-cols-2">
                        {next && (
                            <section className="grid content-start gap-4 rounded-lg border p-6">
                                <h2 className="text-xl font-semibold">{t('Next contest')}</h2>
                                <div>
                                    <p className="text-lg font-semibold break-words">
                                        <bdi>{next.title}</bdi>
                                    </p>
                                    <p className="text-muted-foreground text-sm">
                                        {formatDateTime(next.starts_at)} · {formatLength(next.starts_at, next.ends_at)}
                                    </p>
                                </div>
                                <div className="grid gap-2">
                                    <p className="text-sm font-medium">{t('Problems: {n}', { n: next.problems_count })}</p>
                                    <ProblemBalloons count={next.problems_count} />
                                </div>
                                {me.canRead && <EventLink href={`${inside}/events/${next.id}`}>{t('Contest details')}</EventLink>}
                            </section>
                        )}
                        {last && (
                            <section className="grid content-start gap-4 rounded-lg border p-6">
                                <h2 className="text-xl font-semibold break-words">
                                    {last.state === 'running'
                                        ? t('Now: {title}', { title: last.title })
                                        : t('Last contest: {title}', { title: last.title })}
                                </h2>
                                <p className="text-muted-foreground text-sm">
                                    {last.for_teams ? t('Teams: {n}', { n: last.people }) : t('Took part: {n}', { n: last.people })} ·{' '}
                                    {t('Problems: {n}', { n: last.problems_count })}
                                </p>
                                {last.top.length > 0 && (
                                    <ol className="divide-y text-sm">
                                        {last.top.map((row, index) => (
                                            <li key={index} className="flex gap-4 py-2.5">
                                                <span className="text-muted-foreground w-5 font-semibold tabular-nums">{row.rank}</span>
                                                <bdi className="min-w-0 flex-1 font-semibold break-words">{row.name}</bdi>
                                                <span className="text-green-700 tabular-nums dark:text-green-400">
                                                    {t('Solved: {n}', { n: row.solved })}
                                                </span>
                                            </li>
                                        ))}
                                    </ol>
                                )}
                                {me.canRead && <EventLink href={`${inside}/events/${last.id}`}>{t('Full results')}</EventLink>}
                            </section>
                        )}
                    </div>
                )}

                <section className="grid gap-4">
                    <h2 className="text-xl font-semibold">{t('How it works')}</h2>
                    <ol className="grid gap-4 rounded-lg border p-6 text-sm leading-relaxed md:grid-cols-3">
                        <li>
                            {group.membership === 'open'
                                ? t('Join with your SolvingSphere account.')
                                : t('Ask to join with your SolvingSphere account, and a coach accepts you.')}
                        </li>
                        <li>
                            {trainings.length > 0
                                ? t('Enroll in a level, solve the sheet of each week and get judged at once.')
                                : t('Solve the assignments of your coaches and get judged at once.')}
                        </li>
                        <li>{t('Compete in the contests of the community and follow your place in the ranking.')}</li>
                    </ol>
                </section>
            </div>
        </PublicLayout>
    );
}

const EventLink = ({ href, children }: { href: string; children: React.ReactNode }) => (
    <Link href={href} className="justify-self-start text-sm font-medium underline underline-offset-4">
        {children}
    </Link>
);
