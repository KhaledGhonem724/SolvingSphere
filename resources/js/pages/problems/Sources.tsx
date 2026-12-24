import DifficultyBadge from '@/components/arena/difficulty-badge';
import { InputField, SelectField } from '@/components/field';
import { type Account, LinkedAccounts } from '@/components/linked-accounts';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { activeFilters } from '@/lib/filters';
import { t } from '@/lib/i18n';
import { type Paginated } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Check, ExternalLink, Plus, Search } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface ExternalProblem {
    id: number;
    code: string;
    title: string;
    link: string;
    difficulty: string | null;
    rating: number | null;
    tags: string[];
    /** Its text is here, or comes when it is added */
    ready: boolean;
    /** Set when it has a page here */
    handle: string | null;
    solved: boolean;
}

type Filters = { website: string; title: string; difficulty: string; tag: string; state: string };

interface SourcesProps {
    problems: Paginated<ExternalProblem>;
    filters: Filters;
    websites: string[];
    tags: string[];
    accounts: Account[];
}

const LEVELS = { easy: 'Easy', medium: 'Medium', hard: 'Hard', unknown: 'Unknown' };
const STATES = { solved: 'Solved', todo: 'Not solved' };

const options = (labels: Record<string, string>) => Object.entries(labels).map(([value, label]) => ({ value, label: t(label) }));

export default function Sources({ problems, filters: applied, websites, tags, accounts }: SourcesProps) {
    const [title, setTitle] = useState(applied.title);
    const filtered = Object.entries(applied).some(([name, value]) => name !== 'website' && value);

    const show = (values: Partial<Filters>) =>
        router.get('/sources', activeFilters({ ...applied, title, ...values }), { preserveState: true, preserveScroll: true });
    const clear = { title: '', difficulty: '', tag: '', state: '' };

    const search = (e: FormEvent) => {
        e.preventDefault();
        show({});
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Problems'), href: '/problems' },
                { title: t('Other sites'), href: '/sources' },
            ]}
        >
            <Head title={t('Problems on other sites')} />
            <div className="grid items-start gap-4 p-4 xl:grid-cols-[minmax(0,1fr)_20rem]">
                <div className="grid min-w-0 grid-cols-1 gap-4">
                    <header className="grid gap-1">
                        <h1 className="text-2xl font-bold">{t('Problems on other sites')}</h1>
                        <p className="text-muted-foreground text-sm">
                            {t(
                                'Find a problem and add it. When its site allows it, the text, samples and limits come with it, so you can read it here. Its own site judges it.',
                            )}
                        </p>
                    </header>

                    <div className="flex flex-wrap gap-2" role="group" aria-label={t('Source')}>
                        {websites.map((website) => (
                            <Button
                                key={website}
                                size="sm"
                                variant={website === applied.website ? 'default' : 'outline'}
                                aria-pressed={website === applied.website}
                                onClick={() => show({ website, tag: '' })}
                            >
                                {website}
                            </Button>
                        ))}
                    </div>

                    <form onSubmit={search} role="search" className="grid gap-3">
                        <div className="flex flex-wrap gap-2">
                            <Input
                                className="min-w-48 flex-1 sm:max-w-sm"
                                aria-label={t('Problem name')}
                                placeholder={t('Problem name')}
                                value={title}
                                onChange={(e) => setTitle(e.target.value)}
                            />
                            <Button type="submit" variant="secondary">
                                <Search />
                                {t('Search')}
                            </Button>
                            {filtered && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={() => {
                                        setTitle('');
                                        show(clear);
                                    }}
                                >
                                    {t('Clear all')}
                                </Button>
                            )}
                        </div>
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                            <SelectField
                                label={t('Difficulty')}
                                empty={t('All')}
                                options={options(LEVELS)}
                                value={applied.difficulty}
                                onChange={(difficulty) => show({ difficulty })}
                            />
                            <SelectField
                                label={t('Status')}
                                empty={t('All')}
                                options={options(STATES)}
                                value={applied.state}
                                onChange={(state) => show({ state })}
                            />
                            {tags.length > 0 && (
                                <SelectField
                                    label={t('Tag')}
                                    empty={t('All')}
                                    options={tags.map((tag) => ({ value: tag, label: tag }))}
                                    value={applied.tag}
                                    onChange={(tag) => show({ tag })}
                                />
                            )}
                        </div>
                    </form>

                    <p role="status" className="text-muted-foreground text-sm">
                        {t('Problems found: {n}', { n: problems.total })}
                        {applied.website === 'Codeforces' && ` · ${t('Those with their text come first')}`}
                    </p>

                    {problems.data.length > 0 ? (
                        <ul className="divide-y rounded-lg border">
                            {problems.data.map((problem) => (
                                <Row key={problem.id} problem={problem} />
                            ))}
                        </ul>
                    ) : (
                        <div className="text-muted-foreground grid justify-items-center gap-3 rounded-lg border p-8 text-center text-sm">
                            <p>{filtered ? t('No problems match these filters.') : t('The list of this site is not here yet.')}</p>
                            {applied.title && (
                                <Button asChild variant="outline" size="sm">
                                    <a
                                        href={`https://leetcode.com/problemset/?search=${encodeURIComponent(applied.title)}`}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    >
                                        <ExternalLink />
                                        {t('Search on {site}', { site: 'LeetCode' })}
                                    </a>
                                </Button>
                            )}
                        </div>
                    )}
                    <Pagination page={problems} />
                </div>

                <div className="grid min-w-0 grid-cols-1 gap-4">
                    <AddByLink />
                    <LinkedAccounts accounts={accounts} />
                </div>
            </div>
        </AppLayout>
    );
}

function Row({ problem }: { problem: ExternalProblem }) {
    const [busy, setBusy] = useState(false);
    const add = () => router.post(`/sources/${problem.id}/add`, {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    return (
        <li className="hover:bg-accent/50 flex flex-wrap items-center gap-x-3 gap-y-2 px-3 py-2">
            <div className="min-w-40 flex-1">
                <div className="flex items-center gap-2">
                    {problem.solved && (
                        <span title={t('Solved')}>
                            <Check className="size-4 text-green-600" aria-hidden />
                            <span className="sr-only">{t('Solved')}</span>
                        </span>
                    )}
                    <a href={problem.link} target="_blank" rel="noopener noreferrer" className="text-sm font-medium hover:underline">
                        <bdi>{problem.title}</bdi>
                    </a>
                </div>
                <div className="text-muted-foreground mt-1 flex flex-wrap items-center gap-1 text-xs">
                    <bdi className="me-1">{problem.code}</bdi>
                    {!problem.ready && (
                        <Badge variant="outline" className="font-normal" title={t('After it is added, its page shows how to bring the text.')}>
                            {t('Without its text')}
                        </Badge>
                    )}
                    {problem.tags.slice(0, 3).map((tag) => (
                        <Badge key={tag} variant="secondary" className="hidden font-normal sm:inline-flex">
                            <bdi>{tag}</bdi>
                        </Badge>
                    ))}
                </div>
            </div>
            <div className="flex items-center gap-2 text-xs">
                {problem.rating !== null && (
                    <span className="text-muted-foreground" title={t('Rating')}>
                        {problem.rating}
                    </span>
                )}
                {problem.difficulty && <DifficultyBadge difficulty={problem.difficulty} />}
            </div>
            {problem.handle ? (
                <Button asChild size="sm" variant="ghost">
                    <Link href={`/problems/${problem.handle}`}>{t('Open here')}</Link>
                </Button>
            ) : (
                <Button size="sm" variant="outline" disabled={busy} onClick={add} aria-label={t('Add {title}', { title: problem.title })}>
                    <Plus />
                    {t('Add')}
                </Button>
            )}
        </li>
    );
}

function AddByLink() {
    const { data, setData, post, processing, errors } = useForm({ 'problem-url': '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        // The page of the problem opens from its top
        post('/problems/create', { preserveScroll: 'errors' });
    };

    return (
        <Card className="gap-3">
            <CardHeader>
                <CardTitle>{t('Add a problem by its link')}</CardTitle>
            </CardHeader>
            <CardContent>
                <form onSubmit={submit} className="grid gap-3">
                    <InputField
                        label={t('Problem URL')}
                        type="url"
                        dir="ltr"
                        required
                        placeholder="https://atcoder.jp/contests/dp/tasks/dp_a"
                        value={data['problem-url']}
                        error={errors['problem-url']}
                        onChange={(e) => setData('problem-url', e.target.value)}
                    />
                    <Button type="submit" disabled={processing}>
                        <Plus />
                        {processing ? t('Bringing the problem…') : t('Add the problem')}
                    </Button>
                    <p className="text-muted-foreground text-xs leading-5">
                        {t('Works with {sites}.', { sites: 'LeetCode, HackerRank, Codeforces, AtCoder, HackerEarth' })}{' '}
                        {t(
                            'AtCoder, HackerEarth, HackerRank and most problems of Codeforces come whole. LeetCode and the newest of Codeforces open only for people: bring those with the button below.',
                        )}
                    </p>
                    <Link href="/sources/browser" className="text-sm font-medium underline">
                        {t('Bring a problem from your browser')}
                    </Link>
                </form>
            </CardContent>
        </Card>
    );
}
