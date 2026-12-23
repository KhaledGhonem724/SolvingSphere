import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type ReactNode, useState } from 'react';
import { AVATARS } from './avatars';
import { HATS } from './rewards';
import { play } from './sound';

const MOVES = ['kids-jump 0.7s ease', 'kids-wiggle 0.6s ease', 'kids-spin 0.6s ease-in-out'];

interface BuddyProps {
    avatar: string;
    hat: string | null;
    className?: string;
    /** Makes it a button that moves when it is touched */
    onPet?: () => void;
}

/** The child's cartoon with what it wears. The size is the font size. */
export function Buddy({ avatar, hat, className, onPet }: BuddyProps) {
    const [pets, setPets] = useState(0);
    const face = (
        <span
            key={pets}
            aria-hidden
            className="relative inline-block leading-none motion-reduce:!animate-none"
            style={pets ? { animation: MOVES[pets % MOVES.length] } : undefined}
        >
            {AVATARS[avatar]}
            {hat && (
                <span className={cn('absolute inset-x-0 text-center', hat === 'headphones' ? '-top-[0.12em]' : '-top-[0.42em] text-[0.6em]')}>
                    {HATS[hat]?.icon}
                </span>
            )}
        </span>
    );
    if (!onPet) return <span className={cn('inline-block shrink-0', hat && 'pt-[0.2em]', className)}>{face}</span>;

    return (
        <button
            type="button"
            className={cn('shrink-0 cursor-pointer touch-manipulation rounded-full p-2 select-none focus-visible:ring-4', className)}
            aria-label={t('Play with your friend')}
            onClick={() => {
                play('hop');
                setPets((n) => n + 1);
                onPet();
            }}
        >
            {face}
        </button>
    );
}

/** What the friend says */
export function Bubble({ children, className }: { children: ReactNode; className?: string }) {
    return (
        <div className={cn('relative min-w-0 flex-1 rounded-2xl border-2 bg-white p-3 dark:bg-slate-900', className)}>
            <span
                className="absolute -start-[9px] top-6 size-4 rotate-45 border-s-2 border-b-2 border-inherit bg-inherit rtl:border-s-2 rtl:border-t-2 rtl:border-b-0"
                aria-hidden
            />
            {children}
        </div>
    );
}
