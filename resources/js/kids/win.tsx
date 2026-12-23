import { Button } from '@/components/ui/button';
import { formatDays, t } from '@/lib/i18n';
import { type KeyboardEvent, type ReactNode, useEffect, useRef } from 'react';
import { Buddy } from './buddy';
import { type Player, Stars } from './layout';
import { BADGES } from './rewards';
import { play } from './sound';

const PAPERS = ['bg-pink-400', 'bg-sky-400', 'bg-amber-400', 'bg-green-400', 'bg-violet-400'];

interface WinProps {
    open: boolean;
    onClose: () => void;
    child: Player;
    stars: number;
    /** How to get more stars */
    advice: string | null;
    earned: string[];
    newDay: boolean;
    children: ReactNode;
}

/**
 * The party after a level is solved. It is a plain layer and not the site's dialog, which locks the rest of the page:
 * on an iPhone the page did not answer after it opened over the blocks.
 */
export function Win({ open, onClose, child, stars, advice, earned, newDay, children }: WinProps) {
    const news = earned.length > 0;
    const box = useRef<HTMLDivElement>(null);
    useEffect(() => {
        if (open) box.current?.focus({ preventScroll: true });
    }, [open]);
    useEffect(() => {
        // After the tune of the level itself
        const timer = open && news ? setTimeout(() => play('badge'), 700) : undefined;
        return () => clearTimeout(timer);
    }, [open, news]);

    if (!open) return null;

    const keys = (e: KeyboardEvent) => {
        if (e.key === 'Escape') onClose();
        if (e.key !== 'Tab') return;
        // The page behind is covered, so the keyboard stays here
        const stops = Array.from(box.current!.querySelectorAll<HTMLElement>('a, button'));
        const at = stops.indexOf(document.activeElement as HTMLElement);
        e.preventDefault();
        stops[e.shiftKey ? (at <= 0 ? stops.length - 1 : at - 1) : (at + 1) % stops.length].focus();
    };

    return (
        <div
            className="fixed inset-0 z-40 grid place-items-center overflow-y-auto bg-black/70 p-4"
            onClick={(e) => e.target === e.currentTarget && onClose()}
        >
            <div className="pointer-events-none fixed inset-0 overflow-hidden motion-reduce:hidden" aria-hidden>
                {Array.from({ length: 20 }, (_, i) => (
                    <span
                        key={i}
                        className={`absolute top-0 h-3 w-2 rounded-sm ${PAPERS[i % PAPERS.length]}`}
                        style={{ left: `${(i * 37) % 100}%`, animation: `kids-fall ${2 + (i % 5) * 0.4}s linear ${(i % 7) * 0.15}s both` }}
                    />
                ))}
            </div>
            <div
                ref={box}
                role="dialog"
                aria-modal="true"
                aria-labelledby="kids-win"
                tabIndex={-1}
                onKeyDown={keys}
                className="bg-background relative grid w-full max-w-sm justify-items-center gap-4 rounded-3xl border-2 p-5 text-center outline-none"
            >
                <Buddy avatar={child.avatar} hat={child.hat} className="pt-6 text-7xl motion-safe:animate-[kids-jump_0.8s_ease_3]" />
                <h2 id="kids-win" className="text-3xl font-bold">
                    {t('Well done!')}
                </h2>
                <Stars count={stars} className="size-12" pop />
                <p className="text-muted-foreground">{advice ?? t('I like how you think!')}</p>
                {newDay && (
                    <p className="w-full rounded-2xl bg-orange-100 p-3 text-lg font-semibold dark:bg-orange-950">
                        <span aria-hidden>🔥</span> {t('The flame is bigger: {days}', { days: formatDays(child.streak) })}
                    </p>
                )}
                {earned.map((id) => (
                    <p
                        key={id}
                        className="flex w-full items-center gap-3 rounded-2xl border-2 border-amber-400 bg-amber-50 p-3 text-start motion-safe:animate-[kids-pop_0.5s_ease-out_both] dark:bg-amber-950"
                    >
                        <span className="text-4xl" aria-hidden>
                            {BADGES[id].icon}
                        </span>
                        <span>
                            <span className="block text-sm">{t('New badge!')}</span>
                            <strong className="text-lg">{t(BADGES[id].title)}</strong>
                        </span>
                    </p>
                ))}
                <div className="flex w-full flex-wrap gap-2">
                    {children}
                    <Button variant="ghost" className="h-14 rounded-2xl" onClick={onClose}>
                        {t('Stay here')}
                    </Button>
                </div>
            </div>
        </div>
    );
}
