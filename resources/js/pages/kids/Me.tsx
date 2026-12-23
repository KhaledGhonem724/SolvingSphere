import { LanguageSwitch } from '@/components/language-switch';
import { Button } from '@/components/ui/button';
import { AVATARS } from '@/kids/avatars';
import { Bubble, Buddy } from '@/kids/buddy';
import KidsLayout, { type Player } from '@/kids/layout';
import { BADGES, HATS, rankOf, type Streak, THEMES } from '@/kids/rewards';
import { play } from '@/kids/sound';
import { Week } from '@/kids/week';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, router } from '@inertiajs/react';
import { Lock, LogOut } from 'lucide-react';
import { type ReactNode, useState } from 'react';

interface MeProps {
    child: Player;
    streak: Streak;
    badges: Array<{ id: string; have: number; need: number }>;
    /** All the stars there are */
    most: number;
    avatars: string[];
    /** The badge that opens each of them */
    hats: Record<string, string>;
    themes: Record<string, string | null>;
}

const SAYINGS = ['This is our place!', 'Touch a badge to see how to get it.', 'Do you like my look?', 'That tickles! 😄', 'I like how you think!'];

const card = 'rounded-3xl border-2 bg-white/80 p-4 dark:bg-slate-900/80';

export default function KidsMe({ child, streak, badges, most, avatars, hats, themes }: MeProps) {
    const [saying, setSaying] = useState(t(SAYINGS[0]));
    const [turn, setTurn] = useState(0);
    const earned = new Set(badges.filter((badge) => badge.have >= badge.need).map((badge) => badge.id));
    const rank = rankOf(child.stars);

    const wear = (look: Partial<Pick<Player, 'avatar' | 'hat' | 'theme'>>) => {
        play('hop');
        setSaying(t('Do you like my look?'));
        router.put('/kids/me', look, { preserveScroll: true, preserveState: true });
    };
    const explain = (id: string) => {
        play('step');
        setSaying(`${BADGES[id].icon} ${t(BADGES[id].how)}`);
    };

    return (
        <KidsLayout child={child} tab="/kids/me">
            <Head title={t('My page')} />
            <div className="grid items-start gap-3 lg:grid-cols-2">
                {/* Stays in sight, so that a new look and what the friend says are always seen */}
                <section className={cn(card, 'top-1 z-[5] bg-white p-3 lg:col-span-2 dark:bg-slate-900 [@media(min-height:36rem)]:sticky')}>
                    <div className="flex items-center gap-3">
                        <Buddy
                            avatar={child.avatar}
                            hat={child.hat}
                            className="pt-5 text-7xl"
                            onPet={() => {
                                setTurn(turn + 1);
                                setSaying(t(SAYINGS[(turn + 1) % SAYINGS.length]));
                            }}
                        />
                        <div className="grid min-w-0 flex-1 gap-2">
                            <h1 className="flex flex-wrap items-center gap-x-2 text-xl font-bold">
                                <bdi className="truncate">{child.nickname}</bdi>
                                <span className="text-base font-semibold">
                                    {rank.icon} {t(rank.title)}
                                </span>
                            </h1>
                            <Bubble className="flex min-h-14 items-center p-2 text-sm leading-5 sm:text-base">
                                <p aria-live="polite">{saying}</p>
                            </Bubble>
                        </div>
                    </div>
                    <div className="mt-2 flex items-center gap-2 text-sm">
                        <span aria-hidden>⭐</span>
                        <span className="h-3 flex-1 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700" aria-hidden>
                            <span
                                className="block h-full rounded-full bg-amber-400"
                                style={{ width: `${rank.next ? (100 * (child.stars - rank.at)) / (rank.next.at - rank.at) : 100}%` }}
                            />
                        </span>
                        <span>
                            {rank.next ? (
                                <>
                                    {t('{n} stars to {rank}', { n: rank.next.at - child.stars, rank: t(rank.next.title) })} {rank.next.icon}
                                </>
                            ) : (
                                <bdi dir="ltr">
                                    {child.stars} / {most}
                                </bdi>
                            )}
                        </span>
                    </div>
                </section>

                <div className="grid gap-3">
                    <Week streak={streak} />
                    <section className={card}>
                        <h2 className="mb-3 flex justify-between text-xl font-bold">
                            {t('My badges')}
                            <bdi dir="ltr">
                                {earned.size} / {badges.length}
                            </bdi>
                        </h2>
                        <ul className="grid grid-cols-3 gap-2 sm:grid-cols-4">
                            {badges.map(({ id, have, need }) => (
                                <li key={id}>
                                    <button
                                        type="button"
                                        onClick={() => explain(id)}
                                        className={cn(
                                            'flex h-full w-full flex-col items-center gap-1 rounded-2xl border-2 p-2 text-center text-sm leading-5 font-semibold transition active:scale-95',
                                            earned.has(id)
                                                ? 'border-amber-400 bg-amber-50 dark:bg-amber-950'
                                                : 'border-dashed bg-slate-50 dark:bg-slate-800',
                                        )}
                                    >
                                        <span className={cn('text-4xl', !earned.has(id) && 'opacity-40 grayscale')} aria-hidden>
                                            {BADGES[id].icon}
                                        </span>
                                        {t(BADGES[id].title)}
                                        {!earned.has(id) && (
                                            <bdi dir="ltr" className="text-muted-foreground mt-auto text-xs">
                                                {have} / {need}
                                            </bdi>
                                        )}
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </section>
                </div>

                <section className={cn(card, 'grid gap-4')}>
                    <Choices title={t('My friend')}>
                        {avatars.map((avatar) => (
                            <Choice key={avatar} name={avatar} on={child.avatar === avatar} onClick={() => wear({ avatar })}>
                                {AVATARS[avatar]}
                            </Choice>
                        ))}
                    </Choices>
                    <Choices title={t('Hats')}>
                        <Choice name={t('Nothing')} on={!child.hat} onClick={() => wear({ hat: null })}>
                            🚫
                        </Choice>
                        {Object.entries(hats).map(([hat, badge]) => (
                            <Choice
                                key={hat}
                                name={t(HATS[hat].title)}
                                on={child.hat === hat}
                                locked={!earned.has(badge)}
                                onClick={() => (earned.has(badge) ? wear({ hat }) : explain(badge))}
                            >
                                {HATS[hat].icon}
                            </Choice>
                        ))}
                    </Choices>
                    <Choices title={t('Colors')}>
                        {Object.entries(themes).map(([theme, badge]) => {
                            const open = !badge || earned.has(badge);
                            return (
                                <Choice
                                    key={theme}
                                    name={t(THEMES[theme].title)}
                                    on={child.theme === theme}
                                    locked={!open}
                                    onClick={() => (open ? wear({ theme }) : explain(badge))}
                                >
                                    <span className={`block size-9 rounded-full bg-gradient-to-b ${THEMES[theme].dot}`} />
                                </Choice>
                            );
                        })}
                    </Choices>
                </section>

                <div className="flex justify-center gap-2 lg:col-span-2">
                    <LanguageSwitch className="h-11" />
                    <Button variant="ghost" className="h-11" onClick={() => router.post('/kids/leave')}>
                        <LogOut className="size-5" />
                        {t('Leave')}
                    </Button>
                </div>
            </div>
        </KidsLayout>
    );
}

function Choices({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div role="group" aria-label={title}>
            <h2 className="mb-2 text-xl font-bold">{title}</h2>
            <div className="grid grid-cols-5 gap-2">{children}</div>
        </div>
    );
}

interface ChoiceProps {
    name: string;
    on: boolean;
    locked?: boolean;
    onClick: () => void;
    children: ReactNode;
}

function Choice({ name, on, locked, onClick, children }: ChoiceProps) {
    return (
        <button
            type="button"
            aria-label={locked ? `${name}: ${t('Locked')}` : name}
            aria-pressed={on}
            onClick={onClick}
            className="relative grid aspect-square place-items-center rounded-2xl border-2 bg-white text-4xl transition active:scale-95 aria-pressed:border-green-600 aria-pressed:bg-green-50 dark:bg-slate-800 dark:aria-pressed:bg-green-950"
        >
            <span className={locked ? 'opacity-30 grayscale' : ''} aria-hidden>
                {children}
            </span>
            {locked && <Lock className="absolute end-1 bottom-1 size-4" aria-hidden />}
        </button>
    );
}
