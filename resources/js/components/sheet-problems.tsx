import { ArrangedList, type Arranging } from '@/components/arranged-list';
import InputError from '@/components/input-error';
import { type RowsProps } from '@/components/list-problems';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { reasonOf } from '@/lib/api';
import { t } from '@/lib/i18n';
import { arrangeSheet, setSheetNote } from '@/lib/lists';
import { layoutOf, moveSection, removeSection } from '@/lib/sheet-layout';
import { type ListedProblem, type ProblemState, type Sheet } from '@/types';
import { Ellipsis, Plus, StickyNote } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface SheetProblemsProps extends RowsProps {
    sheet: Sheet;
    /** By handle */
    states: Record<string, ProblemState>;
}

/** The problems of a sheet in its sections. */
export function SheetProblems({ sheet, states, ...rows }: SheetProblemsProps) {
    const { problems, canEdit, refresh } = rows;

    return (
        <ArrangedList
            {...rows}
            states={states}
            saved={layoutOf({ sections: sheet.sections, problems })}
            send={(layout) => arrangeSheet(sheet.id, layout)}
            header={(section, g, inside, { layout, save }) =>
                section.title !== null && (
                    <SectionHeader
                        title={section.title}
                        solved={inside.filter((problem) => states[problem.problem_handle] === 'solved').length}
                        total={inside.length}
                        canEdit={canEdit}
                        onRename={(title) => save(layout.map((other, i) => (i === g ? { ...other, title } : other)))}
                        onUp={g > 1 ? () => save(moveSection(layout, g, -1)) : undefined}
                        onDown={g < layout.length - 1 ? () => save(moveSection(layout, g, 1)) : undefined}
                        onRemove={() => save(removeSection(layout, g))}
                    />
                )
            }
            emptyGroup={t('Drag problems here, or choose this section when you add them.')}
            details={(problem) => <Note sheet={sheet.id} problem={problem} canEdit={canEdit} onSaved={refresh} />}
            footer={(arranging) => <AddSection {...arranging} />}
        />
    );
}

function AddSection({ layout, save }: Arranging) {
    const [adding, setAdding] = useState(false);

    return adding ? (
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
    );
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
