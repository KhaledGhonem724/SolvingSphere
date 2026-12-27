import { letterOf } from '@/components/community';
import { type Contest } from '@/components/contest';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import ContestLayout from '@/layouts/contest-layout';
import { t } from '@/lib/i18n';
import { LANGUAGES } from '@/lib/problems';
import { cn } from '@/lib/utils';
import { Link, router } from '@inertiajs/react';
import { useId } from 'react';

interface Solution {
    id: number;
    language: string;
    code: string;
    name: string;
    by: string;
    community: string | null;
    minutes: number;
    voided: boolean;
    /** Lines that are in the other one too, from 1 */
    shared: number[];
}

interface PairProps {
    contest: Contest;
    place: number;
    solutions: [Solution, Solution];
}

export default function Pair({ contest, place, solutions }: PairProps) {
    return (
        <ContestLayout contest={contest} title={t('Similar solutions')}>
            <div className="grid grid-cols-1 gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="font-semibold">
                        <bdi>
                            {letterOf(place)}. {contest.problems[place]?.title}
                        </bdi>
                    </h2>
                    <Link href={`${contest.url}/similar`} className="text-sm underline underline-offset-4">
                        {t('All similar solutions')}
                    </Link>
                </div>
                <p className="text-muted-foreground text-sm">{t('The marked lines are in both, whatever the names in them are.')}</p>
                <div className="grid grid-cols-1 items-start gap-4 xl:grid-cols-2">
                    {solutions.map((one) => (
                        <Code key={one.id} contest={contest} solution={one} />
                    ))}
                </div>
            </div>
        </ContestLayout>
    );
}

function Code({ contest, solution }: { contest: Contest; solution: Solution }) {
    const id = useId();
    const { voided } = solution;
    const shared = new Set(solution.shared);
    const toggle = () =>
        (voided || confirm(t('This solution will not count in the contest, and its owner is told. Go on?'))) &&
        router.patch(`${contest.url}/submissions/${solution.id}`, { voided: !voided }, { preserveScroll: true });

    return (
        <section aria-labelledby={id} className="min-w-0 rounded-lg border">
            <header className="flex flex-wrap items-center justify-between gap-3 border-b p-4">
                <div className="min-w-0 text-sm">
                    <h3 id={id} className="flex flex-wrap items-center gap-2 text-base font-semibold break-words">
                        <bdi>{solution.name}</bdi>
                        {voided && <Badge variant="outline">{t('Does not count')}</Badge>}
                    </h3>
                    <p className="text-muted-foreground">
                        {[solution.community, solution.by !== solution.name && solution.by].filter(Boolean).map((text) => (
                            <span key={String(text)}>
                                <bdi>{text}</bdi>
                                {' · '}
                            </span>
                        ))}
                        {`${t('{n} min', { n: solution.minutes })} · ${LANGUAGES[solution.language] ?? solution.language}`}
                    </p>
                </div>
                <Button size="sm" variant="outline" onClick={toggle}>
                    {voided ? t('Count it again') : t('Do not count it')}
                </Button>
            </header>
            <ol dir="ltr" className="overflow-x-auto py-2 font-mono text-xs leading-5">
                {solution.code.split(/\r\n|\r|\n/).map((line, index) => (
                    <li key={index} className={cn('flex w-max min-w-full px-3', shared.has(index + 1) && 'bg-amber-200/50 dark:bg-amber-500/25')}>
                        <span className="text-muted-foreground w-8 shrink-0 pe-3 text-end select-none" aria-hidden>
                            {index + 1}
                        </span>
                        <span className="whitespace-pre">{line || ' '}</span>
                    </li>
                ))}
            </ol>
        </section>
    );
}
