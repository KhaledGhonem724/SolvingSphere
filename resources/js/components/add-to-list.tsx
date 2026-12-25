import { InputField, SelectField } from '@/components/field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { reasonOf } from '@/lib/api';
import { t } from '@/lib/i18n';
import { addToList, createList, type ListType, listUrl, type MyList, myLists, removeFromList } from '@/lib/lists';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { Check, Lock, Minus, Plus } from 'lucide-react';
import { type FormEvent, type ReactNode, useEffect, useState } from 'react';

interface AddToListProps {
    /** Handles */
    problems: string[];
    /** What is being added, for the top of the window */
    name: string;
    /** The button that opens it */
    children: ReactNode;
}

/** Puts problems in the user's sheets and topics without leaving the page. One click adds, another one takes them out. */
export function AddToList({ problems, name, children }: AddToListProps) {
    return (
        <Dialog>
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent className="max-h-[85svh] grid-cols-1 overflow-y-auto">
                <DialogTitle className="pe-6">{t('Add to')}</DialogTitle>
                <DialogDescription>
                    <bdi>{name}</bdi>
                </DialogDescription>
                <Lists problems={problems} />
            </DialogContent>
        </Dialog>
    );
}

const key = (list: MyList) => `${list.type}-${list.id}`;

function Lists({ problems }: { problems: string[] }) {
    const [lists, setLists] = useState<MyList[] | null>(null);
    const [search, setSearch] = useState('');
    const [creating, setCreating] = useState(false);
    const [busy, setBusy] = useState<string | null>(null);
    const [done, setDone] = useState('');
    const [error, setError] = useState('');

    useEffect(() => {
        const controller = new AbortController();
        myLists(problems, controller.signal)
            .then((found) => {
                setLists(found);
                setCreating(found.length === 0);
            })
            .catch((reason) => !controller.signal.aborted && setError(reasonOf(reason)));

        return () => controller.abort();
        // The window is made again each time it opens
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    if (!lists) return error ? <InputError role="alert" message={t(error)} /> : <p className="text-muted-foreground text-sm">{t('Loading')}</p>;

    const toggle = async (list: MyList) => {
        const inside = list.has === problems.length;
        setBusy(key(list));
        setError('');
        try {
            const next = await (inside ? removeFromList : addToList)(list, problems);
            setLists((now) => now!.map((other) => (key(other) === key(next) ? next : other)));
            setDone(t(inside ? 'Taken out of {name}' : 'Added to {name}', { name: list.title }));
        } catch (reason) {
            setError(reasonOf(reason));
        }
        setBusy(null);
    };

    const term = search.trim().toLowerCase();
    const shown = lists.filter((list) => list.title.toLowerCase().includes(term));

    return (
        <div className="grid min-w-0 gap-4">
            {lists.length > 8 && (
                <Input value={search} onChange={(e) => setSearch(e.target.value)} aria-label={t('Find a list')} placeholder={t('Find a list')} />
            )}
            {(['sheet', 'topic'] as const).map((type) => {
                const rows = shown.filter((list) => list.type === type);

                return (
                    rows.length > 0 && (
                        <section key={type} className="grid min-w-0 gap-1">
                            <h3 className="text-muted-foreground text-xs font-medium">{t(type === 'sheet' ? 'Sheets' : 'Topics')}</h3>
                            <ul className="grid max-h-64 min-w-0 gap-1 overflow-y-auto">
                                {rows.map((list) => (
                                    <li key={list.id} className="flex min-w-0 items-center gap-1">
                                        <ListRow list={list} all={problems.length} disabled={busy !== null} onClick={() => toggle(list)} />
                                        <Button asChild variant="ghost" size="sm">
                                            <Link href={listUrl(list)} aria-label={t('Open {name}', { name: list.title })}>
                                                {t('Open')}
                                            </Link>
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )
                );
            })}
            {lists.length > 0 && shown.length === 0 && <p className="text-muted-foreground text-sm">{t('No list has this name.')}</p>}
            <p role="status" className={cn('text-sm text-green-700 dark:text-green-400', !done && 'sr-only')}>
                {done}
            </p>
            <InputError role="alert" message={error && t(error)} />
            {creating ? (
                <NewList
                    problems={problems}
                    first={lists.length === 0}
                    onCreated={(list) => {
                        setLists([list, ...lists]);
                        setDone(t('Added to {name}', { name: list.title }));
                        setCreating(false);
                    }}
                />
            ) : (
                <Button type="button" variant="outline" className="justify-self-start" onClick={() => setCreating(true)}>
                    <Plus /> {t('New list')}
                </Button>
            )}
        </div>
    );
}

function ListRow({ list, all, disabled, onClick }: { list: MyList; all: number; disabled: boolean; onClick: () => void }) {
    const state = list.has === 0 ? false : list.has === all ? true : 'mixed';
    const Icon = state === 'mixed' ? Minus : Check;

    return (
        <button
            type="button"
            role="checkbox"
            aria-checked={state}
            // Still in reach of the keyboard while it is being saved
            aria-disabled={disabled}
            onClick={() => !disabled && onClick()}
            className="hover:bg-accent focus-visible:ring-ring/50 flex min-w-0 flex-1 items-center gap-3 rounded-md px-2 py-2 text-start text-sm outline-none focus-visible:ring-[3px]"
        >
            <span
                className={cn(
                    'border-input grid size-5 shrink-0 place-items-center rounded border',
                    state && 'bg-primary text-primary-foreground border-primary',
                )}
            >
                {state && <Icon className="size-3.5" aria-hidden />}
            </span>
            <span className="min-w-0 flex-1 truncate">
                <bdi>{list.title}</bdi>
            </span>
            {list.visibility === 'private' && <Lock className="text-muted-foreground size-3.5 shrink-0" aria-label={t('Private')} />}
            <span className="text-muted-foreground shrink-0 text-xs">
                {state === 'mixed' ? t('{n} of {total} are in it', { n: list.has, total: all }) : t('Problems: {n}', { n: list.problems_count })}
            </span>
        </button>
    );
}

function NewList({ problems, first, onCreated }: { problems: string[]; first: boolean; onCreated: (list: MyList) => void }) {
    const [title, setTitle] = useState('');
    const [type, setType] = useState<ListType>('sheet');
    const [isPublic, setIsPublic] = useState(false);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        // The window can sit inside another form in React's tree
        e.stopPropagation();
        setSaving(true);
        try {
            onCreated(await createList({ title, type, public: isPublic, problems }));
        } catch (reason) {
            setError(reasonOf(reason));
            setSaving(false);
        }
    };

    return (
        <form onSubmit={submit} className="grid gap-4 rounded-lg border p-4">
            {first && <p className="text-muted-foreground text-sm">{t('You have no sheets yet. Give the first one a name.')}</p>}
            <div className="grid gap-4 sm:grid-cols-[1fr_auto]">
                <InputField
                    label={t('Name')}
                    dir="auto"
                    value={title}
                    onChange={(e) => setTitle(e.target.value)}
                    maxLength={255}
                    autoFocus
                    required
                />
                <SelectField
                    label={t('Type')}
                    options={[
                        { value: 'sheet', label: t('Sheet') },
                        { value: 'topic', label: t('Topic') },
                    ]}
                    value={type}
                    onChange={(value) => setType(value as ListType)}
                />
            </div>
            <label className="flex items-center gap-2 text-sm">
                <Checkbox checked={isPublic} onCheckedChange={(on) => setIsPublic(on === true)} />
                {t('Everybody can see it')}
            </label>
            <InputError role="alert" message={error && t(error)} />
            <Button type="submit" disabled={saving} className="justify-self-start">
                {t('Create and add')}
            </Button>
        </form>
    );
}
