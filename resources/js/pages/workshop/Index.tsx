import DifficultyBadge from '@/components/arena/difficulty-badge';
import { InputField } from '@/components/field';
import { Button } from '@/components/ui/button';
import { DraftBadge } from '@/components/workshop/state-badge';
import AppLayout from '@/layouts/app-layout';
import { t, timeAgo } from '@/lib/i18n';
import { type DraftState } from '@/lib/workshop';
import { Head, Link, useForm } from '@inertiajs/react';
import { Lock, Plus } from 'lucide-react';
import { type FormEvent } from 'react';

interface Row {
    id: number;
    title: string;
    difficulty: string | null;
    state: DraftState;
    is_secret: boolean;
    /** Null when it is mine */
    author: string | null;
    approvals: number;
    updated_at: string;
}

export default function Workshop({ drafts, mayWrite, needed }: { drafts: Row[]; mayWrite: boolean; needed: number }) {
    const { data, setData, post, processing, errors } = useForm({ title: '' });
    const create = (e: FormEvent) => {
        e.preventDefault();
        post('/workshop');
    };
    const [mine, others] = [drafts.filter((draft) => !draft.author), drafts.filter((draft) => draft.author)];

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Problems'), href: '/problems' },
                { title: t('Problem workshop'), href: '/workshop' },
            ]}
        >
            <Head title={t('Problem workshop')} />
            <div className="grid w-full max-w-4xl grid-cols-1 gap-8 p-4">
                <div className="grid gap-2">
                    <h1 className="text-2xl font-bold">{t('Problem workshop')}</h1>
                    <p className="text-muted-foreground max-w-2xl text-sm">
                        {t(
                            'Write new problems for contests here. Nobody sees a problem but you and the reviewers that you invite, until a contest with it starts.',
                        )}
                    </p>
                </div>
                {mayWrite ? (
                    <form onSubmit={create} className="flex flex-wrap items-start gap-2 rounded-lg border p-4">
                        <InputField
                            label={t('Title of a new problem')}
                            dir="auto"
                            maxLength={150}
                            value={data.title}
                            onChange={(e) => setData('title', e.target.value)}
                            error={errors.title}
                            className="min-w-56 flex-1"
                            required
                        />
                        <Button type="submit" disabled={processing} className="mt-[1.375rem]">
                            <Plus /> {t('Start')}
                        </Button>
                    </form>
                ) : (
                    <p className="text-muted-foreground rounded-lg border p-4 text-sm">
                        {t('Coaches of communities write problems here. You see the ones that you are invited to review.')}
                    </p>
                )}
                {mayWrite && <List title={t('My problems')} rows={mine} needed={needed} empty={t('You have not started a problem yet.')} />}
                {(others.length > 0 || !mayWrite) && (
                    <List title={t('Problems I review')} rows={others} needed={needed} empty={t('Nobody invited you to review a problem.')} />
                )}
            </div>
        </AppLayout>
    );
}

function List({ title, rows, needed, empty }: { title: string; rows: Row[]; needed: number; empty: string }) {
    return (
        <section className="grid gap-3">
            <h2 className="text-lg font-semibold">{title}</h2>
            {rows.length === 0 ? (
                <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">{empty}</p>
            ) : (
                <ul className="divide-y rounded-lg border">
                    {rows.map((row) => (
                        <li key={row.id}>
                            <Link href={`/workshop/${row.id}`} className="hover:bg-accent flex flex-wrap items-center gap-x-4 gap-y-2 p-4">
                                <span className="grid min-w-0 flex-1 basis-56 gap-0.5">
                                    <span className="flex items-center gap-2 font-medium">
                                        {row.is_secret && <Lock className="text-muted-foreground size-4 shrink-0" aria-label={t('Secret')} />}
                                        <bdi className="min-w-0 break-words">{row.title}</bdi>
                                    </span>
                                    <span className="text-muted-foreground text-xs">
                                        {row.author && (
                                            <>
                                                <bdi>{row.author}</bdi> ·{' '}
                                            </>
                                        )}
                                        {timeAgo(row.updated_at)} ·{' '}
                                        {t('Approved by {n} of {needed} reviewers', { n: Math.min(row.approvals, needed), needed })}
                                    </span>
                                </span>
                                {row.difficulty && <DifficultyBadge difficulty={row.difficulty} />}
                                <DraftBadge state={row.state} />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
