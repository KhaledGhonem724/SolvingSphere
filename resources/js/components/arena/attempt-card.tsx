import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Check, LoaderCircle, X } from 'lucide-react';

export interface Sample {
    input: string;
    expected: string;
}

export interface Attempt {
    id: number;
    number: number;
    prompt: string;
    status: 'queued' | 'running' | 'done' | 'error';
    code: string | null;
    passed: number;
    total: number;
    results: Array<{ sample: boolean; passed: boolean; ms: number | null; output: string | null; error: string | null }> | null;
    score_parts: { correctness: number; attempts: number; brevity: number; speed: number } | null;
    score: number | null;
    error: string | null;
    model: string | null;
    model_ms: number | null;
}

const PARTS = [
    ['correctness', 'Correct answers', 60],
    ['attempts', 'Few attempts', 20],
    ['brevity', 'Short prompt', 10],
    ['speed', 'Fast code', 10],
] as const;

export function Block({ label, children }: { label: string; children: string }) {
    return (
        <div className="min-w-0">
            <p className="text-muted-foreground mb-1 text-xs font-medium">{label}</p>
            <pre dir="ltr" className="bg-muted max-h-72 overflow-auto rounded-md p-3 font-mono text-xs">
                {children}
            </pre>
        </div>
    );
}

export default function AttemptCard({ attempt, samples, open }: { attempt: Attempt; samples: Sample[]; open: boolean }) {
    const busy = attempt.status === 'queued' || attempt.status === 'running';
    const hidden = attempt.results?.filter((result) => !result.sample) ?? [];
    // Samples come first, in the same order as the problem's samples
    const failedSample = attempt.results?.findIndex((result) => result.sample && !result.passed) ?? -1;

    return (
        <Card className="gap-3 py-4">
            <CardHeader className="flex flex-row items-center justify-between px-4">
                <CardTitle className="text-base">Attempt {attempt.number}</CardTitle>
                <span className="text-sm font-semibold" role="status">
                    {busy && (
                        <span className="text-muted-foreground flex items-center gap-2 font-normal">
                            <LoaderCircle className="h-4 w-4 animate-spin" />
                            {attempt.status === 'queued' ? 'Waiting in the queue' : attempt.code ? 'Running the tests' : 'The AI is writing code'}
                        </span>
                    )}
                    {attempt.status === 'done' && `${attempt.score} / 100`}
                </span>
            </CardHeader>
            <CardContent className="space-y-4 px-4">
                {attempt.status === 'error' && (
                    <p className="text-sm text-red-600">{attempt.error} This attempt does not count, so you can try again.</p>
                )}

                {attempt.status === 'done' && (
                    <>
                        <p className="text-sm">
                            Passed {attempt.passed} of {attempt.total} tests
                            {hidden.length > 0 && ` (hidden: ${hidden.filter((result) => result.passed).length} of ${hidden.length})`}
                        </p>
                        <div className="flex flex-wrap gap-1">
                            {attempt.results?.map((result, index) => (
                                <span
                                    key={index}
                                    title={`${result.sample ? 'Sample' : 'Hidden'} test ${index + 1}: ${result.passed ? 'passed' : 'failed'}`}
                                    className={`rounded p-1 ${result.passed ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'}`}
                                >
                                    {result.passed ? <Check className="h-3 w-3" /> : <X className="h-3 w-3" />}
                                </span>
                            ))}
                        </div>
                        {attempt.score_parts && (
                            <dl className="text-muted-foreground flex flex-wrap gap-x-4 gap-y-1 text-xs">
                                {PARTS.map(([key, label, max]) => (
                                    <div key={key} className="flex gap-1">
                                        <dt>{label}:</dt>
                                        <dd>
                                            {attempt.score_parts?.[key]}/{max}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        )}
                        {failedSample >= 0 && samples[failedSample] && (
                            <div className="grid gap-3 md:grid-cols-3">
                                <Block label="Failed input">{samples[failedSample].input}</Block>
                                <Block label="Expected">{samples[failedSample].expected}</Block>
                                <Block label="Your program">
                                    {attempt.results?.[failedSample].error ?? (attempt.results?.[failedSample].output || '(no output)')}
                                </Block>
                            </div>
                        )}
                        {failedSample < 0 && attempt.passed < attempt.total && (
                            <p className="text-sm">
                                The samples pass but a hidden test fails. Which rule or special case is missing from your prompt?
                            </p>
                        )}
                    </>
                )}

                <details open={open}>
                    <summary className="cursor-pointer text-sm font-medium">Prompt and code</summary>
                    <div className="mt-3 space-y-3">
                        <p dir="auto" className="text-sm whitespace-pre-wrap">
                            {attempt.prompt}
                        </p>
                        {attempt.code && <Block label={`Written by ${attempt.model}`}>{attempt.code}</Block>}
                    </div>
                </details>
            </CardContent>
        </Card>
    );
}
