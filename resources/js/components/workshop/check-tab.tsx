import { Block } from '@/components/arena/attempt-card';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { api } from '@/lib/api';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type DraftState, KINDS, NEEDS, type Report, type Verdict } from '@/lib/workshop';
import { Check, Circle, LoaderCircle, Plus } from 'lucide-react';
import { useState } from 'react';

const STEPS: Array<[Report['step'], string]> = [
    ['tests', 'Making the tests'],
    ['validate', 'The validator reads every test'],
    ['answers', 'The main solution writes the answers'],
    ['checker', 'Trying the checker'],
    ['solutions', 'Every solution runs on every test'],
    ['stress', 'Comparing the right solutions on small random tests'],
    ['finish', 'Looking at the time limit'],
];

const VERDICTS: Record<Verdict, { text: string; color: string }> = {
    ok: { text: 'Right', color: 'text-green-700 dark:text-green-400' },
    wrong: { text: 'Wrong', color: 'bg-red-50 text-red-700 dark:bg-red-950/50 dark:text-red-300' },
    time: { text: 'Time', color: 'bg-amber-50 text-amber-800 dark:bg-amber-950/50 dark:text-amber-200' },
    memory: { text: 'Memory', color: 'bg-amber-50 text-amber-800 dark:bg-amber-950/50 dark:text-amber-200' },
    error: { text: 'Error', color: 'bg-red-50 text-red-700 dark:bg-red-950/50 dark:text-red-300' },
    skipped: { text: 'Did not run', color: 'text-muted-foreground' },
};

const size = (bytes: number) =>
    bytes < 1024 ? `${bytes} B` : bytes < 1048576 ? `${Math.round(bytes / 1024)} KB` : `${(bytes / 1048576).toFixed(1)} MB`;

interface CheckTabProps {
    url: string;
    state: DraftState;
    report: Report | null;
    missing: string[];
    /** What this problem does not need is not in the list */
    skip: string[];
    least: number;
    approvals: number;
    needed: number;
    /** The input of a small test that failed, for the tests by hand */
    onKeep?: (input: string) => void;
    onOpen: (tab: 'problem' | 'tests' | 'solutions') => void;
}

export function CheckTab({ url, state, report, missing, skip, least, approvals, needed, onKeep, onOpen }: CheckTabProps) {
    const passed = state === 'checked' || state === 'ready';

    return (
        <div className="grid grid-cols-1 items-start gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
            <div className="grid min-w-0 grid-cols-1 gap-6">
                {!report && state !== 'checking' && (
                    <p className="text-muted-foreground rounded-lg border p-6 text-sm">
                        {t(
                            'The check makes the tests, reads each of them with the validator, runs every solution on all of them, and says what is not right yet. It takes a minute or two.',
                        )}
                    </p>
                )}
                {report?.old && state !== 'checking' && (
                    <p className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                        {t('The problem changed after this check. Run it again.')}
                    </p>
                )}
                {state === 'checking' && <Progress report={report} />}
                {report?.error && <Stopped error={report.error} stress={report.stress?.input} onKeep={onKeep} />}
                {report?.passed && !report.old && (
                    <p
                        role="status"
                        className="rounded-lg border border-green-300 bg-green-50 p-3 text-sm text-green-900 dark:border-green-900 dark:bg-green-950/40 dark:text-green-200"
                    >
                        {t('Everything is as you said. Tests: {n}. Small random tests: {m}.', {
                            n: report.tests.length,
                            m: report.stress?.count ?? 0,
                        })}{' '}
                        {report.limit &&
                            t('The slowest right solution, "{name}", takes {ms} of the {allowed} ms that it gets.', {
                                name: report.limit.name,
                                ms: report.limit.ms,
                                allowed: report.limit.allowed,
                            })}
                    </p>
                )}
                {report && (report.solutions.length > 0 || (report.error && report.tests.length > 0)) && <Matrix url={url} report={report} />}
            </div>

            <aside className="grid gap-3 rounded-lg border p-4 xl:sticky xl:top-4">
                <h2 className="font-semibold">{t('What a ready problem has')}</h2>
                <ul className="grid gap-2 text-sm">
                    {NEEDS.filter(({ key }) => !skip.includes(key)).map(({ key, tab, text }) => (
                        <Need key={key} done={!missing.includes(key)}>
                            {missing.includes(key) ? (
                                <button type="button" className="text-start underline underline-offset-4" onClick={() => onOpen(tab)}>
                                    {t(text, { n: least })}
                                </button>
                            ) : (
                                t(text, { n: least })
                            )}
                        </Need>
                    ))}
                    <Need done={passed}>{t('The check passed')}</Need>
                    <Need done={state === 'ready'}>{t('Approved by {n} of {needed} reviewers', { n: Math.min(approvals, needed), needed })}</Need>
                </ul>
                <p className="text-muted-foreground border-t pt-3 text-xs">
                    {t(
                        'After the check passes you can use it in a contest of your community. A contest between communities also needs the reviewers.',
                    )}
                </p>
            </aside>
        </div>
    );
}

function Need({ done, children }: { done: boolean; children: React.ReactNode }) {
    return (
        <li className="flex items-start gap-2">
            {done ? (
                <Check className="mt-0.5 size-4 shrink-0 text-green-700 dark:text-green-400" aria-label={t('Done')} />
            ) : (
                <Circle className="text-muted-foreground mt-0.5 size-4 shrink-0" aria-label={t('Missing')} />
            )}
            <span className={cn(done && 'text-muted-foreground')}>{children}</span>
        </li>
    );
}

function Progress({ report }: { report: Report | null }) {
    const at = Math.max(
        0,
        STEPS.findIndex(([step]) => step === report?.step),
    );

    return (
        <ol role="status" className="grid gap-2 rounded-lg border p-4 text-sm">
            {STEPS.map(([step, text], index) => (
                <li key={step} className={cn('flex items-center gap-2', index > at && 'text-muted-foreground')}>
                    {index < at ? (
                        <Check className="size-4 text-green-700 dark:text-green-400" aria-hidden />
                    ) : index === at ? (
                        <LoaderCircle className="size-4 animate-spin" aria-hidden />
                    ) : (
                        <Circle className="size-4" aria-hidden />
                    )}
                    {t(text)}
                    {index === at && step === 'tests' && report && report.lines.length > 0 && (
                        <span className="text-muted-foreground tabular-nums">
                            {t('{n} of {max}', { n: report.tests.filter((test) => test.from === 'script').length, max: report.lines.length })}
                        </span>
                    )}
                    {index === at && step === 'stress' && report?.stress && (
                        <span className="text-muted-foreground tabular-nums">{report.stress.count}</span>
                    )}
                </li>
            ))}
        </ol>
    );
}

function Stopped({ error, stress, onKeep }: { error: NonNullable<Report['error']>; stress?: string; onKeep?: (input: string) => void }) {
    return (
        <div
            role="alert"
            className="grid grid-cols-1 gap-3 rounded-lg border border-red-300 bg-red-50 p-4 text-sm dark:border-red-900 dark:bg-red-950/40"
        >
            <p className="font-medium break-words text-red-800 dark:text-red-200">{t(error.message, error.values)}</p>
            {error.detail && (
                <pre dir="ltr" className="bg-background max-h-64 overflow-auto rounded-md border p-3 font-mono text-xs whitespace-pre-wrap">
                    {error.detail}
                </pre>
            )}
            {stress && onKeep && (
                <Button type="button" size="sm" variant="outline" className="justify-self-start" onClick={() => onKeep(stress)}>
                    <Plus /> {t('Keep this small test')}
                </Button>
            )}
        </div>
    );
}

type Shown = { input: { text: string; cut: boolean }; output: { text: string; cut: boolean } };

/** Which solution passes which test. */
function Matrix({ url, report }: { url: string; report: Report }) {
    const [open, setOpen] = useState<number | null>(null);
    // The test that the error is about
    const refused = report.solutions.length === 0 ? report.error?.values.n : undefined;
    const [shown, setShown] = useState<Shown | null>(null);
    const [failed, setFailed] = useState(false);
    const show = (number: number) => {
        setOpen(number);
        setShown(null);
        setFailed(false);
        api<Shown>(`${url}/tests/${number}`).then(setShown, () => setFailed(true));
    };
    const from = (test: Report['tests'][number]) =>
        test.from === 'script' ? (
            <code dir="ltr" className="whitespace-nowrap">
                {test.line}
            </code>
        ) : test.from === 'sample' ? (
            t('Sample')
        ) : (
            t('By hand')
        );

    return (
        <section className="grid min-w-0 grid-cols-1 gap-2">
            <h2 className="text-lg font-semibold">{t(report.solutions.length > 0 ? 'Every solution on every test' : 'The tests')}</h2>
            <p className="text-muted-foreground text-sm">
                {t('Press a test to see it.')} {report.solutions.length > 0 && t('The numbers are milliseconds.')}
            </p>
            <div className="max-h-[36rem] overflow-auto rounded-lg border">
                <table className="w-full border-collapse text-sm">
                    <thead className="bg-background sticky top-0 z-10">
                        <tr className="border-b">
                            <th className="p-2 text-start font-medium">{t('Test')}</th>
                            {report.solutions.map((solution) => (
                                <th key={solution.name} className="min-w-28 p-2 text-start align-top font-medium">
                                    <bdi className="block break-words">{solution.name}</bdi>
                                    <span className="text-muted-foreground block text-xs font-normal">{t(KINDS[solution.kind].label)}</span>
                                    <span
                                        className={cn(
                                            'mt-1 block text-xs',
                                            solution.good ? 'text-green-700 dark:text-green-400' : 'text-red-700 dark:text-red-300',
                                        )}
                                    >
                                        {solution.good ? t('As expected') : t(solution.says ?? 'Not as expected')}
                                    </span>
                                    {solution.detail && (
                                        <pre
                                            dir="ltr"
                                            className="mt-1 max-h-24 max-w-60 overflow-auto font-mono text-xs font-normal whitespace-pre-wrap"
                                        >
                                            {solution.detail}
                                        </pre>
                                    )}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {report.tests.map((test, index) => (
                            <tr key={index} className={cn('border-b last:border-0', index + 1 === refused && 'bg-red-50 dark:bg-red-950/50')}>
                                <th className="p-2 text-start font-normal">
                                    <button
                                        type="button"
                                        className="text-start underline-offset-4 hover:underline"
                                        aria-label={t('Show test {n}', { n: index + 1 })}
                                        onClick={() => show(index + 1)}
                                    >
                                        <span className="font-medium tabular-nums">{index + 1}</span>{' '}
                                        <span className="text-muted-foreground text-xs">
                                            {from(test)} · <bdi>{size(test.in)}</bdi>
                                        </span>
                                    </button>
                                </th>
                                {report.solutions.map((solution) => {
                                    const cell = solution.cells[index];
                                    if (!cell) return <td key={solution.name} />;
                                    const { text, color } = VERDICTS[cell.is];
                                    return (
                                        <td key={solution.name} className={cn('p-2 whitespace-nowrap', color)} title={cell.says}>
                                            {t(text)}
                                            {cell.ms !== null && cell.is !== 'skipped' && (
                                                <span className="text-muted-foreground ms-2 text-xs tabular-nums">{cell.ms}</span>
                                            )}
                                        </td>
                                    );
                                })}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <Dialog open={open !== null} onOpenChange={(on) => !on && setOpen(null)}>
                <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-3xl">
                    <DialogHeader>
                        <DialogTitle>{t('Test {n}', { n: open ?? 0 })}</DialogTitle>
                        <DialogDescription>{open !== null && report.tests[open - 1] ? from(report.tests[open - 1]) : ''}</DialogDescription>
                    </DialogHeader>
                    {failed && <p className="text-sm">{t('Something went wrong. Try again.')}</p>}
                    {shown && (
                        <div className="grid min-w-0 gap-4 sm:grid-cols-2">
                            {(['input', 'output'] as const).map((part) => (
                                <div key={part} className="grid min-w-0 content-start gap-1">
                                    <Block label={part === 'input' ? t('Input') : t('Output')}>{shown[part].text}</Block>
                                    {shown[part].cut && <p className="text-muted-foreground text-xs">{t('Only the start is shown.')}</p>}
                                </div>
                            ))}
                        </div>
                    )}
                </DialogContent>
            </Dialog>
        </section>
    );
}
