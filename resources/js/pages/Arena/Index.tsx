import DifficultyBadge from '@/components/arena/difficulty-badge';
import { Card, CardContent } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';

interface ArenaProblem {
    id: number;
    slug: string;
    title: string;
    difficulty: string;
    attempts_count: number;
    best_score: number | null;
}

export default function ArenaIndex({ problems }: { problems: ArenaProblem[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: t('Prompt Arena'), href: '/arena' }]}>
            <Head title={t('Prompt Arena')} />
            <div className="flex flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-bold">{t('Prompt Arena')}</h1>
                    <p className="text-muted-foreground mt-1 max-w-2xl text-sm">
                        {t(
                            'Solve problems by explaining the solution. The AI writes the code from your prompt alone and never sees the problem, so whatever you leave out, it leaves out too.',
                        )}
                    </p>
                </div>

                {problems.length === 0 && <p className="text-muted-foreground py-8 text-center">{t('No problems yet.')}</p>}

                <ul className="grid gap-3 md:grid-cols-2">
                    {problems.map((problem) => (
                        <li key={problem.id}>
                            <Link href={`/arena/${problem.slug}`} className="block">
                                <Card className="py-4 transition-shadow hover:shadow-md">
                                    <CardContent className="flex items-center justify-between gap-3 px-4">
                                        <div>
                                            <p className="font-medium">{problem.title}</p>
                                            <p className="text-muted-foreground mt-1 text-xs">
                                                {problem.attempts_count === 0
                                                    ? t('Not tried yet')
                                                    : t('Attempts: {n}', { n: problem.attempts_count })}
                                                {problem.best_score !== null && ` · ${t('Best score: {n}', { n: problem.best_score })}`}
                                            </p>
                                        </div>
                                        <DifficultyBadge difficulty={problem.difficulty} />
                                    </CardContent>
                                </Card>
                            </Link>
                        </li>
                    ))}
                </ul>
            </div>
        </AppLayout>
    );
}
