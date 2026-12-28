import { ROUND, type Round } from '@/components/championship';
import { Balloon, letterOf } from '@/components/community';
import { InputField } from '@/components/field';
import InputError from '@/components/input-error';
import { LEVELS, type Note, type Trial, type TrialCell, TrialScore } from '@/components/trial';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime, t } from '@/lib/i18n';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface ManageProps {
    contest: { id: number; title: string; round: Round | null; url: string; state: 'upcoming' | 'running' | 'ended'; starts_at: string };
    /** Without a title when it is secret and not open to me */
    problems: Array<{ problem_handle: string; title: string | null }>;
    trials: Array<{
        id: number;
        user: { user_handle: string; name: string };
        started_at: string | null;
        state: Trial['state'];
        cells: TrialCell[];
        notes: Array<Note | null>;
    }>;
    most: number;
}

const STATE: Record<Trial['state'], string> = { waiting: 'Did not start', running: 'Is trying it now', over: 'Finished', closed: 'Closed' };

export default function ManageTrials({ contest, problems, trials, most }: ManageProps) {
    const url = `/contest-trials/${contest.id}`;
    const { data, setData, post, processing, errors, reset } = useForm({ user: '' });
    const pageErrors = usePage().props.errors as Record<string, string>;
    const invite = (e: FormEvent) => {
        e.preventDefault();
        post(url, { preserveScroll: true, onSuccess: () => reset() });
    };
    const started = trials.filter((trial) => trial.started_at);
    const notes = problems.map((_, index) => started.map((trial) => ({ trial, note: trial.notes[index] })).filter(({ note }) => note));

    return (
        <AppLayout
            breadcrumbs={[
                { title: contest.title, href: contest.url },
                { title: t('Secret trial'), href: url },
            ]}
        >
            <Head title={`${t('Secret trial')}: ${contest.title}`} />
            <div className="grid w-full max-w-5xl grid-cols-1 content-start gap-8 p-4">
                <header>
                    <h1 className="flex flex-wrap items-center gap-3 text-2xl font-bold">
                        {t('Secret trial')}
                        {contest.round && <Badge variant="secondary">{t(ROUND[contest.round])}</Badge>}
                    </h1>
                    <p className="text-muted-foreground mt-1 max-w-prose text-sm">
                        {t(
                            'Testers play the whole contest before it starts, each with a clock of their own. Nobody else sees it. They cannot play in the contest afterwards, so choose people who will not play.',
                        )}
                    </p>
                </header>

                {contest.state === 'upcoming' && (
                    <form onSubmit={invite} className="flex flex-wrap items-start gap-2">
                        <InputField
                            label={t('Username')}
                            dir="ltr"
                            value={data.user}
                            onChange={(e) => setData('user', e.target.value)}
                            error={errors.user}
                            className="min-w-56 flex-1 sm:max-w-xs"
                            required
                        />
                        <Button type="submit" className="mt-[1.375rem]" disabled={processing || !data.user.trim()}>
                            {t('Invite a tester')}
                        </Button>
                    </form>
                )}
                <InputError message={pageErrors.trial} />

                {trials.length === 0 ? (
                    <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">
                        {t('There are no testers yet. Two or three are enough.')}
                    </p>
                ) : (
                    <section className="grid grid-cols-1 gap-3">
                        <h2 className="font-semibold">{t('Testers ({n} of {most})', { n: trials.length, most })}</h2>
                        <div className="relative overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/60">
                                    <tr>
                                        <th scope="col" className="p-3 text-start font-medium">
                                            {t('Name')}
                                        </th>
                                        <th scope="col" className="p-3 text-start font-medium">
                                            {t('State')}
                                        </th>
                                        {problems.map((problem, index) => (
                                            <th
                                                key={problem.problem_handle}
                                                scope="col"
                                                title={problem.title ?? undefined}
                                                className="w-0 border-s p-3 text-center"
                                            >
                                                <Balloon index={index} className="size-6" />
                                                <span className="sr-only">{letterOf(index)}</span>
                                            </th>
                                        ))}
                                        <th className="w-0 p-3" aria-label={t('Actions')} />
                                    </tr>
                                </thead>
                                <tbody>
                                    {trials.map((trial) => (
                                        <tr key={trial.id} className="border-t">
                                            <td className="p-3 font-medium">
                                                <bdi>{trial.user.name}</bdi>
                                                <span className="text-muted-foreground ms-2 font-normal">
                                                    <bdi>@{trial.user.user_handle}</bdi>
                                                </span>
                                            </td>
                                            <td className="p-3 whitespace-nowrap">
                                                {t(STATE[trial.state])}
                                                {trial.started_at && (
                                                    <span className="text-muted-foreground block text-xs">{formatDateTime(trial.started_at)}</span>
                                                )}
                                            </td>
                                            {problems.map((problem, index) => (
                                                <td key={problem.problem_handle} className="border-s p-3 text-center">
                                                    {trial.cells[index] && <TrialScore cell={trial.cells[index]} problem={index} />}
                                                </td>
                                            ))}
                                            <td className="p-3">
                                                {!trial.started_at && (
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        aria-label={t('Take out {name}', { name: trial.user.name })}
                                                        onClick={() => router.delete(`${url}/${trial.id}`, { preserveScroll: true })}
                                                    >
                                                        {t('Take out')}
                                                    </Button>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                )}

                {started.length > 0 && (
                    <section className="grid grid-cols-1 gap-3">
                        <h2 className="font-semibold">{t('What the testers say')}</h2>
                        <ul className="divide-y rounded-lg border">
                            {problems.map((problem, index) => (
                                <li key={problem.problem_handle} className="grid gap-3 p-4">
                                    <p className="flex flex-wrap items-center gap-3">
                                        <Balloon index={index} className="size-7 text-sm" />
                                        <span className="font-medium">
                                            <bdi>{problem.title ?? t('A secret problem')}</bdi>
                                        </span>
                                        {notes[index].length === 0 && <span className="text-muted-foreground text-sm">{t('No notes yet.')}</span>}
                                    </p>
                                    {notes[index].map(({ trial, note }) => (
                                        <TesterNote key={trial.id} name={trial.user.name} note={note!} isHidden={problem.title === null} />
                                    ))}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}

function TesterNote({ name, note, isHidden }: { name: string; note: Note; isHidden: boolean }) {
    return (
        <div className="text-sm">
            <p className="flex flex-wrap items-center gap-2">
                <bdi className="font-medium">{name}</bdi>
                {note.level && <Badge variant="outline">{t(LEVELS[note.level])}</Badge>}
            </p>
            {note.text && (
                <p dir="auto" className="bg-muted mt-1 rounded-md p-3 break-words whitespace-pre-wrap">
                    {note.text}
                </p>
            )}
            {isHidden && (
                <p className="text-muted-foreground mt-1">{t('Only those who prepare this problem read the text of the note, in the workshop.')}</p>
            )}
        </div>
    );
}
