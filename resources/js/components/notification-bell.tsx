import { type NotificationItem, NotificationRow } from '@/components/notification-row';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { t } from '@/lib/i18n';
import { Link, router, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';

const EVERY_MINUTE = 60_000;

export function NotificationBell() {
    const fromPage = usePage().props.unreadNotifications ?? 0;
    const [unread, setUnread] = useState(fromPage);
    const [items, setItems] = useState<NotificationItem[] | null>(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => setUnread(fromPage), [fromPage]);

    const load = useCallback(async () => {
        try {
            const response = await fetch('/notifications/recent', { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error(String(response.status));
            const data = await response.json();
            setItems(data.items);
            setUnread(data.unread);
            setFailed(false);
        } catch {
            setFailed(true);
        }
    }, []);

    useEffect(() => {
        const timer = setInterval(() => document.visibilityState === 'visible' && load(), EVERY_MINUTE);
        return () => clearInterval(timer);
    }, [load]);

    return (
        <DropdownMenu onOpenChange={(open) => open && load()}>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="relative"
                    aria-label={unread > 0 ? t('Notifications, {n} unread', { n: unread }) : t('Notifications')}
                >
                    <Bell />
                    {unread > 0 && (
                        <span className="absolute end-0 top-0 min-w-4 rounded-full bg-red-600 px-1 text-[10px] leading-4 font-semibold text-white">
                            {unread > 99 ? '99+' : unread}
                        </span>
                    )}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="max-h-[70vh] w-80 max-w-[calc(100vw-2rem)] overflow-y-auto">
                {failed && <p className="p-4 text-center text-sm">{t('Could not load. Open this again to retry.')}</p>}
                {!failed && items?.length === 0 && <p className="text-muted-foreground p-4 text-center text-sm">{t('Nothing new yet.')}</p>}
                {!failed && !items && <p className="text-muted-foreground p-4 text-center text-sm">{t('Loading')}</p>}
                {!failed &&
                    items?.map((item) => (
                        <DropdownMenuItem key={item.id} asChild>
                            <Link href={`/notifications/${item.id}/open`}>
                                <NotificationRow item={item} />
                            </Link>
                        </DropdownMenuItem>
                    ))}
                <DropdownMenuSeparator />
                {unread > 0 && (
                    <DropdownMenuItem onSelect={() => router.post('/notifications/read-all', {}, { preserveScroll: true, preserveState: true })}>
                        {t('Mark all as read')}
                    </DropdownMenuItem>
                )}
                <DropdownMenuItem asChild>
                    <Link href="/notifications">{t('See all notifications')}</Link>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
