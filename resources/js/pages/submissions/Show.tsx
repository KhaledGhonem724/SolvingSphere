import { Block } from '@/components/arena/attempt-card';
import CodeEditor from '@/components/code-editor';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { router } from '@inertiajs/core';
import { Head, Link, usePage } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { useEffect, useState } from 'react';

interface ShowProps {
    submission: {
        id: number;
        status: 'queued' | 'running' | 'done' | 'error';
        result: string;
        oj_response: string;
        judge_results: Array<{ passed: boolean; output: string; error: string | null; ms: number | null }> | null;
        language: string;
        code: string;
        original_link: string | null;
        created_at: string;
        owner: string;
        hint_status: 'queued' | 'running' | 'done' | 'error' | null;
        hint: string | null;
    };
    problem: { problem_handle: string; title: string; samples: Array<{ input: string; output: string }> };
    isOwner: boolean;
}

const isBusy = (status: string | null) => status === 'queued' || status === 'running';

export default function ShowSubmission({ submission, problem, isOwner }: ShowProps) {
    const { errors } = usePage().props;
    const [asking, setAsking] = useState(false);
    const judging = isBusy(submission.status);
    const hinting = !submission.hint && isBusy(submission.hint_status);

    useEffect(() => {
        if (!judging && !hinting) return;
        const timer = setInterval(() => router.reload({ only: ['submission'] }), 2000);
        return () => clearInterval(timer);
    }, [judging, hinting]);

    const askForHint = () => {
        router.post(
            `/submissions/${submission.id}/ai-hint`,
            {},
            { preserveScroll: true, onStart: () => setAsking(true), onFinish: () => setAsking(false) },
        );
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Submissions', href: '/submissions' },
                { title: `#${submission.id}`, href: `/submissions/${submission.id}` },
            ]}
        >
            <Head title={`Submission #${submission.id}`} />
            <div className="flex flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-bold">
                        <Link href={`/problems/${problem.problem_handle}`} className="hover:underline">
                            {problem.title}
                        </Link>
                    </h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        By {submission.owner} · {submission.language} · {new Date(submission.created_at).toLocaleString()}
                        {submission.original_link && (
                            <>
                                {' · '}
                                <a href={submission.original_link} target="_blank" rel="noopener noreferrer" className="text-blue-600 underline">
                                    Original submission
                                </a>
                            </>
                        )}
                    </p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">Result</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <p role="status" className="text-sm font-medium">
                            {judging ? (
                                <span className="text-muted-foreground flex items-center gap-2">
                                    <LoaderCircle className="h-4 w-4 animate-spin" />
                                    {submission.status === 'queued' ? 'Waiting in the queue' : 'Running the sample tests'}
                                </span>
                            ) : (
                                <span
                                    className={submission.status === 'done' && submission.result === 'succeeded' ? 'text-green-700' : 'text-red-600'}
                                >
                                    {submission.oj_response || submission.result}
                                </span>
                            )}
                        </p>
                        {submission.judge_results?.map(
                            (result, index) =>
                                !result.passed &&
                                problem.samples[index] && (
                                    <div key={index} className="grid gap-3 md:grid-cols-3">
                                        <Block label={`Sample ${index + 1} input`}>{problem.samples[index].input}</Block>
                                        <Block label="Expected">{problem.samples[index].output}</Block>
                                        <Block label="Your program">{result.error ?? (result.output || '(no output)')}</Block>
                                    </div>
                                ),
                        )}
                        {submission.judge_results && submission.result === 'succeeded' && (
                            <p className="text-muted-foreground text-sm">
                                Only the sample tests were checked. Submit on the original site for an official verdict.
                            </p>
                        )}
                    </CardContent>
                </Card>

                {isOwner && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">AI hint</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {submission.hint ? (
                                <p dir="auto" className="text-sm leading-6 whitespace-pre-wrap">
                                    {submission.hint}
                                </p>
                            ) : (
                                <>
                                    <p className="text-muted-foreground text-sm">
                                        The AI reads your code and points to the likely mistake without giving the solution. It can be wrong.
                                    </p>
                                    {(errors.hint || submission.hint_status === 'error') && (
                                        <p role="alert" className="text-sm text-red-600">
                                            {errors.hint ?? 'The hint could not be written. Try again in a moment.'}
                                        </p>
                                    )}
                                    <Button onClick={askForHint} disabled={asking || hinting || judging}>
                                        {hinting && <LoaderCircle className="h-4 w-4 animate-spin" />}
                                        {hinting ? 'Writing the hint' : 'Get a hint'}
                                    </Button>
                                </>
                            )}
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">Code</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {submission.language === 'python' ? (
                            <CodeEditor label="Submitted code" value={submission.code} readOnly />
                        ) : (
                            <Block label={submission.language}>{submission.code}</Block>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
