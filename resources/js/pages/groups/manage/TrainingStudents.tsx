import { InputField } from '@/components/field';
import InputError from '@/components/input-error';
import { levelName, StudentBadge, type StudentState, type TrainingCard, weekName, type WeekState } from '@/components/training';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import ManageLayout, { type ManagedCommunity } from '@/layouts/manage-layout';
import { t, timeAgo } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { router, useForm } from '@inertiajs/react';
import { type FormEvent, useId, useState } from 'react';

interface Student {
    user_handle: string;
    name: string;
    state: StudentState;
    weeks: Array<{ id: number; solved: number; total: number; state: WeekState; attended: boolean | null }>;
    attended: number;
    /** Sessions where a coach marked who came */
    held: number;
    final: boolean | null;
    last_try: string | null;
}

interface StudentsProps {
    community: ManagedCommunity;
    training: TrainingCard;
    weeks: Array<{ id: number; title: string | null; isOpen: boolean }>;
    asked: { solved: number; attended: number; sessions: number; final: string | null };
    students: Student[];
    /** The level above this one */
    next: TrainingCard[];
    others: Array<{ user_handle: string; name: string }>;
}

const FILTERS = { all: 'All', behind: 'Falling behind', ready: 'Ready to move up', finished: 'Finished' };
const keepScroll = { preserveScroll: true };

export default function TrainingStudents({ community, training, weeks, asked, students, next, others }: StudentsProps) {
    const url = `/groups/${community.id}/manage/trainings/${training.id}`;
    const [filter, setFilter] = useState<keyof typeof FILTERS>('all');
    const [name, setName] = useState('');
    const [chosen, setChosen] = useState<string[]>([]);
    const [writing, setWriting] = useState(false);

    const shown = students.filter(
        (student) =>
            (filter === 'all' || student.state === filter) &&
            `${student.name} ${student.user_handle}`.toLowerCase().includes(name.trim().toLowerCase()),
    );
    // Only those on the screen: nobody is moved or written to unseen
    const picked = shown.filter((student) => chosen.includes(student.user_handle));
    const handles = picked.map((student) => student.user_handle);
    const opened = weeks.map((week, index) => ({ ...week, index })).filter((week) => week.isOpen);

    const done = { ...keepScroll, onSuccess: () => setChosen([]) };
    const finish = (to: TrainingCard | null) => {
        const early = picked.filter((student) => student.state !== 'ready').length;
        const question = to
            ? t('Move {n} students to "{level}"?', { n: picked.length, level: levelName(to) })
            : t('Mark {n} students as finished?', { n: picked.length });
        const note = early ? `\n${t('Of them, {n} have not done everything yet.', { n: early })}` : '';
        if (confirm(question + note)) router.post(`${url}/finish`, { handles, to: to?.id ?? null }, done);
    };
    const remove = () =>
        confirm(t('Remove {n} students from this level? Their solutions stay.', { n: picked.length })) &&
        router.delete(`${url}/students`, { ...done, data: { handles } });

    return (
        <ManageLayout community={community} training={training} title={t('Students')} section="Training levels">
            {students.length === 0 ? (
                <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">
                    {training.status === 'draft'
                        ? t('Nobody is enrolled yet. This level is a draft: open its enrollment in the settings.')
                        : t('Nobody is enrolled yet.')}
                </p>
            ) : (
                <section className="grid min-w-0 gap-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div role="group" aria-label={t('Show')} className="flex flex-wrap gap-1 rounded-md border p-1">
                            {Object.entries(FILTERS).map(([value, label]) => (
                                <button
                                    key={value}
                                    type="button"
                                    aria-pressed={filter === value}
                                    onClick={() => setFilter(value as keyof typeof FILTERS)}
                                    className={cn('hover:bg-accent rounded px-3 py-1.5 text-sm', filter === value && 'bg-accent font-semibold')}
                                >
                                    {t(label)}{' '}
                                    <span className="text-muted-foreground tabular-nums">
                                        {value === 'all' ? students.length : students.filter((student) => student.state === value).length}
                                    </span>
                                </button>
                            ))}
                        </div>
                        <Input
                            type="search"
                            aria-label={t('Search students')}
                            placeholder={t('Name or handle')}
                            value={name}
                            onChange={(e) => setName(e.target.value)}
                            className="w-full sm:max-w-56"
                        />
                    </div>

                    <div className="flex min-h-9 flex-wrap items-center gap-2 text-sm" aria-live="polite">
                        {picked.length === 0 ? (
                            <p className="text-muted-foreground">{t('Choose students to write to them or move them up.')}</p>
                        ) : (
                            <>
                                <span className="me-2 font-medium">{t('Chosen: {n}', { n: picked.length })}</span>
                                <Button size="sm" onClick={() => setWriting(true)}>
                                    {t('Send message')}
                                </Button>
                                {next.map((level) => (
                                    <Button key={level.id} size="sm" variant="outline" onClick={() => finish(level)}>
                                        {t('Move to: {level}', { level: levelName(level) })}
                                    </Button>
                                ))}
                                <Button size="sm" variant="outline" onClick={() => finish(null)}>
                                    {t('Mark as finished')}
                                </Button>
                                <Button size="sm" variant="ghost" onClick={remove}>
                                    {t('Remove')}
                                </Button>
                            </>
                        )}
                    </div>

                    {shown.length === 0 ? (
                        <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">{t('Nobody matches.')}</p>
                    ) : (
                        <div className="relative overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted">
                                    <tr>
                                        <th scope="col" className="w-10 p-3">
                                            <Checkbox
                                                aria-label={t('Choose everybody shown')}
                                                checked={picked.length === shown.length ? true : picked.length > 0 ? 'indeterminate' : false}
                                                onCheckedChange={(on) => setChosen(on === true ? shown.map((student) => student.user_handle) : [])}
                                            />
                                        </th>
                                        <Head className="bg-muted sticky start-0 z-10">{t('Student')}</Head>
                                        {opened.map((week) => (
                                            <Head key={week.id} title={weekName(week.index + 1, week.title)}>
                                                {t('Week {n}', { n: week.index + 1 })}
                                            </Head>
                                        ))}
                                        {asked.sessions > 0 && <Head>{t('Attendance')}</Head>}
                                        {asked.final && <Head title={asked.final}>{t('Final contest')}</Head>}
                                        <Head>{t('Last try')}</Head>
                                    </tr>
                                </thead>
                                <tbody>
                                    {shown.map((student) => (
                                        <tr
                                            key={student.user_handle}
                                            className={cn('border-t', chosen.includes(student.user_handle) ? 'bg-accent' : 'bg-background')}
                                        >
                                            <td className="p-3">
                                                <Checkbox
                                                    aria-label={t('Choose {name}', { name: student.name })}
                                                    checked={chosen.includes(student.user_handle)}
                                                    onCheckedChange={(on) =>
                                                        setChosen(
                                                            on
                                                                ? [...chosen, student.user_handle]
                                                                : chosen.filter((handle) => handle !== student.user_handle),
                                                        )
                                                    }
                                                />
                                            </td>
                                            <th
                                                scope="row"
                                                className="sticky start-0 z-10 min-w-36 bg-inherit p-3 text-start font-medium sm:min-w-44"
                                            >
                                                <span className="flex flex-wrap items-center gap-2">
                                                    <bdi>{student.name}</bdi>
                                                    <StudentBadge state={student.state} />
                                                    {student.state === 'finished' && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                router.post(`${url}/students`, { user_handle: student.user_handle }, keepScroll)
                                                            }
                                                            className="text-xs font-normal underline underline-offset-4"
                                                        >
                                                            {t('Bring back')}
                                                        </button>
                                                    )}
                                                </span>
                                            </th>
                                            {opened.map((week) => (
                                                <td key={week.id} className="p-3">
                                                    <SheetCell {...student.weeks[week.index]} />
                                                </td>
                                            ))}
                                            {asked.sessions > 0 && (
                                                <td className="p-3 whitespace-nowrap tabular-nums">
                                                    {student.held > 0 ? t('{n} of {total}', { n: student.attended, total: student.held }) : '–'}
                                                </td>
                                            )}
                                            {asked.final && <td className="p-3">{student.final ? t('Took part') : '–'}</td>}
                                            <td className="text-muted-foreground p-3 whitespace-nowrap">
                                                {student.last_try ? timeAgo(student.last_try) : '–'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                    <p className="text-muted-foreground max-w-prose text-xs">
                        {t('Falling behind: a week ended with less than {n}% of its sheet solved, or there are not enough sessions left to attend.', {
                            n: asked.solved,
                        })}
                    </p>
                </section>
            )}

            <AddStudent url={url} others={others} />
            <MessageDialog url={url} open={writing} people={picked} onClose={() => setWriting(false)} onSent={() => setChosen([])} />
        </ManageLayout>
    );
}

const Head = ({ children, title, className }: { children: React.ReactNode; title?: string; className?: string }) => (
    <th scope="col" title={title} className={cn('p-3 text-start font-medium whitespace-nowrap', className)}>
        {children}
    </th>
);

function SheetCell({ solved, total, state }: Student['weeks'][number]) {
    if (total === 0) return <span className="text-muted-foreground">–</span>;

    return (
        <span className="flex items-center gap-2 whitespace-nowrap">
            <span className="bg-muted-foreground/20 h-1.5 w-12 overflow-hidden rounded-full" aria-hidden>
                <span
                    style={{ width: `${(100 * solved) / total}%` }}
                    className={cn(
                        'block h-full rounded-full',
                        state === 'done' ? 'bg-green-700 dark:bg-green-500' : state === 'behind' ? 'bg-red-600 dark:bg-red-500' : 'bg-foreground/70',
                    )}
                />
            </span>
            <bdi dir="ltr" className="tabular-nums">
                {solved}/{total}
            </bdi>
        </span>
    );
}

function AddStudent({ url, others }: { url: string; others: StudentsProps['others'] }) {
    const listId = useId();
    const { data, setData, post, processing, errors, reset } = useForm({ user_handle: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post(`${url}/students`, { ...keepScroll, onSuccess: () => reset() });
    };

    return (
        <form onSubmit={submit} className="flex flex-wrap items-end gap-3 border-t pt-6">
            <InputField
                label={t('Add a member of the community')}
                className="w-full max-w-sm"
                placeholder={t('Name or handle')}
                list={listId}
                autoComplete="off"
                value={data.user_handle}
                onChange={(e) => setData('user_handle', e.target.value)}
                error={errors.user_handle}
                required
            />
            <datalist id={listId}>
                {others.map((person) => (
                    <option key={person.user_handle} value={person.user_handle}>
                        {person.name}
                    </option>
                ))}
            </datalist>
            <Button type="submit" variant="outline" disabled={processing}>
                {t('Add')}
            </Button>
        </form>
    );
}

interface MessageDialogProps {
    url: string;
    open: boolean;
    people: Student[];
    onClose: () => void;
    onSent: () => void;
}

function MessageDialog({ url, open, people, onClose, onSent }: MessageDialogProps) {
    const { data, setData, transform, post, processing, errors, reset } = useForm({ content: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        transform((form) => ({ ...form, handles: people.map((student) => student.user_handle) }));
        post(`${url}/message`, {
            ...keepScroll,
            onSuccess: () => {
                reset();
                onSent();
                onClose();
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={(on) => !on && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>{t('Message to {n} students', { n: people.length })}</DialogTitle>
                        <DialogDescription>{t('Each one gets it in a private chat with you.')}</DialogDescription>
                    </DialogHeader>
                    <Textarea
                        dir="auto"
                        aria-label={t('Message')}
                        rows={5}
                        maxLength={4000}
                        value={data.content}
                        onChange={(e) => setData('content', e.target.value)}
                        required
                    />
                    <InputError message={errors.content} />
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" disabled={processing || !data.content.trim()}>
                            {t('Send')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
