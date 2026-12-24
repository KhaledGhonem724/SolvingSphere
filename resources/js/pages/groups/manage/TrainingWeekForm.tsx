import { InputField } from '@/components/field';
import { cleanHandles, ProblemListField } from '@/components/problem-list-field';
import { type TrainingCard, weekName } from '@/components/training';
import { Button } from '@/components/ui/button';
import ManageLayout, { type ManagedCommunity } from '@/layouts/manage-layout';
import { toLocal, toUtc } from '@/lib/dates';
import { t } from '@/lib/i18n';
import { router, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Times {
    opens_at: string;
    session_at: string | null;
    session_minutes: number;
    place: string | null;
}

interface WeekFormProps {
    community: ManagedCommunity;
    training: TrainingCard;
    week:
        | (Times & { id: number; number: number; title: string | null; slides_url: string | null; recording_url: string | null; problems: string[] })
        | null;
    /** The times to start from for a new week */
    after: Times | null;
}

const local = (date?: string | null) => (date ? toLocal(new Date(date)) : '');

export default function TrainingWeekForm({ community, training, week, after }: WeekFormProps) {
    const url = `/groups/${community.id}/manage/trainings/${training.id}/weeks`;
    const times = week ?? after;
    const { data, setData, transform, post, put, processing, errors } = useForm({
        title: week?.title ?? '',
        opens_at: local(times?.opens_at ?? new Date().toISOString()),
        session_at: local(times?.session_at),
        session_minutes: String(times?.session_minutes ?? 120),
        place: times?.place ?? '',
        slides_url: week?.slides_url ?? '',
        recording_url: week?.recording_url ?? '',
        problems: week?.problems.length ? week.problems : [''],
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        transform((form) => ({
            ...form,
            opens_at: toUtc(form.opens_at),
            session_at: toUtc(form.session_at),
            problems: cleanHandles(form.problems),
        }));
        if (week) put(`${url}/${week.id}`);
        else post(url);
    };

    return (
        <ManageLayout
            community={community}
            training={training}
            title={week ? weekName(week.number, week.title) : t('New week')}
            section="Training levels"
        >
            <form onSubmit={submit} className="grid w-full max-w-2xl gap-5">
                <InputField
                    label={t('Topic')}
                    dir="auto"
                    placeholder={t('For example: Binary search')}
                    value={data.title}
                    onChange={(e) => setData('title', e.target.value)}
                    error={errors.title}
                    maxLength={150}
                />
                <InputField
                    label={t('Opens for the students')}
                    type="datetime-local"
                    className="sm:max-w-xs"
                    value={data.opens_at}
                    onChange={(e) => setData('opens_at', e.target.value)}
                    error={errors.opens_at}
                    required
                />
                <ProblemListField value={data.problems} onChange={(problems) => setData('problems', problems)} errors={errors} max={30} />
                <fieldset className="grid gap-4 rounded-lg border p-4">
                    <legend className="px-1 text-sm font-semibold">{t('Session')}</legend>
                    <div className="grid gap-5 sm:grid-cols-2">
                        <InputField
                            label={t('Day and time (empty when there is none)')}
                            type="datetime-local"
                            value={data.session_at}
                            onChange={(e) => setData('session_at', e.target.value)}
                            error={errors.session_at}
                        />
                        <InputField
                            label={t('Length in minutes')}
                            type="number"
                            min={10}
                            max={720}
                            value={data.session_minutes}
                            onChange={(e) => setData('session_minutes', e.target.value)}
                            error={errors.session_minutes}
                        />
                    </div>
                    <InputField
                        label={t('Place (optional)')}
                        dir="auto"
                        placeholder={t('For example: Lab 3')}
                        value={data.place}
                        onChange={(e) => setData('place', e.target.value)}
                        error={errors.place}
                        maxLength={100}
                    />
                    <InputField
                        label={t('Link of the slides (optional)')}
                        type="url"
                        dir="ltr"
                        placeholder="https://"
                        value={data.slides_url}
                        onChange={(e) => setData('slides_url', e.target.value)}
                        error={errors.slides_url}
                        maxLength={500}
                    />
                    <InputField
                        label={t('Link of the recording (optional)')}
                        type="url"
                        dir="ltr"
                        placeholder="https://"
                        value={data.recording_url}
                        onChange={(e) => setData('recording_url', e.target.value)}
                        error={errors.recording_url}
                        maxLength={500}
                    />
                </fieldset>
                <div className="flex flex-wrap gap-2">
                    <Button type="submit" disabled={processing}>
                        {week ? t('Save changes') : t('Add')}
                    </Button>
                    {week && (
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => confirm(t('Delete this week and its attendance?')) && router.delete(`${url}/${week.id}`)}
                        >
                            {t('Delete the week')}
                        </Button>
                    )}
                </div>
            </form>
        </ManageLayout>
    );
}
