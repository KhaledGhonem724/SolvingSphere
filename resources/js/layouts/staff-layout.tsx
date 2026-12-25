import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { type ReactNode } from 'react';

const sections = [
    { title: t('Overview'), href: '/staff', authority: 'basic_admin' },
    { title: t('Statistics'), href: '/staff/statistics', authority: 'manage_statistics' },
    { title: t('Reports'), href: '/staff/reports', authority: 'manage_tasks' },
    { title: t('Tasks'), href: '/staff/tasks', authority: 'manage_tasks' },
    { title: t('Announcements'), href: '/staff/announcements', authority: 'manage_announcements' },
    { title: t('Badges'), href: '/staff/badges', authority: 'manage_badges' },
    { title: t('Blogs'), href: '/staff/blogs/manage', authority: 'manage_blogs' },
    { title: t('Roles'), href: '/staff/roles', authority: 'manage_roles' },
    { title: t('Admins'), href: '/staff/admins', authority: 'manage_roles' },
];

interface StaffLayoutProps {
    title: string;
    /** The section this page belongs to, when the page is not the section itself. */
    parent?: BreadcrumbItem;
    actions?: ReactNode;
    children: ReactNode;
}

export default function StaffLayout({ title, parent, actions, children }: StaffLayoutProps) {
    const { url, props } = usePage();
    const path = url.split('?')[0];
    const breadcrumbs = [{ title: t('Admin pages'), href: '/staff' }, ...(parent ? [parent] : []), ...(path === '/staff' ? [] : [{ title, href: path }])];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />
            <div className="flex flex-col gap-6 p-4">
                <nav aria-label={t('Admin sections')} className="flex flex-wrap gap-x-1 border-b">
                    {sections
                        .filter((section) => props.auth.authorities.includes(section.authority))
                        .map((section) => {
                            const active = section.href === '/staff' ? path === '/staff' : path.startsWith(section.href);
                            return (
                                <Link
                                    key={section.href}
                                    href={section.href}
                                    aria-current={active ? 'page' : undefined}
                                    className={cn(
                                        'border-b-2 px-3 py-2 text-sm whitespace-nowrap',
                                        active ? 'border-primary font-medium' : 'text-muted-foreground hover:text-foreground border-transparent',
                                    )}
                                >
                                    {section.title}
                                </Link>
                            );
                        })}
                </nav>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-2xl font-bold">{title}</h1>
                    <div className="flex flex-wrap gap-2">{actions}</div>
                </div>
                {children}
            </div>
        </AppLayout>
    );
}

/** A table that scrolls sideways on small screens instead of breaking the page. */
export function DataTable({ columns, children, empty }: { columns: string[]; children: ReactNode[]; empty: string }) {
    if (children.length === 0) {
        return <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">{empty}</p>;
    }

    return (
        <div className="overflow-x-auto rounded-lg border">
            <table className="w-full text-sm [&_td]:px-4 [&_td]:py-2 [&_tr]:border-t">
                <thead className="bg-muted/50">
                    <tr className="!border-t-0 text-start">
                        {columns.map((column) => (
                            <th key={column} scope="col" className="px-4 py-2 text-start font-medium whitespace-nowrap">
                                {column}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>{children}</tbody>
            </table>
        </div>
    );
}
