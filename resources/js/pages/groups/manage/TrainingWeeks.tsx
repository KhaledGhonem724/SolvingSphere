import { type Session, type TrainingCard, weekName } from '@/components/training';
import { Button } from '@/components/ui/button';
import ManageLayout, { type ManagedCommunity } from '@/layouts/manage-layout';
import { formatDateTime, t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';

interface WeeksProps {
    community: ManagedCommunity;
    training: TrainingCard;
    students: number;
    weeks: Array<{
        id: number;
        title: string | null;
        opens_at: string;
        isOpen: boolean;
        session: Session | null;
        attendance_at: string | null;
        /** From the day of the session on */
        canMark: boolean;
        problems_count: number;
        attendees_count: number;
    }>;
}

export default function ManageTrainingWeeks({ community, training, students, weeks }: WeeksProps) {
    const url = `/groups/${community.id}/manage/trainings/${training.id}/weeks`;

    return (
        <ManageLayout community={community} training={training} title={t('Weeks and attendance')} section="Training levels">
            {weeks.length === 0 ? (
                <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">{t('This level has no weeks yet.')}</p>
            ) : (
                <ol className="divide-y rounded-lg border">
                    {weeks.map((week, index) => {
                        const name = weekName(index + 1, week.title);

                        return (
                            <li key={week.id} className="flex flex-wrap items-center justify-between gap-3 p-4">
                                <div className="grid min-w-0 flex-1 basis-60 gap-1 text-sm">
                                    <p className="font-medium break-words">{name}</p>
                                    <p className="text-muted-foreground">
                                        {t(week.isOpen ? 'Opened: {date}' : 'Opens: {date}', { date: formatDateTime(week.opens_at) })} ·{' '}
                                        {week.problems_count > 0 ? t('Problems: {n}', { n: week.problems_count }) : t('No problems yet')}
                                    </p>
                                    {week.session && (
                                        <p className="text-muted-foreground">
                                            {t('Session: {date}', { date: formatDateTime(week.session.starts_at) })}
                                            {week.session.place && (
                                                <>
                                                    {' · '}
                                                    <bdi>{week.session.place}</bdi>
                                                </>
                                            )}
                                            {week.attendance_at && ` · ${t('Came: {n}', { n: week.attendees_count })}`}
                                        </p>
                                    )}
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    {week.canMark && students > 0 && (
                                        <Button asChild size="sm" variant={week.attendance_at ? 'outline' : 'default'}>
                                            <Link href={`${url}/${week.id}/attendance`} aria-label={`${t('Attendance')}: ${name}`}>
                                                {week.attendance_at ? t('Attendance') : t('Mark attendance')}
                                            </Link>
                                        </Button>
                                    )}
                                    <Button asChild size="sm" variant="outline">
                                        <Link href={`${url}/${week.id}/edit`} aria-label={`${t('Edit')}: ${name}`}>
                                            {t('Edit')}
                                        </Link>
                                    </Button>
                                </div>
                            </li>
                        );
                    })}
                </ol>
            )}
            <Button asChild variant="outline" className="justify-self-start">
                <Link href={`${url}/create`}>{t('Add a week')}</Link>
            </Button>
        </ManageLayout>
    );
}
