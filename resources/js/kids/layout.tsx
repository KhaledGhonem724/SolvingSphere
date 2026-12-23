import { FlashMessage } from '@/components/flash-message';
import { LanguageSwitch } from '@/components/language-switch';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { Link, router } from '@inertiajs/react';
import { LogOut, Star, Volume2, VolumeX } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import { AVATARS } from './avatars';
import { setSound, soundOn } from './sound';

export interface Player {
    nickname: string;
    avatar: string;
    stars: number;
}

/** The kids' pages have no menu, search or links to the rest of the site. */
export default function KidsLayout({ child, children }: { child?: Player; children: ReactNode }) {
    const [sound, setSoundState] = useState(soundOn);

    const toggle = () => {
        setSound(!sound);
        setSoundState(!sound);
    };

    return (
        <div className="flex min-h-svh flex-col bg-gradient-to-b from-sky-50 to-white dark:from-slate-900 dark:to-slate-950">
            <header className="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                {child ? (
                    <Link href="/kids" className="flex items-center gap-2 rounded-full p-1 text-lg font-semibold">
                        <span className="text-3xl" aria-hidden>
                            {AVATARS[child.avatar]}
                        </span>
                        <bdi>{child.nickname}</bdi>
                        <span className="flex items-center gap-1 text-amber-600 dark:text-amber-400" title={t('Stars')}>
                            <Star className="size-5 fill-current" aria-hidden />
                            <span className="sr-only">{t('Stars')}</span>
                            {child.stars}
                        </span>
                    </Link>
                ) : (
                    <span className="text-lg font-semibold">SolvingSphere {t('Kids')}</span>
                )}
                <div className="flex items-center gap-1">
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-11"
                        aria-pressed={sound}
                        aria-label={sound ? t('Turn the sound off') : t('Turn the sound on')}
                        onClick={toggle}
                    >
                        {sound ? <Volume2 className="size-6" /> : <VolumeX className="size-6" />}
                    </Button>
                    <LanguageSwitch className="h-11" />
                    {child && (
                        <Button variant="ghost" className="h-11" onClick={() => router.post('/kids/leave')}>
                            <LogOut className="size-5" />
                            {t('Leave')}
                        </Button>
                    )}
                </div>
            </header>
            <FlashMessage />
            <main className="mx-auto w-full max-w-7xl flex-1 p-4">{children}</main>
        </div>
    );
}

export function Stars({ count, className = 'size-5' }: { count: number; className?: string }) {
    return (
        <span className="inline-flex" role="img" aria-label={t('{n} of 3 stars', { n: count })}>
            {[1, 2, 3].map((n) => (
                <Star key={n} className={`${className} ${n <= count ? 'fill-amber-400 text-amber-500' : 'text-slate-300 dark:text-slate-600'}`} />
            ))}
        </span>
    );
}
