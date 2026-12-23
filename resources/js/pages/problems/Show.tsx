import { Block } from '@/components/arena/attempt-card';
import DifficultyBadge from '@/components/arena/difficulty-badge';
import CodeEditor from '@/components/code-editor';
import InputError from '@/components/input-error';
import { HintBox, type JudgedSubmission, OutcomeBadge, SubmissionResult, useJudgeUpdates } from '@/components/submission-result';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatDay, t, timeAgo } from '@/lib/i18n';
import { topicTags } from '@/lib/problems';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ExternalLink, Send } from 'lucide-react';
import { type FormEvent } from 'react';

interface ShowProblemProps {
    problem: {
        id: number;
        problem_handle: string;
        title: string;
        website: string;
        link: string;
        difficulty: string | null;
        timelimit: string;
        memorylimit: string;
        statement: string;
        testcases: string;
        notes: string;
        tags: Array<{ id: number; name: string }>;
        submissions: Array<{ id: number; status: string; result: string; created_at: string; owner: { name: string } }>;
    };
    samples: Array<{ input: string; output: string }>;
    userSubmission: (JudgedSubmission & { code: string; language: string }) | null;
    mySubmissions: Array<{ id: number; status: string; result: string; created_at: string }>;
    /** Null until the user has solved the problem. No date when it is not going to be reviewed. */
    review: { due_on: string | null; is_due: boolean } | null;
}

export default function ShowProblem({ problem, samples, userSubmission, mySubmissions, review }: ShowProblemProps) {
    const { user, authorities } = usePage().props.auth;
    const canEdit = authorities.includes('manage_problems');
    const url = `/problems/${problem.problem_handle}`;

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Problems'), href: '/problems' },
                { title: problem.title, href: url },
            ]}
        >
            <Head title={problem.title} />
            <div className="grid items-start gap-4 p-4 lg:grid-cols-2">
                <div className="grid min-w-0 gap-4">
                    <header className="grid gap-3">
                        <h1 className="text-2xl font-bold">
                            <bdi>{problem.title}</bdi>
                        </h1>
                        <div className="flex flex-wrap items-center gap-2">
                            {problem.difficulty && !canEdit && <DifficultyBadge difficulty={problem.difficulty} />}
                            {topicTags(problem).map((tag) => (
                                <Badge key={tag.id} variant="secondary">
                                    {tag.name}
                                </Badge>
                            ))}
                        </div>
                        {canEdit && <DifficultyPicker {...problem} />}
                        <div className="text-muted-foreground flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                            <a
                                href={problem.link}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="text-foreground flex items-center gap-1 underline"
                            >
                                {t('Open on {site}', { site: problem.website })} <ExternalLink className="size-3.5" />
                            </a>
                            <span>
                                {t('Time limit')}: <bdi>{problem.timelimit}</bdi>
                            </span>
                            <span>
                                {t('Memory limit')}: <bdi>{problem.memorylimit}</bdi>
                            </span>
                            {user && (
                                <Link href={`/reports/create?type=problem&id=${problem.id}`} className="hover:underline">
                                    {t('Report')}
                                </Link>
                            )}
                        </div>
                    </header>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('The problem')}</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {problem.statement ? (
                                <Html>{problem.statement}</Html>
                            ) : (
                                <p className="text-sm leading-6">
                                    {t('Read the statement on {site} using the link above, then write your solution here to run it on the samples.', {
                                        site: problem.website,
                                    })}
                                </p>
                            )}
                            {samples.map((sample, index) => (
                                <div key={index} className="grid gap-3 md:grid-cols-2">
                                    <Block label={t('Sample input {n}', { n: index + 1 })}>{sample.input}</Block>
                                    <Block label={t('Sample output {n}', { n: index + 1 })}>{sample.output}</Block>
                                </div>
                            ))}
                            {/* Old problems have their tests as plain text */}
                            {samples.length === 0 && !['', '[]'].includes(problem.testcases) && (
                                <Block label={t('Sample tests')}>{problem.testcases}</Block>
                            )}
                            {problem.notes && (
                                <div>
                                    <h2 className="mb-2 text-sm font-semibold">{t('Notes')}</h2>
                                    <Html>{problem.notes}</Html>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    {problem.submissions.length > 0 && (
                        <details className="rounded-lg border p-4">
                            <summary className="cursor-pointer text-sm font-medium">{t('Latest submissions from everyone')}</summary>
                            <SubmissionRows rows={problem.submissions.map((row) => ({ ...row, name: row.owner.name }))} />
                        </details>
                    )}
                </div>

                <div className="grid min-w-0 gap-4 lg:sticky lg:top-4">
                    {!user && (
                        <Card>
                            <CardContent className="flex flex-wrap items-center justify-between gap-3">
                                <p className="text-sm">{t('Log in to write a solution and run it here.')}</p>
                                <Button asChild>
                                    <Link href={`${url}/submissions/create`}>{t('Log in')}</Link>
                                </Button>
                            </CardContent>
                        </Card>
                    )}
                    {user && samples.length === 0 && (
                        <Card>
                            <CardContent className="text-sm">{t('This problem has no sample tests, so it cannot be judged here.')}</CardContent>
                        </Card>
                    )}
                    {user && samples.length > 0 && (
                        <Solve
                            key={problem.id}
                            {...{ url, samples, userSubmission, review }}
                            draftKey={`${user.user_handle}:${problem.problem_handle}`}
                        />
                    )}
                    {review && <Review review={review} url={`/reviews/${problem.problem_handle}`} />}
                    {mySubmissions.length > 0 && (
                        <Card className="gap-2">
                            <CardHeader>
                                <CardTitle>{t('Your submissions')}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <SubmissionRows rows={mySubmissions} />
                            </CardContent>
                        </Card>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}

type SolveProps = Pick<ShowProblemProps, 'samples' | 'userSubmission' | 'review'> & { url: string; draftKey: string };

function Solve({ url, samples, userSubmission, review, draftKey }: SolveProps) {
    const storageKey = `draft:${draftKey}`;
    const { data, setData, post, processing, errors } = useForm({
        // The old answer would spoil a review
        code: localStorage.getItem(storageKey) ?? (review?.is_due ? '' : (userSubmission?.code ?? '')),
        language: 'python',
    });
    // Not a form field, but the server can complain about it
    const problemError = (errors as Record<string, string>).problem_handle;
    useJudgeUpdates(userSubmission, ['userSubmission', 'mySubmissions', 'review']);

    const write = (code: string) => {
        setData('code', code);
        try {
            localStorage.setItem(storageKey, code);
        } catch {
            // Storage is full or blocked: the draft is only a convenience
        }
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post(`${url}/submissions/create`, { preserveScroll: true, onSuccess: () => localStorage.removeItem(storageKey) });
    };

    return (
        <>
            <Card className="gap-3">
                <CardHeader>
                    <CardTitle>{t('Your solution')}</CardTitle>
                    <p className="text-muted-foreground text-sm">
                        {t('Python only, with the standard library. It runs on the samples of this problem.')}
                    </p>
                </CardHeader>
                <CardContent>
                    <form onSubmit={submit} className="grid gap-3">
                        <CodeEditor label={t('Your solution')} value={data.code} onChange={write} />
                        <InputError message={errors.code ?? errors.language ?? problemError} />
                        <Button type="submit" disabled={processing || !data.code.trim()} className="justify-self-end">
                            <Send className="rtl:-scale-x-100" />
                            {processing ? t('Submitting') : t('Submit solution')}
                        </Button>
                    </form>
                </CardContent>
            </Card>
            {userSubmission && (
                <Card className="gap-3">
                    <CardHeader>
                        <CardTitle>{t('Result of your last submission')}</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <SubmissionResult submission={userSubmission} samples={samples} />
                        {/* A right answer needs no hint */}
                        {(userSubmission.result !== 'succeeded' || userSubmission.hint) && (
                            <div className="space-y-2 border-t pt-4">
                                <h2 className="text-sm font-semibold">{t('AI hint')}</h2>
                                <HintBox key={userSubmission.id} submission={userSubmission} />
                            </div>
                        )}
                    </CardContent>
                </Card>
            )}
        </>
    );
}

function Review({ review, url }: { review: NonNullable<ShowProblemProps['review']>; url: string }) {
    const text = review.is_due
        ? t('This problem is due for review. Solve it again without looking.')
        : review.due_on
          ? t('You will review this problem on {date}.', { date: formatDay(review.due_on) })
          : t('This problem is not in your reviews.');

    return (
        <Card>
            <CardContent className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-sm">{text}</p>
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => router.visit(url, { method: review.due_on ? 'delete' : 'post', preserveScroll: true, preserveState: true })}
                >
                    {review.due_on ? t('Stop reviewing') : t('Review it later')}
                </Button>
            </CardContent>
        </Card>
    );
}

function DifficultyPicker({ problem_handle, difficulty }: { problem_handle: string; difficulty: string | null }) {
    return (
        <label className="flex items-center gap-2 text-sm">
            {t('Difficulty')}
            <select
                className="border-input bg-background h-8 rounded-md border px-2 text-sm"
                value={difficulty ?? ''}
                onChange={(e) =>
                    router.patch(
                        `/staff/problems/${problem_handle}/difficulty`,
                        { difficulty: e.target.value || null },
                        { preserveScroll: true, preserveState: true },
                    )
                }
            >
                <option value="">{t('Unknown')}</option>
                <option value="easy">{t('Easy')}</option>
                <option value="medium">{t('Medium')}</option>
                <option value="hard">{t('Hard')}</option>
            </select>
        </label>
    );
}

/** HTML that the server has already made safe. */
function Html({ children }: { children: string }) {
    return (
        <div
            dir="auto"
            className="prose prose-sm dark:prose-invert max-w-none overflow-x-auto text-sm leading-6 whitespace-pre-wrap"
            dangerouslySetInnerHTML={{ __html: children }}
        />
    );
}

function SubmissionRows({ rows }: { rows: Array<{ id: number; status: string; result: string; created_at: string; name?: string }> }) {
    return (
        <ul className="mt-2 divide-y text-sm">
            {rows.map((row) => (
                <li key={row.id}>
                    <Link href={`/submissions/${row.id}`} className="hover:bg-accent flex items-center justify-between gap-3 rounded-md px-2 py-2">
                        <OutcomeBadge submission={row} />
                        {row.name && <bdi className="flex-1 truncate">{row.name}</bdi>}
                        <span className="text-muted-foreground text-xs">{timeAgo(row.created_at)}</span>
                    </Link>
                </li>
            ))}
        </ul>
    );
}
