import { InputField } from '@/components/field';
import InputError from '@/components/input-error';
import MarkdownEditor from '@/components/markdown-editor';
import ProblemHandleInput from '@/components/problem-handle-input';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { Head, useForm } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { type FormEvent } from 'react';

interface EventFormProps {
    group: { id: number; name: string };
    event: { id: number; title: string; description: string | null; starts_at: string; ends_at: string; problems: string[] } | null;
    type: 'assignment' | 'contest';
}

const MAX_PROBLEMS = 20;

/** The value a date box needs: local time without a zone. */
const toLocal = (date: Date) => new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
const toUtc = (local: string) => (local ? new Date(local).toISOString() : '');
const inHours = (hours: number) => toLocal(new Date(Date.now() + hours * 3600000));

export default function EventForm({ group, event, type }: EventFormProps) {
    const isContest = type === 'contest';
    const title = event ? t('Edit') : isContest ? t('New contest') : t('New assignment');
    const url = `/groups/${group.id}`;

    const { data, setData, transform, post, put, processing, errors } = useForm({
        title: event?.title ?? '',
        description: event?.description ?? '',
        starts_at: event ? toLocal(new Date(event.starts_at)) : inHours(1),
        ends_at: event ? toLocal(new Date(event.ends_at)) : inHours(isContest ? 3 : 24 * 7),
        problems: event?.problems ?? [''],
    });
    const problemError = Object.entries(errors).find(([key]) => key.startsWith('problems'))?.[1];

    const submit = (e: FormEvent) => {
        e.preventDefault();
        transform((form) => ({
            ...form,
            type,
            starts_at: toUtc(form.starts_at),
            ends_at: toUtc(form.ends_at),
            problems: form.problems.map((handle) => handle.trim()).filter(Boolean),
        }));
        if (event) put(`${url}/events/${event.id}`);
        else post(`${url}/events`);
    };

    const setProblem = (index: number, value: string) =>
        setData(
            'problems',
            data.problems.map((old, i) => (i === index ? value : old)),
        );

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Communities'), href: '/communities' },
                { title: group.name, href: `${url}?tab=events` },
                { title, href: event ? `${url}/events/${event.id}/edit` : `${url}/events/create?type=${type}` },
            ]}
        >
            <Head title={title} />
            <form onSubmit={submit} className="grid w-full max-w-2xl gap-5 p-4">
                <div>
                    <h1 className="text-2xl font-bold">{title}</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {isContest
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
                <fieldset className="grid gap-2">
                    <legend className="mb-2 text-sm font-medium">{t('Problems')}</legend>
                    {data.problems.map((handle, index) => (
                        <div key={index} className="flex items-center gap-2">
                            <span className="text-muted-foreground w-5 text-sm tabular-nums">{index + 1}</span>
                            <ProblemHandleInput value={handle} onChange={(value) => setProblem(index, value)} />
                            {data.problems.length > 1 && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={t('Remove')}
                                    onClick={() =>
                                        setData(
                                            'problems',
                                            data.problems.filter((_, i) => i !== index),
                                        )
                                    }
                                >
                                    <X />
                                </Button>
                            )}
                        </div>
                    ))}
                    <InputError message={problemError} />
                    {data.problems.length < MAX_PROBLEMS && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="justify-self-start"
                            onClick={() => setData('problems', [...data.problems, ''])}
                        >
                            <Plus /> {t('Add a problem')}
                        </Button>
                    )}
                </fieldset>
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
