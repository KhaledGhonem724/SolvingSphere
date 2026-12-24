import { type Community, CommunityLogo } from '@/components/community';
import { Badge } from '@/components/ui/badge';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, Link } from '@inertiajs/react';
import { type ReactNode } from 'react';

/** What the server sends to every management page. */
export interface ManagedCommunity extends Community {
    owner_id: string;
    /** Members give a university number */
    asksNumber: boolean;
    /** How many wait for an answer */
    requests: number;
    isAdmin: boolean;
    isOwner: boolean;
}

export default function ManageLayout({ community, title, children }: { community: ManagedCommunity; title: string; children: ReactNode }) {
    const inside = `/groups/${community.id}`;
    const pages = [
        { title: 'Overview', href: `${inside}/manage` },
        { title: 'Join requests', href: `${inside}/manage/requests`, count: community.requests },
        ...(community.isAdmin
            ? [
                  { title: 'People and roles', href: `${inside}/manage/people` },
                  { title: 'Page and look', href: `${inside}/edit` },
              ]
            : []),
    ];
    const here = pages.find((page) => t(page.title) === title);

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Communities'), href: '/communities' },
                { title: community.name, href: inside },
                { title: t('Manage'), href: `${inside}/manage` },
                ...(here && here !== pages[0] ? [{ title, href: here.href }] : []),
            ]}
        >
            <Head title={`${title}: ${community.name}`} />
            <div className="grid w-full max-w-6xl grid-cols-1 gap-6 p-4 lg:grid-cols-[13rem_minmax(0,1fr)]">
                <aside className="grid content-start gap-4">
                    <Link href={inside} className="flex items-center gap-3 font-semibold hover:underline">
                        <CommunityLogo community={community} />
                        <bdi className="min-w-0 break-words">{community.name}</bdi>
                    </Link>
                    <nav aria-label={t('Manage')} className="flex flex-wrap gap-1 text-sm lg:flex-col">
                        {pages.map((page) => (
                            <Link
                                key={page.href}
                                href={page.href}
                                aria-current={page === here ? 'page' : undefined}
                                className={cn(
                                    'hover:bg-accent flex items-center justify-between gap-2 rounded-md px-3 py-2',
                                    page === here && 'bg-accent font-semibold',
                                )}
                            >
                                {t(page.title)}
                                {!!page.count && <Badge className="tabular-nums">{page.count}</Badge>}
                            </Link>
                        ))}
                    </nav>
                </aside>
                <div className="grid min-w-0 content-start gap-6">
                    <h1 className="text-2xl font-bold">{title}</h1>
                    {children}
                </div>
            </div>
        </AppLayout>
    );
}
