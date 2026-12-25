import { levelName, TRAINING_STATUSES, type TrainingCard } from '@/components/training';
import { Button } from '@/components/ui/button';
import ManageLayout, { type ManagedCommunity } from '@/layouts/manage-layout';
import { t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';

interface TrainingsProps {
    community: ManagedCommunity;
    trainings: Array<TrainingCard & { coach: string | null; weeks_count: number; students_count: number }>;
}

export default function ManageTrainings({ community, trainings }: TrainingsProps) {
    const url = `/groups/${community.id}/manage/trainings`;

    return (
        <ManageLayout community={community} title={t('Training levels')}>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-muted-foreground max-w-prose text-sm">
                    {t('A level is a number of weeks. Each week has a sheet of problems and may have a session.')}
                </p>
                <Button asChild>
                    <Link href={`${url}/create`}>{t('New level')}</Link>
                </Button>
            </div>
            {trainings.length === 0 ? (
                <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">{t('There are no levels yet.')}</p>
            ) : (
                <ul className="divide-y rounded-lg border">
                    {trainings.map((training) => (
                        <li key={training.id}>
                            <Link href={`${url}/${training.id}`} className="hover:bg-accent grid gap-1 p-4">
                                <span className="font-medium break-words">{levelName(training)}</span>
                                <span className="text-muted-foreground text-sm">
                                    {t(TRAINING_STATUSES[training.status])} · {t('Weeks: {n}', { n: training.weeks_count })} ·{' '}
                                    {t('Students: {n}', { n: training.students_count })}
                                    {training.coach && (
                                        <>
                                            {' · '}
                                            {t('Coach: {name}', { name: training.coach })}
                                        </>
                                    )}
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </ManageLayout>
    );
}
