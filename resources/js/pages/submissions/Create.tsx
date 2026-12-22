import { Block } from '@/components/arena/attempt-card';
import CodeEditor from '@/components/code-editor';
import InputError from '@/components/input-error';
import ProblemHandleInput from '@/components/problem-handle-input';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, useForm } from '@inertiajs/react';
import { Send } from 'lucide-react';
import { type FormEvent } from 'react';

interface CreateSubmissionProps {
    problemHandle?: string;
    problem?: { title: string; samples: Array<{ input: string; output: string }> };
}

export default function CreateSubmission({ problemHandle = '', problem }: CreateSubmissionProps) {
    const { data, setData, post, processing, errors } = useForm({
        problem_handle: problemHandle,
        code: '',
        language: 'python',
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post('/submissions/create');
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Submissions', href: '/submissions' },
                { title: 'Submit Solution', href: '/submissions/create' },
            ]}
        >
            <Head title="Submit Solution" />
            <div className="flex flex-col gap-6 p-4">
                <div>
                    <h1 className="text-2xl font-bold">{problem ? problem.title : 'Submit Solution'}</h1>
                    <p className="text-muted-foreground mt-2 text-sm">
                        Python only, with the standard library. Your code runs here on the problem's sample tests. This is not HackerEarth's official
                        verdict.
                    </p>
                    {problem && (
                        <Link href={`/problems/${problemHandle}`} className="text-sm underline">
                            Read the problem
                        </Link>
                    )}
                </div>

                <div className="grid items-start gap-6 lg:grid-cols-3">
                    <form onSubmit={submit} className={`grid min-w-0 gap-4 ${problem ? 'lg:col-span-2' : 'lg:col-span-3'}`}>
                        {!problem && <ProblemHandleInput value={data.problem_handle} onChange={(value) => setData('problem_handle', value)} />}
                        <InputError message={errors.problem_handle} />
                        <CodeEditor label="Your Python solution" value={data.code} onChange={(code) => setData('code', code)} />
                        <InputError message={errors.code ?? errors.language} />
                        <Button type="submit" disabled={processing || !data.problem_handle || !data.code.trim()} className="justify-self-start">
                            <Send className="h-4 w-4" />
                            {processing ? 'Submitting' : 'Submit solution'}
                        </Button>
                    </form>

                    {problem && (
                        <aside className="grid min-w-0 gap-4">
                            <h2 className="font-semibold">Sample tests</h2>
                            {problem.samples.length === 0 && (
                                <p className="text-muted-foreground text-sm">This problem has no sample tests, so it cannot be judged here.</p>
                            )}
                            {problem.samples.map((sample, index) => (
                                <div key={index} className="grid gap-2 rounded-lg border p-3">
                                    <Block label={`Input ${index + 1}`}>{sample.input}</Block>
                                    <Block label="Output">{sample.output}</Block>
                                </div>
                            ))}
                        </aside>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
