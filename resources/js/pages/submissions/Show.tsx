import { Block } from '@/components/arena/attempt-card';
import CodeEditor from '@/components/code-editor';
import { HintBox, type JudgedSubmission, SubmissionResult, useJudgeUpdates } from '@/components/submission-result';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime, t } from '@/lib/i18n';
import { LANGUAGES } from '@/lib/problems';
import { Head, Link } from '@inertiajs/react';

interface ShowProps {
    submission: JudgedSubmission & { language: string; code: string; original_link: string | null; created_at: string; owner: string };
    problem: { problem_handle: string; title: string; samples: Array<{ input: string; output: string }>; quiz: boolean; own: boolean };
    isOwner: boolean;
    /** Hidden from others while a contest uses the problem, or when it is the answer of a quiz they did not solve */
    locked: boolean;
}

export default function ShowSubmission({ submission, problem, isOwner, locked }: ShowProps) {
    useJudgeUpdates(submission, ['submission']);

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Submissions'), href: '/submissions' },
                { title: `#${submission.id}`, href: `/submissions/${submission.id}` },
            ]}
        >
            <Head title={t('Submission #{id}', { id: submission.id })} />
            <div className="flex flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-bold">
                        <Link href={`/problems/${problem.problem_handle}`} className="hover:underline">
                            <bdi>{problem.title}</bdi>
                        </Link>
                    </h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {t('By {name}', { name: submission.owner })} · {t(LANGUAGES[submission.language] ?? submission.language)} ·{' '}
                        {formatDateTime(submission.created_at)}
                        {submission.original_link && (
                            <>
                                {' · '}
                                <a href={submission.original_link} target="_blank" rel="noopener noreferrer" className="underline">
                                    {t('Original submission')}
                                </a>
                            </>
                        )}
                    </p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">{t('Result')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <SubmissionResult submission={submission} samples={problem.samples} elsewhere={!problem.own} />
                    </CardContent>
                </Card>

                {isOwner && !problem.quiz && submission.code && submission.status !== 'sent' && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">{t('AI hint')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <HintBox submission={submission} />
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">{problem.quiz ? t('Answer') : t('Code')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {locked ? (
                            <p className="text-muted-foreground text-sm">
                                {problem.quiz
                                    ? t('Solve this problem first to see the answers of others.')
                                    : t('The code is hidden until the contest of your community ends.')}
                            </p>
                        ) : !submission.code ? (
                            <p className="text-muted-foreground text-sm">{t('The code of this solution is on the other site.')}</p>
                        ) : submission.language !== 'text' ? (
                            <CodeEditor language={submission.language} label={t('Submitted code')} value={submission.code} readOnly />
                        ) : (
                            <Block label={t(LANGUAGES[submission.language] ?? submission.language)}>{submission.code}</Block>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
