import AnswerForm from '@/components/answer-form';
import { Block } from '@/components/arena/attempt-card';
import DifficultyBadge from '@/components/arena/difficulty-badge';
import CodeEditor from '@/components/code-editor';
import HandOver from '@/components/hand-over';
import { Markdown } from '@/components/markdown';
import { Statement } from '@/components/statement';
import { HintBox, type JudgedSubmission, OutcomeBadge, SubmissionResult, useJudgeUpdates } from '@/components/submission-result';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatDay, t, timeAgo } from '@/lib/i18n';
import { isQuiz, PROBLEM_TYPES, topicTags } from '@/lib/problems';
import { cn } from '@/lib/utils';
import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import { Check, Download, ExternalLink, Pencil, RefreshCw } from 'lucide-react';
import { useEffect, useState } from 'react';

interface ShowProblemProps {
    problem: {
        id: number;
        problem_handle: string;
        title: string;
        website: string;
        link: string;
        difficulty: string | null;
        type: string;
        details: {
            language?: string;
            starter?: string;
            code?: string;
            options?: string[];
            several?: boolean;
            schema?: string;
            ordered?: boolean;
        } | null;
        timelimit: string;
        memorylimit: string;
        statement: string;
        testcases: string;
        notes: string;
        tags: Array<{ id: number; name: string }>;
        submissions: Array<{ id: number; status: string; result: string; created_at: string; owner: { name: string } }>;
    };
    samples: Array<{ input: string; output: string }>;
    /** How many there are; what is in them stays on the server */
    hiddenTests: number;
    judgeable: boolean;
    languages: string[];
    /** Written on this site */
    own: boolean;
    /** The text is missing here and its site can give it */
    canComplete: boolean;
    /** Set when it is read and solved on another site, whose list we have or whose link was added */
    external: {
        id: number;
        rating: number | null;
        solved: boolean;
        verified: boolean;
        canSync: boolean;
        submitUrl: string;
        /** The user's own account there, linked on the page of the other sites */
        account: { handle: string; status: string } | null;
    } | null;
    /** For one test in each of our languages. Null for a quiz. */
    limits: Record<string, { seconds: number; mb: number }> | null;
    /** Null until the user has solved the problem */
    explanation: string | null;
    userSubmission: (JudgedSubmission & { code: string; language: string }) | null;
    mySubmissions: Array<{ id: number; status: string; result: string; created_at: string }>;
    /** Null until the user has solved the problem. No date when it is not going to be reviewed. */
    review: { due_on: string | null; is_due: boolean } | null;
}

export default function ShowProblem({ mySubmissions, ...props }: ShowProblemProps) {
    const { problem, samples, judgeable, own, canComplete, external, review } = props;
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
                <div className="grid min-w-0 grid-cols-1 gap-4">
                    <header className="grid gap-3">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <h1 className="min-w-0 text-2xl font-bold">
                                <bdi>{problem.title}</bdi>
                            </h1>
                            {canEdit && (
                                <Button asChild variant="outline" size="sm">
                                    <Link href={`/staff/problems/${problem.problem_handle}/edit`}>
                                        <Pencil />
                                        {t('Edit')}
                                    </Link>
                                </Button>
                            )}
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            {problem.difficulty && !canEdit && <DifficultyBadge difficulty={problem.difficulty} />}
                            {problem.type !== 'code' && <Badge>{t(PROBLEM_TYPES[problem.type])}</Badge>}
                            {topicTags(problem).map((tag) => (
                                <Badge key={tag.id} variant="secondary">
                                    {tag.name}
                                </Badge>
                            ))}
                        </div>
                        {canEdit && <DifficultyPicker {...problem} />}
                        <div className="text-muted-foreground flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                            {!own && (
                                <>
                                    <a
                                        href={problem.link}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="text-foreground flex items-center gap-1 underline"
                                    >
                                        {t('Open on {site}', { site: problem.website })} <ExternalLink className="size-3.5" />
                                    </a>
                                    {problem.timelimit && (
                                        <span>
                                            {t('Time limit')}: <bdi>{problem.timelimit}</bdi>
                                        </span>
                                    )}
                                    {problem.memorylimit && (
                                        <span>
                                            {t('Memory limit')}: <bdi>{problem.memorylimit}</bdi>
                                        </span>
                                    )}
                                    {external?.rating != null && (
                                        <span>
                                            {t('Rating')}: {external.rating}
                                        </span>
                                    )}
                                </>
                            )}
                            {own && problem.link && (
                                <a href={problem.link} target="_blank" rel="noopener noreferrer" className="hover:underline">
                                    {t('Based on an exercise from {site}, MIT license', { site: problem.website })}
                                </a>
                            )}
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
                            {own ? (
                                <Markdown html={problem.statement} />
                            ) : problem.statement ? (
                                <Statement html={problem.statement} />
                            ) : (
                                <NoStatement {...problem} canComplete={canComplete} judgeable={judgeable} />
                            )}
                            {problem.details?.code && (
                                <CodeEditor label={t('Code')} language={problem.details.language} value={problem.details.code} readOnly />
                            )}
                            {problem.details?.schema && <Block label={t('Tables')}>{problem.details.schema}</Block>}
                            {problem.type === 'sql' && (
                                <p className="text-sm">
                                    {problem.details?.ordered ? t('The order of the rows matters.') : t('The rows may come in any order.')}
                                </p>
                            )}
                            {samples.map((sample, index) => (
                                <div key={index} className="grid gap-3 md:grid-cols-2">
                                    <Block
                                        label={
                                            problem.type === 'sql' ? t('Sample data {n}', { n: index + 1 }) : t('Sample input {n}', { n: index + 1 })
                                        }
                                    >
                                        {sample.input}
                                    </Block>
                                    <Block label={t('Sample output {n}', { n: index + 1 })}>{sample.output}</Block>
                                </div>
                            ))}
                            {/* Old problems have their tests as plain text */}
                            {!own && samples.length === 0 && !['', '[]'].includes(problem.testcases) && (
                                <Block label={t('Sample tests')}>{problem.testcases}</Block>
                            )}
                            {problem.notes && (
                                <div>
                                    <h2 className="mb-2 text-sm font-semibold">{t('Notes')}</h2>
                                    <Statement html={problem.notes} />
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

                <div className="grid min-w-0 grid-cols-1 gap-4 lg:sticky lg:top-4">
                    {!user && (
                        <Card>
                            <CardContent className="flex flex-wrap items-center justify-between gap-3">
                                <p className="text-sm">{t('Log in to answer this problem here.')}</p>
                                <Button asChild>
                                    <Link href={`${url}/submissions/create`}>{t('Log in')}</Link>
                                </Button>
                            </CardContent>
                        </Card>
                    )}
                    {user && external && !judgeable && <SolveElsewhere {...external} website={problem.website} link={problem.link} />}
                    {user && !external && !judgeable && (
                        <Card>
                            <CardContent className="text-sm">{t('This problem has no sample tests, so it cannot be judged here.')}</CardContent>
                        </Card>
                    )}
                    {user && judgeable && <Solve key={problem.id} {...props} url={url} draftKey={`${user.user_handle}:${problem.problem_handle}`} />}
                    {user && external && judgeable && <SolveElsewhere {...external} here website={problem.website} link={problem.link} />}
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

type SolveProps = Pick<
    ShowProblemProps,
    'problem' | 'samples' | 'hiddenTests' | 'languages' | 'limits' | 'external' | 'own' | 'userSubmission' | 'review' | 'explanation'
> & {
    url: string;
    draftKey: string;
};

function Solve({ problem, url, samples, hiddenTests, languages, limits, external, own, userSubmission, review, explanation, draftKey }: SolveProps) {
    const quiz = isQuiz(problem.type);
    useJudgeUpdates(userSubmission, ['userSubmission', 'mySubmissions', 'review', 'explanation']);

    return (
        <>
            <Card className="gap-3">
                <CardHeader>
                    <CardTitle>{quiz ? t('Your answer') : t('Your solution')}</CardTitle>
                    {!quiz && (
                        <p className="text-muted-foreground text-sm">
                            {hiddenTests > 0
                                ? t('It runs on the samples and on hidden tests. Hidden tests: {n}.', { n: hiddenTests })
                                : t('It runs on the samples of this problem.')}{' '}
                            {!own && t('When several answers are right, only the one in the sample is accepted here.')}
                        </p>
                    )}
                </CardHeader>
                <CardContent>
                    <AnswerForm
                        url={`${url}/submissions/create`}
                        type={problem.type}
                        details={problem.details}
                        languages={languages}
                        limits={limits}
                        // The old answer would spoil a review
                        last={review?.is_due ? null : userSubmission}
                        draftKey={draftKey}
                    />
                </CardContent>
            </Card>
            {userSubmission && (
                <Card className="gap-3">
                    <CardHeader>
                        <CardTitle>{quiz ? t('Result of your last answer') : t('Result of your last submission')}</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <SubmissionResult submission={userSubmission} samples={samples} elsewhere={!own} />
                        {!own && userSubmission.status === 'done' && userSubmission.result === 'succeeded' && (
                            <HandOver code={userSubmission.code} website={problem.website} url={external?.submitUrl ?? problem.link} />
                        )}
                        {/* A right answer needs no hint */}
                        {!quiz && (userSubmission.result !== 'succeeded' || userSubmission.hint) && (
                            <div className="space-y-2 border-t pt-4">
                                <h2 className="text-sm font-semibold">{t('AI hint')}</h2>
                                <HintBox key={userSubmission.id} submission={userSubmission} />
                            </div>
                        )}
                    </CardContent>
                </Card>
            )}
            {explanation && !review?.is_due && (
                <Card className="gap-3">
                    <CardHeader>
                        <CardTitle>{t('Explanation')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Markdown html={explanation} />
                    </CardContent>
                </Card>
            )}
        </>
    );
}

/** The text did not come with the problem: its site was not answering, or it does not let programs read it. */
function NoStatement({
    problem_handle,
    website,
    canComplete,
    judgeable,
}: {
    problem_handle: string;
    website: string;
    canComplete: boolean;
    judgeable: boolean;
}) {
    const { user } = usePage().props.auth;
    const [loading, setLoading] = useState(false);
    const bring = () =>
        router.post(
            `/problems/${problem_handle}/text`,
            {},
            { preserveScroll: true, onStart: () => setLoading(true), onFinish: () => setLoading(false) },
        );

    return (
        <div className="grid justify-items-start gap-3 text-sm leading-6">
            <p>
                {judgeable
                    ? t('Read the statement on {site} using the link above, then write your solution here to run it on the samples.', {
                          site: website,
                      })
                    : t('This problem is read and solved on {site}.', { site: website })}
            </p>
            {canComplete && user && (
                <Button disabled={loading} onClick={bring}>
                    <Download className={cn(loading && 'animate-pulse')} />
                    {loading ? t('Bringing the problem…') : t('Bring the whole problem here')}
                </Button>
            )}
        </div>
    );
}

function SolveElsewhere({
    id,
    solved,
    verified,
    canSync,
    submitUrl,
    account,
    website,
    link,
    here = false,
}: NonNullable<ShowProblemProps['external']> & { website: string; link: string; /** It can be solved on this page too */ here?: boolean }) {
    const mark = () => router.visit(`/sources/${id}/solve`, { method: solved ? 'delete' : 'put', preserveScroll: true });
    const [code, setCode] = useState('');
    const checking = account?.status === 'waiting';
    const check = () => router.post('/sources/accounts', { website, handle: account!.handle }, { preserveScroll: true, preserveState: true });
    const { start, stop } = usePoll(3000, { only: ['external'] }, { autoStart: false });

    useEffect(() => {
        if (checking) start();
        return stop;
        // The functions are new on every render
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [checking]);

    return (
        <Card className="gap-3">
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    {solved && <Check className="size-5 text-green-600" aria-hidden />}
                    {solved ? t('You solved this problem') : here ? t('On {site}', { site: website }) : t('Your solution')}
                </CardTitle>
            </CardHeader>
            <CardContent className="grid gap-3 text-sm">
                <p>
                    {verified
                        ? t('We read this from your account on {site}.', { site: website })
                        : here
                          ? t('{site} has more tests than the samples. If you solve it there, mark the problem here.', { site: website })
                          : t('Send your solution on {site}, then mark the problem here. It does not count in your score.', { site: website })}
                </p>
                <div className="flex flex-wrap gap-2">
                    <Button asChild variant={solved || here ? 'outline' : 'default'}>
                        <a href={link} target="_blank" rel="noopener noreferrer">
                            <ExternalLink />
                            {t('Open on {site}', { site: website })}
                        </a>
                    </Button>
                    {!verified && (
                        <Button variant="outline" onClick={mark}>
                            {solved ? t('Remove the mark') : t('I solved it')}
                        </Button>
                    )}
                </div>
                {!verified && !here && (
                    <div className="grid grid-cols-1 gap-3 border-t pt-3">
                        <CodeEditor small language="text" label={t('Write your solution here')} value={code} onChange={setCode} />
                        <HandOver code={code} website={website} url={submitUrl} />
                    </div>
                )}
                {account && !verified && (
                    <Button variant="secondary" className="justify-self-start" disabled={checking} onClick={check}>
                        <RefreshCw className={cn(checking && 'animate-spin')} />
                        {checking ? t('Reading your solved problems…') : t('I sent it, check my account')}
                    </Button>
                )}
                {canSync && !account && !verified && (
                    <Link href={`/sources?website=${website}`} className="text-muted-foreground underline">
                        {t('Link your account and your solved problems are marked for you')}
                    </Link>
                )}
            </CardContent>
        </Card>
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
