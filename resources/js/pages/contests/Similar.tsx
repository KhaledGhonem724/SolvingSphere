import { Balloon, letterOf } from '@/components/community';
import { type Contest } from '@/components/contest';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import ContestLayout from '@/layouts/contest-layout';
import { t } from '@/lib/i18n';
import { LANGUAGES } from '@/lib/problems';
import { Link } from '@inertiajs/react';

interface Solution {
    id: number;
    name: string;
    community: string | null;
    by: string;
    minutes: number;
    language: string;
    voided: boolean;
}

interface SimilarProps {
    contest: Contest;
    pairs: Array<{ problem: number; score: number; same: boolean; solutions: [Solution, Solution] }>;
    /** Percent from which a pair is here */
    from: number;
}

/** For those who run the contest. */
export default function Similar({ contest, pairs, from }: SimilarProps) {
    return (
        <ContestLayout contest={contest} title={t('Similar solutions')} updates={['pairs']} every={60}>
            <div className="grid grid-cols-1 gap-4 p-4">
                <p className="text-muted-foreground max-w-prose text-sm">
                    {t(
                        'Accepted solutions of different sides that share {n}% or more, also when the names were changed. Easy problems are often solved in the same way, so this is only where to look: read both before you decide.',
                        { n: from },
                    )}
                </p>
                {pairs.length === 0 ? (
                    <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">{t('No two solutions look alike.')}</p>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {pairs.map(({ problem, score, same, solutions }) => (
                            <li key={solutions.map((one) => one.id).join()} className="flex flex-wrap items-center gap-x-5 gap-y-3 p-4 text-sm">
                                <span className="flex items-center gap-3">
                                    <Balloon index={problem} className="size-8 text-sm" />
                                    <span className="sr-only">{letterOf(problem)}</span>
                                    <span className="w-12 text-lg font-bold tabular-nums">{score}%</span>
                                </span>
                                <span className="grid min-w-0 flex-1 basis-64 gap-1">
                                    {solutions.map((one) => (
                                        <span key={one.id} className="flex flex-wrap items-center gap-x-2">
                                            <bdi className="font-medium break-words">{one.name}</bdi>
                                            <span className="text-muted-foreground">
                                                {one.community && (
                                                    <>
                                                        <bdi>{one.community}</bdi>
                                                        {' · '}
                                                    </>
                                                )}
                                                {t('{n} min', { n: one.minutes })}
                                            </span>
                                            {one.voided && <Badge variant="outline">{t('Does not count')}</Badge>}
                                        </span>
                                    ))}
                                </span>
                                {same && <Badge variant="destructive">{t('The same text')}</Badge>}
                                <span className="text-muted-foreground">{LANGUAGES[solutions[0].language] ?? solutions[0].language}</span>
                                <Button asChild size="sm" variant="outline">
                                    <Link href={`${contest.url}/similar/${solutions[0].id}/${solutions[1].id}`}>{t('Compare')}</Link>
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </ContestLayout>
    );
}
