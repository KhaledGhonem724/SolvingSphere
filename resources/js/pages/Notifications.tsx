import { type NotificationItem, NotificationRow } from '@/components/notification-row';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type Paginated } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';

export default function Notifications({ items }: { items: Paginated<NotificationItem> }) {
    const unread = usePage().props.unreadNotifications ?? 0;

    return (
        <AppLayout breadcrumbs={[{ title: t('Notifications'), href: '/notifications' }]}>
            <Head title={t('Notifications')} />
            <div className="flex max-w-3xl flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-2xl font-bold">{t('Notifications')}</h1>
                    <div className="flex gap-2">
                        {unread > 0 && (
                            <Button variant="outline" size="sm" onClick={() => router.post('/notifications/read-all', {}, { preserveScroll: true })}>
                                {t('Mark all as read')}
                            </Button>
                        )}
                        <Button asChild variant="ghost" size="sm">
                            <Link href="/settings/notifications">{t('Settings')}</Link>
                        </Button>
                    </div>
                </div>
                {items.data.length === 0 && (
                    <p className="text-muted-foreground rounded-lg border p-8 text-center text-sm">
                        {t('Replies, community invitations, badges and announcements will show up here.')}
                    </p>
                )}
                {items.data.length > 0 && (
                    <ul className="divide-y rounded-lg border">
                        {items.data.map((item) => (
                            <li key={item.id}>
                                <Link href={`/notifications/${item.id}/open`} className="hover:bg-accent block px-4 py-3">
                                    <NotificationRow item={item} />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination page={items} />
            </div>
        </AppLayout>
    );
}
