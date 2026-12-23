import { Markdown } from '@/components/markdown';
import MarkdownEditor from '@/components/markdown-editor';
import { MessageButton } from '@/components/message-button';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { BLOG_TYPES } from '@/lib/blog-types';
import { formatDate, t, timeAgo } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Bookmark, Check, CircleCheck, Share2, ThumbsDown, ThumbsUp, UserPlus } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface Comment {
    id: number;
    content: string;
    html: string;
    commenter_id: string;
    user: { user_handle: string; name: string };
    is_accepted: boolean;
    created_at: string;
    replies: Comment[];
}

interface BlogShowProps {
    blog: {
        id: number;
        title: string;
        html: string;
        blog_type: string;
        score: number;
        owner: { user_handle: string; name: string };
        owner_id: string;
        tags: Array<{ id: number; name: string }>;
        comments: Comment[];
        created_at: string;
        is_draft: boolean;
        status: 'visible' | 'hidden';
    };
    votes: { likes: number; dislikes: number; mine: number };
    isSaved: boolean;
    isFollowing: boolean;
}

const keepScroll = { preserveScroll: true };
const countAll = (comments: Comment[]): number => comments.reduce((total, comment) => total + 1 + countAll(comment.replies), 0);

export default function BlogShow({ blog, votes, isSaved, isFollowing }: BlogShowProps) {
    const user = usePage().props.auth.user;
    const url = `/blogs/${blog.id}`;
    const isOwner = user?.user_handle === blog.owner_id;
    const isQuestion = blog.blog_type === 'question';
    const [copied, setCopied] = useState(false);

    const vote = (value: number) => router.post(`${url}/react`, { value }, keepScroll);

    const share = async () => {
        try {
            if (navigator.share) {
                await navigator.share({ title: blog.title, url: window.location.href });
            } else {
                await navigator.clipboard.writeText(window.location.href);
                setCopied(true);
                setTimeout(() => setCopied(false), 2000);
            }
        } catch {
            // Closed by the user, or not allowed by the browser
        }
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Blogs'), href: '/blogs' },
                { title: blog.title, href: url },
            ]}
        >
            <Head title={blog.title} />
            <div className="grid w-full max-w-3xl grid-cols-1 gap-6 p-4">
                <header className="grid gap-3">
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge variant="outline">{t(BLOG_TYPES[blog.blog_type] ?? blog.blog_type)}</Badge>
                        {blog.is_draft && <Badge>{t('Draft: only you can see it')}</Badge>}
                        {blog.status === 'hidden' && <Badge variant="destructive">{t('Hidden by staff')}</Badge>}
                    </div>
                    <h1 className="text-3xl font-bold break-words">
                        <bdi>{blog.title}</bdi>
                    </h1>
                    <div className="text-muted-foreground flex flex-wrap items-center gap-x-3 gap-y-2 text-sm">
                        <Link href={`/blogs?owner_id=${blog.owner.user_handle}`} className="text-foreground font-medium hover:underline">
                            <bdi>{blog.owner.name}</bdi>
                        </Link>
                        <span>{formatDate(blog.created_at)}</span>
                        {user && !isOwner && (
                            <Button
                                variant={isFollowing ? 'secondary' : 'outline'}
                                size="sm"
                                aria-pressed={isFollowing}
                                onClick={() =>
                                    router.visit(`/follow/${blog.owner_id}`, {
                                        method: isFollowing ? 'delete' : 'post',
                                        ...keepScroll,
                                        preserveState: true,
                                    })
                                }
                            >
                                {isFollowing ? <Check /> : <UserPlus />}
                                {isFollowing ? t('Following') : t('Follow')}
                            </Button>
                        )}
                        {user && !isOwner && <MessageButton handle={blog.owner_id} />}
                        {isOwner && (
                            <span className="flex gap-2">
                                <Button asChild variant="outline" size="sm">
                                    <Link href={`${url}/edit`}>{t('Edit')}</Link>
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        confirm(t('Are you sure you want to delete this blog? This action cannot be undone.')) && router.delete(url)
                                    }
                                >
                                    {t('Delete')}
                                </Button>
                            </span>
                        )}
                    </div>
                    {blog.tags.length > 0 && (
                        <div className="flex flex-wrap gap-1">
                            {blog.tags.map((tag) => (
                                <Badge key={tag.id} variant="secondary">
                                    {tag.name}
                                </Badge>
                            ))}
                        </div>
                    )}
                </header>

                <article>
                    <Markdown html={blog.html} className="text-base" />
                </article>

                {!blog.is_draft && (
                    <>
                        <div className="flex flex-wrap items-center gap-2 border-y py-3">
                            <Button
                                variant={votes.mine === 1 ? 'default' : 'outline'}
                                size="sm"
                                disabled={!user}
                                aria-pressed={votes.mine === 1}
                                aria-label={t('Like')}
                                onClick={() => vote(1)}
                            >
                                <ThumbsUp /> {votes.likes}
                            </Button>
                            <Button
                                variant={votes.mine === -1 ? 'default' : 'outline'}
                                size="sm"
                                disabled={!user}
                                aria-pressed={votes.mine === -1}
                                aria-label={t('Dislike')}
                                onClick={() => vote(-1)}
                            >
                                <ThumbsDown /> {votes.dislikes}
                            </Button>
                            {user && (
                                <Button
                                    variant={isSaved ? 'secondary' : 'outline'}
                                    size="sm"
                                    aria-pressed={isSaved}
                                    onClick={() =>
                                        router.visit(`${url}/bookmark`, { method: isSaved ? 'delete' : 'post', ...keepScroll, preserveState: true })
                                    }
                                >
                                    <Bookmark className={cn(isSaved && 'fill-current')} />
                                    {isSaved ? t('Saved') : t('Save for later')}
                                </Button>
                            )}
                            <Button variant="outline" size="sm" onClick={share}>
                                {copied ? <Check /> : <Share2 />}
                                {copied ? t('Copied!') : t('Share')}
                            </Button>
                            {user && !isOwner && (
                                <Button asChild variant="ghost" size="sm">
                                    <Link href={`/reports/create?type=blog&id=${blog.id}`}>{t('Report')}</Link>
                                </Button>
                            )}
                        </div>

                        <section className="grid grid-cols-1 gap-4">
                            <h2 className="text-xl font-bold">
                                {isQuestion ? t('Answers and comments') : t('Comments')} ({countAll(blog.comments)})
                            </h2>
                            {user ? (
                                <CommentForm blogId={blog.id} label={isQuestion ? t('Your answer') : t('Your comment')} />
                            ) : (
                                <p className="text-sm">
                                    <Link href="/login" className="underline">
                                        {t('Log in')}
                                    </Link>{' '}
                                    {t('to vote or comment.')}
                                </p>
                            )}
                            {blog.comments.length === 0 && (
                                <p className="text-muted-foreground text-sm">{t('No comments yet. Be the first to comment!')}</p>
                            )}
                            <ul className="grid grid-cols-1 gap-4">
                                {blog.comments.map((comment) => (
                                    <CommentRow key={comment.id} comment={comment} blogId={blog.id} canAccept={isQuestion && isOwner} />
                                ))}
                            </ul>
                        </section>
                    </>
                )}
            </div>
        </AppLayout>
    );
}

interface CommentFormProps {
    blogId: number;
    label: string;
    parentId?: number;
    /** The comment to change, when it is not a new one */
    comment?: Comment;
    onDone?: () => void;
}

function CommentForm({ blogId, label, parentId, comment, onDone }: CommentFormProps) {
    const { data, setData, post, put, processing, errors, reset } = useForm({ content: comment?.content ?? '', parent_id: parentId ?? null });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        const options = {
            ...keepScroll,
            onSuccess: () => {
                reset();
                onDone?.();
            },
        };
        if (comment) put(`/comments/${comment.id}`, options);
        else post(`/blogs/${blogId}/comments`, options);
    };

    return (
        <form onSubmit={submit} className="grid gap-2">
            <MarkdownEditor
                label={label}
                value={data.content}
                onChange={(value) => setData('content', value)}
                error={errors.content}
                rows={3}
                autoFocus={!!onDone}
            />
            <div className="flex gap-2">
                <Button type="submit" size="sm" disabled={processing || !data.content.trim()}>
                    {comment ? t('Save changes') : t('Post')}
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

function CommentRow({ comment, blogId, canAccept }: { comment: Comment; blogId: number; canAccept?: boolean }) {
    const user = usePage().props.auth.user;
    const isMine = user?.user_handle === comment.commenter_id;
    const [open, setOpen] = useState<'reply' | 'edit' | null>(null);
    const close = () => setOpen(null);

    return (
        <li className={cn('min-w-0 rounded-lg border p-3', comment.is_accepted && 'border-green-600 dark:border-green-500')}>
            {comment.is_accepted && (
                <p className="mb-2 flex items-center gap-1 text-sm font-medium text-green-700 dark:text-green-400">
                    <CircleCheck className="size-4" /> {t('Best answer')}
                </p>
            )}
            <p className="mb-1 text-sm">
                <bdi className="font-medium">{comment.user.name}</bdi>{' '}
                <span className="text-muted-foreground text-xs">{timeAgo(comment.created_at)}</span>
            </p>
            {open === 'edit' ? <CommentForm blogId={blogId} label={t('Edit')} comment={comment} onDone={close} /> : <Markdown html={comment.html} />}
            {user && open === null && (
                <div className="-ms-3 mt-1 flex flex-wrap">
                    <Button variant="ghost" size="sm" onClick={() => setOpen('reply')}>
                        {t('Reply')}
                    </Button>
                    {canAccept && (
                        <Button variant="ghost" size="sm" onClick={() => router.post(`/comments/${comment.id}/accept`, {}, keepScroll)}>
                            {comment.is_accepted ? t('Not the best answer') : t('Mark as best answer')}
                        </Button>
                    )}
                    {isMine && (
                        <>
                            <Button variant="ghost" size="sm" onClick={() => setOpen('edit')}>
                                {t('Edit')}
                            </Button>
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() =>
                                    confirm(t('Are you sure you want to delete this comment?')) &&
                                    router.delete(`/comments/${comment.id}`, keepScroll)
                                }
                            >
                                {t('Delete')}
                            </Button>
                        </>
                    )}
                    {!isMine && (
                        <Button asChild variant="ghost" size="sm">
                            <Link href={`/reports/create?type=comment&id=${comment.id}`}>{t('Report')}</Link>
                        </Button>
                    )}
                </div>
            )}
            {open === 'reply' && (
                <CommentForm blogId={blogId} label={t('Reply to {name}', { name: comment.user.name })} parentId={comment.id} onDone={close} />
            )}
            {comment.replies.length > 0 && (
                <ul className="mt-3 grid grid-cols-1 gap-3">
                    {comment.replies.map((reply) => (
                        <CommentRow key={reply.id} comment={reply} blogId={blogId} />
                    ))}
                </ul>
            )}
        </li>
    );
}
