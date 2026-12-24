import { InputField, SelectField } from '@/components/field';
import MarkdownEditor from '@/components/markdown-editor';
import { TRAINING_STATUSES, type TrainingCard, type TrainingStatus } from '@/components/training';
import { Button } from '@/components/ui/button';
import ManageLayout, { type ManagedCommunity } from '@/layouts/manage-layout';
import { toLocal, toUtc } from '@/lib/dates';
import { formatDate, t } from '@/lib/i18n';
import { router, useForm, usePage } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface TrainingFormProps {
    community: ManagedCommunity;
    training:
        | (TrainingCard & {
              description: string | null;
              coach_id: string | null;
              min_solved: number;
              min_attended: number;
              final_event_id: number | null;
          })
        | null;
    nextLevel: number;
    coaches: Array<{ user_handle: string; name: string }>;
    contests: Array<{ id: number; title: string; starts_at: string }>;
}

export default function TrainingForm({ community, training, nextLevel, coaches, contests }: TrainingFormProps) {
    const url = `/groups/${community.id}/manage/trainings`;
    const myHandle = usePage().props.auth.user.user_handle;
    const { data, setData, transform, post, put, processing, errors } = useForm({
        level: String(training?.level ?? nextLevel),
        title: training?.title ?? '',
        description: training?.description ?? '',
        status: training?.status ?? ('draft' as TrainingStatus),
        coach_id: training ? (training.coach_id ?? '') : coaches.some((coach) => coach.user_handle === myHandle) ? myHandle : '',
        min_solved: String(training?.min_solved ?? 60),
        min_attended: String(training?.min_attended ?? 0),
        final_event_id: String(training?.final_event_id ?? ''),
        weeks: '10',
        opens_at: toLocal(new Date(new Date().setHours(0, 0, 0, 0))),
        session_at: '',
        place: '',
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        transform((form) => ({ ...form, opens_at: toUtc(form.opens_at), session_at: toUtc(form.session_at) }));
        if (training) put(`${url}/${training.id}`, { preserveScroll: true });
        else post(url);
    };

    return (
        <ManageLayout community={community} training={training} title={training ? t('Settings') : t('New level')} section="Training levels">
            <form onSubmit={submit} className="grid w-full max-w-2xl gap-5">
                <div className="grid gap-5 sm:grid-cols-[6rem_minmax(0,1fr)]">
                    <InputField
                        label={t('Level')}
                        type="number"
                        min={0}
                        max={20}
                        value={data.level}
                        onChange={(e) => setData('level', e.target.value)}
                        error={errors.level}
                        required
                    />
                    <InputField
                        label={t('Title')}
                        dir="auto"
                        placeholder={t('For example: Problem solving')}
                        value={data.title}
                        onChange={(e) => setData('title', e.target.value)}
                        error={errors.title}
                        maxLength={150}
                        required
                    />
                </div>
                <div className="grid gap-5 sm:grid-cols-2">
                    <SelectField
                        label={t('Coach')}
                        value={data.coach_id}
                        onChange={(value) => setData('coach_id', value)}
                        error={errors.coach_id}
                        empty={t('Not chosen')}
                        options={coaches.map((coach) => ({ value: coach.user_handle, label: coach.name }))}
                    />
                    <SelectField
                        label={t('Enrollment')}
                        value={data.status}
                        onChange={(value) => setData('status', value as TrainingStatus)}
                        error={errors.status}
                        options={Object.entries(TRAINING_STATUSES).map(([value, label]) => ({ value, label: t(label) }))}
                    />
                </div>

                {!training && (
                    <fieldset className="grid gap-4 rounded-lg border p-4">
                        <legend className="px-1 text-sm font-semibold">{t('The weeks')}</legend>
                        <p className="text-muted-foreground text-sm">
                            {t('They are made at once, seven days apart. You add the topics and problems afterwards, and can change every date.')}
                        </p>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <InputField
                                label={t('Number of weeks')}
                                type="number"
                                min={1}
                                max={30}
                                value={data.weeks}
                                onChange={(e) => setData('weeks', e.target.value)}
                                error={errors.weeks}
                                required
                            />
                            <InputField
                                label={t('The first week opens')}
                                type="datetime-local"
                                value={data.opens_at}
                                onChange={(e) => setData('opens_at', e.target.value)}
                                error={errors.opens_at}
                                required
                            />
                            <InputField
                                label={t('First session (optional)')}
                                type="datetime-local"
                                value={data.session_at}
                                onChange={(e) => setData('session_at', e.target.value)}
                                error={errors.session_at}
                            />
                            <InputField
                                label={t('Place (optional)')}
                                dir="auto"
                                placeholder={t('For example: Lab 3')}
                                value={data.place}
                                onChange={(e) => setData('place', e.target.value)}
                                error={errors.place}
                                maxLength={100}
                            />
                        </div>
                    </fieldset>
                )}

                <fieldset className="grid gap-4 rounded-lg border p-4">
                    <legend className="px-1 text-sm font-semibold">{t('To finish this level')}</legend>
                    <div className="grid gap-5 sm:grid-cols-2">
                        <InputField
                            label={t('Solved of every sheet (%)')}
                            type="number"
                            min={0}
                            max={100}
                            value={data.min_solved}
                            onChange={(e) => setData('min_solved', e.target.value)}
                            error={errors.min_solved}
                            required
                        />
                        <InputField
                            label={t('Sessions attended')}
                            type="number"
                            min={0}
                            max={30}
                            value={data.min_attended}
                            onChange={(e) => setData('min_attended', e.target.value)}
                            error={errors.min_attended}
                            required
                        />
                    </div>
                    <SelectField
                        label={t('Final contest (optional)')}
                        value={data.final_event_id}
                        onChange={(value) => setData('final_event_id', value)}
                        error={errors.final_event_id}
                        empty={t('None')}
                        options={contests.map((contest) => ({ value: contest.id, label: `${contest.title} · ${formatDate(contest.starts_at)}` }))}
                    />
                </fieldset>
                <MarkdownEditor
                    label={t('Description (optional)')}
                    value={data.description}
                    onChange={(value) => setData('description', value)}
                    error={errors.description}
                    rows={4}
                />
                <Button type="submit" disabled={processing} className="justify-self-start">
                    {training ? t('Save changes') : t('Create')}
                </Button>
            </form>

            {training && (
                <section className="grid max-w-2xl justify-items-start gap-3 border-t pt-6">
                    <h2 className="text-lg font-semibold">{t('Delete the level')}</h2>
                    <p className="text-muted-foreground text-sm">
                        {t('Its weeks, attendance and list of students go with it. The solutions of people stay.')}
                    </p>
                    <Button variant="destructive" onClick={() => confirm(t('Delete this level for good?')) && router.delete(`${url}/${training.id}`)}>
                        {t('Delete')}
                    </Button>
                </section>
            )}
        </ManageLayout>
    );
}
