import { EditList } from '@/components/edit-list';
import { ProgressBar } from '@/components/progress-bar';
import { RecommendButton, RecommendedMark } from '@/components/recommended';
import { RoadmapStations } from '@/components/roadmap-stations';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type Roadmap, type RoadmapPath } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';

interface RoadmapShowProps {
    roadmap: Roadmap;
    path: RoadmapPath;
    /** Whether the visitor pressed the start button before */
    started: boolean;
}

export default function RoadmapShow({ roadmap, path, started }: RoadmapShowProps) {
    const user = usePage().props.auth?.user;
    const isOwner = user?.user_handle === roadmap.owner_id;

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Roadmaps'), href: '/roadmaps' },
                { title: roadmap.title, href: `/roadmaps/${roadmap.id}` },
            ]}
        >
            <Head title={roadmap.title} />

            <div className="grid grid-cols-1 gap-6 p-4">
                <header className="grid grid-cols-1 gap-3">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                            <h1 className="min-w-0 text-2xl font-bold break-words">
                                <bdi>{roadmap.title}</bdi>
                            </h1>
                            {roadmap.recommended_at && <RecommendedMark />}
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <RecommendButton type="roadmap" list={roadmap} />
                            {isOwner && (
                                <>
                                    <EditList type="roadmap" list={roadmap} />
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="text-red-700 dark:text-red-400"
                                        onClick={() =>
                                            confirm(t('Are you sure you want to delete this entire roadmap?')) &&
                                            router.delete(`/roadmaps/${roadmap.id}`)
                                        }
                                    >
                                        <Trash2 /> {t('Delete')}
                                    </Button>
                                </>
                            )}
                        </div>
                    </div>
                    {roadmap.description && (
                        <p className="text-muted-foreground max-w-3xl break-words whitespace-pre-line">
                            <bdi>{roadmap.description}</bdi>
                        </p>
                    )}
                    {roadmap.visibility === 'private' && roadmap.share_token && (
                        <p className="text-muted-foreground text-sm">
                            {t('Private Link:')} <bdi className="break-all">{`${window.location.origin}/roadmaps/shared/${roadmap.share_token}`}</bdi>
                        </p>
                    )}
                </header>

                {path.total > 0 &&
                    (user ? (
                        <Walk roadmap={roadmap} path={path} started={started} />
                    ) : (
                        <Button asChild className="justify-self-start">
                            <Link href="/login">{t('Log in to start the path')}</Link>
                        </Button>
                    ))}

                <RoadmapStations roadmap={roadmap} path={path} canEdit={isOwner} canWalk={!!user} started={started} />
            </div>
        </AppLayout>
    );
}

/** How far the visitor is, and the button to start or go on. */
function Walk({ roadmap, path, started }: RoadmapShowProps) {
    return (
        <section aria-label={t('Your progress')} className="flex flex-wrap items-center justify-between gap-4 rounded-lg border p-4">
            <div className="grid min-w-52 flex-1 gap-2">
                <p className="flex justify-between gap-3 text-sm">
                    <span className="font-medium">{t('Stations done: {n} of {total}', { n: path.done, total: path.total })}</span>
                    <span className="text-muted-foreground tabular-nums">{path.percent}%</span>
                </p>
                <ProgressBar label={t('Your progress')} value={path.percent} />
                {started && (
                    <button
                        type="button"
                        onClick={() => router.delete(`/roadmaps/${roadmap.id}/start`, { preserveScroll: true })}
                        className="text-muted-foreground w-fit text-xs hover:underline"
                    >
                        {t('Take it off the home page')}
                    </button>
                )}
            </div>
            {!path.next ? (
                <p className="text-sm font-medium text-green-700 dark:text-green-400">{t('You finished the whole path.')}</p>
            ) : (
                <div className="flex min-w-0 flex-wrap items-center gap-3">
                    <p className="text-muted-foreground min-w-0 text-sm break-words">
                        <bdi>{path.next.title}</bdi>
                    </p>
                    {started ? (
                        <Button asChild>
                            <Link href={path.next.url}>{t('Go on from here')}</Link>
                        </Button>
                    ) : (
                        <Button onClick={() => router.post(`/roadmaps/${roadmap.id}/start`, { token: roadmap.share_token })}>
                            {t('Start the path')}
                        </Button>
                    )}
                </div>
            )}
        </section>
    );
}
