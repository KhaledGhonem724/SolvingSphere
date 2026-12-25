import { Block } from '@/components/arena/attempt-card';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { router, usePage } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { useEffect, useState } from 'react';

export interface JudgedSubmission {
    id: number;
    /** sent: the user is sending it on another site, whose result is waited for */
    status: 'queued' | 'running' | 'sent' | 'done' | 'error';
    result: string;
    oj_response: string | null;
    judge_results: Array<{
        passed: boolean;
        output: string;
        error: string | null;
        ms: number | null;
        mb?: number | null;
        hidden?: boolean;
        skipped?: boolean;
        /** It did not compile, so nothing ran. The error is what the compiler said. */
        compiler?: boolean;
        /** What the judge of another site said about the whole solution, and the test it stopped at */
        remote?: boolean;
        test?: number | null;
    }> | null;
    /** Null until it is accepted. The shares need a few other people. */
    standing?: { ms: number; mb: number | null; faster: number | null; lighter: number | null } | null;
    hint_status: 'queued' | 'running' | 'done' | 'error' | 'offline' | null;
    hint: string | null;
}

const isBusy = (status: string | null) => status === 'queued' || status === 'running' || status === 'sent';

/** Reloads the named page props every few seconds while the judge or the AI is working. */
export function useJudgeUpdates(submission: JudgedSubmission | null, props: string[]) {
    const busy = !!submission && (isBusy(submission.status) || (!submission.hint && isBusy(submission.hint_status)));
    const only = props.join();
    // Another site needs longer
    const pause = submission?.status === 'sent' ? 6000 : 2000;

    useEffect(() => {
        if (!busy) return;
        const timer = setInterval(() => !document.hidden && router.reload({ only: only.split(',') }), pause);
        return () => clearInterval(timer);
    }, [busy, only, pause]);
}

const OUTCOMES: Record<string, [label: string, color: string]> = {
    succeeded: ['Passed', 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200'],
    failed: ['Failed', 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200'],
    queued: ['Waiting', 'bg-muted text-muted-foreground'],
    running: ['Running', 'bg-muted text-muted-foreground'],
    sent: ['Waiting', 'bg-muted text-muted-foreground'],
    error: ['Not judged', 'bg-yellow-100 text-yellow-800 dark:bg-yellow-950 dark:text-yellow-200'],
};

export function OutcomeBadge({ submission }: { submission: { status: string; result: string } }) {
    // Until the judge is done, the status says more than the result
    const [label, color] = OUTCOMES[submission.status === 'done' ? submission.result : submission.status] ?? OUTCOMES.error;

    return <span className={cn('rounded-full px-2 py-1 text-xs font-semibold whitespace-nowrap', color)}>{t(label)}</span>;
}

interface SubmissionResultProps {
    submission: JudgedSubmission;
    samples: Array<{ input: string; output: string }>;
    /** The problem has a judge of its own on another site */
    elsewhere: boolean;
}

export function SubmissionResult({ submission, samples, elsewhere }: SubmissionResultProps) {
    const hidden = submission.judge_results?.filter((result) => result.hidden) ?? [];
    const passed = submission.status === 'done' && submission.result === 'succeeded';
    const remote = submission.judge_results?.find((result) => result.remote);
    const compiler = submission.judge_results?.find((result) => result.compiler)?.error;

    return (
        <div className="space-y-4">
            <p role="status" className="text-sm font-medium">
                {isBusy(submission.status) ? (
                    <span className="text-muted-foreground flex items-center gap-2">
                        <LoaderCircle className="h-4 w-4 animate-spin" />
                        {submission.status === 'sent'
                            ? t(
                                  'Waiting for the result of the other site. It comes here by itself after you send the code there. That can take some minutes.',
                              )
                            : submission.status === 'queued'
                              ? t('Waiting in the queue')
                              : t('Running the tests')}
                    </span>
                ) : (
                    <span className={passed ? 'text-green-700 dark:text-green-400' : 'text-red-600 dark:text-red-400'}>
                        {t(submission.oj_response || submission.result)}
                        {remote?.test && ` · ${t('Test {n}', { n: remote.test })}`}
                    </span>
                )}
            </p>
            {passed && submission.standing && <Standing {...submission.standing} />}
            {compiler && <Block label={t('What the compiler said')}>{compiler}</Block>}
            {submission.judge_results && submission.judge_results.length > 0 && !compiler && !remote && !isBusy(submission.status) && (
                <Tests results={submission.judge_results} />
            )}
            {submission.judge_results?.map(
                (result, index) =>
                    !result.passed &&
                    !result.skipped &&
                    !result.hidden &&
                    !result.compiler &&
                    !result.remote &&
                    samples[index] && (
                        <div key={index} className="grid gap-3 md:grid-cols-3">
                            <Block label={t('Sample {n} input', { n: index + 1 })}>{samples[index].input}</Block>
                            <Block label={t('Expected')}>{samples[index].output}</Block>
                            <Block label={t('Your program')}>{result.error ?? (result.output || t('(no output)'))}</Block>
                        </div>
                    ),
            )}
            {hidden.length > 0 && (
                <p className="text-sm">
                    {t('Hidden tests passed: {n} of {total}', { n: hidden.filter((result) => result.passed).length, total: hidden.length })}
                </p>
            )}
            {passed && elsewhere && submission.judge_results && !remote && hidden.length === 0 && (
                <p className="text-muted-foreground text-sm">
                    {t('Only the sample tests were checked. Submit on the original site for an official verdict.')}
                </p>
            )}
        </div>
    );
}

function Standing({ ms, mb, faster, lighter }: NonNullable<JudgedSubmission['standing']>) {
    const box = (label: string, value: string, note: string | null) => (
        <div className="rounded-md border p-3">
            <p className="text-muted-foreground text-xs">{label}</p>
            <p className="text-lg font-semibold tabular-nums">{value}</p>
            {note && <p className="text-xs">{note}</p>}
        </div>
    );

    return (
        <div className="grid grid-cols-2 gap-3">
            {box(
                t('Time of the slowest test'),
                t('{n} ms', { n: ms }),
                faster !== null ? t('Faster than {n}% of the solutions', { n: faster }) : null,
            )}
            {mb !== null &&
                box(t('Memory'), t('{n} MB', { n: mb }), lighter !== null ? t('Uses less than {n}% of the solutions', { n: lighter }) : null)}
        </div>
    );
}

/** One small box for each test, so a slow or a wrong one is easy to find. */
function Tests({ results }: { results: NonNullable<JudgedSubmission['judge_results']> }) {
    return (
        <ol className="flex flex-wrap gap-1.5" aria-label={t('Tests')}>
            {results.map((result, index) => {
                const state = result.skipped ? t('Not run') : result.passed ? t('Passed') : t('Failed');
                const cost = [result.ms != null && t('{n} ms', { n: result.ms }), result.mb != null && t('{n} MB', { n: result.mb })];
                const about = [t('Test {n}', { n: index + 1 }), state, ...cost].filter(Boolean).join(' · ');
                return (
                    <li
                        key={index}
                        title={about}
                        className={cn(
                            'min-w-8 rounded px-1.5 py-1 text-center text-xs font-medium tabular-nums',
                            result.skipped ? OUTCOMES.queued[1] : OUTCOMES[result.passed ? 'succeeded' : 'failed'][1],
                        )}
                    >
                        <span aria-hidden>
                            {result.skipped ? '–' : result.passed ? '✓' : '✗'} {index + 1}
                        </span>
                        <span className="sr-only">{about}</span>
                    </li>
                );
            })}
        </ol>
    );
}

export function HintBox({ submission }: { submission: JudgedSubmission }) {
    const { errors } = usePage().props;
    const [asking, setAsking] = useState(false);
    const hinting = isBusy(submission.hint_status);

    if (submission.hint) {
        return (
            <p dir="auto" className="text-sm leading-6 whitespace-pre-wrap">
                {submission.hint}
            </p>
        );
    }

    const ask = () =>
        router.post(
            `/submissions/${submission.id}/ai-hint`,
            {},
            { preserveScroll: true, preserveState: true, onStart: () => setAsking(true), onFinish: () => setAsking(false) },
        );

    return (
        <div className="space-y-3">
            <p className="text-muted-foreground text-sm">
                {t('The AI reads your code and points to the likely mistake without giving the solution. It can be wrong.')}
            </p>
            {submission.hint_status === 'offline' && !errors.hint && <AiOffline />}
            {(errors.hint || submission.hint_status === 'error') && (
                <p role="alert" className="text-sm text-red-600 dark:text-red-400">
                    {t(errors.hint ?? 'The hint could not be written. Try again in a moment.')}
                </p>
            )}
            <Button variant="outline" onClick={ask} disabled={asking || hinting || isBusy(submission.status)}>
                {hinting && <LoaderCircle className="h-4 w-4 animate-spin" />}
                {hinting ? t('Writing the hint') : t('Get a hint')}
            </Button>
        </div>
    );
}

/** Says that the AI did not answer, and tells staff how to start it. */
export function AiOffline() {
    const isStaff = usePage().props.auth.authorities.includes('basic_admin');

    return (
        <div
            role="alert"
            className="rounded-md border border-amber-600/30 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100"
        >
            <p className="font-medium">{t('The AI is switched off or took too long to answer.')}</p>
            <p className="mt-1">
                {isStaff
                    ? t('Open LM Studio, load the model, start its local server, then try again.')
                    : t('This try was not counted. Try again later, or tell the site admins.')}
            </p>
        </div>
    );
}
