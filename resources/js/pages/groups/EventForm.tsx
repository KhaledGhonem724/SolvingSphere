import { InputField } from '@/components/field';
import MarkdownEditor from '@/components/markdown-editor';
import { ProblemListField, type SecretProblem } from '@/components/problem-list-field';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { toLocal, toUtc } from '@/lib/dates';
import { t } from '@/lib/i18n';
import { Head, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface EventFormProps {
    /** Null for a contest of the whole site */
    group: { id: number; name: string } | null;
    event: {
        id: number;
        title: string;
        description: string | null;
        starts_at: string;
        ends_at: string;
        problems: string[];
        for_teams: boolean;
        freeze_minutes: number;
        hasTeams: boolean;
    } | null;
    type: 'assignment' | 'contest';
    secret: SecretProblem[];
}

const inHours = (hours: number) => toLocal(new Date(Date.now() + hours * 3600000));

export default function EventForm({ group, event, type, secret }: EventFormProps) {
    const isContest = type === 'contest';
    const title = event ? t('Edit') : isContest ? t('New contest') : t('New assignment');
    const url = group ? `/groups/${group.id}/events` : '/contests';

    const { data, setData, transform, post, put, processing, errors } = useForm({
        title: event?.title ?? '',
        description: event?.description ?? '',
        starts_at: event ? toLocal(new Date(event.starts_at)) : inHours(1),
        ends_at: event ? toLocal(new Date(event.ends_at)) : inHours(isContest ? 3 : 24 * 7),
        problems: event?.problems ?? [],
        for_teams: event?.for_teams ?? false,
        freeze_minutes: String(event?.freeze_minutes ?? 30),
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        transform((form) => ({
            ...form,
            type,
            starts_at: toUtc(form.starts_at),
            ends_at: toUtc(form.ends_at),
        }));
        if (event) put(`${url}/${event.id}`);
        else post(url);
    };

    return (
        <AppLayout
            breadcrumbs={[
                ...(group
                    ? [
                          { title: t('Communities'), href: '/communities' },
                          { title: group.name, href: `/groups/${group.id}?tab=events` },
                      ]
                    : [{ title: t('Contests'), href: '/contests' }]),
                { title, href: event ? `${url}/${event.id}/edit` : `${url}/create${group ? `?type=${type}` : ''}` },
            ]}
        >
            <Head title={title} />
            <form onSubmit={submit} className="grid w-full max-w-2xl gap-5 p-4">
                <div>
                    <h1 className="text-2xl font-bold">{title}</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {!group
                            ? t('Everybody sees this contest and can register for it. The problems are shown when it starts.')
                            : isContest
                              ? t('Members see the problems when it starts. During it there are no AI hints, and nobody can open the code of others.')
                              : t('Members solve these problems before the due date. What they solved earlier counts too.')}
                    </p>
                </div>
                <InputField
                    label={t('Title')}
                    dir="auto"
                    value={data.title}
                    onChange={(e) => setData('title', e.target.value)}
                    error={errors.title}
                    maxLength={150}
                    required
                />
                <div className="grid gap-5 sm:grid-cols-2">
                    {isContest && (
                        <InputField
                            label={t('Start')}
                            type="datetime-local"
                            value={data.starts_at}
                            onChange={(e) => setData('starts_at', e.target.value)}
                            error={errors.starts_at}
                            required
                        />
                    )}
                    <InputField
                        label={isContest ? t('End') : t('Due date')}
                        type="datetime-local"
                        value={data.ends_at}
                        onChange={(e) => setData('ends_at', e.target.value)}
                        error={errors.ends_at}
                        required
                    />
                </div>
                {isContest && (
                    <>
                        <fieldset className="grid gap-2 text-sm" disabled={event?.hasTeams}>
                            <legend className="mb-2 font-medium">{t('Who plays')}</legend>
                            {[false, true].map((teams) => (
                                <label key={String(teams)} className="flex cursor-pointer items-center gap-3">
                                    <input
                                        type="radio"
                                        name="for_teams"
                                        className="accent-primary size-4"
                                        checked={data.for_teams === teams}
                                        onChange={() => setData('for_teams', teams)}
                                    />
                                    {teams ? t('Teams of three') : t('Each on their own')}
                                </label>
                            ))}
                            {event?.hasTeams && (
                                <p className="text-muted-foreground">
                                    {group
                                        ? t('Teams are in this contest already, so this cannot change.')
                                        : t('People registered already, so this cannot change.')}
                                </p>
                            )}
                        </fieldset>
                        <div className="grid gap-1">
                            <InputField
                                label={t('Freeze the scoreboard: minutes before the end')}
                                type="number"
                                min={0}
                                max={600}
                                value={data.freeze_minutes}
                                onChange={(e) => setData('freeze_minutes', e.target.value)}
                                error={errors.freeze_minutes}
                                className="max-w-xs"
                                required
                            />
                            <p className="text-muted-foreground text-xs">
                                {t(
                                    'From then on nobody sees the results of others, until a coach shows them after the contest. Zero means no freeze.',
                                )}
                            </p>
                        </div>
                    </>
                )}
                <ProblemListField
                    value={data.problems}
                    onChange={(problems) => setData('problems', problems)}
                    errors={errors}
                    max={20}
                    secret={secret}
                    here={!group}
                />
                <MarkdownEditor
                    label={t('Notes (optional)')}
                    value={data.description}
                    onChange={(value) => setData('description', value)}
                    error={errors.description}
                    rows={4}
                />
                <Button type="submit" disabled={processing} className="justify-self-start">
                    {event ? t('Save changes') : t('Create')}
                </Button>
            </form>
        </AppLayout>
    );
}
