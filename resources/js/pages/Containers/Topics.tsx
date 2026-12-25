// File: resources/js/pages/Containers/Topics.tsx

import { RecommendedMark } from '@/components/recommended';
import { SwitchField } from '@/components/switch-field';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';

type Topic = {
    id: number;
    title: string;
    description: string;
    visibility: 'public' | 'private';
    share_token?: string | null;
    owner_id: string;
    recommended_at: string | null;
    problems_count: number;
};

type PageProps = {
    topics: Topic[];
    authHandle: string;
};

export default function TopicsPage({ topics, authHandle }: PageProps) {
    const [search, setSearch] = useState('');
    const [onlyMine, setOnlyMine] = useState(false);
    const [onlyGood, setOnlyGood] = useState(false);

    const filteredTopics = topics.filter((topic) => {
        const matchesSearch = topic.title.toLowerCase().includes(search.toLowerCase());
        const matchesOwner = onlyMine ? topic.owner_id === authHandle : true;
        return matchesSearch && matchesOwner && (!onlyGood || topic.recommended_at);
    });

    return (
        <AppLayout breadcrumbs={[{ title: t('Topics'), href: '/topics' }]}>
            <Head title={t('All Topics')} />

            <div className="space-y-4 p-4">
                <h1 className="text-2xl font-bold">{t('Topics')}</h1>
                <div className="flex flex-col items-start justify-between gap-4 md:flex-row md:items-center">
                    <Input
                        type="text"
                        aria-label={t('Search topics...')}
                        placeholder={t('Search topics...')}
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="w-full max-w-md"
                    />

                    <div className="flex w-full flex-col flex-wrap items-start gap-2 sm:w-auto sm:flex-row sm:items-center sm:gap-4">
                        <SwitchField label={t('Only recommended')} checked={onlyGood} onChange={setOnlyGood} />
                        <SwitchField label={t('Show only my topics')} checked={onlyMine} onChange={setOnlyMine} />

                        <Link href={route('topics.create')} className="w-full sm:w-auto">
                            <Button className="w-full sm:w-auto">{t('Create Topic')}</Button>
                        </Link>
                    </div>
                </div>

                {filteredTopics.length === 0 && (
                    <p className="text-muted-foreground rounded-lg border p-8 text-center text-sm">
                        {topics.length === 0 ? t('No topics yet. A topic collects problems about one idea.') : t('No topics match what you chose.')}
                    </p>
                )}

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 md:grid-cols-3">
                    {filteredTopics.map((topic) => (
                        <Card key={topic.id}>
                            <CardHeader>
                                <CardTitle>{topic.title}</CardTitle>
                                {topic.recommended_at && <RecommendedMark />}
                            </CardHeader>
                            <CardContent>
                                <p>{t('Problems: {n}', { n: topic.problems_count })}</p>
                                <p className="text-muted-foreground text-sm">{topic.description}</p>

                                {topic.visibility === 'public' ? (
                                    <>
                                        <Link
                                            href={route('topics.show', topic.id)}
                                            className="mt-2 inline-block text-blue-700 hover:underline dark:text-blue-400"
                                        >
                                            {t('View Topic')}
                                        </Link>
                                        <div className="text-muted-foreground mt-1 text-sm">
                                            {t('Link:')} <span className="break-all">{`${window.location.origin}/topics/${topic.id}`}</span>
                                        </div>
                                    </>
                                ) : topic.share_token ? (
                                    <>
                                        <Link
                                            href={route('topics.shared', { token: topic.share_token })}
                                            className="mt-2 inline-block text-blue-700 hover:underline dark:text-blue-400"
                                        >
                                            {t('View Topic')}
                                        </Link>
                                        <div className="text-muted-foreground mt-1 text-sm">
                                            {t('Private Link:')}{' '}
                                            <span className="break-all">{`${window.location.origin}/topics/shared/${topic.share_token}`}</span>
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
