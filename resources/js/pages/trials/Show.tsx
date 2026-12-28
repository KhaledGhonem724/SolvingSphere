import { Balloon, letterOf } from '@/components/community';
import InputError from '@/components/input-error';
import { Markdown } from '@/components/markdown';
import { type Trial, TrialHeader, TrialScore } from '@/components/trial';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime, formatLength, t } from '@/lib/i18n';
import { Head, Link, useForm } from '@inertiajs/react';
import { Check, Lock } from 'lucide-react';

/** The first page of a tester. */
export default function ShowTrial({ trial }: { trial: Trial }) {
    const { url, state, problems } = trial;
    const { post, processing, errors } = useForm({});

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Contests'), href: '/contests' },
                { title: `${t('Secret trial')}: ${trial.title}`, href: url },
            ]}
        >
            <Head title={`${t('Secret trial')}: ${trial.title}`} />
            <div className="grid w-full max-w-4xl grid-cols-1 content-start gap-6 p-4">
                <TrialHeader trial={trial} />
                {state === 'waiting' && (
                    <section className="grid gap-4 rounded-lg border p-4">
                        <h2 className="flex items-center gap-2 font-semibold">
                            <Lock className="size-4" aria-hidden /> {t('You try this contest before everybody else')}
                        </h2>
                        <ul className="list-disc space-y-1 ps-5 text-sm">
                            <li>{t('The problems are secret. Show them to nobody, and do not speak about them until the contest starts.')}</li>
                            <li>
                                {t('Your time runs from the moment you start: {time}. It does not stop.', {
                                    time: formatLength(trial.starts_at, trial.contest_ends_at),
                                })}
                            </li>
                            <li>{t('Your solutions are judged as in the contest. They count nowhere, and only you see them.')}</li>
                            <li>{t('Afterwards you cannot play in this contest.')}</li>
                            <li>{t('The trial closes when the contest starts: {time}.', { time: formatDateTime(trial.starts_at) })}</li>
                        </ul>
                        {trial.html && <Markdown html={trial.html} />}
                        <InputError message={(errors as Record<string, string>).start} />
                        <Button
                            className="justify-self-start"
                            disabled={processing}
                            onClick={() => confirm(t('Start now? Your time begins at once.')) && post(`${url}/start`)}
                        >
                            {t('Start the trial')}
                        </Button>
                    </section>
                )}
                {state === 'closed' && (
                    <p className="rounded-lg border p-4 text-sm">
                        {t('The contest started, so the trial is closed. Thank you for your help.')}{' '}
                        <Link href={trial.contest_url} className="font-medium underline underline-offset-4">
                            {t('Open the contest')}
                        </Link>
                    </p>
                )}
                {problems.length > 0 && (
                    <>
                        <p className="text-muted-foreground text-sm">
                            {state === 'over'
                                ? t('You can still read the problems and change your notes until the contest starts.')
                                : t('Write a note on each problem, also on those that you did not solve.')}
                        </p>
                        <ol className="divide-y rounded-lg border">
                            {problems.map((problem, index) => (
                                <li key={problem.problem_handle}>
                                    {problem.here ? (
                                        <Link
                                            href={`${url}/problems/${problem.problem_handle}`}
                                            className="hover:bg-accent flex min-h-14 flex-wrap items-center gap-4 px-4 py-3"
                                        >
                                            <Balloon index={index} full={problem.cell.state === 'solved'} className="size-9 text-sm" />
                                            <span className="sr-only">{letterOf(index)}</span>
                                            <span className="min-w-0 flex-1 font-medium break-words">
                                                <bdi>{problem.title}</bdi>
                                            </span>
                                            {problem.note && (
                                                <span className="text-muted-foreground flex items-center gap-1 text-sm">
                                                    <Check className="size-4" aria-hidden /> {t('Note written')}
                                                </span>
                                            )}
                                            <span className="text-sm">
                                                <TrialScore cell={problem.cell} problem={index} />
                                            </span>
                                        </Link>
                                    ) : (
                                        <p className="flex min-h-14 flex-wrap items-center gap-4 px-4 py-3">
                                            <Balloon index={index} full={false} className="size-9 text-sm" />
                                            <span className="min-w-0 flex-1 break-words">
                                                <bdi>{problem.title}</bdi>
                                            </span>
                                            <span className="text-muted-foreground text-sm">
                                                {t('Judged on another site, so it is not in the trial')}
                                            </span>
                                        </p>
                                    )}
                                </li>
                            ))}
                        </ol>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
