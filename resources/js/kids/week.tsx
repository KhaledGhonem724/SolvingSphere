import { formatDays, formatWeekday, t } from '@/lib/i18n';
import { type Streak } from './rewards';

/** The last seven days, and how many days of play follow each other. */
export function Week({ streak }: { streak: Streak }) {
    return (
        <section className="rounded-3xl border-2 border-orange-200 bg-white/80 p-3 dark:border-orange-900 dark:bg-slate-900/80">
            <div className="flex items-center gap-3">
                <span
                    className={`text-4xl ${streak.current ? 'motion-safe:animate-[kids-float_2s_ease-in-out_infinite]' : 'opacity-40 grayscale'}`}
                    aria-hidden
                >
                    🔥
                </span>
                <p className="flex-1 leading-6">
                    <strong className="block text-lg">
                        {streak.current ? t('Streak: {days}', { days: formatDays(streak.current) }) : t('Light the flame!')}
                    </strong>
                    <span className="text-muted-foreground text-sm">
                        {streak.today
                            ? t('You played today. See you tomorrow!')
                            : streak.current
                              ? t('Solve one level to make it bigger.')
                              : t('Solve one level today to start.')}
                    </span>
                </p>
            </div>
            <ol className="mt-2 grid grid-cols-7 gap-1 text-center text-xs">
                {streak.week.map(({ day, played }, i) => (
                    <li key={day} className="grid justify-items-center gap-1">
                        <span
                            className={`grid size-9 place-items-center rounded-full text-lg ${
                                played ? 'bg-orange-200 dark:bg-orange-800' : 'bg-slate-100 dark:bg-slate-800'
                            } ${i === 6 ? 'ring-2 ring-orange-400' : ''}`}
                        >
                            {played ? <span aria-hidden>🔥</span> : null}
                            <span className="sr-only">{played ? t('Played') : t('Did not play')}</span>
                        </span>
                        {i === 6 ? t('Today') : formatWeekday(day)}
                    </li>
                ))}
            </ol>
        </section>
    );
}
