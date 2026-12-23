import { FlashMessage } from '@/components/flash-message';
import { LanguageSwitch } from '@/components/language-switch';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { Star, Volume2, VolumeX } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import { Buddy } from './buddy';
import { THEMES } from './rewards';
import { setSound, soundOn } from './sound';

export interface Player {
    nickname: string;
    avatar: string;
    hat: string | null;
    theme: string;
    stars: number;
    streak: number;
}

export function SoundButton() {
    const [sound, setSoundState] = useState(soundOn);

    return (
        <Button
            variant="ghost"
            size="icon"
            className="size-11 rounded-full"
            aria-pressed={sound}
            aria-label={sound ? t('Turn the sound off') : t('Turn the sound on')}
            onClick={() => {
                setSound(!sound);
                setSoundState(!sound);
            }}
        >
            {sound ? <Volume2 className="size-6" /> : <VolumeX className="size-6" />}
        </Button>
    );
}

/** The two places of a child: the games and the child's own page */
const TABS = [
    { href: '/kids', icon: '🎮', title: 'Games' },
    { href: '/kids/me', icon: '🎒', title: 'My page' },
];

interface LayoutProps {
    child?: Player;
    /** Which tab is open. Without it there are no tabs, as in a game, where the blocks need the room. */
    tab?: '/kids' | '/kids/me';
    children: ReactNode;
}

/** The kids' pages have no menu, search or links to the rest of the site. */
export default function KidsLayout({ child, tab, children }: LayoutProps) {
    return (
        <div className={cn('flex min-h-svh flex-col bg-gradient-to-b', (THEMES[child?.theme ?? 'sky'] ?? THEMES.sky).page)}>
            <header className={cn('mx-auto w-full max-w-7xl items-center gap-2 px-3 py-1 sm:px-4', child && !tab ? 'hidden lg:flex' : 'flex')}>
                {child ? (
                    <>
                        <Link href="/kids/me" className="flex min-w-0 items-center gap-2 rounded-full p-1 pe-3 text-lg font-semibold">
                            <Buddy avatar={child.avatar} hat={child.hat} className="text-3xl" />
                            <bdi className="truncate">{child.nickname}</bdi>
                        </Link>
                        <span className="ms-auto flex items-center gap-1 rounded-full bg-white/80 px-3 py-1 font-semibold dark:bg-slate-900/80">
                            <span className={child.streak ? '' : 'opacity-40 grayscale'} aria-hidden>
                                🔥
                            </span>
                            <span className="sr-only">{t('Days in a row')}</span>
                            {child.streak}
                        </span>
                        <span className="flex items-center gap-1 rounded-full bg-white/80 px-3 py-1 font-semibold dark:bg-slate-900/80">
                            <Star className="size-5 fill-amber-400 text-amber-500" aria-hidden />
                            <span className="sr-only">{t('Stars')}</span>
                            {child.stars}
                        </span>
                    </>
                ) : (
                    <>
                        <span className="me-auto text-lg font-semibold">SolvingSphere {t('Kids')}</span>
                        <LanguageSwitch className="h-11" />
                    </>
                )}
                <SoundButton />
            </header>
            <FlashMessage />
            <main className={cn('mx-auto w-full max-w-7xl flex-1 px-3 py-2 sm:p-4', tab && 'pb-24 sm:pb-28')}>{children}</main>
            {tab && (
                <nav className="fixed inset-x-0 bottom-0 z-10 border-t-2 bg-white/95 pb-[env(safe-area-inset-bottom)] dark:bg-slate-900/95">
                    <ul className="mx-auto grid max-w-md grid-cols-2 gap-2 p-2">
                        {TABS.map(({ href, icon, title }) => (
                            <li key={href}>
                                <Link
                                    href={href}
                                    aria-current={href === tab ? 'page' : undefined}
                                    className="flex h-12 items-center justify-center gap-2 rounded-2xl text-lg font-semibold aria-[current=page]:bg-sky-100 dark:aria-[current=page]:bg-sky-900"
                                >
                                    <span className="text-2xl" aria-hidden>
                                        {icon}
                                    </span>
                                    {t(title)}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </nav>
            )}
        </div>
    );
}

export function Stars({ count, className = 'size-5', pop }: { count: number; className?: string; pop?: boolean }) {
    return (
        <span className="inline-flex" role="img" aria-label={t('{n} of 3 stars', { n: count })}>
            {[1, 2, 3].map((n) => (
                <Star
                    key={n}
                    className={cn(
                        className,
                        n <= count ? 'fill-amber-400 text-amber-500' : 'text-slate-300 dark:text-slate-600',
                        pop && n <= count && 'motion-safe:animate-[kids-pop_0.5s_ease-out_both]',
                    )}
                    style={pop ? { animationDelay: `${n * 0.25}s` } : undefined}
                />
            ))}
        </span>
    );
}
