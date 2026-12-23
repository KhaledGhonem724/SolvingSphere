import { Button } from '@/components/ui/button';
import { api } from '@/lib/api';
import { t } from '@/lib/i18n';
import { useChatEvents } from '@/lib/live';
import { Link, usePage } from '@inertiajs/react';
import { MessagesSquare } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';

const EVERY_MINUTE = 60_000;

/** The chat button of the header, with the number of conversations that have something new. */
export function ChatLink() {
    const { url, props } = usePage();
    const fromPage = props.unreadChats ?? 0;
    const [unread, setUnread] = useState(fromPage);
    // The chat page counts by itself, and marks as read what is on screen
    const onChat = url.startsWith('/chat');

    useEffect(() => setUnread(fromPage), [fromPage]);

    const load = useCallback(() => {
        if (onChat) return;
        api<{ unread: number }>('/chat/unread').then(
            (data) => setUnread(data.unread),
            () => {}, // The next event or minute tries again
        );
    }, [onChat]);

    useChatEvents((conversation) => conversation !== null && load());
    useEffect(() => {
        const timer = setInterval(() => document.visibilityState === 'visible' && load(), EVERY_MINUTE);
        return () => clearInterval(timer);
    }, [load]);

    return (
        <Button asChild variant="ghost" size="icon" className="relative">
            <Link href="/chat" aria-label={unread > 0 ? t('Chat, {n} unread', { n: unread }) : t('Chat')}>
                <MessagesSquare />
                {unread > 0 && (
                    <span className="absolute end-0 top-0 min-w-4 rounded-full bg-red-600 px-1 text-center text-[10px] leading-4 font-semibold text-white">
                        {unread > 99 ? '99+' : unread}
                    </span>
                )}
            </Link>
        </Button>
    );
}
