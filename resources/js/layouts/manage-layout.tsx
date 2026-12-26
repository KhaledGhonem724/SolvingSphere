import { type Community, CommunityLogo } from '@/components/community';
import { levelName, type TrainingCard } from '@/components/training';
import { Badge } from '@/components/ui/badge';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, Link, usePage } from '@inertiajs/react';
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

interface ManageLayoutProps {
    community: ManagedCommunity;
    title: string;
    /** The page of the menu this one belongs to, when it is not in the menu itself */
    section?: string;
    /** The level this page is about: it gets a menu of its own */
    training?: TrainingCard | null;
    children: ReactNode;
}

export default function ManageLayout({ community, title, section, training, children }: ManageLayoutProps) {
    const path = usePage().url.split('?')[0];
    const inside = `/groups/${community.id}`;
    const pages = [
        { title: 'Overview', href: `${inside}/manage` },
        { title: 'Join requests', href: `${inside}/manage/requests`, count: community.requests },
        { title: 'Training levels', href: `${inside}/manage/trainings` },
        { title: 'Problem workshop', href: '/workshop' },
        ...(community.isAdmin
            ? [
                  { title: 'People and roles', href: `${inside}/manage/people` },
                  { title: 'Page and look', href: `${inside}/edit` },
              ]
            : []),
    ];
    const here = pages.find((page) => (section ? page.title === section : t(page.title) === title));
    const level = training && `${inside}/manage/trainings/${training.id}`;
    const tabs = level
        ? [
              { title: 'Students', href: level, active: path === level },
              { title: 'Weeks and attendance', href: `${level}/weeks`, active: path.startsWith(`${level}/weeks`) },
              { title: 'Settings', href: `${level}/edit`, active: path === `${level}/edit` },
          ]
        : [];

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Communities'), href: '/communities' },
                { title: community.name, href: inside },
                { title: t('Manage'), href: `${inside}/manage` },
                ...(here && here !== pages[0] ? [{ title: t(here.title), href: here.href }] : []),
                ...(training && level ? [{ title: levelName(training), href: level }] : []),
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
                    {training ? (
                        <>
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h1 className="text-2xl font-bold break-words">{levelName(training)}</h1>
                                <Link href={training.url} className="text-sm font-medium underline underline-offset-4">
                                    {t('Page for students')}
                                </Link>
                            </div>
                            <nav aria-label={levelName(training)} className="flex flex-wrap gap-1 border-b">
                                {tabs.map((tab) => (
                                    <Link
                                        key={tab.href}
                                        href={tab.href}
                                        aria-current={tab.active ? 'page' : undefined}
                                        className={cn(
                                            '-mb-px border-b-2 px-3 py-2 text-sm',
                                            tab.active
                                                ? 'border-primary font-semibold'
                                                : 'text-muted-foreground hover:text-foreground border-transparent',
                                        )}
                                    >
                                        {t(tab.title)}
                                    </Link>
                                ))}
                            </nav>
                            <h2 className={tabs.some((tab) => t(tab.title) === title) ? 'sr-only' : 'text-lg font-semibold break-words'}>{title}</h2>
                        </>
                    ) : (
                        <h1 className="text-2xl font-bold">{title}</h1>
                    )}
                    {children}
                </div>
            </div>
        </AppLayout>
    );
}
