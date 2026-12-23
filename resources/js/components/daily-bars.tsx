import { formatDay, t } from '@/lib/i18n';
interface Day {
    date: string;
    count: number;
}

/** One bar per day, with a tooltip on hover or focus and the same numbers in a table. */
export function DailyBars({ title, days }: { title: string; days: Day[] }) {
    const max = Math.max(...days.map((day) => day.count));
    const peak = days.findIndex((day) => day.count === max);

    return (
        <figure>
            <figcaption className="text-muted-foreground mb-6 text-sm">{title}</figcaption>
            {max === 0 ? (
                <p className="text-muted-foreground flex h-32 items-center justify-center border-b text-sm">{t('Nothing in these days.')}</p>
            ) : (
                <div className="flex h-32 items-end gap-0.5 border-b">
                    {days.map((day, index) => (
                        <div
                            key={day.date}
                            tabIndex={0}
                            aria-label={`${formatDay(day.date)}: ${day.count}`}
                            className="group relative flex h-full flex-1 items-end justify-center outline-none"
                        >
                            <div
                                className="w-full max-w-6 rounded-t bg-[#257de0] group-hover:opacity-80 group-focus-visible:opacity-80 dark:bg-[#338ced]"
                                style={{ height: `${(day.count / max) * 100}%` }}
                            />
                            {index === peak && (
                                <span
                                    className="absolute text-xs font-medium group-hover:hidden group-focus-visible:hidden"
                                    style={{ bottom: 'calc(100% + 2px)' }}
                                >
                                    {day.count}
                                </span>
                            )}
                            <span
                                className={`bg-foreground text-background pointer-events-none absolute bottom-full z-10 mb-1 hidden rounded px-2 py-1 text-xs whitespace-nowrap group-hover:block group-focus-visible:block ${
                                    index < 2 ? 'start-0' : index > days.length - 3 ? 'end-0' : ''
                                }`}
                            >
                                {formatDay(day.date)}: <strong>{day.count}</strong>
                            </span>
                        </div>
                    ))}
                </div>
            )}
            <div className="text-muted-foreground mt-1 flex justify-between text-xs">
                <span>{formatDay(days[0].date)}</span>
                <span>{formatDay(days[days.length - 1].date)}</span>
            </div>
            <details className="mt-3 text-sm">
                <summary className="text-muted-foreground cursor-pointer">{t('Show as a table')}</summary>
                <table className="mt-2 w-full max-w-xs">
                    <thead>
                        <tr className="text-start">
                            <th scope="col" className="text-start">
                                {t('Day')}
                            </th>
                            <th scope="col" className="text-start">
                                {t('Count')}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {days.map((day) => (
                            <tr key={day.date} className="border-t">
                                <td className="py-1">{formatDay(day.date)}</td>
                                <td>{day.count}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </details>
        </figure>
    );
}
