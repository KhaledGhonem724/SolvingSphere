import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { CheckTab } from '@/components/workshop/check-tab';
import { ProblemTab } from '@/components/workshop/problem-tab';
import { type Reviewer, ReviewersTab, type Tester } from '@/components/workshop/reviewers-tab';
import { SolutionsTab } from '@/components/workshop/solutions-tab';
import { DraftBadge } from '@/components/workshop/state-badge';
import { TestsTab } from '@/components/workshop/tests-tab';
import { type DraftForm } from '@/components/workshop/types';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type DraftState, NEEDS, type Report } from '@/lib/workshop';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { LoaderCircle, Lock, Play, Square } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';

interface ShowProps {
    draft: Omit<DraftForm, 'difficulty'> & { id: number; difficulty: string | null; problem_handle: string; is_secret: boolean };
    author: { user_handle: string; name: string } | null;
    isAuthor: boolean;
    canDelete: boolean;
    state: DraftState;
    missing: string[];
    cannotStart: string[];
    report: Report | null;
    reviewers: Reviewer[];
    testers: Tester[];
    needed: number;
    contests: Array<{ id: number; title: string; starts_at: string; group: string | null; url: string; state: string }>;
    languages: string[];
    allTags: string[];
    most: { tests: number; least: number };
}

const TABS = { problem: 'The problem', tests: 'Tests', solutions: 'Solutions', check: 'The check', reviewers: 'Reviewers' };
type Tab = keyof typeof TABS;

/** Where a field with an error is. */
const tabOf = (field: string): Tab =>
    /^(samples|manual|script|stress|programs|compare)/.test(field) ? 'tests' : field.startsWith('solutions') ? 'solutions' : 'problem';

export default function ShowDraft(props: ShowProps) {
    const {
        draft,
        author,
        isAuthor,
        canDelete,
        state,
        missing,
        cannotStart,
        report,
        reviewers,
        testers,
        needed,
        contests,
        languages,
        allTags,
        most,
    } = props;
    const url = `/workshop/${draft.id}`;
    const page = usePage().props.errors as Record<string, string>;
    const [tab, setTab] = useState<Tab>(() => {
        const asked = window.location.hash.slice(1);
        return asked in TABS ? (asked as Tab) : isAuthor ? 'problem' : 'reviewers';
    });
    const { data, setData, put, processing, errors, isDirty, setDefaults } = useForm<DraftForm>({
        title: draft.title,
        statement: draft.statement,
        difficulty: draft.difficulty ?? '',
        tags: draft.tags,
        explanation: draft.explanation,
        time_limit: draft.time_limit,
        memory_limit: draft.memory_limit,
        compare: draft.compare,
        samples: draft.samples,
        manual: draft.manual,
        script: draft.script,
        stress: draft.stress,
        programs: draft.programs,
        solutions: draft.solutions,
    });
    const allErrors = errors as Partial<Record<string, string>>;
    const checking = state === 'checking';

    const open = (next: Tab) => {
        setTab(next);
        window.history.replaceState(window.history.state, '', `#${next}`);
    };

    useEffect(() => {
        if (!checking) return;
        const timer = setInterval(() => !document.hidden && router.reload({ only: ['state', 'report', 'missing', 'cannotStart'] }), 2000);
        return () => clearInterval(timer);
    }, [checking]);

    // Leaving with work that is not saved
    useEffect(() => {
        if (!isDirty || !isAuthor) return;
        const ask = (e: BeforeUnloadEvent) => e.preventDefault();
        window.addEventListener('beforeunload', ask);
        const stop = router.on('before', ({ detail: { visit } }) => {
            if (visit.method === 'get' && visit.url.pathname !== url && !confirm(t('Leave without saving?'))) return false;
        });
        return () => {
            window.removeEventListener('beforeunload', ask);
            stop();
        };
    }, [isDirty, isAuthor, url]);

    const save = (then?: () => void) =>
        put(url, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                setDefaults();
                then?.();
            },
            onError: (wrong) => {
                open(tabOf(Object.keys(wrong)[0]));
                requestAnimationFrame(() => document.querySelector('main form p.text-red-600')?.scrollIntoView({ block: 'center' }));
            },
        });
    const check = () => {
        const start = () => router.post(`${url}/check`, {}, { preserveScroll: true, preserveState: true, onStart: () => open('check') });
        if (isDirty) save(start);
        else start();
    };
    const submit = (e: FormEvent) => {
        e.preventDefault();
        save();
    };
    const skip = [...(data.compare === 'checker' ? [] : ['checker'])];
    // What is typed counts for the button before it is saved
    const blocked = !isDirty && cannotStart.length > 0;
    const started = contests.some((contest) => contest.state !== 'upcoming');
    const approvals = reviewers.filter((reviewer) => reviewer.approved).length;

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Problems'), href: '/problems' },
                { title: t('Problem workshop'), href: '/workshop' },
                { title: draft.title, href: url },
            ]}
        >
            <Head title={draft.title} />
            <form onSubmit={submit} className="grid w-full max-w-6xl grid-cols-1 content-start gap-5 p-4">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="grid min-w-0 gap-1">
                        <h1 className="flex flex-wrap items-center gap-3 text-2xl font-bold break-words">
                            <bdi>{draft.title}</bdi>
                            <DraftBadge state={state} />
                        </h1>
                        <p className="text-muted-foreground flex items-center gap-1.5 text-sm">
                            {draft.is_secret && started ? (
                                t('Its contest started, so people see it now.')
                            ) : draft.is_secret ? (
                                <>
                                    <Lock className="size-4 shrink-0" aria-hidden />
                                    {t('Secret: only you and the reviewers see it.')}
                                </>
                            ) : (
                                <Link href={`/problems/${draft.problem_handle}`} className="underline underline-offset-4">
                                    {t('Everybody can solve it. Open its page.')}
                                </Link>
                            )}
                        </p>
                        {contests.map((contest) => (
                            <p key={contest.id} className="text-sm">
                                <Link href={contest.url} className="underline underline-offset-4">
                                    <bdi>{contest.title}</bdi>
                                </Link>{' '}
                                <span className="text-muted-foreground">
                                    <bdi>{contest.group ?? t('The whole site')}</bdi> · {formatDateTime(contest.starts_at)}
                                </span>
                            </p>
                        ))}
                    </div>
                    {isAuthor && (
                        <div className="flex flex-wrap items-center gap-2">
                            <span role="status" className="text-muted-foreground text-sm">
                                {isDirty ? t('Not saved yet') : ''}
                            </span>
                            <Button type="submit" variant="outline" disabled={processing || !isDirty}>
                                {t('Save')}
                            </Button>
                            {checking ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => router.delete(`${url}/check`, { preserveScroll: true, preserveState: true })}
                                >
                                    <Square /> {t('Stop the check')}
                                </Button>
                            ) : (
                                <Button
                                    type="button"
                                    disabled={processing || blocked}
                                    title={blocked ? t('Something is missing before the check can start.') : undefined}
                                    onClick={check}
                                >
                                    {processing ? <LoaderCircle className="animate-spin" /> : <Play />}
                                    {isDirty ? t('Save and check') : t('Run the check')}
                                </Button>
                            )}
                        </div>
                    )}
                </header>
                <InputError message={page.check ?? page.publish} />
                {isAuthor && blocked && (
                    <p className="text-muted-foreground text-sm">
                        {t('Before the check can start: {list}.', {
                            list: NEEDS.filter(({ key }) => cannotStart.includes(key))
                                .map(({ text }) => t(text))
                                .join(t(', ')),
                        })}
                    </p>
                )}

                <nav aria-label={t('Parts of the problem')} className="-mx-1 flex gap-1 overflow-x-auto border-b px-1">
                    {(Object.keys(TABS) as Tab[]).map((one) => {
                        const wrong = Object.keys(allErrors).some((field) => tabOf(field) === one);
                        const left = NEEDS.filter((need) => need.tab === one && missing.includes(need.key)).length;
                        return (
                            <button
                                key={one}
                                type="button"
                                aria-current={tab === one ? 'page' : undefined}
                                onClick={() => open(one)}
                                className={cn(
                                    'flex items-center gap-2 border-b-2 px-3 py-2 text-sm whitespace-nowrap',
                                    tab === one ? 'border-primary font-semibold' : 'text-muted-foreground hover:text-foreground border-transparent',
                                    wrong && 'text-red-600 dark:text-red-400',
                                )}
                            >
                                {t(TABS[one])}
                                {left > 0 && (
                                    <span className="bg-muted rounded-full px-1.5 text-xs tabular-nums" title={t('Missing')}>
                                        {left}
                                        <span className="sr-only"> {t('Missing')}</span>
                                    </span>
                                )}
                                {one === 'check' && checking && <LoaderCircle className="size-3.5 animate-spin" aria-hidden />}
                            </button>
                        );
                    })}
                </nav>

                {tab === 'check' ? (
                    <CheckTab
                        onOpen={open}
                        onKeep={
                            isAuthor
                                ? (input) => {
                                      setData('manual', [...data.manual, { input }]);
                                      open('tests');
                                  }
                                : undefined
                        }
                        least={most.least}
                        {...{ url, state, report, missing, skip, approvals, needed }}
                    />
                ) : tab === 'reviewers' ? (
                    <ReviewersTab checked={state === 'checked' || state === 'ready'} {...{ url, reviewers, testers, author, isAuthor, needed }} />
                ) : (
                    <fieldset disabled={!isAuthor} className="min-w-0">
                        {tab === 'problem' && <ProblemTab errors={allErrors} {...{ data, setData, allTags }} />}
                        {tab === 'tests' && <TestsTab errors={allErrors} readOnly={!isAuthor} {...{ data, setData, languages }} />}
                        {tab === 'solutions' && <SolutionsTab errors={allErrors} readOnly={!isAuthor} {...{ data, setData, languages }} />}
                    </fieldset>
                )}

                {isAuthor && tab === 'check' && draft.is_secret && !started && (
                    <section className="flex flex-wrap items-center justify-between gap-4 border-t pt-5 text-sm">
                        <p className="text-muted-foreground max-w-2xl">
                            {t(
                                'To use it, choose it in the form of a contest. Or show it to everybody now, and then it is no longer new for any contest.',
                            )}
                        </p>
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={(state !== 'checked' && state !== 'ready') || isDirty}
                                onClick={() =>
                                    confirm(t('Everybody will see this problem, and that cannot be undone. Go on?')) && router.post(`${url}/publish`)
                                }
                            >
                                {t('Show it to everybody')}
                            </Button>
                            {canDelete && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="destructive"
                                    onClick={() => confirm(t('Delete "{name}"?', { name: draft.title })) && router.delete(url)}
                                >
                                    {t('Delete')}
                                </Button>
                            )}
                        </div>
                    </section>
                )}
            </form>
        </AppLayout>
    );
}
