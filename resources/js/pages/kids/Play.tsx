import { Button } from '@/components/ui/button';
import { type Saved } from '@/kids/blocks-core';
import { Bubble, Buddy } from '@/kids/buddy';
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
import KidsLayout, { type Player, SoundButton, Stars } from '@/kids/layout';
import { play, useVoice } from '@/kids/sound';
import { DrawStage, MazeStage, OrderStage } from '@/kids/stage';
import { Win } from '@/kids/win';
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
    /** The badges the last answer brought */
    earned: string[];
    /** The last answer was the first one today */
    newDay: boolean;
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

function Game({ child, level, number, next, stars, blocks, earned, newDay }: PlayProps) {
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
    const [party, setParty] = useState(false);
    // The server has counted the answer, so what it brought is known
    const [counted, setCounted] = useState(false);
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
        const got = starsFor(level, program, tries.current);
        setWon(got);
        setParty(true);
        setCounted(false);
        play('win');
        router.post(
            `/kids/play/${level.id}`,
            { stars: got, blocks: JSON.stringify(saved) },
            { preserveScroll: true, preserveState: true, onSuccess: () => setCounted(true) },
        );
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
        // On a small phone the blocks may have pushed the stage out of sight
        window.scrollTo({ top: 0 });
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

    const said = outcome === 'solved' ? `${t('Well done!')} 🎉` : outcome ? t(SAYINGS[outcome]) : text;
    const advice =
        won === 3
            ? null
            : level.best
              ? t('You can get three stars with {n} blocks.', { n: level.best })
              : t('Solve it the first time to get three stars.');
    const goOn = (
        <Button asChild className="h-14 flex-1 rounded-2xl text-lg">
            <Link href={next ? `/kids/play/${next}` : '/kids'}>
                {next ? t('Next level') : t('Choose another game')}
                <Next className="size-6" />
            </Link>
        </Button>
    );

    return (
        <KidsLayout child={child}>
            <Head title={title} />
            <div className="mb-2 flex items-center gap-2 sm:gap-3">
                <Button asChild variant="outline" size="icon" className="size-11 shrink-0 rounded-full">
                    <Link href="/kids" aria-label={t('All the levels')}>
                        <Back className="size-6" />
                    </Link>
                </Button>
                <h1 className="min-w-0 flex-1 truncate text-xl font-bold sm:text-2xl">
                    {number}. {title}
                </h1>
                <Stars count={Math.max(stars, won)} className="size-5 sm:size-6" />
                <span className="lg:hidden">
                    <SoundButton />
                </span>
            </div>

            {/* On most phones everything fits on the screen, with the button under the thumb */}
            <div className="beside:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] beside:pb-0 grid items-start gap-2 pb-20 sm:gap-4">
                <section className="grid min-w-0 gap-2 sm:gap-3">
                    <div className="flex items-start gap-3">
                        <Buddy avatar={child.avatar} hat={child.hat} className="mt-1 text-5xl" />
                        <Bubble
                            className={
                                outcome === 'solved'
                                    ? 'border-green-500 bg-green-50 dark:bg-green-950'
                                    : outcome
                                      ? 'border-amber-400 bg-amber-50 dark:bg-amber-950'
                                      : ''
                            }
                        >
                            <div className="flex min-h-12 items-center gap-2 leading-6 lg:text-lg lg:leading-8">
                                <p className="flex-1" role="status">
                                    {said}
                                </p>
                                {speak && (
                                    <Button
                                        variant="secondary"
                                        size="icon"
                                        className="size-11 rounded-full"
                                        aria-label={t('Read it to me')}
                                        onClick={() => speak(said)}
                                    >
                                        <Volume2 className="size-6" />
                                    </Button>
                                )}
                            </div>
                        </Bubble>
                    </div>
                    <div className="rounded-2xl border-2 bg-white p-2 sm:p-3 dark:bg-slate-900" dir={level.world === 'order' ? undefined : 'ltr'}>
                        {level.world === 'maze' && maze && <MazeStage level={level} frame={maze} />}
                        {level.world === 'draw' && <DrawStage level={level} lines={lines} frame={pen} />}
                        {level.world === 'order' && <OrderStage level={level} given={program.map((node) => String(node.value))} right={right} />}
                    </div>
                    <div className="beside:static beside:border-0 beside:bg-transparent beside:p-0 beside:dark:bg-transparent fixed inset-x-0 bottom-0 z-10 border-t-2 bg-white/95 p-2 pb-[calc(0.5rem+env(safe-area-inset-bottom))] dark:bg-slate-900/95">
                        <div className="beside:max-w-none mx-auto flex max-w-xl gap-2">
                            {outcome === 'solved' && goOn}
                            <Button
                                className={`h-14 rounded-2xl bg-green-700 text-xl text-white hover:bg-green-800 ${outcome === 'solved' ? '' : 'flex-1'}`}
                                disabled={running || !saved}
                                onClick={run}
                            >
                                <PlayIcon className="size-7 fill-current" />
                                {level.world === 'order' ? t('Check') : t('Run')}
                            </Button>
                            {level.world !== 'order' && outcome !== 'solved' && (
                                <Button variant="outline" className="h-14 rounded-2xl" onClick={reset}>
                                    <RotateCcw className="size-6" />
                                    {running ? t('Stop') : t('Start again')}
                                </Button>
                            )}
                        </div>
                    </div>
                </section>

                <section className="grid min-w-0 gap-3">
                    <div
                        className="beside:h-[clamp(15rem,calc(100svh-4.5rem),34rem)] relative isolate h-[max(21rem,calc(100svh-28rem))] overflow-hidden rounded-2xl border-2"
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

            <Win
                open={party}
                onClose={() => setParty(false)}
                child={child}
                stars={won}
                advice={advice}
                earned={counted ? earned : []}
                newDay={counted && newDay}
            >
                {goOn}
            </Win>
        </KidsLayout>
    );
}
