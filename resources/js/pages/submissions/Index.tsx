import { InputField, SelectField } from '@/components/field';
import { FilterDialog } from '@/components/filter-dialog';
import { Pagination } from '@/components/pagination';
import { OutcomeBadge } from '@/components/submission-result';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { activeFilters } from '@/lib/filters';
import { t, timeAgo } from '@/lib/i18n';
import { type Paginated } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';

interface Submission {
    id: number;
    language: string;
    status: string;
    result: string;
    created_at: string;
    problem: { problem_handle: string; title: string } | null;
    owner: { user_handle: string; name: string } | null;
}

type Filters = { problem_title: string; user_handle: string; result: string; language: string; my_submissions_only: boolean };

const NONE: Filters = { problem_title: '', user_handle: '', result: '', language: '', my_submissions_only: false };
const LANGUAGES = { python: 'Python', cpp: 'C++', java: 'Java' };

export default function SubmissionsIndex({ submissions, filters: given }: { submissions: Paginated<Submission>; filters: Filters }) {
    // Laravel turns empty text in the address into null
    const applied: Filters = {
        problem_title: given.problem_title ?? '',
        user_handle: given.user_handle ?? '',
        result: given.result ?? '',
        language: given.language ?? '',
        my_submissions_only: given.my_submissions_only,
    };
    const [filters, setFilters] = useState(applied);
    const change = (values: Partial<Filters>) => setFilters((now) => ({ ...now, ...values }));
    const { my_submissions_only: mine, ...others } = applied;

    const show = (next: Filters) => {
        setFilters(next);
        router.get('/submissions', activeFilters(next), { preserveState: true, preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title: t('Submissions'), href: '/submissions' }]}>
            <Head title={t('Submissions')} />
            <div className="flex flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-2xl font-bold">{t('Submissions')}</h1>
                    <Button asChild>
                        <Link href="/submissions/create">
                            <Plus />
                            {t('Submit solution')}
                        </Link>
                    </Button>
                </div>

                <div className="flex flex-wrap gap-2">
                    {[false, true].map((only) => (
                        <Button
                            key={String(only)}
                            variant={mine === only ? 'default' : 'outline'}
                            aria-pressed={mine === only}
                            onClick={() => show({ ...applied, my_submissions_only: only })}
                        >
                            {only ? t('Mine') : t('Everyone')}
                        </Button>
                    ))}
                    <FilterDialog count={Object.values(others).filter(Boolean).length} onApply={() => show(filters)} onReset={() => show(NONE)}>
                        <InputField
                            label={t('Problem name')}
                            value={filters.problem_title}
                            onChange={(e) => change({ problem_title: e.target.value })}
                        />
                        <InputField label={t('Username')} value={filters.user_handle} onChange={(e) => change({ user_handle: e.target.value })} />
                        <SelectField
                            label={t('Result')}
                            empty={t('All')}
                            options={[
                                { value: 'succeeded', label: t('Passed') },
                                { value: 'failed', label: t('Failed') },
                            ]}
                            value={filters.result}
                            onChange={(result) => change({ result })}
                        />
                        <SelectField
                            label={t('Programming language')}
                            empty={t('All')}
                            options={Object.entries(LANGUAGES).map(([value, label]) => ({ value, label }))}
                            value={filters.language}
                            onChange={(language) => change({ language })}
                        />
                    </FilterDialog>
                </div>

                {submissions.data.length === 0 ? (
                    <p className="text-muted-foreground rounded-lg border p-8 text-center text-sm">{t('No submissions found.')}</p>
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-muted-foreground text-xs">
                                <tr>
                                    <th className="px-3 py-2 text-start font-medium">{t('Problem')}</th>
                                    <th className="px-3 py-2 text-start font-medium">{t('Result')}</th>
                                    <th className="hidden px-3 py-2 text-start font-medium sm:table-cell">{t('By')}</th>
                                    <th className="hidden px-3 py-2 text-start font-medium md:table-cell">{t('Programming language')}</th>
                                    <th className="px-3 py-2 text-start font-medium">{t('When')}</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {submissions.data.map((submission) => (
                                    <tr key={submission.id} className="hover:bg-accent/50">
                                        <td className="px-3 py-2 font-medium">
                                            <Link href={`/submissions/${submission.id}`} className="hover:underline">
                                                <bdi>{submission.problem?.title ?? t('Deleted problem')}</bdi>
                                            </Link>
                                        </td>
                                        <td className="px-3 py-2">
                                            <OutcomeBadge submission={submission} />
                                        </td>
                                        <td className="hidden px-3 py-2 sm:table-cell">
                                            <bdi>{submission.owner?.name ?? t('Deleted user')}</bdi>
                                        </td>
                                        <td className="hidden px-3 py-2 md:table-cell">
                                            {LANGUAGES[submission.language as keyof typeof LANGUAGES] ?? submission.language}
                                        </td>
                                        <td className="text-muted-foreground px-3 py-2 whitespace-nowrap">{timeAgo(submission.created_at)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination page={submissions} />
            </div>
        </AppLayout>
    );
}
