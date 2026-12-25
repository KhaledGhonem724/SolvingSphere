import DifficultyBadge from '@/components/arena/difficulty-badge';
import InputError from '@/components/input-error';
import { type RowsProps } from '@/components/list-problems';
import { StateIcon } from '@/components/problem-state';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { reasonOf } from '@/lib/api';
import { t } from '@/lib/i18n';
import { arrangeSheet, setSheetNote } from '@/lib/lists';
import { type Layout, layoutOf, moveSection, numberOf, place, removeSection, step } from '@/lib/sheet-layout';
import { cn } from '@/lib/utils';
import { type ListedProblem, type ProblemState, type Sheet } from '@/types';
import { Link } from '@inertiajs/react';
import { Ellipsis, GripVertical, Plus, StickyNote, X } from 'lucide-react';
import { type FormEvent, type KeyboardEvent, useEffect, useRef, useState } from 'react';

interface SheetProblemsProps extends RowsProps {
    sheet: Sheet;
    /** By handle */
    states: Record<string, ProblemState>;
}

/** The problems of a sheet in its sections. Its owner drags them to their place, and each change is saved at once. */
export function SheetProblems({ sheet, states, problems, canEdit, remove, refresh }: SheetProblemsProps) {
    const { layout, setDraft, save, error } = useLayout(sheet, problems, refresh);
    const [moved, setMoved] = useState('');
    const [adding, setAdding] = useState(false);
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

    let number = 0;

    return (
        <div className="grid min-w-0 grid-cols-1 gap-4">
            <InputError role="alert" message={error && t(error)} />
            <p role="status" className="sr-only">
                {moved}
            </p>
            {total === 0 && layout.length === 1 ? (
                <p className="text-muted-foreground rounded-lg border p-8 text-center text-sm">{t('No problems added yet.')}</p>
            ) : (
                <ul ref={list} className={cn('grid min-w-0 divide-y rounded-lg border', dragging && 'select-none')}>
                    {/* On one level, so that a row stays the same one, with its focus, in another section */}
                    {layout.flatMap((group, g) => {
                        const rows = group.problems.flatMap((handle) => byHandle.get(handle) ?? []);
                        // Only the owner can fill it
                        if (rows.length === 0 && (!canEdit || g === 0)) return [];

                        return [
                            g > 0 && (
                                <li key={`section-${group.id ?? group.title}`} data-place={`${g}:-1`} className="bg-muted/50 px-3 py-2">
                                    <SectionHeader
                                        title={group.title!}
                                        solved={rows.filter((problem) => states[problem.problem_handle] === 'solved').length}
                                        total={rows.length}
                                        canEdit={canEdit}
                                        onRename={(title) => save(layout.map((other, i) => (i === g ? { ...other, title } : other)))}
                                        onUp={g > 1 ? () => save(moveSection(layout, g, -1)) : undefined}
                                        onDown={g < layout.length - 1 ? () => save(moveSection(layout, g, 1)) : undefined}
                                        onRemove={() => save(removeSection(layout, g))}
                                    />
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
                                                {problem.difficulty && <DifficultyBadge difficulty={problem.difficulty} />}
                                            </div>
                                            <Note sheet={sheet.id} problem={problem} canEdit={canEdit} onSaved={refresh} />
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
                            g > 0 && rows.length === 0 && (
                                <li
                                    key={`empty-${group.id ?? group.title}`}
                                    data-place={`${g}:0`}
                                    className="text-muted-foreground px-3 py-4 text-center text-sm"
                                >
                                    {t('Drag problems here, or choose this section when you add them.')}
                                </li>
                            ),
                        ];
                    })}
                </ul>
            )}
            {canEdit &&
                (adding ? (
                    <TitleForm
                        label={t('Name of the section')}
                        onCancel={() => setAdding(false)}
                        onSave={(title) => {
                            setAdding(false);
                            save([...layout, { id: null, title, problems: [] }]);
                        }}
                    />
                ) : (
                    <Button variant="outline" size="sm" className="justify-self-start" onClick={() => setAdding(true)}>
                        <Plus /> {t('Add a section')}
                    </Button>
                ))}
        </div>
    );
}

/** The order on the page: what is being changed, or else what is saved. */
function useLayout(sheet: Sheet, problems: ListedProblem[], refresh: () => Promise<void>) {
    const [draft, setDraft] = useState<Layout | null>(null);
    const [error, setError] = useState('');
    const waiting = useRef<Layout | null>(null);
    const saving = useRef(false);

    /** One at a time, so that quick moves cannot reach the server in the wrong order. Only the last one waits. */
    const save = async (next: Layout) => {
        setDraft(next);
        setError('');
        waiting.current = next;
        if (saving.current) return;
        saving.current = true;
        while (waiting.current) {
            const layout: Layout = waiting.current;
            waiting.current = null;
            try {
                await arrangeSheet(sheet.id, layout);
            } catch (reason) {
                waiting.current = null;
                setError(reasonOf(reason));
            }
            if (!waiting.current) await refresh();
        }
        saving.current = false;
        setDraft(null);
    };

    return { layout: draft ?? layoutOf({ sections: sheet.sections, problems }), setDraft, save, error };
}

/** Moves a row under the pointer, with a mouse or a finger. */
function useDragging(
    list: React.RefObject<HTMLElement | null>,
    layout: Layout,
    setDraft: (layout: Layout | null) => void,
    save: (layout: Layout) => void,
) {
    const [dragging, start] = useState<string | null>(null);
    // The listeners stay the same during one drag
    const now = useRef({ layout, save });
    now.current = { layout, save };

    useEffect(() => {
        if (!dragging) return;
        const before = now.current.layout;
        let pointer: { x: number; y: number } | null = null;

        const follow = () => {
            if (!pointer) return;
            const row = document.elementFromPoint(pointer.x, pointer.y)?.closest<HTMLElement>('[data-place]');
            if (!row || !list.current?.contains(row)) return;
            const [group, index] = row.dataset.place!.split(':').map(Number);
            const layout = now.current.layout;
            if (layout[group].problems[index] === dragging) return;

            const box = row.getBoundingClientRect();
            const after = pointer.y > box.top + box.height / 2;
            const others = (g: number) => layout[g].problems.filter((handle) => handle !== dragging);
            let next: Layout;
            if (index === -1) {
                // The name of a section: above it is the end of the section before
                next = after ? place(layout, dragging, group, 0) : place(layout, dragging, group - 1, others(group - 1).length);
            } else {
                const target = layout[group].problems[index];
                next = place(layout, dragging, group, target ? others(group).indexOf(target) + (after ? 1 : 0) : 0);
            }
            if (JSON.stringify(next) !== JSON.stringify(layout)) setDraft(next);
        };
        const move = (e: PointerEvent) => {
            pointer = { x: e.clientX, y: e.clientY };
            follow();
        };
        const drop = () => {
            if (JSON.stringify(now.current.layout) === JSON.stringify(before)) setDraft(null);
            else now.current.save(now.current.layout);
            start(null);
        };
        const cancel = () => {
            setDraft(null);
            start(null);
        };
        const key = (e: globalThis.KeyboardEvent) => e.key === 'Escape' && cancel();
        // A long sheet scrolls while the pointer is held near an edge
        const scroll = setInterval(() => {
            if (!pointer) return;
            const by = pointer.y < 70 ? -12 : pointer.y > window.innerHeight - 70 ? 12 : 0;
            if (by) {
                window.scrollBy(0, by);
                follow();
            }
        }, 20);

        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', drop);
        window.addEventListener('pointercancel', cancel);
        window.addEventListener('keydown', key);
        return () => {
            clearInterval(scroll);
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', drop);
            window.removeEventListener('pointercancel', cancel);
            window.removeEventListener('keydown', key);
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [dragging]);

    return { dragging, start };
}

interface SectionHeaderProps {
    title: string;
    solved: number;
    total: number;
    canEdit: boolean;
    onRename: (title: string) => void;
    onUp?: () => void;
    onDown?: () => void;
    onRemove: () => void;
}

function SectionHeader({ title, solved, total, canEdit, onRename, onUp, onDown, onRemove }: SectionHeaderProps) {
    const [renaming, setRenaming] = useState(false);

    if (renaming) {
        return (
            <TitleForm
                label={t('Name of the section')}
                value={title}
                onCancel={() => setRenaming(false)}
                onSave={(next) => {
                    setRenaming(false);
                    if (next !== title) onRename(next);
                }}
            />
        );
    }

    return (
        <div className="flex min-w-0 items-center gap-3">
            <h3 className="min-w-0 flex-1 font-semibold break-words">
                <bdi>{title}</bdi>
            </h3>
            {total > 0 && (
                <span className="text-muted-foreground shrink-0 text-xs tabular-nums">{t('Solved: {n} of {total}', { n: solved, total })}</span>
            )}
            {canEdit && (
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button variant="ghost" size="icon" className="size-7" aria-label={t('Change the section {name}', { name: title })}>
                            <Ellipsis />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        {/* After the menu has given the focus back, or the field would lose it */}
                        <DropdownMenuItem onSelect={() => setTimeout(() => setRenaming(true))}>{t('Rename')}</DropdownMenuItem>
                        {onUp && <DropdownMenuItem onSelect={onUp}>{t('Move up')}</DropdownMenuItem>}
                        {onDown && <DropdownMenuItem onSelect={onDown}>{t('Move down')}</DropdownMenuItem>}
                        <DropdownMenuItem onSelect={onRemove}>{t('Delete the section, keep its problems')}</DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            )}
        </div>
    );
}

interface TitleFormProps {
    label: string;
    value?: string;
    onSave: (title: string) => void;
    onCancel: () => void;
}

function TitleForm({ label, value = '', onSave, onCancel }: TitleFormProps) {
    const [title, setTitle] = useState(value);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (title.trim()) onSave(title.trim());
    };

    return (
        <form onSubmit={submit} className="flex min-w-0 flex-wrap gap-2">
            <Input
                dir="auto"
                className="min-w-40 flex-1 sm:max-w-sm"
                aria-label={label}
                placeholder={label}
                value={title}
                onChange={(e) => setTitle(e.target.value)}
                onKeyDown={(e) => e.key === 'Escape' && onCancel()}
                maxLength={150}
                autoFocus
                required
            />
            <Button type="submit">{t('Save')}</Button>
            <Button type="button" variant="ghost" onClick={onCancel}>
                {t('Cancel')}
            </Button>
        </form>
    );
}

interface NoteProps {
    sheet: number;
    problem: ListedProblem;
    canEdit: boolean;
    onSaved: () => Promise<void>;
}

/** What the owner says about a problem, such as why it is here or a hint. */
function Note({ sheet, problem, canEdit, onSaved }: NoteProps) {
    const note = problem.pivot.note ?? '';
    const [value, setValue] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        setSaving(true);
        setError('');
        try {
            await setSheetNote(sheet, problem.problem_handle, value!.trim());
            await onSaved();
            setValue(null);
        } catch (reason) {
            setError(reasonOf(reason));
        }
        setSaving(false);
    };

    if (value !== null) {
        return (
            <form onSubmit={submit} className="grid gap-2">
                <Textarea
                    dir="auto"
                    rows={2}
                    value={value}
                    onChange={(e) => setValue(e.target.value)}
                    aria-label={t('Note on {name}', { name: problem.title })}
                    placeholder={t('For example: solve it without a loop')}
                    maxLength={1000}
                    autoFocus
                />
                <InputError role="alert" message={error && t(error)} />
                <div className="flex gap-2">
                    <Button type="submit" size="sm" disabled={saving}>
                        {t('Save')}
                    </Button>
                    <Button type="button" variant="ghost" size="sm" onClick={() => setValue(null)}>
                        {t('Cancel')}
                    </Button>
                </div>
            </form>
        );
    }

    return (
        <>
            {note && (
                <p className="text-muted-foreground text-sm break-words whitespace-pre-line">
                    <bdi>{note}</bdi>
                </p>
            )}
            {canEdit && (
                <button
                    type="button"
                    onClick={() => setValue(note)}
                    className="text-muted-foreground flex w-fit items-center gap-1 text-xs hover:underline"
                >
                    <StickyNote className="size-3" aria-hidden />
                    {t(note ? 'Change the note' : 'Add a note')}
                </button>
            )}
        </>
    );
}
