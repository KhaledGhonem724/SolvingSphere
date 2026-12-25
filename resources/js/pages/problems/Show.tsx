import { AddToList } from '@/components/add-to-list';
import AnswerForm from '@/components/answer-form';
import { Block } from '@/components/arena/attempt-card';
import DifficultyBadge from '@/components/arena/difficulty-badge';
import BrowserButtonSteps from '@/components/browser-button-steps';
import CodeEditor from '@/components/code-editor';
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
import { Check, Download, ExternalLink, Link2, ListPlus, Pencil, RefreshCw } from 'lucide-react';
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
    /** The text is missing here, and only a person can open its page there */
    fromBrowser: boolean;
    /** The user whose browser the text came from */
    broughtBy: string | null;
    /** Set when the text is from the archive. In "plain" ones x² is written x2. */
    archive: 'formulas' | 'plain' | null;
    /** Set when it is judged on another site, whose list we have or whose link was added */
    external: {
        id: number;
        rating: number | null;
        solved: boolean;
        verified: boolean;
        /** Its list of solved problems can be read */
        canSync: boolean;
        /** The result of one solution can be read */
        givesResult: boolean;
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
    const { problem, samples, judgeable, own, canComplete, fromBrowser, broughtBy, archive, external, review } = props;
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
                            <div className="flex flex-wrap gap-2">
                                {user && (
                                    <AddToList problems={[problem.problem_handle]} name={problem.title}>
                                        <Button variant="outline" size="sm">
                                            <ListPlus />
                                            {t('Add to')}
                                        </Button>
                                    </AddToList>
                                )}
                                {canEdit && (
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={`/staff/problems/${problem.problem_handle}/edit`}>
                                            <Pencil />
                                            {t('Edit')}
                                        </Link>
                                    </Button>
                                )}
                            </div>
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
                                    {broughtBy && <span>{t('The text came from the browser of {name}', { name: broughtBy })}</span>}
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
                            {archive === 'plain' && (
                                <p className="text-muted-foreground border-s-2 ps-3 text-sm">
                                    {t('This is an old problem, and small raised or lowered numbers may look normal in it: x² can be written x2.')}
                                </p>
                            )}
                            {own ? (
                                <Markdown html={problem.statement} />
                            ) : problem.statement ? (
                                <Statement html={problem.statement} />
                            ) : (
                                <NoStatement {...problem} canComplete={canComplete} fromBrowser={fromBrowser} />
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
                            {archive && (
                                <p className="text-muted-foreground border-t pt-3 text-xs">
                                    {t('The text is from an open archive, with small changes. Its pictures are only on {site}.', {
                                        site: problem.website,
                                    })}{' '}
                                    <a
                                        href="https://huggingface.co/datasets/open-r1/codeforces"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="underline"
                                    >
                                        <bdi>open-r1/codeforces, CC BY 4.0</bdi>
                                    </a>
                                </p>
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
                    {user && own && !judgeable && (
                        <Card>
                            <CardContent className="text-sm">{t('This problem has no sample tests, so it cannot be judged here.')}</CardContent>
                        </Card>
                    )}
                    {user && (judgeable || !own) && (
                        <Solve key={problem.id} {...props} url={url} draftKey={`${user.user_handle}:${problem.problem_handle}`} />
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

type SolveProps = Pick<
    ShowProblemProps,
    'problem' | 'samples' | 'hiddenTests' | 'languages' | 'limits' | 'external' | 'own' | 'userSubmission' | 'review' | 'explanation'
> & {
    url: string;
    draftKey: string;
};

function Solve({ problem, url, samples, hiddenTests, languages, limits, external, own, userSubmission, review, explanation, draftKey }: SolveProps) {
    const quiz = isQuiz(problem.type);
    useJudgeUpdates(userSubmission, ['userSubmission', 'mySubmissions', 'review', 'explanation', 'external']);
    const site = problem.website;
    const linked = !!external?.account;

    return (
        <>
            <Card className="gap-3">
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        {external?.solved && <Check className="size-5 text-green-600" aria-hidden />}
                        {external?.solved ? t('You solved this problem') : quiz ? t('Your answer') : t('Your solution')}
                    </CardTitle>
                    {!quiz && (
                        <p className="text-muted-foreground text-sm leading-6">
                            {!own
                                ? !external?.givesResult
                                    ? t(
                                          '{site} judges it on its hidden tests, and does not tell others the result. After you solve it there, mark it here.',
                                          { site },
                                      )
                                    : linked
                                      ? external.canSync
                                          ? t('{site} judges it on its hidden tests, and the result comes here by itself.', { site })
                                          : t(
                                                '{site} judges it on its hidden tests, and shows us only how many problems you solved. So send one solution at a time, and wait for its result here.',
                                                { site },
                                            )
                                      : t(
                                            '{site} judges it on its hidden tests. Link your account there one time, and results come here by themselves.',
                                            { site },
                                        )
                                : hiddenTests > 0
                                  ? t('It runs on the samples and on hidden tests. Hidden tests: {n}.', { n: hiddenTests })
                                  : t('It runs on the samples of this problem.')}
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
                        elsewhere={own ? undefined : { website: site, url: external?.submitUrl ?? problem.link, result: linked }}
                    />
                    {external && <OnItsSite {...external} website={site} />}
                </CardContent>
            </Card>
            {userSubmission && (
                <Card className="gap-3">
                    <CardHeader>
                        <CardTitle>{quiz ? t('Result of your last answer') : t('Result of your last submission')}</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <SubmissionResult submission={userSubmission} samples={samples} elsewhere={!own} />
                        {/* A right answer needs no hint */}
                        {!quiz &&
                            userSubmission.code &&
                            userSubmission.status !== 'sent' &&
                            (userSubmission.result !== 'succeeded' || userSubmission.hint) && (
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
    link,
    canComplete,
    fromBrowser,
}: {
    problem_handle: string;
    website: string;
    link: string;
    canComplete: boolean;
    fromBrowser: boolean;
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
        <div className="grid grid-cols-1 gap-4 text-sm leading-6">
            <p>
                {fromBrowser
                    ? t(
                          '{site} opens only for people, and this text is not here yet. Bring it one time from your browser, and it stays here for everybody:',
                          { site: website },
                      )
                    : t('Its text is not here yet. Read it on {site} with the link above.', { site: website })}
            </p>
            {user && fromBrowser && <BrowserButtonSteps problem={{ website, link }} />}
            {user && canComplete && (
                <Button
                    variant={fromBrowser ? 'ghost' : 'default'}
                    size={fromBrowser ? 'sm' : 'default'}
                    className="justify-self-start"
                    disabled={loading}
                    onClick={bring}
                >
                    <Download className={cn(loading && 'animate-pulse')} />
                    {loading ? t('Bringing the problem…') : fromBrowser ? t('Try to read it again') : t('Bring the whole problem here')}
                </Button>
            )}
        </div>
    );
}

/** For a problem of another site: the user sends the solution there, and its result comes here from their account. */
function OnItsSite({
    id,
    solved,
    verified,
    canSync,
    givesResult,
    account,
    website,
}: NonNullable<ShowProblemProps['external']> & { website: string }) {
    const mark = () => router.visit(`/sources/${id}/solve`, { method: solved ? 'delete' : 'put', preserveScroll: true });
    const checking = account?.status === 'waiting';
    const check = () => router.post('/sources/accounts', { website, handle: account!.handle }, { preserveScroll: true, preserveState: true });
    const { start, stop } = usePoll(3000, { only: ['external', 'mySubmissions', 'userSubmission'] }, { autoStart: false });

    useEffect(() => {
        if (checking) start();
        return stop;
        // The functions are new on every render
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [checking]);

    if (verified) return null;

    return (
        <div className="mt-4 grid justify-items-start gap-3 border-t pt-4 text-sm">
            {givesResult && !account && (
                <Button asChild variant="secondary">
                    <Link href={`/sources?website=${website}`}>
                        <Link2 />
                        {t('Link your account on {site}', { site: website })}
                    </Link>
                </Button>
            )}
            <div className="flex flex-wrap gap-2">
                {account && canSync && (
                    <Button variant="outline" size="sm" disabled={checking} onClick={check}>
                        <RefreshCw className={cn(checking && 'animate-spin')} />
                        {checking ? t('Reading your solved problems…') : t('I solved it before, check my account')}
                    </Button>
                )}
                <Button variant="ghost" size="sm" onClick={mark}>
                    {solved ? t('Remove the mark') : t('Mark it as solved, without points')}
                </Button>
            </div>
        </div>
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
