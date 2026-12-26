import { FlashMessage } from '@/components/flash-message';
import { LanguageSwitch } from '@/components/language-switch';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { type ReactNode } from 'react';

const links = [
    { title: 'Problems', href: '/problems' },
    { title: 'Contests', href: '/contests' },
    { title: 'Communities', href: '/communities' },
    { title: 'Blogs', href: '/blogs' },
];

/** For pages that visitors open too: they get a simple bar on top, and people who are signed in keep their menu. */
export default function PublicLayout({ breadcrumbs, children }: { breadcrumbs: BreadcrumbItem[]; children: ReactNode }) {
    const { props, url } = usePage();
    if (props.auth.user) return <AppLayout breadcrumbs={breadcrumbs}>{children}</AppLayout>;

    const isHere = (href: string) => url.startsWith(href) || (href === '/communities' && url.startsWith('/c/'));

    return (
        <div className="bg-background flex min-h-screen flex-col">
            <a href="#content" className="bg-background sr-only z-50 rounded-md border px-3 py-2 text-sm focus:not-sr-only focus:absolute focus:m-2">
                {t('Skip to the content')}
            </a>
            <header className="border-b">
                <div className="mx-auto flex min-h-14 w-full max-w-7xl flex-wrap items-center gap-x-6 px-4 sm:px-6">
                    <Link href="/" className="py-3 text-lg font-bold" dir="ltr">
                        SolvingSphere
                    </Link>
                    <nav aria-label={t('Main')} className="order-last flex w-full gap-5 pb-2 text-sm md:order-none md:w-auto md:pb-0">
                        {links.map(({ title, href }) => (
                            <Link
                                key={href}
                                href={href}
                                aria-current={isHere(href) ? 'page' : undefined}
                                className={isHere(href) ? 'py-1 font-semibold' : 'text-muted-foreground hover:text-foreground py-1'}
                            >
                                {t(title)}
                            </Link>
                        ))}
                    </nav>
                    <div className="ms-auto flex items-center gap-1 sm:gap-2">
                        <LanguageSwitch />
                        <Button asChild variant="ghost" size="sm">
                            <Link href="/login">{t('Log in')}</Link>
                        </Button>
                        <Button asChild size="sm" className="hidden sm:inline-flex">
                            <Link href="/register">{t('Create account')}</Link>
                        </Button>
                    </div>
                </div>
            </header>
            <FlashMessage />
            <main id="content" className="flex flex-1 flex-col">
                {children}
            </main>
        </div>
    );
}
