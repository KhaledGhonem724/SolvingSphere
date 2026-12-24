import { Markdown } from '@/components/markdown';
import MarkdownEditor from '@/components/markdown-editor';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { t, timeAgo } from '@/lib/i18n';
import { type Paginated } from '@/types';
import { router, useForm, usePage } from '@inertiajs/react';
import { Pin } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface Post {
    id: number;
    html: string;
    is_pinned: boolean;
    created_at: string;
    author: { user_handle: string; name: string };
}

export type PostPage = Paginated<Post & { replies: Post[] }>;

interface GroupPostsProps {
    /** Address of the group */
    url: string;
    page: PostPage;
    isMember: boolean;
    /** Coaches and admins pin and delete posts */
    isCoach: boolean;
    /** Site staff may delete too */
    canDelete: boolean;
}

const keepScroll = { preserveScroll: true };

export function GroupPosts({ url, page, isMember, isCoach, canDelete }: GroupPostsProps) {
    const [replyTo, setReplyTo] = useState<number | null>(null);

    return (
        <div className="grid w-full max-w-3xl grid-cols-1 gap-5">
            {isMember && <PostForm url={url} label={t('Write to the community')} />}
            {page.data.length === 0 && <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">{t('No posts yet.')}</p>}
            <ul className="grid grid-cols-1 gap-4">
                {page.data.map((post) => (
                    <li key={post.id} className="min-w-0 rounded-lg border p-4">
                        {post.is_pinned && (
                            <p className="text-muted-foreground mb-2 flex items-center gap-1 text-xs">
                                <Pin className="size-3" /> {t('Pinned')}
                            </p>
                        )}
                        <PostBody url={url} post={post} canDelete={canDelete}>
                            {isMember && (
                                <Button variant="ghost" size="sm" onClick={() => setReplyTo(replyTo === post.id ? null : post.id)}>
                                    {t('Reply')}
                                </Button>
                            )}
                            {isCoach && (
                                <Button variant="ghost" size="sm" onClick={() => router.patch(`${url}/posts/${post.id}/pin`, {}, keepScroll)}>
                                    {post.is_pinned ? t('Unpin') : t('Pin')}
                                </Button>
                            )}
                        </PostBody>
                        {post.replies.length > 0 && (
                            <ul className="mt-3 grid grid-cols-1 gap-3 border-s ps-4">
                                {post.replies.map((reply) => (
                                    <li key={reply.id} className="min-w-0">
                                        <PostBody url={url} post={reply} canDelete={canDelete} />
                                    </li>
                                ))}
                            </ul>
                        )}
                        {replyTo === post.id && (
                            <div className="mt-3">
                                <PostForm
                                    url={url}
                                    label={t('Reply to {name}', { name: post.author.name })}
                                    parentId={post.id}
                                    onDone={() => setReplyTo(null)}
                                />
                            </div>
                        )}
                    </li>
                ))}
            </ul>
            <Pagination page={page} />
        </div>
    );
}

function PostBody({ url, post, canDelete, children }: { url: string; post: Post; canDelete: boolean; children?: React.ReactNode }) {
    const myHandle = usePage().props.auth.user.user_handle;

    return (
        <>
            <p className="mb-1 text-sm">
                <bdi className="font-medium">{post.author.name}</bdi>{' '}
                <span className="text-muted-foreground text-xs">{timeAgo(post.created_at)}</span>
            </p>
            <Markdown html={post.html} />
            <div className="-ms-3 mt-1 flex flex-wrap">
                {children}
                {(canDelete || post.author.user_handle === myHandle) && (
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => confirm(t('Delete this post?')) && router.delete(`${url}/posts/${post.id}`, keepScroll)}
                    >
                        {t('Delete')}
                    </Button>
                )}
            </div>
        </>
    );
}

function PostForm({ url, label, parentId, onDone }: { url: string; label: string; parentId?: number; onDone?: () => void }) {
    const { data, setData, post, processing, errors, reset } = useForm({ content: '', parent_id: parentId ?? null });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post(`${url}/posts`, {
            ...keepScroll,
            onSuccess: () => {
                reset();
                onDone?.();
            },
        });
    };

    return (
        <form onSubmit={submit} className="grid gap-2">
            <MarkdownEditor
                label={label}
                value={data.content}
                onChange={(value) => setData('content', value)}
                error={errors.content ?? errors.parent_id}
                rows={3}
                autoFocus={!!onDone}
            />
            <div className="flex gap-2">
                <Button type="submit" size="sm" disabled={processing || !data.content.trim()}>
                    {t('Post')}
                </Button>
                {onDone && (
                    <Button type="button" variant="ghost" size="sm" onClick={onDone}>
                        {t('Cancel')}
                    </Button>
                )}
            </div>
        </form>
    );
}
