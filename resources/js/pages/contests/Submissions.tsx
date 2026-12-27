import { Balloon, letterOf } from '@/components/community';
import { type Contest } from '@/components/contest';
import { Pagination } from '@/components/pagination';
import { OutcomeBadge } from '@/components/submission-result';
import { Badge } from '@/components/ui/badge';
import ContestLayout from '@/layouts/contest-layout';
import { t } from '@/lib/i18n';
import { LANGUAGES } from '@/lib/problems';
import { type Paginated } from '@/types';
import { Link } from '@inertiajs/react';

export interface Try {
    id: number;
    status: string;
    result: string;
    oj_response: string | null;
    language: string;
    by: string;
    /** Since the start of the contest */
    minutes: number;
    /** Its place in the contest */
    problem: number;
    /** Those who run the contest said so */
    voided: boolean;
}

interface SubmissionsProps {
    contest: Contest;
    submissions: Paginated<Try>;
}

export default function Submissions({ contest, submissions }: SubmissionsProps) {
    return (
        <ContestLayout contest={contest} title={t('Solutions')} updates={['submissions']} every={15}>
            <div className="grid grid-cols-1 gap-4 p-4">
                {submissions.data.length === 0 ? (
                    <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">{t('Nothing was sent yet.')}</p>
                ) : (
                    <div className="relative overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted">
                                <tr>
                                    {['Time', 'Problem', 'Name', 'Result', 'Language'].map((head) => (
                                        <th key={head} scope="col" className="p-3 text-start font-medium">
                                            {t(head)}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {submissions.data.map((row) => (
                                    <tr key={row.id} className="border-t">
                                        <td className="p-3 whitespace-nowrap tabular-nums">{t('{n} min', { n: row.minutes })}</td>
                                        <td className="p-3">
                                            <span className="flex items-center gap-2">
                                                <Balloon index={row.problem} className="size-6" />
                                                <span className="sr-only">{letterOf(row.problem)}</span>
                                                <bdi className="hidden sm:inline">{contest.problems[row.problem]?.title}</bdi>
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            <bdi>{row.by}</bdi>
                                        </td>
                                        <td className="p-3">
                                            <Link
                                                href={`/submissions/${row.id}`}
                                                className="inline-flex flex-wrap items-center gap-2 hover:underline"
                                            >
                                                <OutcomeBadge submission={row} />
                                                {row.status === 'done' && row.oj_response && <span>{t(row.oj_response)}</span>}
                                            </Link>
                                            {row.voided && (
                                                <Badge variant="outline" className="ms-2">
                                                    {t('Does not count')}
                                                </Badge>
                                            )}
                                        </td>
                                        <td className="p-3">{LANGUAGES[row.language] ?? row.language}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination page={submissions} />
            </div>
        </ContestLayout>
    );
}
