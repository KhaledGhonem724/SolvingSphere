import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { t } from '@/lib/i18n';
import { type NavGroup } from '@/types';
import { Link, usePage } from '@inertiajs/react';

export function NavMain({ groups }: { groups: NavGroup[] }) {
    const path = usePage().url.split('?')[0];

    return (
        <nav aria-label={t('Main')}>
            {groups.map((group) => (
                <SidebarGroup key={group.title} className="py-1">
                    {group.title && <SidebarGroupLabel>{t(group.title)}</SidebarGroupLabel>}
                    <SidebarMenu>
                        {group.items.map((item) => {
                            const active = [item.href, ...(item.also ?? [])].some((href) => path === href || path.startsWith(`${href}/`));
                            return (
                                <SidebarMenuItem key={item.href}>
                                    <SidebarMenuButton asChild isActive={active} tooltip={{ children: t(item.title) }}>
                                        {/* Asked for while the pointer is on it, and kept only for the click */}
                                        <Link href={item.href} prefetch cacheFor="3s" aria-current={active ? 'page' : undefined}>
                                            {item.icon && <item.icon />}
                                            <span>{t(item.title)}</span>
                                        </Link>
                                    </SidebarMenuButton>
                                </SidebarMenuItem>
                            );
                        })}
                    </SidebarMenu>
                </SidebarGroup>
            ))}
        </nav>
    );
}
