import { EditList } from '@/components/edit-list';
import { ListProblems } from '@/components/list-problems';
import { ListProgress } from '@/components/list-progress';
import { RecommendButton, RecommendedMark } from '@/components/recommended';
import { TopicLesson } from '@/components/topic-lesson';
import { levelsOf, type Suggestion, Suggestions, TopicProblems } from '@/components/topic-problems';
import { TopicResources } from '@/components/topic-resources';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type ProblemState, type Topic } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Route, Trash2 } from 'lucide-react';

interface TopicShowProps {
    topic: Topic;
    /** The explanation, ready to show */
    html: string | null;
    /** What the visitor did with each problem, by handle */
    states: Record<string, ProblemState>;
    /** The roadmaps the visitor is on that go through this topic */
    paths: Array<{ title: string; url: string; number: number; total: number; after: { title: string; url: string } | null }>;
    /** The tag it is about */
    subject: { id: number; name: string } | null;
    /** These two are for its owner */
    suggestions: Suggestion[];
    tags: Array<{ id: number; name: string }>;
}

export default function TopicShow({ topic, html, states, paths, subject, suggestions, tags }: TopicShowProps) {
    const user = usePage().props.auth?.user;
    const isOwner = user?.user_handle === topic.owner_id;

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Topics'), href: '/topics' },
                { title: topic.title, href: `/topics/${topic.id}` },
            ]}
        >
            <Head title={topic.title} />

            <div className="grid grid-cols-1 gap-8 p-4">
                <header className="grid grid-cols-1 gap-3">
                    {paths.map((path) => (
                        <p key={path.url} className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                            <Link href={path.url} className="flex min-w-0 items-center gap-2 font-medium hover:underline">
                                <Route className="size-4 shrink-0" aria-hidden />
                                <span className="min-w-0 break-words">
                                    <bdi>{path.title}</bdi>: {t('station {n} of {total}', { n: path.number, total: path.total })}
                                </span>
                            </Link>
                            {path.after && (
                                <Link href={path.after.url} className="text-muted-foreground min-w-0 break-words hover:underline">
                                    {t('After it: {name}', { name: path.after.title })}
                                </Link>
                            )}
                        </p>
                    ))}
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                            <h1 className="min-w-0 text-2xl font-bold break-words">
                                <bdi>{topic.title}</bdi>
                            </h1>
                            {topic.recommended_at && <RecommendedMark />}
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <RecommendButton type="topic" list={topic} />
                            {isOwner && (
                                <>
                                    <EditList type="topic" list={topic} tags={tags} />
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="text-red-700 dark:text-red-400"
                                        onClick={() =>
                                            confirm(t('Are you sure you want to delete this entire topic?')) && router.delete(`/topics/${topic.id}`)
                                        }
                                    >
                                        <Trash2 /> {t('Delete')}
                                    </Button>
                                </>
                            )}
                        </div>
                    </div>
                    {topic.description && (
                        <p className="text-muted-foreground max-w-3xl break-words whitespace-pre-line">
                            <bdi>{topic.description}</bdi>
                        </p>
                    )}
                    {topic.visibility === 'private' && topic.share_token && (
                        <p className="text-muted-foreground text-sm">
                            {t('Private Link:')} <bdi className="break-all">{`${window.location.origin}/topics/shared/${topic.share_token}`}</bdi>
                        </p>
                    )}
                </header>

                <TopicLesson topic={topic} html={html} canEdit={isOwner} />
                <TopicResources topic={topic} canEdit={isOwner} />

                {user && topic.problems.length > 0 && (
                    <ListProgress
                        problems={topic.problems}
                        order={levelsOf(topic.problems).flatMap((level) => level.problems)}
                        states={states}
                        startLabel={t('Start solving')}
                        doneLabel={t('You solved the whole topic.')}
                    />
                )}
                <ListProblems type="topic" id={topic.id} problems={topic.problems} canEdit={isOwner}>
                    {(rows) => (
                        <>
                            <TopicProblems topic={topic.id} states={states} {...rows} />
                            {subject && (
                                <Link
                                    href={`/problems?tags[]=${subject.id}`}
                                    className="w-fit text-sm text-blue-700 hover:underline dark:text-blue-400"
                                >
                                    {t('All the problems about {name}', { name: subject.name })}
                                </Link>
                            )}
                            {isOwner && <Suggestions subject={subject} suggestions={suggestions} add={rows.add} />}
                        </>
                    )}
                </ListProblems>
            </div>
        </AppLayout>
    );
}
