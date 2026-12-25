import { isRtl, t } from '@/lib/i18n';
import { expand, type Level, type Line, type MazeFrame, type PenFrame, runDraw } from './engine';

const TURN = { n: 0, e: 90, s: 180, w: 270 };
const CELL = 40;

export function MazeStage({ level, frame }: { level: Level; frame: MazeFrame }) {
    const map = level.map!;

    return (
        <svg
            viewBox={`-4 -4 ${map[0].length * CELL + 8} ${map.length * CELL + 8}`}
            className="beside:max-h-[min(20rem,calc(50svh-5rem))] max-h-[24svh] w-full"
            role="img"
            aria-label={t('The maze')}
        >
            {map.flatMap((row, y) =>
                row.split('').map((cell, x) => (
                    <g key={`${x}-${y}`} transform={`translate(${x * CELL} ${y * CELL})`}>
                        <rect
                            width={CELL - 2}
                            height={CELL - 2}
                            rx={8}
                            className={cell === '#' ? 'fill-emerald-200 dark:fill-emerald-950' : 'fill-amber-50 stroke-amber-300 dark:fill-slate-700'}
                        />
                        {cell === 'G' && (
                            <text x={CELL / 2 - 1} y={CELL / 2 + 8} textAnchor="middle" fontSize={24}>
                                ⭐
                            </text>
                        )}
                    </g>
                )),
            )}
            <g
                style={{ transform: `translate(${frame.x * CELL + 19}px, ${frame.y * CELL + 19}px)` }}
                className="transition-transform duration-150 motion-reduce:transition-none"
            >
                {/* Seen from above: the nose shows where it is going */}
                <g transform={`rotate(${TURN[frame.dir]})`} className={frame.bump ? 'fill-red-500' : 'fill-blue-600'}>
                    <path d="M0 -17 L8 -8 L-8 -8 Z" />
                    <rect x={-12} y={-10} width={24} height={22} rx={7} />
                    <circle cx={-5} cy={-3} r={3.2} fill="white" />
                    <circle cx={5} cy={-3} r={3.2} fill="white" />
                    <circle cx={-5} cy={-4} r={1.5} fill="black" />
                    <circle cx={5} cy={-4} r={1.5} fill="black" />
                </g>
            </g>
        </svg>
    );
}

const COLORS: Record<string, string> = { blue: '#2563eb', red: '#dc2626', green: '#16a34a', purple: '#9333ea', orange: '#ea580c' };

export function DrawStage({ level, lines, frame }: { level: Level; lines: Line[]; frame: PenFrame }) {
    const target = runDraw(expand(level.solution!)).lines;
    const xs = target.flatMap((line) => [line.x1, line.x2]);
    const ys = target.flatMap((line) => [line.y1, line.y2]);
    const [left, top] = [Math.min(...xs) - 40, Math.min(...ys) - 40];

    return (
        <svg
            viewBox={`${left} ${top} ${Math.max(...xs) + 40 - left} ${Math.max(...ys) + 40 - top}`}
            className="beside:max-h-[min(20rem,calc(50svh-5rem))] max-h-[24svh] w-full"
            role="img"
            aria-label={t('The drawing')}
        >
            {target.map((line, i) => (
                <line key={i} {...ends(line)} strokeWidth={10} strokeLinecap="round" className="stroke-slate-300 dark:stroke-slate-600" />
            ))}
            {lines.slice(0, frame.lines).map((line, i) => (
                <line key={i} {...ends(line)} strokeWidth={5} strokeLinecap="round" stroke={COLORS[line.color] ?? COLORS.blue} />
            ))}
            <path
                d="M0 -14 L9 9 L0 4 L-9 9 Z"
                transform={`translate(${frame.x} ${frame.y}) rotate(${frame.angle})`}
                className="fill-slate-900 dark:fill-white"
            />
        </svg>
    );
}

const ends = ({ x1, y1, x2, y2 }: Line) => ({ x1, y1, x2, y2 });

/** The steps the child has put in order, with how many of them are right once they are checked. */
export function OrderStage({ level, given, right }: { level: Level; given: string[]; right: number | null }) {
    const steps = new Map(level.steps!.map((step) => [step.id, step]));

    return (
        <ol className="grid gap-1 sm:gap-2 sm:p-2">
            {level.steps!.map((_, i) => {
                const step = steps.get(given[i]);
                const mark = !step || right === null ? '' : i < right ? '✅' : i === right ? '❌' : '';
                return (
                    <li
                        key={i}
                        className="flex min-h-9 items-center gap-3 rounded-xl border-2 border-dashed px-3 text-base sm:min-h-12 sm:py-2 sm:text-lg"
                    >
                        <span className="text-muted-foreground w-5 text-center font-semibold">{i + 1}</span>
                        {step && (
                            <>
                                <span className="text-2xl" aria-hidden>
                                    {step.icon}
                                </span>
                                <span className="flex-1">{step.text[isRtl ? 'ar' : 'en']}</span>
                                <span>{mark}</span>
                            </>
                        )}
                    </li>
                );
            })}
        </ol>
    );
}
