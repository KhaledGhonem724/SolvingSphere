import { WORLDS } from '@/kids/avatars';
import { type Text } from '@/kids/engine';
import KidsLayout, { type Player, Stars } from '@/kids/layout';
import { isRtl, t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { Lock } from 'lucide-react';

interface HomeProps {
    child: Player;
    levels: Array<{ id: string; world: keyof typeof WORLDS; title: Text; stars: number; open: boolean }>;
}

const tile = 'flex min-h-24 flex-col items-center justify-center gap-1 rounded-2xl border-2 p-2 text-center';

export default function KidsHome({ child, levels }: HomeProps) {
    return (
        <KidsLayout child={child}>
            <Head title={t('Kids')} />
            <h1 className="mb-4 text-3xl font-bold">
                {t('Hello')} <bdi>{child.nickname}</bdi>! {t('What do we play today?')}
            </h1>
            <div className="grid gap-5">
                {Object.entries(WORLDS).map(([world, { icon, title, color }]) => (
                    <section key={world} className={`rounded-3xl border-2 p-4 ${color}`}>
                        <h2 className="mb-3 text-2xl font-bold">
                            <span aria-hidden>{icon}</span> {t(title)}
                        </h2>
                        <ol className="grid grid-cols-[repeat(auto-fill,minmax(8rem,1fr))] gap-3">
                            {levels
                                .filter((level) => level.world === world)
                                .map((level, i) => (
                                    <li key={level.id}>
                                        {level.open ? (
                                            <Link
                                                href={`/kids/play/${level.id}`}
                                                className={`${tile} bg-white shadow-sm transition hover:scale-105 focus-visible:ring-4 motion-reduce:transition-none dark:bg-slate-900`}
                                            >
                                                <span className="text-2xl font-bold">{i + 1}</span>
                                                <span className="text-sm">{level.title[isRtl ? 'ar' : 'en']}</span>
                                                <Stars count={level.stars} />
                                            </Link>
                                        ) : (
                                            <div className={`${tile} border-dashed opacity-60`}>
                                                <span className="text-2xl font-bold">{i + 1}</span>
                                                <Lock className="size-5" aria-hidden />
                                                <span className="sr-only">{t('Solve the level before it first')}</span>
                                            </div>
                                        )}
                                    </li>
                                ))}
                        </ol>
                    </section>
                ))}
            </div>
        </KidsLayout>
    );
}
