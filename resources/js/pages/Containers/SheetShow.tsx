import { InputField, SelectField, TextareaField } from '@/components/field';
import { ListProblems } from '@/components/list-problems';
import { SheetProblems } from '@/components/sheet-problems';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { layoutOf } from '@/lib/sheet-layout';
import { type ProblemState, type Sheet } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Copy, Pencil, Trash2 } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface SheetShowProps {
    sheet: Sheet;
    /** What the visitor did with each problem, by handle */
    states: Record<string, ProblemState>;
}

export default function SheetShow({ sheet, states }: SheetShowProps) {
    const user = usePage().props.auth?.user;
    const isOwner = user?.user_handle === sheet.owner_id;

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Sheets'), href: '/sheet' },
                { title: sheet.title, href: `/sheet/${sheet.id}` },
            ]}
        >
            <Head title={sheet.title} />

            <div className="grid grid-cols-1 gap-6 p-4">
                <header className="grid grid-cols-1 gap-3">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <h1 className="min-w-0 text-2xl font-bold break-words">
                            <bdi>{sheet.title}</bdi>
                        </h1>
                        <div className="flex flex-wrap gap-2">
                            {isOwner && <EditSheet sheet={sheet} />}
                            {user && <CopySheet key={sheet.title} sheet={sheet} isOwner={isOwner} />}
                            {isOwner && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="text-red-700 dark:text-red-400"
                                    onClick={() =>
                                        confirm(t('Are you sure you want to delete this entire sheet?')) && router.delete(`/sheet/${sheet.id}`)
                                    }
                                >
                                    <Trash2 /> {t('Delete')}
                                </Button>
                            )}
                        </div>
                    </div>
                    {sheet.description && (
                        <p className="text-muted-foreground max-w-3xl break-words whitespace-pre-line">
                            <bdi>{sheet.description}</bdi>
                        </p>
                    )}
                    {sheet.visibility === 'private' && sheet.share_token && (
                        <p className="text-muted-foreground text-sm">
                            {t('Private Link:')} <bdi className="break-all">{`${window.location.origin}/sheet/shared/${sheet.share_token}`}</bdi>
                        </p>
                    )}
                </header>

                {user && sheet.problems.length > 0 && <Progress sheet={sheet} states={states} />}

                <ListProblems type="sheet" id={sheet.id} problems={sheet.problems} sections={sheet.sections} canEdit={isOwner}>
                    {(rows) => <SheetProblems sheet={sheet} states={states} {...rows} />}
                </ListProblems>
            </div>
        </AppLayout>
    );
}

/** How much of the sheet the visitor solved, and the way to go on. */
function Progress({ sheet, states }: SheetShowProps) {
    const total = sheet.problems.length;
    const solved = sheet.problems.filter((problem) => states[problem.problem_handle] === 'solved').length;
    // In the order of the page
    const handle = layoutOf(sheet)
        .flatMap((group) => group.problems)
        .find((other) => states[other] !== 'solved');
    const next = sheet.problems.find((problem) => problem.problem_handle === handle);

    return (
        <section aria-label={t('Your progress')} className="flex flex-wrap items-center justify-between gap-4 rounded-lg border p-4">
            <div className="grid min-w-52 flex-1 gap-2">
                <p className="flex justify-between gap-3 text-sm">
                    <span className="font-medium">{t('Solved: {n} of {total}', { n: solved, total })}</span>
                    <span className="text-muted-foreground tabular-nums">{Math.floor((solved / total) * 100)}%</span>
                </p>
                <div
                    role="progressbar"
                    aria-label={t('Your progress')}
                    aria-valuenow={solved}
                    aria-valuemin={0}
                    aria-valuemax={total}
                    className="bg-muted h-2 overflow-hidden rounded-full"
                >
                    <div className="h-full rounded-full bg-green-600" style={{ width: `${(solved / total) * 100}%` }} />
                </div>
            </div>
            {next ? (
                <div className="flex min-w-0 flex-wrap items-center gap-3">
                    <p className="text-muted-foreground min-w-0 text-sm break-words">
                        <bdi>{next.title}</bdi>
                    </p>
                    <Button asChild>
                        <Link href={`/problems/${next.problem_handle}`}>{t(solved === 0 ? 'Start the sheet' : 'Next problem')}</Link>
                    </Button>
                </div>
            ) : (
                <p className="text-sm font-medium text-green-700 dark:text-green-400">{t('You solved the whole sheet.')}</p>
            )}
        </section>
    );
}

function EditSheet({ sheet }: { sheet: Sheet }) {
    const [open, setOpen] = useState(false);
    const { data, setData, put, processing, errors, reset, clearErrors } = useForm({
        title: sheet.title,
        description: sheet.description ?? '',
        visibility: sheet.visibility,
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        put(`/sheet/${sheet.id}`, { preserveScroll: true, onSuccess: () => setOpen(false) });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                // What was typed and not saved is forgotten
                if (next) setData({ title: sheet.title, description: sheet.description ?? '', visibility: sheet.visibility });
                else reset();
                clearErrors();
            }}
        >
            <DialogTrigger asChild>
                <Button variant="outline" size="sm">
                    <Pencil /> {t('Edit')}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[85svh] overflow-y-auto">
                <DialogTitle>{t('Edit the sheet')}</DialogTitle>
                <DialogDescription className="sr-only">{t('Its name, its text and who can see it.')}</DialogDescription>
                <form onSubmit={submit} className="grid gap-4">
                    <InputField
                        label={t('Name')}
                        dir="auto"
                        value={data.title}
                        onChange={(e) => setData('title', e.target.value)}
                        error={errors.title}
                        maxLength={255}
                        required
                    />
                    <TextareaField
                        label={t('Description')}
                        rows={4}
                        value={data.description}
                        onChange={(e) => setData('description', e.target.value)}
                        error={errors.description}
                        maxLength={5000}
                    />
                    <SelectField
                        label={t('Who can see it')}
                        options={[
                            { value: 'public', label: t('Everybody') },
                            { value: 'private', label: t('You, and those who have its link') },
                        ]}
                        value={data.visibility}
                        onChange={(value) => setData('visibility', value as Sheet['visibility'])}
                        error={errors.visibility}
                    />
                    {sheet.visibility === 'public' && data.visibility === 'private' && (
                        <p className="text-muted-foreground text-sm">{t('It gets a new link, and only those you send it to can open the sheet.')}</p>
                    )}
                    <Button type="submit" disabled={processing} className="justify-self-start">
                        {t('Save changes')}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function CopySheet({ sheet, isOwner }: { sheet: Sheet; isOwner: boolean }) {
    const [open, setOpen] = useState(false);
    const { data, setData, post, processing, errors } = useForm({
        title: isOwner ? t('{name} (copy)', { name: sheet.title }).slice(0, 255) : sheet.title,
        // It shows that the visitor has the link of a private sheet
        token: sheet.share_token,
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post(`/sheet/${sheet.id}/copy`, { onSuccess: () => setOpen(false) });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline" size="sm">
                    <Copy /> {t('Copy')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{t('Copy the sheet')}</DialogTitle>
                <DialogDescription>
                    {t('You get a sheet of your own with the same problems, sections and notes, and change it as you like.')}
                </DialogDescription>
                <form onSubmit={submit} className="grid gap-4">
                    <InputField
                        label={t('Name of the copy')}
                        dir="auto"
                        value={data.title}
                        onChange={(e) => setData('title', e.target.value)}
                        error={errors.title}
                        maxLength={255}
                        required
                    />
                    <Button type="submit" disabled={processing} className="justify-self-start">
                        {t('Make the copy')}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}
