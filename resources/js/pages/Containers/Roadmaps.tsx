import { ProgressBar } from '@/components/progress-bar';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';

type Roadmap = {
    id: number;
    title: string;
    description: string;
    visibility: 'public' | 'private';
    owner_id: string;
    share_token?: string | null;
    topics_count: number;
};

type PageProps = {
    roadmaps: Roadmap[];
    authHandle: string;
    /** How much of those the visitor started is done, by id */
    started: Record<number, number>;
};

export default function RoadmapsPage({ roadmaps, authHandle, started }: PageProps) {
    const [search, setSearch] = useState('');
    const [onlyMine, setOnlyMine] = useState(false);

    const filteredRoadmaps = roadmaps.filter((roadmap) => {
        const matchesSearch = roadmap.title.toLowerCase().includes(search.toLowerCase());
        const matchesOwner = onlyMine ? roadmap.owner_id === authHandle : true;
        return matchesSearch && matchesOwner;
    });

    return (
        <AppLayout breadcrumbs={[{ title: t('Roadmaps'), href: '/roadmaps' }]}>
            <Head title={t('All Roadmaps')} />

            <div className="space-y-4 p-4">
                <h1 className="text-2xl font-bold">{t('Roadmaps')}</h1>
                <div className="flex flex-col items-start justify-between gap-4 md:flex-row md:items-center">
                    <Input
                        type="text"
                        aria-label={t('Search roadmaps...')}
                        placeholder={t('Search roadmaps...')}
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="w-full max-w-md"
                    />

                    <div className="flex w-full flex-col items-start gap-2 sm:w-auto sm:flex-row sm:items-center sm:gap-4">
                        <div className="flex items-center gap-2 text-sm">
                            <span aria-hidden="true">{t('Show only my roadmaps')}</span>
                            <button
                                type="button"
                                role="switch"
                                aria-checked={onlyMine}
                                aria-label={t('Show only my roadmaps')}
                                onClick={() => setOnlyMine(!onlyMine)}
                                className={`relative inline-flex h-6 w-11 items-center rounded-full transition-colors duration-300 ${
                                    onlyMine ? 'bg-green-600' : 'bg-gray-500'
                                }`}
                            >
                                <span
                                    className={`inline-block h-4 w-4 transform rounded-full bg-white transition-transform duration-300 ${
                                        onlyMine ? 'translate-x-6 rtl:-translate-x-6' : 'translate-x-1 rtl:-translate-x-1'
                                    }`}
                                />
                            </button>
                        </div>

                        <Link href={route('roadmaps.create')} className="w-full sm:w-auto">
                            <Button className="w-full sm:w-auto">{t('Create Roadmap')}</Button>
                        </Link>
                    </div>
                </div>

                {filteredRoadmaps.length === 0 && (
                    <p className="text-muted-foreground rounded-lg border p-8 text-center text-sm">
                        {roadmaps.length === 0
                            ? t('No roadmaps yet. A roadmap puts topics in the order to learn them.')
                            : t('No roadmaps match what you chose.')}
                    </p>
                )}

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 md:grid-cols-3">
                    {filteredRoadmaps.map((roadmap) => (
                        <Card key={roadmap.id}>
                            <CardHeader>
                                <CardTitle>{roadmap.title}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <p>{t('Topics: {n}', { n: roadmap.topics_count })}</p>
                                <p className="text-muted-foreground text-sm">{roadmap.description}</p>
                                {roadmap.id in started && (
                                    <div className="my-2 flex items-center gap-3">
                                        <ProgressBar label={t('Your progress')} value={started[roadmap.id]} className="flex-1" />
                                        <span className="text-muted-foreground text-xs tabular-nums">{started[roadmap.id]}%</span>
                                    </div>
                                )}

                                {roadmap.visibility === 'public' ? (
                                    <>
                                        <Link
                                            href={route('roadmaps.show', roadmap.id)}
                                            className="mt-2 inline-block text-blue-700 hover:underline dark:text-blue-400"
                                        >
                                            {t('View Roadmap')}
                                        </Link>
                                        <div className="text-muted-foreground mt-1 text-sm">
                                            {t('Link:')} <span className="break-all">{`${window.location.origin}/roadmaps/${roadmap.id}`}</span>
                                        </div>
                                    </>
                                ) : roadmap.share_token ? (
                                    <>
                                        <Link
                                            href={route('roadmaps.shared', { token: roadmap.share_token })}
                                            className="mt-2 inline-block text-blue-700 hover:underline dark:text-blue-400"
                                        >
                                            {t('View Roadmap')}
                                        </Link>
                                        <div className="text-muted-foreground mt-1 text-sm">
                                            {t('Private Link:')}{' '}
                                            <span className="break-all">{`${window.location.origin}/roadmaps/shared/${roadmap.share_token}`}</span>
                                        </div>
                                    </>
                                ) : (
                                    <div className="mt-2 text-sm text-red-600 dark:text-red-400">{t('Private link not available')}</div>
                                )}
                            </CardContent>
                        </Card>
                    ))}
                </div>
            </div>
        </AppLayout>
    );
}
