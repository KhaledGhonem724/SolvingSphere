import { ROUND, type Round } from '@/components/championship';
import { InputField } from '@/components/field';
import MarkdownEditor from '@/components/markdown-editor';
import { ProblemListField, type SecretProblem } from '@/components/problem-list-field';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { toLocal, toUtc } from '@/lib/dates';
import { t } from '@/lib/i18n';
import { Head, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Fields {
    starts_at: string;
    ends_at: string;
    freeze_minutes: number;
    problems: string[];
}

interface FormProps {
    championship: { id: number; title: string; description: string | null; places: number; wildcards: number; isSettled: boolean } | null;
    rounds: Record<Round, Fields> | null;
    secret: Record<Round, SecretProblem[]>;
}

const DAY = 24;
const inHours = (hours: number) => toLocal(new Date(Date.now() + hours * 3600000));

/** A championship and its two contests in one form. */
export default function ChampionshipForm({ championship, rounds, secret }: FormProps) {
    const title = championship ? t('Edit the championship') : t('New championship');
    const isSettled = championship?.isSettled ?? false;
    const start = (round: Round, hours: number) => ({
        starts_at: rounds ? toLocal(new Date(rounds[round].starts_at)) : inHours(hours),
        ends_at: rounds ? toLocal(new Date(rounds[round].ends_at)) : inHours(hours + 3),
        freeze_minutes: String(rounds?.[round].freeze_minutes ?? 30),
        problems: rounds?.[round].problems ?? [],
    });
    const { data, setData, transform, post, put, processing, errors } = useForm({
        title: championship?.title ?? '',
        description: championship?.description ?? '',
        places: String(championship?.places ?? 2),
        wildcards: String(championship?.wildcards ?? 4),
        qualifier: start('qualifier', 14 * DAY),
        final: start('final', 28 * DAY),
    });
    const all = errors as Record<string, string>;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        const utc = (round: (typeof data)['final']) => ({ ...round, starts_at: toUtc(round.starts_at), ends_at: toUtc(round.ends_at) });
        transform((form) => ({ ...form, qualifier: utc(form.qualifier), final: utc(form.final) }));
        if (championship) put(`/championships/${championship.id}`);
        else post('/championships');
    };

    const part = (round: Round) => {
        const mine = data[round];
        const change = (values: Partial<typeof mine>) => setData(round, { ...mine, ...values });
        // The list of problems knows its errors by "problems"
        const its = Object.fromEntries(
            Object.entries(all)
                .filter(([key]) => key.startsWith(`${round}.`))
                .map(([key, message]) => [key.slice(round.length + 1), message]),
        );

        return (
            <section className="grid gap-5 rounded-lg border p-4">
                <div>
                    <h2 className="text-lg font-semibold">{t(ROUND[round])}</h2>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {round === 'qualifier'
                            ? t('All communities solve the same problems at the same time, and each has its own order.')
                            : t('Only the teams that came through the qualifier. They enter by themselves when its results are shown.')}
                    </p>
                </div>
                <div className="grid gap-5 sm:grid-cols-2">
                    <InputField
                        label={t('Start')}
                        type="datetime-local"
                        value={mine.starts_at}
                        onChange={(e) => change({ starts_at: e.target.value })}
                        error={its.starts_at}
                        required
                    />
                    <InputField
                        label={t('End')}
                        type="datetime-local"
                        value={mine.ends_at}
                        onChange={(e) => change({ ends_at: e.target.value })}
                        error={its.ends_at}
                        required
                    />
                </div>
                <InputField
                    label={t('Freeze the scoreboard: minutes before the end')}
                    type="number"
                    min={0}
                    max={600}
                    value={mine.freeze_minutes}
                    onChange={(e) => change({ freeze_minutes: e.target.value })}
                    error={its.freeze_minutes}
                    className="max-w-xs"
                    required
                />
                <ProblemListField
                    value={mine.problems}
                    onChange={(problems) => change({ problems })}
                    errors={its}
                    max={20}
                    secret={secret[round]}
                    here
                    onlyNew={round === 'final'}
                />
                <p className="text-muted-foreground text-xs">{t('You can save now and add the problems later.')}</p>
            </section>
        );
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Contests'), href: '/contests' },
                ...(championship ? [{ title: championship.title, href: `/championships/${championship.id}` }] : []),
                { title, href: championship ? `/championships/${championship.id}/edit` : '/championships/create' },
            ]}
        >
            <Head title={title} />
            <form onSubmit={submit} className="grid w-full max-w-2xl gap-5 p-4">
                <div>
                    <h1 className="text-2xl font-bold">{title}</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {t('Teams of the communities play a qualifier, and the best of each community meet in the final.')}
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
                <fieldset className="grid gap-5 sm:grid-cols-2" disabled={isSettled}>
                    <InputField
                        label={t('Teams of each community in the final')}
                        type="number"
                        min={1}
                        max={20}
                        value={data.places}
                        onChange={(e) => setData('places', e.target.value)}
                        error={errors.places}
                        required
                    />
                    <InputField
                        label={t('Extra places for the best of the others')}
                        type="number"
                        min={0}
                        max={100}
                        value={data.wildcards}
                        onChange={(e) => setData('wildcards', e.target.value)}
                        error={errors.wildcards}
                        required
                    />
                </fieldset>
                {isSettled ? (
                    <p className="text-muted-foreground text-sm">
                        {t('The teams of the final are chosen already, so the places and the qualifier do not change any more.')}
                    </p>
                ) : (
                    part('qualifier')
                )}
                {part('final')}
                <MarkdownEditor
                    label={t('Notes (optional)')}
                    value={data.description}
                    onChange={(value) => setData('description', value)}
                    error={errors.description}
                    rows={4}
                />
                <Button type="submit" disabled={processing} className="justify-self-start">
                    {championship ? t('Save changes') : t('Create')}
                </Button>
            </form>
        </AppLayout>
    );
}
