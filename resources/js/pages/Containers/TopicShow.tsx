import { ListProblems } from '@/components/list-problems';
import { TopicProblems } from '@/components/topic-problems';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type Topic } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';

export default function TopicShow({ topic }: { topic: Topic }) {
    const { delete: destroy } = useForm();
    const user = usePage().props.auth?.user;

    const handleDeleteTopic = () => {
        if (confirm(t('Are you sure you want to delete this entire topic?'))) {
            destroy(route('topics.destroy', topic.id));
        }
    };

    const isOwner = user?.user_handle === topic.owner_id;

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Topics'), href: '/topics' },
                { title: topic.title, href: `/topics/${topic.id}` },
            ]}
        >
            <Head title={topic.title} />

            <div className="space-y-6 p-4">
                <div className="flex items-center justify-between">
                    <h1 className="text-2xl font-bold">{topic.title}</h1>
                    {isOwner && (
                        <div className="flex gap-2">
                            <Button variant="destructive" onClick={handleDeleteTopic}>
                                {t('Delete Topic')}
                            </Button>
                        </div>
                    )}
                </div>

                <p className="text-muted-foreground">{topic.description}</p>

                {topic.visibility === 'private' && topic.share_token && (
                    <div className="text-muted-foreground text-sm">
                        {t('Private Link:')} <span className="break-all">{`${window.location.origin}/topics/shared/${topic.share_token}`}</span>
                    </div>
                )}

                <ListProblems type="topic" id={topic.id} problems={topic.problems} canEdit={isOwner}>
                    {(rows) => <TopicProblems topic={topic.id} {...rows} />}
                </ListProblems>
            </div>
        </AppLayout>
    );
}
