import CodeEditor from '@/components/code-editor';
import { Balloon, letterOf } from '@/components/community';
import { type Contest } from '@/components/contest';
import { Markdown } from '@/components/markdown';
import MarkdownEditor from '@/components/markdown-editor';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import ContestLayout from '@/layouts/contest-layout';
import { t } from '@/lib/i18n';
import { LANGUAGES } from '@/lib/problems';
import { Link, useForm } from '@inertiajs/react';
import { Check, Lock, Pencil } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface Explained {
    problem_handle: string;
    title: string;
    html: string;
    /** It is in another contest now */
    isLocked: boolean;
    /** What those who run the contest wrote. Null for the others */
    text: string | null;
    /** The solution of its author */
    main: { language: string; code: string } | null;
    /** Null while results are hidden, or before the end */
    solvers: number | null;
    tried: number | null;
    /** When I solved it */
    mine: 'contest' | 'practice' | null;
}

interface ExplanationsProps {
    contest: Contest;
    /** Without a title: secret until the start */
    problems: Array<Explained | { problem_handle: string; title: null }>;
}

const isKnown = (problem: ExplanationsProps['problems'][number]): problem is Explained => problem.title !== null;

/** After the contest: how each problem is solved, and what is left to practise. */
export default function Explanations({ contest, problems }: ExplanationsProps) {
    const isOver = contest.state === 'ended';
    const solved = problems.filter((problem) => isKnown(problem) && problem.mine).length;

    return (
        <ContestLayout contest={contest} title={t('Explanations and practice')}>
            <div className="grid w-full max-w-4xl grid-cols-1 gap-5 p-4">
                {isOver ? (
                    <section className="grid gap-2 rounded-lg border p-4 text-sm">
                        <h2 className="text-base font-semibold">{t('You solved {n} of {total}', { n: solved, total: problems.length })}</h2>
                        <p className="text-muted-foreground">
                            {solved === problems.length
                                ? t('Nothing is left to practise here. Well done.')
                                : t(
                                      'Solve the others now. It changes nothing in the results. Try first, and open the explanation when you are stuck.',
                                  )}
                        </p>
                        <div className="bg-muted h-2 overflow-hidden rounded-full" aria-hidden>
                            <div className="h-full bg-green-700" style={{ width: `${(100 * solved) / Math.max(1, problems.length)}%` }} />
                        </div>
                    </section>
                ) : (
                    <p className="text-muted-foreground rounded-lg border p-4 text-sm">
                        {t('Only you see this page now. When the contest ends, everybody reads the explanations here.')}
                    </p>
                )}
                {problems.map((problem, index) =>
                    isKnown(problem) ? (
                        <Explanation key={problem.problem_handle} {...{ contest, problem, index, isOver }} />
                    ) : (
                        <p key={problem.problem_handle} className="text-muted-foreground flex items-center gap-4 rounded-lg border p-4 text-sm">
                            <Balloon index={index} full={false} className="size-9 text-sm" />
                            <Lock className="size-4 shrink-0" aria-hidden />
                            {t('A secret problem. Its author writes the explanation in the workshop.')}
                        </p>
                    ),
                )}
            </div>
        </ContestLayout>
    );
}

function Explanation({ contest, problem, index, isOver }: { contest: Contest; problem: Explained; index: number; isOver: boolean }) {
    const [editing, setEditing] = useState(false);

    return (
        <section className="grid grid-cols-1 gap-4 rounded-lg border p-4">
            <header className="flex flex-wrap items-center gap-x-4 gap-y-2">
                <Balloon index={index} full={problem.mine !== null} className="size-9 text-sm" />
                <span className="sr-only">{letterOf(index)}</span>
                <div className="min-w-0 flex-1 basis-40">
                    <h2 className="font-semibold break-words">
                        <bdi>{problem.title}</bdi>
                    </h2>
                    {problem.solvers !== null && (
                        <p className="text-muted-foreground text-sm">
                            {problem.tried
                                ? t('Solved by {n} of {total} who tried', { n: problem.solvers, total: problem.tried })
                                : t('Nobody tried it in the contest')}
                        </p>
                    )}
                </div>
                {problem.mine && (
                    <Badge variant="secondary" className="gap-1">
                        <Check className="size-3.5" aria-hidden />
                        {problem.mine === 'contest' ? t('Solved in the contest') : t('Solved')}
                    </Badge>
                )}
                {isOver && (
                    <Button asChild size="sm" variant={problem.mine ? 'outline' : 'default'}>
                        <Link
                            href={`/problems/${problem.problem_handle}`}
                            aria-label={`${problem.mine ? t('Open') : t('Solve it now')}: ${problem.title}`}
                        >
                            {problem.mine ? t('Open') : t('Solve it now')}
                        </Link>
                    </Button>
                )}
            </header>
            {problem.isLocked ? (
                <p className="text-muted-foreground text-sm">
                    {t('This problem is in another contest now. The explanation comes back when that ends.')}
                </p>
            ) : (
                <>
                    {problem.html ? (
                        // Closed for who still wants to solve it
                        <details open={!isOver || problem.mine === 'contest'} className="group rounded-md border">
                            <summary className="cursor-pointer px-4 py-3 text-sm font-medium">{t('Explanation')}</summary>
                            <div className="border-t p-4">
                                <Markdown html={problem.html} />
                            </div>
                        </details>
                    ) : (
                        <p className="text-muted-foreground text-sm">{t('Nobody wrote an explanation for this problem yet.')}</p>
                    )}
                    {problem.main && (
                        <details className="rounded-md border">
                            <summary className="cursor-pointer px-4 py-3 text-sm font-medium">
                                {t('Solution of the author')} · {LANGUAGES[problem.main.language] ?? problem.main.language}
                            </summary>
                            <div className="border-t p-4">
                                <CodeEditor label={t('Solution of the author')} language={problem.main.language} value={problem.main.code} readOnly />
                            </div>
                        </details>
                    )}
                </>
            )}
            {problem.text !== null &&
                (editing ? (
                    <Write url={`${contest.url}/explanations/${problem.problem_handle}`} text={problem.text} onDone={() => setEditing(false)} />
                ) : (
                    <Button size="sm" variant="ghost" className="justify-self-start" onClick={() => setEditing(true)}>
                        <Pencil /> {problem.text ? t('Change the explanation') : t('Write an explanation for this contest')}
                    </Button>
                ))}
        </section>
    );
}

function Write({ url, text, onDone }: { url: string; text: string; onDone: () => void }) {
    const { data, setData, put, processing, errors } = useForm({ text });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        put(url, { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={submit} className="grid grid-cols-1 gap-3 border-t pt-4">
            <MarkdownEditor label={t('Explanation')} value={data.text} onChange={(value) => setData('text', value)} error={errors.text} rows={8} />
            <p className="text-muted-foreground text-xs">
                {t('It is shown in this contest in place of the explanation of the problem. Leave it empty to show that one.')}
            </p>
            <div className="flex gap-2">
                <Button type="submit" size="sm" disabled={processing}>
                    {t('Save')}
                </Button>
                <Button type="button" size="sm" variant="outline" onClick={onDone}>
                    {t('Cancel')}
                </Button>
            </div>
        </form>
    );
}
