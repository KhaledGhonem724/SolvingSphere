import { EditList } from '@/components/edit-list';
import { InputField } from '@/components/field';
import { ListProblems } from '@/components/list-problems';
import { ListProgress } from '@/components/list-progress';
import { RecommendButton, RecommendedMark } from '@/components/recommended';
import { SheetProblems } from '@/components/sheet-problems';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { layoutOf } from '@/lib/sheet-layout';
import { type ProblemState, type Sheet } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Copy, Trash2 } from 'lucide-react';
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
                        <div className="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                            <h1 className="min-w-0 text-2xl font-bold break-words">
                                <bdi>{sheet.title}</bdi>
                            </h1>
                            {sheet.recommended_at && <RecommendedMark />}
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <RecommendButton type="sheet" list={sheet} />
                            {isOwner && <EditList type="sheet" list={sheet} />}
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

                {user && sheet.problems.length > 0 && (
                    <ListProgress
                        problems={sheet.problems}
                        order={layoutOf(sheet).flatMap((section) => section.problems)}
                        states={states}
                        startLabel={t('Start the sheet')}
                        doneLabel={t('You solved the whole sheet.')}
                    />
                )}

                <ListProblems type="sheet" id={sheet.id} problems={sheet.problems} sections={sheet.sections} canEdit={isOwner}>
                    {(rows) => <SheetProblems sheet={sheet} states={states} {...rows} />}
                </ListProblems>
            </div>
        </AppLayout>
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
