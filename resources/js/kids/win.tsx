import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { formatDays, t } from '@/lib/i18n';
import { type ReactNode, useEffect } from 'react';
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

/** The party after a level is solved. */
export function Win({ open, onClose, child, stars, advice, earned, newDay, children }: WinProps) {
    const news = earned.length > 0;
    useEffect(() => {
        // After the tune of the level itself
        const timer = open && news ? setTimeout(() => play('badge'), 700) : undefined;
        return () => clearTimeout(timer);
    }, [open, news]);

    return (
        <Dialog open={open} onOpenChange={(now) => !now && onClose()}>
            <DialogContent className="max-h-[90svh] max-w-sm justify-items-center overflow-y-auto rounded-3xl text-center">
                <div className="pointer-events-none fixed inset-0 overflow-hidden motion-reduce:hidden" aria-hidden>
                    {Array.from({ length: 24 }, (_, i) => (
                        <span
                            key={i}
                            className={`absolute top-0 h-3 w-2 rounded-sm ${PAPERS[i % PAPERS.length]}`}
                            style={{ left: `${(i * 37) % 100}%`, animation: `kids-fall ${2 + (i % 5) * 0.4}s linear ${(i % 7) * 0.15}s both` }}
                        />
                    ))}
                </div>
                <Buddy avatar={child.avatar} hat={child.hat} className="pt-6 text-7xl motion-safe:animate-[kids-jump_0.8s_ease_3]" />
                <DialogTitle className="text-3xl">{t('Well done!')}</DialogTitle>
                <Stars count={stars} className="size-12" pop />
                <DialogDescription className="text-base">{advice ?? t('I like how you think!')}</DialogDescription>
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
            </DialogContent>
        </Dialog>
    );
}
