import { WORLDS } from '@/kids/avatars';
import { Bubble, Buddy } from '@/kids/buddy';
import { type Text } from '@/kids/engine';
import KidsLayout, { type Player, Stars } from '@/kids/layout';
import { type Streak } from '@/kids/rewards';
import { Week } from '@/kids/week';
import { isRtl, t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { Lock, Play } from 'lucide-react';
import { useState } from 'react';

interface MapLevel {
    id: string;
    world: keyof typeof WORLDS;
    title: Text;
    stars: number;
    open: boolean;
}

interface HomeProps {
    child: Player;
    levels: MapLevel[];
    streak: Streak;
}

const SAYINGS = ['What do we play today?', 'I like how you think!', 'Mistakes help us learn.', 'Shall we try something hard?', 'That tickles! 😄'];

const tile = 'flex aspect-square w-full flex-col items-center justify-center rounded-2xl border-2 sm:aspect-[5/4]';

export default function KidsHome({ child, levels, streak }: HomeProps) {
    const [saying, setSaying] = useState(0);
    // The next new level, or else one that can still get more stars
    const next = levels.find((level) => level.open && level.stars === 0) ?? levels.find((level) => level.stars < 3);
    const name = (level: MapLevel) => level.title[isRtl ? 'ar' : 'en'];

    return (
        <KidsLayout child={child} tab="/kids">
            <Head title={t('Kids')} />
            <div className="mb-4 grid gap-3 lg:grid-cols-2">
                <div className="grid content-start gap-3">
                    <div className="flex items-center gap-3">
                        <Buddy avatar={child.avatar} hat={child.hat} className="text-6xl" onPet={() => setSaying((n) => (n + 1) % SAYINGS.length)} />
                        <Bubble>
                            <h1 className="text-xl font-bold">
                                {t('Hello')} <bdi>{child.nickname}</bdi>!
                            </h1>
                            <p aria-live="polite">{t(SAYINGS[saying])}</p>
                        </Bubble>
                    </div>
                    {next && (
                        <Link
                            href={`/kids/play/${next.id}`}
                            className="flex items-center gap-3 rounded-3xl border-b-4 border-green-800 bg-green-700 p-3 text-white transition hover:bg-green-800 focus-visible:ring-4 active:translate-y-0.5 active:border-b-2"
                        >
                            <span className="grid size-12 place-items-center rounded-full bg-white/20">
                                <Play className="size-7 fill-current rtl:-scale-x-100" aria-hidden />
                            </span>
                            <span className="min-w-0 flex-1">
                                <strong className="block text-xl">{next.stars ? t('Get more stars') : t('Play the next level')}</strong>
                                <span>
                                    <span aria-hidden>{WORLDS[next.world].icon}</span> {t(WORLDS[next.world].title)}: {name(next)}
                                </span>
                            </span>
                        </Link>
                    )}
                </div>
                <Week streak={streak} />
            </div>

            <div className="grid gap-4">
                {Object.entries(WORLDS).map(([world, { icon, title, color }]) => {
                    const own = levels.filter((level) => level.world === world);
                    const solved = own.filter((level) => level.stars > 0).length;
                    return (
                        <section key={world} className={`rounded-3xl border-2 p-3 sm:p-4 ${color}`}>
                            <div className="mb-3 flex items-center gap-3">
                                <h2 className="text-xl font-bold sm:text-2xl">
                                    <span aria-hidden>{icon}</span> {t(title)}
                                </h2>
                                <span className="h-3 flex-1 overflow-hidden rounded-full bg-white/70 dark:bg-black/40" aria-hidden>
                                    <span className="block h-full rounded-full bg-green-500" style={{ width: `${(100 * solved) / own.length}%` }} />
                                </span>
                                <bdi dir="ltr" className="font-semibold">
                                    {solved} / {own.length}
                                </bdi>
                            </div>
                            <ol className="grid grid-cols-5 gap-2 sm:grid-cols-[repeat(auto-fill,minmax(7rem,1fr))] sm:gap-3 lg:grid-cols-10">
                                {own.map((level, i) => (
                                    <li key={level.id}>
                                        {level.open ? (
                                            <Link
                                                href={`/kids/play/${level.id}`}
                                                className={`${tile} border-b-4 bg-white transition hover:scale-105 focus-visible:ring-4 motion-reduce:transition-none dark:bg-slate-900 ${
                                                    level.id === next?.id
                                                        ? 'border-green-600 motion-safe:animate-[kids-float_1.5s_ease-in-out_infinite]'
                                                        : ''
                                                }`}
                                            >
                                                <span className="text-xl font-bold sm:text-2xl">{i + 1}</span>
                                                <span className="sr-only text-center text-sm sm:not-sr-only">{name(level)}</span>
                                                <Stars count={level.stars} className="size-3.5 sm:size-5" />
                                            </Link>
                                        ) : (
                                            <div className={`${tile} border-dashed border-current/20 text-slate-600 dark:text-slate-400`}>
                                                <span className="font-semibold">{i + 1}</span>
                                                <Lock className="size-4" aria-hidden />
                                                <span className="sr-only">{t('Solve the level before it first')}</span>
                                            </div>
                                        )}
                                    </li>
                                ))}
                            </ol>
                        </section>
                    );
                })}
            </div>
        </KidsLayout>
    );
}
