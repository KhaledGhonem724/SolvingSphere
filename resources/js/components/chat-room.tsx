import { Markdown } from '@/components/markdown';
import { Button } from '@/components/ui/button';
import { api, ApiError } from '@/lib/api';
import { formatDateTime, t } from '@/lib/i18n';
import { isLive, useChatEvents } from '@/lib/live';
import { cn } from '@/lib/utils';
import { Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Send } from 'lucide-react';
import { type KeyboardEvent, useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';

interface Message {
    id: number;
    user_handle: string;
    name: string;
    /** null when it was deleted */
    html: string | null;
    created_at: string;
}

export interface Batch {
    messages: Message[];
    /** Whether older messages exist */
    more: boolean;
}

export interface OpenChat {
    id: number;
    title: string;
    /** The other person of a private chat */
    handle: string | null;
    group_id: number | null;
    blockedByMe: boolean;
    canSend: boolean;
    isAdmin: boolean;
}

interface ChatRoomProps {
    chat: OpenChat;
    batch: Batch;
    /** Something was read or sent, so the list beside it is old */
    onChange: () => void;
}

/** Without the live server, open chats ask for news this often. */
const POLL = 5000;
const MAX_LENGTH = 4000;

export function ChatRoom({ chat, batch, onChange }: ChatRoomProps) {
    const url = `/chat/${chat.id}`;
    const myHandle = usePage().props.auth.user.user_handle;
    const [messages, setMessages] = useState(batch.messages);
    const [more, setMore] = useState(batch.more);
    const [text, setText] = useState('');
    const [sending, setSending] = useState(false);
    const [error, setError] = useState('');

    const box = useRef<HTMLDivElement>(null);
    /** Whether new messages keep the end in view */
    const atEnd = useRef(true);
    /** Height before older messages were put on top */
    const heightBefore = useRef<number | null>(null);
    const lastRead = useRef(0);
    const newest = messages.at(-1)?.id ?? 0;

    const refresh = useCallback(
        () =>
            api<Batch>(`${url}/messages`).then(
                (fresh) => {
                    setMessages((old) => {
                        const start = fresh.messages[0]?.id ?? 0;
                        const older = old.filter((message) => message.id < start);
                        // More than one batch came while the page slept: start again from the newest
                        const overlaps = old.some((message) => message.id >= start);
                        if (!overlaps || older.length === 0) setMore(fresh.more);
                        const next = overlaps ? [...older, ...fresh.messages] : fresh.messages;
                        return JSON.stringify(next) === JSON.stringify(old) ? old : next;
                    });
                },
                (reason) => {
                    // No longer a member, or logged out
                    if (reason instanceof ApiError && [401, 404].includes(reason.status)) router.visit('/chat');
                },
            ),
        [url],
    );

    useChatEvents((conversation) => (conversation === null || conversation === chat.id) && refresh());

    useEffect(() => {
        const timer = setInterval(() => !isLive() && document.visibilityState === 'visible' && refresh(), POLL);
        return () => clearInterval(timer);
    }, [refresh]);

    // Read means it was on screen
    const markRead = useCallback(() => {
        if (document.visibilityState !== 'visible' || newest <= lastRead.current) return;
        lastRead.current = newest;
        api(`${url}/read`, 'POST', { last: newest }).then(onChange, () => {
            lastRead.current = 0;
        });
    }, [url, newest, onChange]);

    useEffect(() => {
        markRead();
        const shown = () => {
            markRead();
            if (document.visibilityState === 'visible') refresh();
        };
        document.addEventListener('visibilitychange', shown);
        return () => document.removeEventListener('visibilitychange', shown);
    }, [markRead, refresh]);

    useLayoutEffect(() => {
        const element = box.current;
        if (!element) return;
        if (heightBefore.current !== null) {
            element.scrollTop += element.scrollHeight - heightBefore.current;
            heightBefore.current = null;
        } else if (atEnd.current) {
            element.scrollTop = element.scrollHeight;
        }
    }, [messages]);

    const loadOlder = () =>
        api<Batch>(`${url}/messages?before=${messages[0].id}`).then(
            (older) => {
                heightBefore.current = box.current?.scrollHeight ?? null;
                setMessages((now) => [...older.messages, ...now]);
                setMore(older.more);
            },
            () => setError('Could not load. Try again.'),
        );

    const send = async () => {
        if (!text.trim() || sending) return;
        setSending(true);
        setError('');
        try {
            const message = await api<Message>(`${url}/messages`, 'POST', { content: text });
            atEnd.current = true;
            // The live event may have brought it already
            setMessages((now) => (now.some((other) => other.id === message.id) ? now : [...now, message]));
            setText('');
        } catch (reason) {
            const status = reason instanceof ApiError ? reason.status : 0;
            setError(
                status === 429
                    ? 'You are sending too fast. Wait a moment.'
                    : status === 403
                      ? 'You cannot message this person.'
                      : 'The message was not sent. Try again.',
            );
        }
        setSending(false);
    };

    const onKeyDown = (e: KeyboardEvent) => {
        // On phones Enter is the only way to a new line. While a word is being composed it ends the word.
        if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing && !window.matchMedia('(pointer: coarse)').matches) {
            e.preventDefault();
            send();
        }
    };

    const remove = (message: Message) => {
        if (!confirm(t('Delete this message for everyone?'))) return;
        api<Message>(`/chat-messages/${message.id}`, 'DELETE').then(
            (removed) => {
                setMessages((now) => now.map((other) => (other.id === removed.id ? removed : other)));
                onChange();
            },
            () => setError('Could not delete the message.'),
        );
    };

    const toggleBlock = () => {
        if (!chat.blockedByMe && !confirm(t('Block {name}? You will not get messages from each other.', { name: chat.title }))) return;
        router.visit(`/block/${chat.handle}`, { method: chat.blockedByMe ? 'delete' : 'post', preserveState: true });
    };

    return (
        <section aria-label={chat.title} className="flex min-w-0 flex-1 flex-col">
            <header className="flex items-center gap-2 border-b p-3">
                <Button asChild variant="ghost" size="icon" className="md:hidden">
                    <Link href="/chat" aria-label={t('All chats')}>
                        <ArrowLeft className="rtl:rotate-180" />
                    </Link>
                </Button>
                <h1 className="min-w-0 flex-1 truncate font-semibold">
                    {chat.group_id ? (
                        <Link href={`/groups/${chat.group_id}`} className="hover:underline">
                            <bdi>{chat.title}</bdi>
                        </Link>
                    ) : (
                        <>
                            <bdi>{chat.title}</bdi> <bdi className="text-muted-foreground text-sm font-normal">@{chat.handle}</bdi>
                        </>
                    )}
                </h1>
                {chat.handle && (
                    <Button variant="ghost" size="sm" onClick={toggleBlock}>
                        {chat.blockedByMe ? t('Unblock') : t('Block')}
                    </Button>
                )}
            </header>

            <div
                ref={box}
                onScroll={(e) => {
                    const { scrollHeight, scrollTop, clientHeight } = e.currentTarget;
                    atEnd.current = scrollHeight - scrollTop - clientHeight < 80;
                }}
                className="relative min-h-0 flex-1 overflow-y-auto p-3"
            >
                {more && (
                    <p className="mb-3 text-center">
                        <Button variant="outline" size="sm" onClick={loadOlder}>
                            {t('Older messages')}
                        </Button>
                    </p>
                )}
                {messages.length === 0 && <p className="text-muted-foreground p-6 text-center text-sm">{t('No messages yet. Say hello!')}</p>}
                <ol aria-live="polite" className="grid grid-cols-1 gap-2">
                    {messages.map((message) => {
                        const isMine = message.user_handle === myHandle;
                        return (
                            <li key={message.id} className={cn('group max-w-[85%] min-w-0', isMine ? 'justify-self-end' : 'justify-self-start')}>
                                {!isMine && chat.group_id && <bdi className="text-muted-foreground px-1 text-xs">{message.name}</bdi>}
                                <div className={cn('rounded-lg px-3 py-2', isMine ? 'bg-blue-100 dark:bg-blue-950' : 'bg-muted')}>
                                    {message.html === null ? (
                                        <p className="text-muted-foreground text-sm italic">{t('Message deleted')}</p>
                                    ) : (
                                        <Markdown html={message.html} />
                                    )}
                                </div>
                                <p className={cn('text-muted-foreground flex items-center gap-2 px-1 text-xs', isMine && 'justify-end')}>
                                    <time dateTime={message.created_at}>{formatDateTime(message.created_at)}</time>
                                    {message.html !== null && (isMine || chat.isAdmin) && (
                                        <button
                                            type="button"
                                            className="hover:text-foreground underline-offset-2 hover:underline"
                                            onClick={() => remove(message)}
                                        >
                                            {t('Delete')}
                                        </button>
                                    )}
                                    {message.html !== null && !isMine && (
                                        <Link
                                            href={`/reports/create?type=message&id=${message.id}`}
                                            className="hover:text-foreground hover:underline"
                                        >
                                            {t('Report')}
                                        </Link>
                                    )}
                                </p>
                            </li>
                        );
                    })}
                </ol>
            </div>

            <footer className="border-t p-3">
                {error && (
                    <p role="alert" className="mb-2 text-sm text-red-600 dark:text-red-400">
                        {t(error)}
                    </p>
                )}
                {chat.canSend ? (
                    <form
                        className="flex items-end gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            send();
                        }}
                    >
                        <textarea
                            dir={text ? 'auto' : undefined}
                            aria-label={t('Your message')}
                            placeholder={t('Write a message')}
                            value={text}
                            onChange={(e) => setText(e.target.value)}
                            onKeyDown={onKeyDown}
                            maxLength={MAX_LENGTH}
                            rows={Math.min(6, text.split('\n').length)}
                            className="border-input focus-visible:border-ring focus-visible:ring-ring/50 placeholder:text-muted-foreground min-h-9 flex-1 resize-none rounded-md border bg-transparent px-3 py-2 text-sm outline-none focus-visible:ring-[3px]"
                        />
                        <Button type="submit" size="icon" aria-label={t('Send')} disabled={sending || !text.trim()}>
                            <Send className="rtl:-scale-x-100" />
                        </Button>
                    </form>
                ) : (
                    <p className="text-muted-foreground text-center text-sm">
                        {chat.blockedByMe ? t('You blocked this person. Unblock to write again.') : t('You cannot message this person.')}
                    </p>
                )}
            </footer>
        </section>
    );
}
