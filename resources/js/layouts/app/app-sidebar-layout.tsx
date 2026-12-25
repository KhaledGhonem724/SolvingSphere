import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { FlashMessage } from '@/components/flash-message';
import { type BreadcrumbItem } from '@/types';
import { type PropsWithChildren } from 'react';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
    showNavbar = true,
}: PropsWithChildren<{
    breadcrumbs?: BreadcrumbItem[];
    showNavbar?: boolean;
}>) {
    if (!showNavbar) {
        // If navbar is hidden, render children directly without AppShell
        return <>{children}</>;
    }

    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent variant="sidebar">
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                <FlashMessage />
                {children}
            </AppContent>
        </AppShell>
    );
}
