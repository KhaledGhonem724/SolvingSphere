import { type Batch, ChatRoom, type OpenChat } from '@/components/chat-room';
import { InputField } from '@/components/field';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { api } from '@/lib/api';
import { t, timeAgo } from '@/lib/i18n';
import { isLive, useChatEvents } from '@/lib/live';
import { cn } from '@/lib/utils';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Users } from 'lucide-react';
import { type FormEvent, useCallback, useEffect } from 'react';

interface ChatSummary {
    id: number;
    title: string;
    isGroup: boolean;
    unread: number;
    last: { text: string | null; author: string; mine: boolean; created_at: string } | null;
}

interface ChatProps {
    conversations: ChatSummary[];
    open: OpenChat | null;
    batch: Batch | null;
    blocked: Array<{ user_handle: string; name: string }>;
}

const POLL = 15000;

export default function Chat({ conversations, open, batch, blocked }: ChatProps) {
    const unread = usePage().props.unreadChats ?? 0;
    const form = useForm({ user_handle: '' });
    const openId = open?.id;

    const reload = useCallback(() => router.reload({ only: ['conversations', 'unreadChats'] }), []);

    // The open room reloads the list itself, after it marked the messages as read
    useChatEvents((conversation) => conversation !== openId && reload());

    useEffect(() => {
        const ask = () =>
            api<{ unread: number }>('/chat/unread').then(
                (data) => data.unread !== unread && reload(),
                () => {},
            );
        const timer = setInterval(() => !isLive() && document.visibilityState === 'visible' && ask(), POLL);
        return () => clearInterval(timer);
    }, [unread, reload]);

    const start = (e: FormEvent) => {
        e.preventDefault();
        form.post('/chat', { onSuccess: () => form.reset() });
    };

    return (
        <AppLayout breadcrumbs={[{ title: t('Chat'), href: '/chat' }]}>
            <Head title={open ? open.title : t('Chat')} />
            <h1 className="sr-only">{t('Chat')}</h1>
            {/* The room scrolls, not the page: the rest is the header, and the frame around the page */}
            <div className="flex h-[calc(100svh-3.5rem)] min-h-96 md:h-[calc(100svh-4.5rem)]">
                <aside className={cn('flex w-full flex-col overflow-y-auto md:w-72 md:shrink-0 md:border-e', open && 'hidden md:flex')}>
                    <form onSubmit={start} className="flex items-end gap-2 border-b p-3">
                        <InputField
                            label={t('Message someone')}
                            className="min-w-0 flex-1"
                            placeholder={t('Username')}
                            value={form.data.user_handle}
                            onChange={(e) => form.setData('user_handle', e.target.value)}
                            error={form.errors.user_handle}
                            autoComplete="off"
                            required
                        />
                        <Button type="submit" variant="secondary" disabled={form.processing} className={cn(form.errors.user_handle && 'self-center')}>
                            {t('Open')}
                        </Button>
                    </form>
                    {conversations.length === 0 && (
                        <p className="text-muted-foreground p-6 text-center text-sm">
                            {t('No chats yet. Write to someone, or open the chat of one of your communities.')}
                        </p>
                    )}
                    <ul>
                        {conversations.map((chat) => (
                            <li key={chat.id}>
                                <Link
                                    href={`/chat/${chat.id}`}
                                    aria-current={chat.id === openId ? 'page' : undefined}
                                    className={cn('hover:bg-accent flex items-center gap-3 border-b p-3', chat.id === openId && 'bg-accent')}
                                >
                                    <span className="min-w-0 flex-1">
                                        <span className={cn('flex items-center gap-1 text-sm', chat.unread > 0 ? 'font-bold' : 'font-medium')}>
                                            {chat.isGroup && <Users className="size-4 shrink-0" aria-label={t('Community name')} />}
                                            <bdi className="truncate">{chat.title}</bdi>
                                        </span>
                                        {chat.last && (
                                            <span className="text-muted-foreground block truncate text-xs">
                                                {chat.last.mine ? `${t('Me')}: ` : chat.isGroup && <bdi>{chat.last.author}: </bdi>}
                                                <bdi>{chat.last.text ?? t('Message deleted')}</bdi>
                                            </span>
                                        )}
                                    </span>
                                    <span className="flex shrink-0 flex-col items-end gap-1">
                                        {chat.last && <span className="text-muted-foreground text-xs">{timeAgo(chat.last.created_at)}</span>}
                                        {chat.unread > 0 && (
                                            <span className="min-w-5 rounded-full bg-red-600 px-1.5 text-center text-xs leading-5 font-semibold text-white">
                                                {chat.unread > 99 ? '99+' : chat.unread}
                                                <span className="sr-only"> {t('Unread')}</span>
                                            </span>
                                        )}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                    {blocked.length > 0 && (
                        <details className="p-3 text-sm">
                            <summary className="text-muted-foreground cursor-pointer">{t('Blocked people ({n})', { n: blocked.length })}</summary>
                            <ul className="mt-2">
                                {blocked.map((person) => (
                                    <li key={person.user_handle} className="flex items-center justify-between gap-2">
                                        <bdi className="truncate">{person.name}</bdi>
                                        <Button variant="ghost" size="sm" onClick={() => router.delete(`/block/${person.user_handle}`)}>
                                            {t('Unblock')}
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        </details>
                    )}
                </aside>
                {open && batch ? (
                    <ChatRoom key={open.id} chat={open} batch={batch} onChange={reload} />
                ) : (
                    <p className="text-muted-foreground hidden flex-1 place-content-center text-center text-sm md:grid">
                        {t('Choose a chat to open it.')}
                    </p>
                )}
            </div>
        </AppLayout>
    );
}
