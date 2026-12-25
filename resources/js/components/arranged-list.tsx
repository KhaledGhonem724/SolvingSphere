import DifficultyBadge from '@/components/arena/difficulty-badge';
import InputError from '@/components/input-error';
import { type RowsProps } from '@/components/list-problems';
import { StateIcon } from '@/components/problem-state';
import { Button } from '@/components/ui/button';
import { useDragging, useLayout } from '@/hooks/use-arranging';
import { t } from '@/lib/i18n';
import { type Group, type Layout, numberOf, step } from '@/lib/sheet-layout';
import { cn } from '@/lib/utils';
import { type ListedProblem, type ProblemState } from '@/types';
import { Link } from '@inertiajs/react';
import { GripVertical, X } from 'lucide-react';
import { type KeyboardEvent, type ReactNode, useRef, useState } from 'react';

export interface Arranging {
    layout: Layout;
    save: (layout: Layout) => void;
}

interface ArrangedListProps extends Pick<RowsProps, 'problems' | 'canEdit' | 'remove' | 'refresh'> {
    /** The order that is saved */
    saved: Layout;
    send: (layout: Layout) => Promise<unknown>;
    /** What the visitor did with each problem, by handle */
    states: Record<string, ProblemState>;
    /** The name above a group. A group with none does not show when it is empty. */
    header: (group: Group, index: number, rows: ListedProblem[], arranging: Arranging) => ReactNode;
    /** Shown to the owner in a group without problems */
    emptyGroup: string;
    /** Whether the group does not say the difficulty already */
    showDifficulty?: (problem: ListedProblem, group: Group) => boolean;
    /** Whether the names of the groups wait for the first problem */
    hideWhenEmpty?: boolean;
    /** What is under the name of a problem */
    details: (problem: ListedProblem) => ReactNode;
    /** What is under the list */
    footer?: (arranging: Arranging) => ReactNode;
}

/** Problems in named groups. The owner drags them to their place, and each change is saved at once. */
export function ArrangedList(props: ArrangedListProps) {
    const { saved, send, states, problems, canEdit, remove, refresh, header, emptyGroup, showDifficulty, details, footer, hideWhenEmpty } = props;
    const { layout, setDraft, save, error } = useLayout(saved, send, refresh);
    const [moved, setMoved] = useState('');
    const list = useRef<HTMLUListElement>(null);
    const { dragging, start } = useDragging(list, layout, setDraft, save);

    const byHandle = new Map(problems.map((problem) => [problem.problem_handle, problem]));
    const total = problems.length;

    const moveByKey = (e: KeyboardEvent, problem: ListedProblem) => {
        if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') return;
        e.preventDefault();
        const next = step(layout, problem.problem_handle, e.key === 'ArrowUp' ? -1 : 1);
        if (next === layout) return;
        save(next);
        setMoved(t('{name}: number {n} of {total}', { name: problem.title, n: numberOf(next, problem.problem_handle), total }));
    };

    // Sections that wait for problems
    const keepGroups = canEdit && layout.some((group) => group.title !== null) && !hideWhenEmpty;
    let number = 0;

    return (
        <div className="grid min-w-0 grid-cols-1 gap-4">
            <InputError role="alert" message={error && t(error)} />
            <p role="status" className="sr-only">
                {moved}
            </p>
            {total === 0 && !keepGroups ? (
                <p className="text-muted-foreground rounded-lg border p-8 text-center text-sm">{t('No problems added yet.')}</p>
            ) : (
                <ul ref={list} className={cn('grid min-w-0 divide-y rounded-lg border', dragging && 'select-none')}>
                    {/* On one level, so that a row stays the same one, with its focus, in another section */}
                    {layout.flatMap((group, g) => {
                        const rows = group.problems.flatMap((handle) => byHandle.get(handle) ?? []);
                        const name = header(group, g, rows, { layout, save });
                        // Only the owner can fill it
                        if (rows.length === 0 && (!canEdit || !name)) return [];

                        return [
                            name && (
                                <li key={`group-${group.id ?? group.title}`} data-place={`${g}:-1`} className="bg-muted/50 px-3 py-2">
                                    {name}
                                </li>
                            ),
                            ...rows.map((problem, index) => {
                                const handle = problem.problem_handle;
                                number++;

                                return (
                                    <li
                                        key={handle}
                                        data-place={`${g}:${index}`}
                                        className={cn(
                                            'flex min-w-0 items-start gap-2 px-3 py-2',
                                            dragging === handle && 'bg-accent relative z-10 shadow-md',
                                        )}
                                    >
                                        {canEdit && (
                                            <button
                                                type="button"
                                                aria-label={t('Move {name}', { name: problem.title })}
                                                title={t('Drag it, or press the up and down keys')}
                                                onPointerDown={(e) => {
                                                    // The main button only
                                                    if (e.button === 0) start(handle);
                                                }}
                                                onKeyDown={(e) => moveByKey(e, problem)}
                                                className="text-muted-foreground hover:text-foreground focus-visible:ring-ring/50 -ms-1 cursor-grab touch-none rounded py-1.5 outline-none focus-visible:ring-[3px]"
                                            >
                                                <GripVertical className="size-4" aria-hidden />
                                            </button>
                                        )}
                                        <span className="text-muted-foreground w-6 shrink-0 pt-1.5 text-end text-sm tabular-nums">{number}</span>
                                        <span className="w-4 shrink-0 pt-2">
                                            <StateIcon state={states[handle]} />
                                        </span>
                                        <div className="grid min-w-0 flex-1 gap-1 py-1">
                                            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                                <Link href={`/problems/${handle}`} className="max-w-full font-medium break-words hover:underline">
                                                    <bdi>{problem.title}</bdi>
                                                </Link>
                                                {problem.difficulty && (showDifficulty?.(problem, group) ?? true) && (
                                                    <DifficultyBadge difficulty={problem.difficulty} />
                                                )}
                                            </div>
                                            {details(problem)}
                                        </div>
                                        {canEdit && (
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                title={t('Remove')}
                                                aria-label={t('Take out {name}', { name: problem.title })}
                                                onClick={() => remove(handle)}
                                            >
                                                <X />
                                            </Button>
                                        )}
                                    </li>
                                );
                            }),
                            rows.length === 0 && (
                                <li
                                    key={`empty-${group.id ?? group.title}`}
                                    data-place={`${g}:0`}
                                    className="text-muted-foreground px-3 py-4 text-center text-sm"
                                >
                                    {emptyGroup}
                                </li>
                            ),
                        ];
                    })}
                </ul>
            )}
            {canEdit && footer?.({ layout, save })}
        </div>
    );
}
