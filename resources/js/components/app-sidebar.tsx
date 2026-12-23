import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, useSidebar } from '@/components/ui/sidebar';
import { isRtl, t } from '@/lib/i18n';
import { navGroups } from '@/lib/navigation';
import { Link, usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import AppLogoIcon from './app-logo-icon';
import SLogoIcon from './charS-logo-icon';

const adminGroup = { title: 'Staff', items: [{ title: 'Admin pages', href: '/staff', icon: ShieldCheck }] };

export function AppSidebar() {
    const { state, isMobile } = useSidebar();
    const isAdmin = usePage().props.auth.authorities.includes('basic_admin');

    return (
        <Sidebar collapsible="icon" variant="inset" side={isRtl ? 'right' : 'left'}>
            <SidebarHeader className="border-border/40 border-b">
                <Link href="/dashboard" aria-label={t('SolvingSphere home')} className="flex h-14 items-center justify-center overflow-hidden">
                    {state === 'expanded' || isMobile ? <AppLogoIcon className="h-28 w-28 object-contain" /> : <SLogoIcon className="size-8 object-contain" />}
                </Link>
            </SidebarHeader>

            <SidebarContent className="py-2">
                <NavMain groups={isAdmin ? [...navGroups, adminGroup] : navGroups} />
            </SidebarContent>

            <SidebarFooter className="border-border/40 border-t">
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
