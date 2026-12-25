import AttemptCard, { Block, type Attempt, type Sample } from '@/components/arena/attempt-card';
import DifficultyBadge from '@/components/arena/difficulty-badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { router } from '@inertiajs/core';
import { Head, useForm } from '@inertiajs/react';
import { useEffect } from 'react';

const MAX_PROMPT = 2000;

interface ShowProps {
    problem: { slug: string; title: string; difficulty: string; statement: string; samples: Sample[] };
    attempts: Attempt[];
    attemptsLeft: number;
}

export default function ArenaShow({ problem, attempts, attemptsLeft }: ShowProps) {
    const { data, setData, post, processing, errors } = useForm({ prompt: attempts[0]?.prompt ?? '' });
    const busy = attempts.some((attempt) => attempt.status === 'queued' || attempt.status === 'running');

    useEffect(() => {
        if (!busy) return;
        const timer = setInterval(() => router.reload({ only: ['attempts', 'attemptsLeft'] }), 2000);
        return () => clearInterval(timer);
    }, [busy]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(`/arena/${problem.slug}/attempts`, { preserveScroll: true });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Prompt Arena'), href: '/arena' },
                { title: problem.title, href: `/arena/${problem.slug}` },
            ]}
        >
            <Head title={`${problem.title} - ${t('Prompt Arena')}`} />
            <div className="grid gap-4 p-4 lg:grid-cols-2">
                <div className="min-w-0 space-y-4">
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <CardTitle>
                                <h1 className="text-xl">{problem.title}</h1>
                            </CardTitle>
                            <DifficultyBadge difficulty={problem.difficulty} />
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p dir="auto" className="text-sm leading-6 whitespace-pre-wrap">
                                {problem.statement}
                            </p>
                            {problem.samples.map((sample, index) => (
                                <div key={index} className="grid gap-3 md:grid-cols-2">
                                    <Block label={t('Sample input {n}', { n: index + 1 })}>{sample.input}</Block>
                                    <Block label={t('Sample output {n}', { n: index + 1 })}>{sample.expected}</Block>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                </div>

                <div className="min-w-0 space-y-4">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">
                                <label htmlFor="prompt">{t('Your prompt')}</label>
                            </CardTitle>
                            <p className="text-muted-foreground text-sm">
                                {t('The AI does not see the problem. Tell it the input format, the steps, the special cases and what to print.')}
                            </p>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submit} className="space-y-3">
                                <Textarea
                                    id="prompt"
                                    dir="auto"
                                    rows={9}
                                    maxLength={MAX_PROMPT}
                                    value={data.prompt}
                                    onChange={(e) => setData('prompt', e.target.value)}
                                    aria-describedby="prompt-help"
                                    aria-invalid={!!errors.prompt}
                                />
                                {errors.prompt && (
                                    <p role="alert" className="text-sm text-red-600 dark:text-red-400">
                                        {t(errors.prompt)}
                                    </p>
                                )}
                                <div className="flex items-center justify-between gap-3">
                                    <p id="prompt-help" className="text-muted-foreground text-xs">
                                        {t('Characters: {n} of {max}', { n: data.prompt.length, max: MAX_PROMPT })} ·{' '}
                                        {t('Attempts left today: {n}', { n: attemptsLeft })}
                                    </p>
                                    <Button type="submit" disabled={processing || busy || attemptsLeft === 0 || data.prompt.trim().length < 10}>
                                        {busy ? t('Running...') : t('Run prompt')}
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>

                    {attempts.map((attempt, index) => (
                        <AttemptCard key={attempt.id} attempt={attempt} samples={problem.samples} open={index === 0} />
                    ))}
                </div>
            </div>
        </AppLayout>
    );
}
