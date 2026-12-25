import { levelName, MyTrainingCard, type MyTraining, type TrainingCard } from '@/components/training';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDate, t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';

interface IndexProps {
    trainings: MyTraining[];
    finished: Array<TrainingCard & { community: string; finished_at: string }>;
}

export default function MyTrainings({ trainings, finished }: IndexProps) {
    return (
        <AppLayout breadcrumbs={[{ title: t('My training'), href: '/trainings' }]}>
            <Head title={t('My training')} />
            <div className="grid w-full max-w-3xl gap-6 p-4">
                <h1 className="text-2xl font-bold">{t('My training')}</h1>
                {trainings.map((training) => (
                    <MyTrainingCard key={training.id} training={training} showCommunity />
                ))}
                {trainings.length === 0 && (
                    <div className="grid justify-items-center gap-4 rounded-lg border p-6 text-center text-sm">
                        <p className="text-muted-foreground">{t('You are not in a training now. Open a community and choose a level.')}</p>
                        <Button asChild>
                            <Link href="/communities">{t('See the communities')}</Link>
                        </Button>
                    </div>
                )}
                {finished.length > 0 && (
                    <section className="grid gap-3">
                        <h2 className="text-lg font-semibold">{t('Finished')}</h2>
                        <ul className="divide-y rounded-lg border text-sm">
                            {finished.map((training) => (
                                <li key={training.id} className="flex flex-wrap justify-between gap-2 p-4">
                                    <span className="min-w-0 break-words">
                                        <Link href={training.url} className="font-medium hover:underline">
                                            {levelName(training)}
                                        </Link>{' '}
                                        <bdi className="text-muted-foreground">{training.community}</bdi>
                                    </span>
                                    <span className="text-muted-foreground">{formatDate(training.finished_at)}</span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
