import AnswerForm from '@/components/answer-form';
import { Block } from '@/components/arena/attempt-card';
import CodeEditor from '@/components/code-editor';
import { Balloon, letterOf } from '@/components/community';
import { FlashMessage } from '@/components/flash-message';
import { Markdown } from '@/components/markdown';
import { type JudgedSubmission, OutcomeBadge, SubmissionResult, useJudgeUpdates } from '@/components/submission-result';
import { NoteForm, type Trial, TrialHeader } from '@/components/trial';
import { t } from '@/lib/i18n';
import { isQuiz } from '@/lib/problems';
import { cn } from '@/lib/utils';
import { Head, Link, usePage } from '@inertiajs/react';

interface ProblemProps {
    trial: Trial;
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
    last: (Omit<JudgedSubmission, 'hint' | 'hint_status'> & { code: string; language: string }) | null;
    tries: Array<{ id: number; status: string; result: string; oj_response: string | null; minutes: number }>;
}

export default function TrialProblem({ trial, problem, last: sent, tries }: ProblemProps) {
    const { user } = usePage().props.auth;
    const place = trial.problems.findIndex((one) => one.problem_handle === problem.problem_handle);
    const letter = letterOf(place);
    const quiz = isQuiz(problem.type);
    const url = `${trial.url}/problems/${problem.problem_handle}`;
    const last = sent && { ...sent, hint: null, hint_status: null };
    useJudgeUpdates(last, ['last', 'tries', 'trial']);

    return (
        <main className="bg-background min-h-screen">
            <Head title={`${letter}. ${problem.title}`} />
            <FlashMessage />
            <div className="grid gap-4 border-b p-4">
                <TrialHeader trial={trial}>
                    <Link href={trial.url} className="text-muted-foreground text-sm underline underline-offset-4">
                        {t('All problems of the trial')}
                    </Link>
                </TrialHeader>
                <nav aria-label={t('Problems')} className="flex flex-wrap gap-3">
                    {trial.problems.map(
                        (one, index) =>
                            one.here && (
                                <Link
                                    key={one.problem_handle}
                                    href={`${trial.url}/problems/${one.problem_handle}`}
                                    aria-current={index === place ? 'page' : undefined}
                                    aria-label={`${letterOf(index)}: ${one.title}`}
                                    className={cn('rounded-full', index === place && 'ring-foreground ring-offset-background ring-2 ring-offset-2')}
                                >
                                    <Balloon index={index} full={one.cell.state === 'solved'} className="size-10 text-base" />
                                </Link>
                            ),
                    )}
                </nav>
            </div>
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
                    {trial.state === 'running' && (
                        <AnswerForm
                            key={problem.problem_handle}
                            url={url}
                            type={problem.type}
                            details={problem.details}
                            languages={problem.languages}
                            limits={problem.limits}
                            last={last}
                            draftKey={`${user.user_handle}:trial:${problem.problem_handle}`}
                            samples={problem.samples}
                            runUrl={quiz ? undefined : `${url}/run`}
                        />
                    )}
                    {last && (
                        <div className="grid gap-3">
                            <h3 className="font-semibold">{t('Result of your last submission')}</h3>
                            <SubmissionResult submission={last} samples={problem.samples} elsewhere={false} />
                        </div>
                    )}
                    {tries.length > 0 && (
                        <ul className="divide-y rounded-lg border text-sm">
                            {tries.map((row) => (
                                <li key={row.id} className="flex flex-wrap items-center gap-x-4 gap-y-1 p-3">
                                    <span className="text-muted-foreground w-14 tabular-nums">{t('{n} min', { n: row.minutes })}</span>
                                    <OutcomeBadge submission={row} />
                                    <span className="min-w-0 flex-1">{row.status === 'done' && t(row.oj_response ?? '')}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                    <NoteForm key={`note-${problem.problem_handle}`} url={url} note={trial.problems[place]?.note ?? null} />
                </section>
            </div>
        </main>
    );
}
