import { Markdown } from '@/components/markdown';
import MarkdownEditor from '@/components/markdown-editor';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { type Topic } from '@/types';
import { router, useForm } from '@inertiajs/react';
import { BookOpenText, Pencil } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';

/** The explanation of a topic. Its owner writes it here. */
export function TopicLesson({ topic, html, canEdit }: { topic: Topic; html: string | null; canEdit: boolean }) {
    const [writing, setWriting] = useState(false);
    if (!html && !canEdit) return null;

    return (
        <section className="grid min-w-0 grid-cols-1 gap-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-lg font-semibold">{t('The explanation')}</h2>
                {canEdit && html && !writing && (
                    <Button variant="outline" size="sm" onClick={() => setWriting(true)}>
                        <Pencil /> {t('Edit the explanation')}
                    </Button>
                )}
            </div>
            {writing ? (
                <LessonForm topic={topic} onClose={() => setWriting(false)} />
            ) : html ? (
                <Markdown html={html} className="max-w-3xl text-base" />
            ) : (
                <div className="grid justify-items-center gap-3 rounded-lg border border-dashed p-8 text-center text-sm">
                    <p className="text-muted-foreground max-w-md">
                        {t('Explain the idea in your words, with code and examples, before the problems.')}
                    </p>
                    <Button variant="outline" size="sm" onClick={() => setWriting(true)}>
                        <BookOpenText /> {t('Write the explanation')}
                    </Button>
                </div>
            )}
        </section>
    );
}

function LessonForm({ topic, onClose }: { topic: Topic; onClose: () => void }) {
    const { data, setData, put, processing, errors, isDirty } = useForm({ lesson: topic.lesson ?? '' });
    const mayLeave = () => !isDirty || confirm(t('Leave without saving what you wrote?'));

    // It can be the work of an hour
    useEffect(() => {
        if (!isDirty) return;
        const closing = (e: BeforeUnloadEvent) => e.preventDefault();
        window.addEventListener('beforeunload', closing);
        const stop = router.on('before', ({ detail: { visit } }) => {
            // Saving, and bringing a part of this page up to date, do not leave it
            if (visit.method === 'get' && visit.only.length === 0 && !visit.prefetch) return confirm(t('Leave without saving what you wrote?'));
        });
        return () => {
            window.removeEventListener('beforeunload', closing);
            stop();
        };
    }, [isDirty]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        put(`/topics/${topic.id}/lesson`, { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <form onSubmit={submit} className="grid gap-3">
            <MarkdownEditor
                label={t('The explanation')}
                value={data.lesson}
                onChange={(value) => setData('lesson', value)}
                error={errors.lesson}
                rows={18}
                placeholder={t('What is the idea? When is it used? Show it on a small example.')}
                autoFocus
            />
            <div className="flex gap-2">
                <Button type="submit" disabled={processing}>
                    {t('Save')}
                </Button>
                <Button type="button" variant="ghost" onClick={() => mayLeave() && onClose()}>
                    {t('Cancel')}
                </Button>
            </div>
        </form>
    );
}
