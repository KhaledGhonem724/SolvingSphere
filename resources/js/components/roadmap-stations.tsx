import InputError from '@/components/input-error';
import { ProgressBar } from '@/components/progress-bar';
import { StationPicker } from '@/components/station-picker';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useDragging, useLayout } from '@/hooks/use-arranging';
import { reasonOf } from '@/lib/api';
import { t } from '@/lib/i18n';
import { arrangeStations, markStation, removeStation } from '@/lib/lists';
import { type Layout, numberOf, step } from '@/lib/sheet-layout';
import { cn } from '@/lib/utils';
import { type Roadmap, type RoadmapPath, type Station } from '@/types';
import { Link, router } from '@inertiajs/react';
import { Check, GripVertical, Lock, Plus, X } from 'lucide-react';
import { type KeyboardEvent, useRef, useState } from 'react';

type OpenStation = Extract<Station, { open: true }>;

interface RoadmapStationsProps {
    roadmap: Roadmap;
    path: RoadmapPath;
    canEdit: boolean;
    /** Whether the visitor has an account, and so progress */
    canWalk: boolean;
    started: boolean;
}

const refresh = () => new Promise<void>((resolve) => router.reload({ only: ['path'], onFinish: () => resolve() }));

/** The topics of a roadmap as stations on a line. Its owner adds, drags and takes out here, and each change is saved at once. */
export function RoadmapStations({ roadmap, path, canEdit, canWalk, started }: RoadmapStationsProps) {
    const stations = new Map(path.stations.map((station) => [String(station.id), station]));
    const saved: Layout = [{ id: null, title: null, problems: path.stations.map((station) => String(station.id)) }];
    const { layout, setDraft, save, error: moveError } = useLayout(saved, ([all]) => arrangeStations(roadmap.id, all.problems.map(Number)), refresh);
    const list = useRef<HTMLOListElement>(null);
    const { dragging, start } = useDragging(list, layout, setDraft, save);
    const [adding, setAdding] = useState(canEdit && path.stations.length === 0);
    const [moved, setMoved] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    const change = async (request: () => Promise<unknown>) => {
        setBusy(true);
        setError('');
        try {
            await request();
            await refresh();
        } catch (reason) {
            setError(reasonOf(reason));
        }
        setBusy(false);
    };
    const nameOf = (station: Station) => (station.open ? station.title : t('A topic that is closed now'));
    const moveByKey = (e: KeyboardEvent, id: string) => {
        if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') return;
        e.preventDefault();
        const by = e.key === 'ArrowUp' ? -1 : 1;
        const next = step(layout, id, by);
        if (next === layout) return;
        save(next);
        setMoved(t('{name}: number {n} of {total}', { name: nameOf(stations.get(id)!), n: numberOf(next, id), total: stations.size }));
    };

    // One that was just taken out can still be in a move that is being saved
    const shown = layout[0].problems.flatMap((id) => stations.get(id) ?? []);
    let number = 0;

    return (
        <section className="grid min-w-0 grid-cols-1 gap-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-lg font-semibold">{t('The path')}</h2>
                {canEdit && (
                    <Button size="sm" variant={adding ? 'secondary' : 'default'} aria-expanded={adding} onClick={() => setAdding(!adding)}>
                        <Plus /> {t('Add a station')}
                    </Button>
                )}
            </div>
            {canEdit && <p className="text-muted-foreground text-sm">{t('Each station is a topic. Drag them to the order to learn them.')}</p>}
            {adding && <StationPicker roadmap={roadmap.id} chosen={path.stations.map((station) => station.id)} onAdded={refresh} />}
            <InputError role="alert" message={(error || moveError) && t(error || moveError)} />
            <p role="status" className="sr-only">
                {moved}
            </p>

            {shown.length === 0 && <p className="text-muted-foreground rounded-lg border p-8 text-center text-sm">{t('No stations yet.')}</p>}
            <ol ref={list} className={cn('grid min-w-0', dragging && 'select-none')}>
                {shown.map((station, index) => {
                    const id = String(station.id);
                    if (station.open) number++;

                    return (
                        <li
                            key={id}
                            data-place={`0:${index}`}
                            className={cn('flex min-w-0 gap-3 rounded-lg', dragging === id && 'bg-accent relative z-10 shadow-md')}
                        >
                            {canEdit && (
                                <button
                                    type="button"
                                    aria-label={t('Move {name}', { name: nameOf(station) })}
                                    title={t('Drag it, or press the up and down keys')}
                                    onPointerDown={(e) => {
                                        if (e.button === 0) start(id);
                                    }}
                                    onKeyDown={(e) => moveByKey(e, id)}
                                    className="text-muted-foreground hover:text-foreground focus-visible:ring-ring/50 h-8 shrink-0 cursor-grab touch-none rounded outline-none focus-visible:ring-[3px]"
                                >
                                    <GripVertical className="size-4" aria-hidden />
                                </button>
                            )}
                            {/* The circle, and the line to the next station */}
                            <div className="flex shrink-0 flex-col items-center" aria-hidden>
                                <span
                                    className={cn(
                                        'grid size-8 shrink-0 place-items-center rounded-full border-2 text-sm font-semibold tabular-nums',
                                        station.open && station.done && 'border-green-600 bg-green-600 text-white',
                                        canWalk && station.id === path.next?.id && 'border-primary',
                                    )}
                                >
                                    {!station.open ? <Lock className="size-4" /> : station.done ? <Check className="size-4" /> : number}
                                </span>
                                {index < shown.length - 1 && (
                                    <span
                                        className={cn('my-1 w-0.5 flex-1 rounded-full', station.open && station.done ? 'bg-green-600' : 'bg-border')}
                                    />
                                )}
                            </div>
                            <div className="min-w-0 flex-1 pt-1 pb-6">
                                {station.open ? (
                                    <StationText
                                        station={station}
                                        canWalk={canWalk}
                                        current={started && station.id === path.next?.id}
                                        busy={busy}
                                        onMark={(done) => change(() => markStation(roadmap.id, station.id, done, roadmap.share_token))}
                                    />
                                ) : (
                                    <>
                                        <h3 className="font-semibold">{t('A topic that is closed now')}</h3>
                                        <p className="text-muted-foreground text-sm">
                                            {t('Its owner made it private, so visitors do not see it here.')}
                                        </p>
                                    </>
                                )}
                            </div>
                            {canEdit && (
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    disabled={busy}
                                    title={t('Remove')}
                                    aria-label={t('Take out {name}', { name: nameOf(station) })}
                                    onClick={() =>
                                        confirm(t('Take {name} out of the path?', { name: nameOf(station) })) &&
                                        change(() => removeStation(roadmap.id, station.id))
                                    }
                                >
                                    <X />
                                </Button>
                            )}
                        </li>
                    );
                })}
            </ol>
        </section>
    );
}

interface StationTextProps {
    station: OpenStation;
    canWalk: boolean;
    /** Whether the visitor is at this one now */
    current: boolean;
    busy: boolean;
    onMark: (done: boolean) => void;
}

function StationText({ station, canWalk, current, busy, onMark }: StationTextProps) {
    const inside = [
        station.has_lesson && t('Explanation'),
        station.resources > 0 && t('Videos and articles: {n}', { n: station.resources }),
        station.problems > 0 &&
            (canWalk ? t('Solved: {n} of {total}', { n: station.solved, total: station.problems }) : t('Problems: {n}', { n: station.problems })),
    ].filter(Boolean);
    const mark = t(station.marked ? 'I did not finish it' : 'I finished it');

    return (
        <div className="grid min-w-0 gap-2">
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <h3 className="min-w-0 font-semibold break-words">
                    <Link href={station.url} className="hover:underline">
                        <bdi>{station.title}</bdi>
                        {station.done && <span className="sr-only"> ({t('Done')})</span>}
                    </Link>
                </h3>
                {current && <Badge>{t('You are here')}</Badge>}
            </div>
            {station.description && (
                <p className="text-muted-foreground line-clamp-2 max-w-3xl text-sm break-words">
                    <bdi>{station.description}</bdi>
                </p>
            )}
            <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
                <p className="text-muted-foreground text-xs">{inside.join(' · ') || t('Nothing in it yet')}</p>
                {/* What is solved cannot be taken back */}
                {canWalk && (station.marked || !station.done) && (
                    <button
                        type="button"
                        disabled={busy}
                        onClick={() => onMark(!station.marked)}
                        aria-label={t('{action}: {name}', { action: mark, name: station.title })}
                        className="text-xs underline underline-offset-4 hover:no-underline disabled:opacity-50"
                    >
                        {mark}
                    </button>
                )}
            </div>
            {canWalk && station.problems > 0 && !station.done && (
                <ProgressBar
                    label={t('Solved: {n} of {total}', { n: station.solved, total: station.problems })}
                    value={station.solved}
                    max={station.problems}
                    className="h-1.5 max-w-sm"
                />
            )}
        </div>
    );
}
