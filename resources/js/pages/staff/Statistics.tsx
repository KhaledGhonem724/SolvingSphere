import { DailyBars } from '@/components/daily-bars';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import StaffLayout, { DataTable } from '@/layouts/staff-layout';
import { t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';

interface Activity {
    total: number;
    judged: number;
    passed: number;
    days: { date: string; count: number }[];
}

interface StatisticsProps {
    totals: Record<string, number>;
    submissions: Activity;
    attempts: Activity;
    topProblems: { id: number; problem_handle: string; title: string; submissions_count: number; passed_count: number }[];
}

export default function Statistics({ totals, submissions, attempts, topProblems }: StatisticsProps) {
    return (
        <StaffLayout title={t('Statistics')}>
            <dl className="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
                {Object.entries(totals).map(([label, value]) => (
                    <div key={label} className="flex flex-col justify-between gap-2 rounded-lg border p-4">
                        <dt className="text-muted-foreground text-sm">{t(label)}</dt>
                        <dd className="text-2xl font-semibold">{value.toLocaleString()}</dd>
                    </div>
                ))}
            </dl>
            <div className="grid gap-6 lg:grid-cols-2">
                <ActivityCard title={t('Code submissions')} activity={submissions} />
                <ActivityCard title={t('Prompt Arena attempts')} activity={attempts} />
            </div>
            <section className="space-y-3">
                <h2 className="text-lg font-semibold">{t('Most submitted problems')}</h2>
                <DataTable columns={[t('Problem'), t('Submissions'), t('Passed')]} empty={t('Nobody has submitted code yet.')}>
                    {topProblems.map((problem) => (
                        <tr key={problem.id}>
                            <td>
                                <Link href={`/problems/${problem.problem_handle}`} className="hover:underline">
                                    {problem.title}
                                </Link>
                            </td>
                            <td>{problem.submissions_count}</td>
                            <td>{problem.passed_count}</td>
                        </tr>
                    ))}
                </DataTable>
            </section>
        </StaffLayout>
    );
}

function ActivityCard({ title, activity }: { title: string; activity: Activity }) {
    const rate =
        activity.judged > 0
            ? t('{n}% of the judged ones passed', { n: Math.round((activity.passed / activity.judged) * 100) })
            : t('none judged yet');

    return (
        <Card>
            <CardHeader>
                <CardTitle>{title}</CardTitle>
                <p className="text-sm">
                    <span className="text-2xl font-semibold">{activity.total.toLocaleString()}</span> · {rate}
                </p>
            </CardHeader>
            <CardContent>
                <DailyBars title={t('Per day, last 14 days')} days={activity.days} />
            </CardContent>
        </Card>
    );
}
