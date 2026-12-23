import { Button } from '@/components/ui/button';
import { type Saved } from '@/kids/blocks-core';
import {
    checkOrder,
    expand,
    type Level,
    type Line,
    type MazeFrame,
    mazeStart,
    type Outcome,
    type PenFrame,
    python,
    read,
    runDraw,
    runMaze,
    sameDrawing,
    starsFor,
} from '@/kids/engine';
import KidsLayout, { type Player, Stars } from '@/kids/layout';
import { play, useVoice } from '@/kids/sound';
import { DrawStage, MazeStage, OrderStage } from '@/kids/stage';
import { isRtl, t } from '@/lib/i18n';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Play as PlayIcon, RotateCcw, Volume2 } from 'lucide-react';
import { lazy, Suspense, useEffect, useMemo, useRef, useState } from 'react';

// Blockly is large, and only this page needs it
const Blocks = lazy(() => import('@/kids/blocks-core'));

interface PlayProps {
    child: Player;
    level: Level;
    number: number;
    /** The next level of the same world */
    next: string | null;
    /** The best result so far */
    stars: number;
    blocks: Saved | null;
}

const SAYINGS: Record<Exclude<Outcome, 'solved'>, string> = {
    empty: 'Put blocks under "start" first.',
    bump: 'Oops, there is no road here. Look at where the robot stopped.',
    short: 'Good start! The robot has not reached the star yet.',
    endless: 'The program never ends. What should change inside the loop?',
    different: 'Your drawing is not like the grey shape yet. Compare them.',
    order: 'Look at the step with the ❌. What comes before it?',
    missing: 'All right so far! Some steps are missing.',
};

// A new page for every level: nothing of the last one stays
export default function PlayLevel(props: PlayProps) {
    return <Game key={props.level.id} {...props} />;
}

function Game({ child, level, number, next, stars, blocks }: PlayProps) {
    const mazeFirst = useMemo<MazeFrame | null>(() => (level.map ? mazeStart(level.map, level.dir!) : null), [level]);
    const penFirst: PenFrame = { x: 0, y: 0, angle: 0, lines: 0 };

    const [saved, setSaved] = useState<Saved | null>(null);
    const [maze, setMaze] = useState(mazeFirst);
    const [pen, setPen] = useState(penFirst);
    const [lines, setLines] = useState<Line[]>([]);
    const [right, setRight] = useState<number | null>(null);
    const [running, setRunning] = useState(false);
    const [outcome, setOutcome] = useState<Outcome | null>(null);
    const [won, setWon] = useState(0);
    const tries = useRef(0);
    const last = useRef('');
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    const speak = useVoice();

    const program = useMemo(() => read(saved ?? {}), [saved]);
    const text = level.text[isRtl ? 'ar' : 'en'];
    const title = level.title[isRtl ? 'ar' : 'en'];

    useEffect(() => () => clearTimeout(timer.current), []);

    const reset = () => {
        clearTimeout(timer.current);
        setRunning(false);
        setMaze(mazeFirst);
        setPen(penFirst);
        setLines([]);
        setRight(null);
        setOutcome(null);
    };

    const changed = (now: Saved) => {
        setSaved(now);
        const text = JSON.stringify(read(now));
        if (text === last.current) return;
        last.current = text;
        // Marks and messages are about the old program
        setRight(null);
        setOutcome(null);
    };

    const finish = (result: Outcome) => {
        setRunning(false);
        setOutcome(result);
        if (result !== 'solved') {
            play('wrong');
            return;
        }
        const earned = starsFor(level, program, tries.current);
        setWon(earned);
        play('win');
        router.post(`/kids/play/${level.id}`, { stars: earned, blocks: JSON.stringify(saved) }, { preserveScroll: true, preserveState: true });
    };

    /** Shows the steps one after the other */
    const show = <T,>(frames: T[], set: (frame: T) => void, result: Outcome) => {
        const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const wait = Math.max(60, Math.min(450, 9000 / frames.length));
        let at = still ? frames.length - 1 : 0;
        const tick = () => {
            set(frames[at]);
            if (++at >= frames.length) {
                timer.current = setTimeout(() => finish(result), still ? 0 : 300);
                return;
            }
            if (wait > 150) play('step');
            timer.current = setTimeout(tick, wait);
        };
        setRunning(true);
        tick();
    };

    const run = () => {
        reset();
        tries.current++;
        if (program.length === 0) return finish('empty');
        if (level.world === 'maze') {
            const { frames, outcome } = runMaze(level, program);
            show(frames, setMaze, outcome);
        } else if (level.world === 'draw') {
            const drawn = runDraw(program);
            setLines(drawn.lines);
            const same = sameDrawing(drawn.lines, runDraw(expand(level.solution!)).lines);
            show(drawn.frames, setPen, drawn.endless ? 'endless' : same ? 'solved' : 'different');
        } else {
            const checked = checkOrder(level, program);
            setRight(checked.right);
            finish(checked.outcome);
        }
    };

    const lit = running ? (level.world === 'maze' ? maze?.id : pen.id) : undefined;
    const Next = isRtl ? ArrowLeft : ArrowRight;
    const Back = isRtl ? ArrowRight : ArrowLeft;

    return (
        <KidsLayout child={child}>
            <Head title={title} />
            <div className="mb-3 flex flex-wrap items-center gap-3">
                <Button asChild variant="outline" size="icon" className="size-11 rounded-full">
                    <Link href="/kids" aria-label={t('All the levels')}>
                        <Back className="size-6" />
                    </Link>
                </Button>
                <h1 className="text-2xl font-bold">
                    {number}. {title}
                </h1>
                <Stars count={Math.max(stars, won)} className="size-6" />
            </div>

            <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
                <section className="grid min-w-0 gap-3">
                    <div className="flex items-start gap-2 rounded-2xl border-2 bg-white p-4 text-lg leading-8 dark:bg-slate-900">
                        <p className="flex-1">{text}</p>
                        {speak && (
                            <Button
                                variant="secondary"
                                size="icon"
                                className="size-11 rounded-full"
                                aria-label={t('Read it to me')}
                                onClick={() => speak(text)}
                            >
                                <Volume2 className="size-6" />
                            </Button>
                        )}
                    </div>
                    <div className="rounded-2xl border-2 bg-white p-3 dark:bg-slate-900" dir={level.world === 'order' ? undefined : 'ltr'}>
                        {level.world === 'maze' && maze && <MazeStage level={level} frame={maze} />}
                        {level.world === 'draw' && <DrawStage level={level} lines={lines} frame={pen} />}
                        {level.world === 'order' && <OrderStage level={level} given={program.map((node) => String(node.value))} right={right} />}
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            className="h-14 flex-1 rounded-2xl bg-green-600 text-xl text-white hover:bg-green-700"
                            disabled={running || !saved}
                            onClick={run}
                        >
                            <PlayIcon className="size-7 fill-current" />
                            {level.world === 'order' ? t('Check') : t('Run')}
                        </Button>
                        {level.world !== 'order' && (
                            <Button variant="outline" className="h-14 rounded-2xl text-lg" onClick={reset}>
                                <RotateCcw className="size-6" />
                                {running ? t('Stop') : t('Start again')}
                            </Button>
                        )}
                    </div>
                    <div role="status">
                        {outcome === 'solved' && (
                            <div className="grid justify-items-center gap-3 rounded-2xl border-2 border-green-500 bg-green-50 p-4 text-center dark:bg-green-950">
                                <p className="text-2xl font-bold">🎉 {t('Well done!')}</p>
                                <Stars count={won} className="size-10" />
                                {won < 3 && (
                                    <p>
                                        {level.best
                                            ? t('You can get three stars with {n} blocks.', { n: level.best })
                                            : t('Solve it the first time to get three stars.')}
                                    </p>
                                )}
                                <Button asChild className="h-12 rounded-2xl px-6 text-lg">
                                    <Link href={next ? `/kids/play/${next}` : '/kids'}>
                                        {next ? t('Next level') : t('Choose another game')}
                                        <Next className="size-6" />
                                    </Link>
                                </Button>
                            </div>
                        )}
                        {outcome && outcome !== 'solved' && (
                            <p className="rounded-2xl border-2 border-amber-400 bg-amber-50 p-4 text-lg dark:bg-amber-950">
                                💡 {t(SAYINGS[outcome])}
                            </p>
                        )}
                    </div>
                </section>

                <section className="grid min-w-0 gap-3">
                    <div
                        className="relative h-[28rem] overflow-hidden rounded-2xl border-2 lg:h-[34rem]"
                        // The blocks must not change while they run. React 18 does not know this attribute.
                        {...{ inert: running ? '' : undefined }}
                    >
                        <Suspense fallback={<p className="p-6 text-lg">{t('Getting the blocks ready…')}</p>}>
                            <Blocks level={level} saved={blocks} lit={lit} onChange={changed} />
                        </Suspense>
                    </div>
                    <details className="rounded-2xl border-2 bg-white p-4 dark:bg-slate-900">
                        <summary className="cursor-pointer text-lg font-semibold">🐍 {t('See your blocks as Python code')}</summary>
                        <pre dir="ltr" className="mt-3 overflow-x-auto text-start font-mono text-base leading-7">
                            {program.length > 0 ? python(program) : '# ...'}
                        </pre>
                    </details>
                </section>
            </div>
        </KidsLayout>
    );
}
