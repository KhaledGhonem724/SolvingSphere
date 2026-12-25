import DifficultyBadge from '@/components/arena/difficulty-badge';
import { SelectField } from '@/components/field';
import { FilterDialog, TagPicker } from '@/components/filter-dialog';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { activeFilters } from '@/lib/filters';
import { t } from '@/lib/i18n';
import { PROBLEM_TYPES, topicTags } from '@/lib/problems';
import { type Paginated } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Check, CircleDashed, Globe, Pencil, Plus, Search } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface Problem {
    id: number;
    problem_handle: string;
    title: string;
    website: string;
    difficulty: string | null;
    type: string;
    /** Its text is on its own site, and not here */
    read_elsewhere: boolean;
    tags: Array<{ id: number; name: string }>;
}

type Filters = { title: string; website: string; difficulty: string; state: string; type: string; tags: number[]; match_all_tags: boolean };

interface ProblemsIndexProps {
    problems: Paginated<Problem>;
    allTags: Array<{ id: number; name: string }>;
    websites: string[];
    filters: Filters;
    userSubmissions: Record<string, { result: 'solved' | 'attempted' }>;
}

const NONE: Filters = { title: '', website: '', difficulty: '', state: '', type: '', tags: [], match_all_tags: false };
const STATES = { solved: 'Solved', attempted: 'Tried', todo: 'Not tried' };
const LEVELS = { easy: 'Easy', medium: 'Medium', hard: 'Hard' };

const options = (labels: Record<string, string>) => Object.entries(labels).map(([value, label]) => ({ value, label: t(label) }));

export default function ProblemsIndex({ problems, allTags, websites, filters: applied, userSubmissions }: ProblemsIndexProps) {
    const { user, authorities } = usePage().props.auth;
    const [filters, setFilters] = useState(applied);
    const change = (values: Partial<Filters>) => setFilters((now) => ({ ...now, ...values }));
    const count = [applied.website, applied.difficulty, applied.state, applied.type].filter(Boolean).length + applied.tags.length;

    const show = (next: Filters) => {
        setFilters(next);
        const query = { ...next, match_all_tags: next.match_all_tags && next.tags.length > 1 };
        router.get('/problems', activeFilters(query), { preserveState: true, preserveScroll: true });
    };

    const search = (e: FormEvent) => {
        e.preventDefault();
        show(filters);
    };

    return (
        <AppLayout breadcrumbs={[{ title: t('Problems'), href: '/problems' }]}>
            <Head title={t('Problems')} />
            <div className="flex flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-2xl font-bold">{t('Problems')}</h1>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href="/sources">
                                <Plus />
                                {t('Add a problem')}
                            </Link>
                        </Button>
                        {authorities.includes('manage_problems') && (
                            <Button asChild>
                                <Link href="/staff/problems/create">
                                    <Pencil />
                                    {t('Write a problem')}
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                <form onSubmit={search} role="search" className="flex flex-wrap gap-2">
                    <Input
                        className="min-w-48 flex-1 sm:max-w-sm"
                        aria-label={t('Problem name')}
                        placeholder={t('Problem name')}
                        value={filters.title}
                        onChange={(e) => change({ title: e.target.value })}
                    />
                    <Button type="submit" variant="secondary">
                        <Search />
                        {t('Search')}
                    </Button>
                    <FilterDialog count={count} onApply={() => show(filters)} onReset={() => show(NONE)}>
                        <div className="grid gap-4 sm:grid-cols-2">
                            {user && (
                                <SelectField
                                    label={t('Status')}
                                    empty={t('All')}
                                    options={options(STATES)}
                                    value={filters.state}
                                    onChange={(state) => change({ state })}
                                />
                            )}
                            <SelectField
                                label={t('Type')}
                                empty={t('All')}
                                options={options(PROBLEM_TYPES)}
                                value={filters.type}
                                onChange={(type) => change({ type })}
                            />
                            <SelectField
                                label={t('Difficulty')}
                                empty={t('All')}
                                options={[...options(LEVELS), { value: 'unknown', label: t('Unknown') }]}
                                value={filters.difficulty}
                                onChange={(difficulty) => change({ difficulty })}
                            />
                            <SelectField
                                label={t('Source')}
                                empty={t('All')}
                                options={websites.map((website) => ({ value: website, label: website }))}
                                value={filters.website}
                                onChange={(website) => change({ website })}
                            />
                        </div>
                        <TagPicker
                            tags={allTags}
                            selected={filters.tags}
                            onChange={(tags) => change({ tags })}
                            matchAll={filters.match_all_tags}
                            onMatchAll={(match_all_tags) => change({ match_all_tags })}
                        />
                    </FilterDialog>
                    {(count > 0 || applied.title) && (
                        <Button type="button" variant="ghost" onClick={() => show(NONE)}>
                            {t('Clear all')}
                        </Button>
                    )}
                </form>

                <p role="status" className="text-muted-foreground text-sm">
                    {t('Problems found: {n}', { n: problems.total })}
                </p>

                {problems.data.length > 0 && (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-muted-foreground text-xs">
                                <tr>
                                    {user && <th className="w-12 px-3 py-2 text-start font-medium">{t('Status')}</th>}
                                    <th className="px-3 py-2 text-start font-medium">{t('Problem')}</th>
                                    <th className="px-3 py-2 text-start font-medium">{t('Difficulty')}</th>
                                    <th className="hidden px-3 py-2 text-start font-medium lg:table-cell">{t('Tags')}</th>
                                    <th className="hidden px-3 py-2 text-start font-medium sm:table-cell">{t('Source')}</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {problems.data.map((problem) => (
                                    <tr key={problem.id} className="hover:bg-accent/50">
                                        {user && (
                                            <td className="px-3 py-2">
                                                <StatusIcon state={userSubmissions[problem.problem_handle]?.result} />
                                            </td>
                                        )}
                                        <td className="px-3 py-2 font-medium">
                                            <Link href={`/problems/${problem.problem_handle}`} className="hover:underline">
                                                <bdi>{problem.title}</bdi>
                                            </Link>
                                            {problem.type !== 'code' && (
                                                <span className="text-muted-foreground block text-xs font-normal">
                                                    {t(PROBLEM_TYPES[problem.type])}
                                                </span>
                                            )}
                                            {problem.read_elsewhere && (
                                                <span className="text-muted-foreground flex items-center gap-1 text-xs font-normal">
                                                    <Globe className="size-3" aria-hidden />
                                                    {t('Its text is on {site}', { site: problem.website })}
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-3 py-2 whitespace-nowrap">
                                            {problem.difficulty ? (
                                                <DifficultyBadge difficulty={problem.difficulty} />
                                            ) : (
                                                <span className="text-muted-foreground text-xs">{t('Unknown')}</span>
                                            )}
                                        </td>
                                        <td className="hidden px-3 py-2 lg:table-cell">
                                            <div className="flex flex-wrap gap-1">
                                                {topicTags(problem)
                                                    .slice(0, 3)
                                                    .map((tag) => (
                                                        <Badge key={tag.id} variant="secondary" className="font-normal">
                                                            {tag.name}
                                                        </Badge>
                                                    ))}
                                                {topicTags(problem).length > 3 && (
                                                    <span
                                                        className="text-muted-foreground self-center text-xs"
                                                        title={topicTags(problem)
                                                            .map((tag) => tag.name)
                                                            .join(', ')}
                                                    >
                                                        +{topicTags(problem).length - 3}
                                                    </span>
                                                )}
                                            </div>
                                        </td>
                                        <td className="text-muted-foreground hidden px-3 py-2 sm:table-cell">{problem.website}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {problems.data.length === 0 && (
                    <div className="text-muted-foreground grid justify-items-center gap-3 rounded-lg border p-8 text-center text-sm">
                        <p>{t('No problems match these filters.')}</p>
                        {user && applied.title && (
                            <Button asChild variant="outline" size="sm">
                                <Link href={`/sources?title=${encodeURIComponent(applied.title)}`}>
                                    <Globe />
                                    {t('Search other sites')}
                                </Link>
                            </Button>
                        )}
                    </div>
                )}
                <Pagination page={problems} />
            </div>
        </AppLayout>
    );
}

function StatusIcon({ state }: { state?: 'solved' | 'attempted' }) {
    if (!state) return <span className="sr-only">{t('Not tried')}</span>;
    const Icon = state === 'solved' ? Check : CircleDashed;

    return (
        <span title={t(STATES[state])}>
            <Icon className={state === 'solved' ? 'size-4 text-green-600' : 'size-4 text-amber-600'} aria-hidden />
            <span className="sr-only">{t(STATES[state])}</span>
        </span>
    );
}
