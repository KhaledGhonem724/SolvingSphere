import { InputField, SelectField } from '@/components/field';
import MarkdownEditor from '@/components/markdown-editor';
import TagInput from '@/components/tag-input';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { BLOG_TYPES } from '@/lib/blog-types';
import { t } from '@/lib/i18n';
import { Head, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface BlogFormProps {
    blog: { id: number; title: string; content: string; blog_type: string; is_draft: boolean; tags: string[] } | null;
    tags: string[];
}

export default function BlogForm({ blog, tags }: BlogFormProps) {
    const { data, setData, transform, post, put, processing, errors } = useForm({
        title: blog?.title ?? '',
        content: blog?.content ?? '',
        blog_type: blog?.blog_type ?? 'discussion',
        tags: blog?.tags ?? ([] as string[]),
    });
    const isPublished = blog !== null && !blog.is_draft;
    const title = blog ? t('Edit Blog') : t('Write a blog');

    const save = (is_draft: boolean) => {
        transform((form) => ({ ...form, is_draft }));
        if (blog) put(`/blogs/${blog.id}`);
        else post('/blogs');
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        save(false);
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Blogs'), href: '/blogs' },
                { title, href: blog ? `/blogs/${blog.id}/edit` : '/blogs/create' },
            ]}
        >
            <Head title={title} />
            <form onSubmit={submit} className="grid w-full max-w-3xl gap-5 p-4">
                <h1 className="text-2xl font-bold">{title}</h1>
                <InputField
                    label={t('Title')}
                    dir="auto"
                    value={data.title}
                    onChange={(e) => setData('title', e.target.value)}
                    error={errors.title}
                    maxLength={255}
                    required
                />
                <SelectField
                    label={t('Blog Type')}
                    value={data.blog_type}
                    onChange={(value) => setData('blog_type', value)}
                    options={Object.entries(BLOG_TYPES).map(([value, label]) => ({ value, label: t(label) }))}
                    error={errors.blog_type}
                />
                <MarkdownEditor
                    label={t('Content')}
                    value={data.content}
                    onChange={(value) => setData('content', value)}
                    error={errors.content}
                    rows={16}
                    placeholder={t('Write in plain text or Markdown.')}
                />
                <TagInput value={data.tags} onChange={(value) => setData('tags', value)} suggestions={tags} error={errors.tags} />
                <div className="flex flex-wrap gap-2">
                    <Button type="submit" disabled={processing || !data.content.trim()}>
                        {isPublished ? t('Save changes') : t('Publish')}
                    </Button>
                    {!isPublished && (
                        <Button
                            type="button"
                            variant="outline"
                            disabled={processing || !data.title.trim() || !data.content.trim()}
                            onClick={() => save(true)}
                        >
                            {t('Save as draft')}
                        </Button>
                    )}
                    <Button type="button" variant="ghost" onClick={() => window.history.back()}>
                        {t('Cancel')}
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
