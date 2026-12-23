import { Breadcrumbs } from '@/components/breadcrumbs';
import { ChatLink } from '@/components/chat-link';
import { LanguageSwitch } from '@/components/language-switch';
import { NotificationBell } from '@/components/notification-bell';
import { SiteSearch } from '@/components/site-search';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { type BreadcrumbItem as BreadcrumbItemType } from '@/types';
import { usePage } from '@inertiajs/react';

export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    const { auth } = usePage().props;

    return (
        <header className="border-sidebar-border/50 flex h-14 shrink-0 items-center gap-2 border-b px-4">
            <SidebarTrigger className="-ms-1" />
            <div className="min-w-0 flex-1 overflow-hidden">
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <SiteSearch />
            <LanguageSwitch />
            {auth.user && <ChatLink />}
            {auth.user && <NotificationBell />}
        </header>
    );
}
