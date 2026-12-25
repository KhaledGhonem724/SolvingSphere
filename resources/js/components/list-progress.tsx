import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { type ListedProblem, type ProblemState } from '@/types';
import { Link } from '@inertiajs/react';

interface ListProgressProps {
    problems: ListedProblem[];
    /** Their handles in the order of the page */
    order: string[];
    states: Record<string, ProblemState>;
    /** What it says at the start and at the end */
    startLabel: string;
    doneLabel: string;
}

/** How many of the problems the visitor solved, and the way to go on. */
export function ListProgress({ problems, order, states, startLabel, doneLabel }: ListProgressProps) {
    const total = problems.length;
    const solved = problems.filter((problem) => states[problem.problem_handle] === 'solved').length;
    const handle = order.find((other) => states[other] !== 'solved');
    const next = problems.find((problem) => problem.problem_handle === handle);

    return (
        <section aria-label={t('Your progress')} className="flex flex-wrap items-center justify-between gap-4 rounded-lg border p-4">
            <div className="grid min-w-52 flex-1 gap-2">
                <p className="flex justify-between gap-3 text-sm">
                    <span className="font-medium">{t('Solved: {n} of {total}', { n: solved, total })}</span>
                    <span className="text-muted-foreground tabular-nums">{Math.floor((solved / total) * 100)}%</span>
                </p>
                <div
                    role="progressbar"
                    aria-label={t('Your progress')}
                    aria-valuenow={solved}
                    aria-valuemin={0}
                    aria-valuemax={total}
                    className="bg-muted h-2 overflow-hidden rounded-full"
                >
                    <div className="h-full rounded-full bg-green-600" style={{ width: `${(solved / total) * 100}%` }} />
                </div>
            </div>
            {next ? (
                <div className="flex min-w-0 flex-wrap items-center gap-3">
                    <p className="text-muted-foreground min-w-0 text-sm break-words">
                        <bdi>{next.title}</bdi>
                    </p>
                    <Button asChild>
                        <Link href={`/problems/${next.problem_handle}`}>{solved === 0 ? startLabel : t('Next problem')}</Link>
                    </Button>
                </div>
            ) : (
                <p className="text-sm font-medium text-green-700 dark:text-green-400">{doneLabel}</p>
            )}
        </section>
    );
}
