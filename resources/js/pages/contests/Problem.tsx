import AnswerForm from '@/components/answer-form';
import { Block } from '@/components/arena/attempt-card';
import CodeEditor from '@/components/code-editor';
import { letterOf } from '@/components/community';
import { type Contest } from '@/components/contest';
import { NotPlaying } from '@/components/contest-page';
import { Markdown } from '@/components/markdown';
import { type JudgedSubmission, OutcomeBadge, SubmissionResult, useJudgeUpdates } from '@/components/submission-result';
import { Badge } from '@/components/ui/badge';
import ContestLayout from '@/layouts/contest-layout';
import { t } from '@/lib/i18n';
import { isQuiz } from '@/lib/problems';
import { Link, usePage } from '@inertiajs/react';
import { type Try } from './Submissions';

interface ProblemProps {
    contest: Contest;
    problem: {
        problem_handle: string;
        title: string;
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
        html: string;
        samples: Array<{ input: string; output: string }>;
        hiddenTests: number;
        languages: string[];
        limits: Record<string, { seconds: number; mb: number }> | null;
    };
    /** What I sent last in this contest */
    last: (JudgedSubmission & { code: string; language: string }) | null;
    /** Of my side */
    tries: Try[];
    /** I or somebody of my team prepared this problem, or tried it before the contest */
    insider: boolean;
}

export default function ContestProblem({ contest, problem, last, tries, insider }: ProblemProps) {
    const { user } = usePage().props.auth;
    const place = contest.problems.findIndex((one) => one.problem_handle === problem.problem_handle);
    const letter = letterOf(place);
    const quiz = isQuiz(problem.type);
    const url = `/problems/${problem.problem_handle}`;
    useJudgeUpdates(last, ['last', 'tries', 'contest']);

    return (
        <ContestLayout contest={contest} title={`${letter}. ${problem.title}`} updates={['tries']} problem={place}>
            <div className="grid grid-cols-1 lg:grid-cols-2">
                <article className="grid grid-cols-1 content-start gap-5 p-4 lg:p-8">
                    <header className="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 border-b pb-4">
                        <h2 className="text-2xl font-bold break-words sm:text-3xl">
                            <bdi>
                                {letter}. {problem.title}
                            </bdi>
                        </h2>
                        {!quiz && (
                            <p className="text-muted-foreground text-sm">
                                {problem.hiddenTests > 0 ? t('Hidden tests: {n}', { n: problem.hiddenTests }) : t('Judged on the samples')}
                            </p>
                        )}
                    </header>
                    <Markdown html={problem.html} />
                    {problem.details?.code && (
                        <CodeEditor label={t('Code')} language={problem.details.language} value={problem.details.code} readOnly />
                    )}
                    {problem.details?.schema && <Block label={t('Tables')}>{problem.details.schema}</Block>}
                    {problem.type === 'sql' && (
                        <p className="text-sm">
                            {problem.details?.ordered ? t('The order of the rows matters.') : t('The rows may come in any order.')}
                        </p>
                    )}
                    {problem.samples.map((sample, index) => (
                        <div key={index} className="grid gap-3 md:grid-cols-2">
                            <Block label={problem.type === 'sql' ? t('Sample data {n}', { n: index + 1 }) : t('Sample input {n}', { n: index + 1 })}>
                                {sample.input}
                            </Block>
                            <Block label={t('Sample output {n}', { n: index + 1 })}>{sample.output}</Block>
                        </div>
                    ))}
                </article>

                <section
                    aria-label={t('Your solution')}
                    className="grid min-w-0 grid-cols-1 content-start gap-6 border-t p-4 lg:border-s lg:border-t-0 lg:p-8"
                >
                    <NotPlaying contest={contest} />
                    {insider && (
                        <p className="rounded-lg border p-3 text-sm">
                            {t('You or somebody of your team knew this problem before the contest, so it does not count for you on the scoreboard.')}
                        </p>
                    )}
                    <AnswerForm
                        key={problem.problem_handle}
                        url={`${url}/submissions/create`}
                        type={problem.type}
                        details={problem.details}
                        languages={problem.languages}
                        limits={problem.limits}
                        last={last}
                        draftKey={`${user.user_handle}:${problem.problem_handle}`}
                        contest={contest.id}
                        samples={problem.samples}
                        runUrl={quiz ? undefined : `${url}/run`}
                    />
                    {last && (
                        <div className="grid gap-3 border-t pt-5">
                            <h3 className="font-semibold">{t('Result of your last submission')}</h3>
                            <SubmissionResult submission={last} samples={problem.samples} elsewhere={false} />
                        </div>
                    )}
                    <div className="grid gap-2 border-t pt-5">
                        <h3 className="font-semibold">
                            {contest.for_teams ? t("Your team's tries on {letter}", { letter }) : t('Your tries on {letter}', { letter })}
                        </h3>
                        {tries.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('Nothing was sent yet.')}</p>
                        ) : (
                            <ul className="divide-y rounded-lg border text-sm">
                                {tries.map((row) => (
                                    <li key={row.id}>
                                        <Link
                                            href={`/submissions/${row.id}`}
                                            className="hover:bg-accent flex flex-wrap items-center gap-x-4 gap-y-1 p-3"
                                        >
                                            <span className="text-muted-foreground w-14 tabular-nums">{t('{n} min', { n: row.minutes })}</span>
                                            <OutcomeBadge submission={row} />
                                            <span className="min-w-0 flex-1">{row.status === 'done' && t(row.oj_response ?? '')}</span>
                                            {row.voided && <Badge variant="outline">{t('Does not count')}</Badge>}
                                            <bdi className="text-muted-foreground">{row.by}</bdi>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {contest.state === 'running' && <p className="text-muted-foreground text-sm">{t('Hints are off during a contest.')}</p>}
                    </div>
                </section>
            </div>
        </ContestLayout>
    );
}
