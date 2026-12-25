import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import { SlidersHorizontal } from 'lucide-react';
import { type FormEvent, type ReactNode, useState } from 'react';

interface FilterDialogProps {
    /** How many filters are on now */
    count: number;
    onApply: () => void;
    onReset: () => void;
    children: ReactNode;
}

export function FilterDialog({ count, onApply, onReset, children }: FilterDialogProps) {
    const [open, setOpen] = useState(false);

    const apply = (e: FormEvent) => {
        e.preventDefault();
        // The dialog sits inside the page's search form in React's tree
        e.stopPropagation();
        setOpen(false);
        onApply();
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button type="button" variant="outline">
                    <SlidersHorizontal />
                    {t('Filters')}
                    {count > 0 && <span className="bg-primary text-primary-foreground rounded-full px-1.5 text-xs">{count}</span>}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[85svh] overflow-y-auto">
                <DialogTitle>{t('Filters')}</DialogTitle>
                <DialogDescription className="sr-only">{t('Choose what the list shows.')}</DialogDescription>
                <form onSubmit={apply} className="grid gap-4">
                    {children}
                    <div className="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => {
                                setOpen(false);
                                onReset();
                            }}
                        >
                            {t('Clear all')}
                        </Button>
                        <Button type="submit">{t('Show results')}</Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

interface TagPickerProps {
    tags: Array<{ id: number; name: string }>;
    selected: number[];
    onChange: (selected: number[]) => void;
    matchAll: boolean;
    onMatchAll: (matchAll: boolean) => void;
}

export function TagPicker({ tags, selected, onChange, matchAll, onMatchAll }: TagPickerProps) {
    const [search, setSearch] = useState('');
    const shown = tags.filter((tag) => selected.includes(tag.id) || tag.name.toLowerCase().includes(search.trim().toLowerCase()));

    return (
        <fieldset className="grid gap-2">
            <legend className="mb-2 text-sm font-medium">{t('Tags')}</legend>
            <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('Find a tag')} aria-label={t('Find a tag')} />
            <div className="flex max-h-48 flex-wrap gap-2 overflow-y-auto py-1">
                {shown.map((tag) => {
                    const on = selected.includes(tag.id);
                    return (
                        <Button
                            key={tag.id}
                            type="button"
                            size="sm"
                            variant={on ? 'default' : 'outline'}
                            aria-pressed={on}
                            className="h-7 rounded-full"
                            onClick={() => onChange(on ? selected.filter((id) => id !== tag.id) : [...selected, tag.id])}
                        >
                            <bdi>{tag.name}</bdi>
                        </Button>
                    );
                })}
                {shown.length === 0 && <p className="text-muted-foreground text-sm">{t('No tags found.')}</p>}
            </div>
            {selected.length > 1 && (
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox checked={matchAll} onCheckedChange={(on) => onMatchAll(on === true)} />
                    {t('Must have all the chosen tags')}
                </label>
            )}
        </fieldset>
    );
}
