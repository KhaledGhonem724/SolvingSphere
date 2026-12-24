import { type Session, SessionLine, type TrainingCard, weekName } from '@/components/training';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import ManageLayout, { type ManagedCommunity } from '@/layouts/manage-layout';
import { formatDateTime, t } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface AttendanceProps {
    community: ManagedCommunity;
    training: TrainingCard;
    week: { id: number; number: number; title: string | null; attendance_at: string | null; session: Session };
    students: Array<{ user_handle: string; name: string; came: boolean; university_number: string | null }>;
}

export default function TrainingAttendance({ community, training, week, students }: AttendanceProps) {
    const { data, setData, put, processing } = useForm({ present: students.filter((student) => student.came).map((student) => student.user_handle) });
    const all = data.present.length === students.length;
    const name = weekName(week.number, week.title);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        put(`/groups/${community.id}/manage/trainings/${training.id}/weeks/${week.id}/attendance`);
    };

    return (
        <ManageLayout community={community} training={training} title={`${t('Attendance')}: ${name}`} section="Training levels">
            <div className="text-muted-foreground grid gap-1 text-sm">
                <SessionLine session={week.session} title={`${training.title}: ${name}`} />
                <p>
                    {week.attendance_at
                        ? t('Last saved: {date}', { date: formatDateTime(week.attendance_at) })
                        : t('Choose who came. Everybody else is marked as absent when you save.')}
                </p>
            </div>
            {students.length === 0 ? (
                <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">{t('Nobody is enrolled yet.')}</p>
            ) : (
                <form onSubmit={submit} className="grid w-full max-w-2xl gap-4">
                    <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                        <p aria-live="polite">{t('Came: {n} of {total}', { n: data.present.length, total: students.length })}</p>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => setData('present', all ? [] : students.map((student) => student.user_handle))}
                        >
                            {all ? t('Nobody') : t('Everybody')}
                        </Button>
                    </div>
                    <ul className="divide-y rounded-lg border">
                        {students.map((student) => (
                            <li key={student.user_handle}>
                                <label className="hover:bg-accent flex cursor-pointer items-center gap-3 p-4 text-sm">
                                    <Checkbox
                                        checked={data.present.includes(student.user_handle)}
                                        onCheckedChange={(on) =>
                                            setData(
                                                'present',
                                                on
                                                    ? [...data.present, student.user_handle]
                                                    : data.present.filter((handle) => handle !== student.user_handle),
                                            )
                                        }
                                    />
                                    <span className="min-w-0 break-words">
                                        <bdi className="font-medium">{student.name}</bdi>{' '}
                                        <bdi className="text-muted-foreground">{student.university_number ?? `@${student.user_handle}`}</bdi>
                                    </span>
                                </label>
                            </li>
                        ))}
                    </ul>
                    <Button type="submit" disabled={processing} className="sticky bottom-4 justify-self-start">
                        {t('Save attendance')}
                    </Button>
                </form>
            )}
        </ManageLayout>
    );
}
