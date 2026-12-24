import CodeEditor from '@/components/code-editor';
import { InputField, SelectField, TextareaField } from '@/components/field';
import InputError from '@/components/input-error';
import MarkdownEditor from '@/components/markdown-editor';
import TagInput from '@/components/tag-input';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { isQuiz, LANGUAGES, PROBLEM_TYPES } from '@/lib/problems';
import { Head, router, useForm } from '@inertiajs/react';
import axios from 'axios';
import { LoaderCircle, Plus, Trash2, Upload, WandSparkles } from 'lucide-react';
import { type FormEvent, type ReactNode, useState } from 'react';

type Test = { input: string; output: string };
type Option = { text: string; correct: boolean };

type ProblemForm = {
    type: string;
    title: string;
    statement: string;
    difficulty: string;
    tags: string[];
    explanation: string;
    language: string;
    solution: string;
    starter: string;
    code: string;
    schema: string;
    ordered: boolean;
    compare: string;
    time_limit: string;
    memory_limit: string;
    samples: Test[];
    hidden: Test[];
    options: Option[];
};

type SavedProblem = Omit<ProblemForm, 'difficulty'> & {
    problem_handle: string;
    website: string;
    difficulty: string | null;
    own: boolean;
    canDelete: boolean;
};

const MAX_HIDDEN = 100;

const EMPTY_TEST: Test = { input: '', output: '' };

const NEW: ProblemForm = {
    type: 'code',
    title: '',
    statement: '',
    difficulty: '',
    tags: [],
    explanation: '',
    language: 'python',
    solution: '',
    starter: '',
    code: '',
    schema: '',
    ordered: false,
    compare: 'lines',
    time_limit: '2',
    memory_limit: '256',
    samples: [EMPTY_TEST],
    hidden: [],
    options: [
        { text: '', correct: true },
        { text: '', correct: false },
    ],
};

const ABOUT: Record<string, string> = {
    code: 'People write a program that reads the input and prints the answer.',
    fix: 'People get code with a mistake and repair it.',
    output: 'People read code and write what it prints. The site runs it to know the answer.',
    choice: 'People choose one answer or more. Nobody sees which was right until they solve it.',
    sql: 'People write a query on your tables. Each test has its own rows.',
};

export default function EditProblem({ problem, languages, allTags }: { problem: SavedProblem | null; languages: string[]; allTags: string[] }) {
    const form = useForm<ProblemForm>(problem ? { ...NEW, ...problem, difficulty: problem.difficulty ?? '' } : NEW);
    const { data, setData, processing } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const own = problem?.own ?? true;
    const runs = own && !isQuiz(data.type);
    const url = problem ? `/staff/problems/${problem.problem_handle}` : '/staff/problems';
    const title = problem ? t('Edit problem') : t('Write a problem');

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.submit(problem ? 'put' : 'post', url, {
            preserveScroll: true,
            // The first message can be far from the button
            onError: () => requestAnimationFrame(() => document.querySelector('main form p.text-red-600')?.scrollIntoView({ block: 'center' })),
        });
    };

    const languagePicker = (
        <SelectField
            label={t('Language')}
            options={languages.map((value) => ({ value, label: LANGUAGES[value] }))}
            value={data.language}
            onChange={(value) => setData('language', value)}
            error={errors.language}
            className="max-w-48"
        />
    );
    const codeBox = (field: 'solution' | 'starter' | 'code' | 'schema', label: string, language: string, help?: string) => (
        <div className="grid grid-cols-1 gap-2">
            <p className="text-sm font-medium">{label}</p>
            {help && <p className="text-muted-foreground text-sm">{help}</p>}
            <CodeEditor small language={language} label={label} value={data[field]} onChange={(value) => setData(field, value)} />
            <InputError message={errors[field]} />
            {errors[field] && <Detail text={errors.detail} />}
        </div>
    );

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Problems'), href: '/problems' },
                ...(problem ? [{ title: problem.title, href: `/problems/${problem.problem_handle}` }] : []),
                { title, href: problem ? `${url}/edit` : '/staff/problems/create' },
            ]}
        >
            <Head title={title} />
            <form onSubmit={submit} className="mx-auto grid w-full max-w-4xl grid-cols-1 gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-2xl font-bold">{title}</h1>
                    {problem?.canDelete && (
                        <Button
                            type="button"
                            variant="destructive"
                            size="sm"
                            onClick={() => confirm(t('Delete "{name}"?', { name: problem.title })) && router.delete(url)}
                        >
                            {t('Delete')}
                        </Button>
                    )}
                </div>

                <Section title={t('The problem')}>
                    {problem ? (
                        <p className="text-sm">
                            {t('Type')}: <strong>{t(PROBLEM_TYPES[data.type])}</strong>
                        </p>
                    ) : (
                        <div className="grid gap-2">
                            <SelectField
                                label={t('Type')}
                                options={Object.entries(PROBLEM_TYPES).map(([value, label]) => ({ value, label: t(label) }))}
                                value={data.type}
                                onChange={(value) => setData('type', value)}
                                error={errors.type}
                                className="max-w-72"
                            />
                            <p className="text-muted-foreground text-sm">{t(ABOUT[data.type])}</p>
                        </div>
                    )}
                    {own ? (
                        <>
                            <InputField
                                label={t('Title')}
                                dir="auto"
                                value={data.title}
                                onChange={(e) => setData('title', e.target.value)}
                                error={errors.title}
                                maxLength={150}
                                required
                            />
                            <MarkdownEditor
                                label={isQuiz(data.type) ? t('Question') : t('Statement')}
                                value={data.statement ?? ''}
                                onChange={(value) => setData('statement', value)}
                                error={errors.statement}
                                rows={8}
                            />
                        </>
                    ) : (
                        <p className="text-muted-foreground text-sm">
                            <bdi className="text-foreground font-medium">{problem!.title}</bdi>{' '}
                            {t('This problem comes from {site}, which also judges it. Only its tags, difficulty and explanation can change.', {
                                site: problem!.website,
                            })}
                        </p>
                    )}
                    <SelectField
                        label={t('Difficulty')}
                        empty={t('Unknown')}
                        options={[
                            { value: 'easy', label: t('Easy') },
                            { value: 'medium', label: t('Medium') },
                            { value: 'hard', label: t('Hard') },
                        ]}
                        value={data.difficulty}
                        onChange={(value) => setData('difficulty', value)}
                        error={errors.difficulty}
                        className="max-w-48"
                    />
                    <TagInput value={data.tags} onChange={(tags) => setData('tags', tags)} suggestions={allTags} error={errors.tags} />
                </Section>

                {data.type === 'output' && (
                    <Section title={t('Code')}>
                        {languagePicker}
                        {codeBox('code', t('The code people read'), data.language, t('It gets no input, and must print the same thing every time.'))}
                    </Section>
                )}

                {data.type === 'choice' && (
                    <Section title={t('Options')}>
                        <Options options={data.options} onChange={(options) => setData('options', options)} errors={errors} />
                    </Section>
                )}

                {runs && (
                    <>
                        <Section title={data.type === 'sql' ? t('Tables and solution') : t('Code')}>
                            {data.type !== 'sql' && languagePicker}
                            {data.type === 'sql' &&
                                codeBox('schema', t('Tables'), 'sql', t('CREATE TABLE statements only. The rows go in the tests.'))}
                            {data.type === 'fix' && codeBox('starter', t('The code with the mistake'), data.language)}
                            {codeBox(
                                'solution',
                                t('The right solution'),
                                data.type === 'sql' ? 'sql' : data.language,
                                t('Only staff can see it. It runs on every test when you save.'),
                            )}
                            {data.type === 'sql' && (
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        className="accent-primary size-4"
                                        checked={data.ordered}
                                        onChange={(e) => setData('ordered', e.target.checked)}
                                    />
                                    {t('The rows must be in the same order')}
                                </label>
                            )}
                        </Section>
                        {own && (
                            <Section
                                title={t('Limits')}
                                about={t(
                                    'For each test. The code runs inside a sandbox, so C and C++ get twice this time, Java and Go 3 times, and the other languages 5 times.',
                                )}
                            >
                                <div className="grid gap-4 sm:grid-cols-3">
                                    <InputField
                                        label={t('Time (seconds)')}
                                        type="number"
                                        min={0.5}
                                        max={10}
                                        step={0.5}
                                        value={data.time_limit}
                                        onChange={(e) => setData('time_limit', e.target.value)}
                                        error={errors.time_limit}
                                    />
                                    <InputField
                                        label={t('Memory (MB)')}
                                        type="number"
                                        min={64}
                                        max={512}
                                        step={1}
                                        value={data.memory_limit}
                                        onChange={(e) => setData('memory_limit', e.target.value)}
                                        error={errors.memory_limit}
                                    />
                                </div>
                            </Section>
                        )}
                        {data.type !== 'sql' && (
                            <Section title={t('Checking the answer')}>
                                <SelectField
                                    label={t('The output must be')}
                                    options={[
                                        { value: 'lines', label: t('The same, line by line') },
                                        { value: 'numbers', label: t('The same words, with numbers up to 0.000001 away') },
                                    ]}
                                    value={data.compare}
                                    onChange={(value) => setData('compare', value)}
                                    error={errors.compare}
                                    className="max-w-lg"
                                />
                            </Section>
                        )}
                        <Section title={t('Sample tests')} about={t('Everyone sees these.')}>
                            <Tests name="samples" sql={data.type === 'sql'} tests={data.samples} max={5} {...{ setData, errors }} />
                        </Section>
                        <Section title={t('Hidden tests')} about={t('People only see how many of these they passed.')}>
                            <p className="text-muted-foreground text-sm">
                                {t(
                                    'Good tests cover the smallest input, the largest one, equal values, and one that is too slow for a simple solution.',
                                )}
                            </p>
                            <Tests name="hidden" sql={data.type === 'sql'} tests={data.hidden} max={MAX_HIDDEN} {...{ setData, errors }} />
                            <ManyTests sql={data.type === 'sql'} tests={data.hidden} onChange={(hidden) => setData('hidden', hidden)} />
                        </Section>
                    </>
                )}

                <Section title={t('Explanation')} about={t('People see it after they solve the problem.')}>
                    <MarkdownEditor
                        label={t('Explanation')}
                        value={data.explanation}
                        onChange={(value) => setData('explanation', value)}
                        error={errors.explanation}
                        rows={4}
                    />
                </Section>

                <Button type="submit" disabled={processing} className="justify-self-start">
                    {processing && <LoaderCircle className="animate-spin" />}
                    {processing ? (runs ? t('Running the solution') : t('Saving')) : t('Save')}
                </Button>
            </form>
        </AppLayout>
    );
}

function Section({ title, about, children }: { title: string; about?: string; children: ReactNode }) {
    return (
        <Card className="gap-4">
            <CardHeader>
                <CardTitle>{title}</CardTitle>
                {about && <p className="text-muted-foreground text-sm">{about}</p>}
            </CardHeader>
            <CardContent className="grid min-w-0 grid-cols-1 gap-5">{children}</CardContent>
        </Card>
    );
}

/** What the program itself said. */
function Detail({ text }: { text?: string }) {
    return text ? (
        <pre dir="ltr" className="bg-muted max-h-40 overflow-auto rounded-md p-3 font-mono text-xs">
            {text}
        </pre>
    ) : null;
}

interface TestsProps {
    name: 'samples' | 'hidden';
    sql: boolean;
    tests: Test[];
    max: number;
    setData: (name: 'samples' | 'hidden', tests: Test[]) => void;
    errors: Record<string, string | undefined>;
}

function Tests({ name, sql, tests, max, setData, errors }: TestsProps) {
    const change = (index: number, values: Partial<Test>) =>
        setData(
            name,
            tests.map((test, i) => (i === index ? { ...test, ...values } : test)),
        );

    return (
        <div className="grid gap-5">
            {tests.map((test, index) => {
                const key = `${name}.${index}`;
                return (
                    <fieldset key={index} className="grid gap-2">
                        <div className="flex items-center justify-between gap-2">
                            <legend className="text-sm font-medium">{t('Test {n}', { n: index + 1 })}</legend>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label={t('Remove test {n}', { n: index + 1 })}
                                onClick={() =>
                                    setData(
                                        name,
                                        tests.filter((_, i) => i !== index),
                                    )
                                }
                            >
                                <Trash2 />
                            </Button>
                        </div>
                        {test.input?.length > 2000 || test.output?.length > 2000 ? (
                            <p className="text-muted-foreground text-sm">
                                {t('A big test: {a} characters in, {b} out.', { a: test.input.length, b: test.output?.length ?? 0 })}{' '}
                                <code dir="ltr" className="bg-muted rounded px-1">
                                    {test.input.slice(0, 60)}…
                                </code>
                            </p>
                        ) : (
                            <div className="grid gap-3 sm:grid-cols-2">
                                <TextareaField
                                    label={sql ? t('Rows (INSERT statements)') : t('Input')}
                                    dir="ltr"
                                    spellCheck={false}
                                    rows={4}
                                    className="[&_textarea]:font-mono"
                                    value={test.input ?? ''}
                                    // The output of the old input is wrong for the new one
                                    onChange={(e) => change(index, { input: e.target.value, output: '' })}
                                    error={errors[`${key}.input`]}
                                />
                                <TextareaField
                                    label={t('Output')}
                                    dir="ltr"
                                    spellCheck={false}
                                    rows={4}
                                    className="[&_textarea]:font-mono"
                                    placeholder={t('Leave it empty to fill it from the solution')}
                                    value={test.output ?? ''}
                                    onChange={(e) => change(index, { output: e.target.value })}
                                    error={errors[`${key}.output`]}
                                />
                            </div>
                        )}
                        <InputError message={errors[key]} />
                        {errors[key] && <Detail text={errors.detail} />}
                    </fieldset>
                );
            })}
            <InputError message={errors[name]} />
            <Button
                type="button"
                variant="outline"
                size="sm"
                className="justify-self-start"
                disabled={tests.length >= max}
                onClick={() => setData(name, [...tests, EMPTY_TEST])}
            >
                <Plus />
                {t('Add a test')}
            </Button>
        </div>
    );
}

const GENERATORS: Record<string, string> = {
    python: `import random

n = int(input())  # the number of this test: 1, 2, 3, ...
random.seed(n)
size = [1, 2, 10, 100, 1000, 10000][min(n, 6) - 1]
print(size)
print(*[random.randint(-10**9, 10**9) for _ in range(size)])
`,
    javascript: `const n = Number(readline()); // the number of this test: 1, 2, 3, ...
const size = [1, 2, 10, 100, 1000, 10000][Math.min(n, 6) - 1];
console.log(size);
console.log(Array.from({ length: size }, (_, i) => (i * 7919 * n) % 1000003).join(' '));
`,
};

/** Adds hidden tests without writing each one: from files, or from a program. */
function ManyTests({ sql, tests, onChange }: { sql: boolean; tests: Test[]; onChange: (tests: Test[]) => void }) {
    const [open, setOpen] = useState(false);
    const [language, setLanguage] = useState('python');
    const [code, setCode] = useState(GENERATORS.python);
    const [count, setCount] = useState('10');
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<{ text: string; detail?: string; bad?: boolean } | null>(null);

    const add = (more: Test[]) => {
        const kept = tests.filter((test) => test.input || test.output);
        const fit = more.slice(0, MAX_HIDDEN - kept.length);
        onChange([...kept, ...fit]);
        setMessage({ text: t('Tests added: {n}. They are saved with the problem.', { n: fit.length }), bad: fit.length < more.length });
    };

    /** "3.in" goes with "3.out", "3.ans" or "3.a", and "input3.txt" with "output3.txt" */
    const read = async (files: FileList) => {
        const inputs = new Map<string, string>();
        const outputs = new Map<string, string>();
        for (const file of Array.from(files)) {
            const name = file.name.toLowerCase();
            const isOutput = /\.(out|ans|a)$/.test(name) || name.includes('output');
            const key = name.replace(/\.(in|out|ans|a|txt)$/, '').replace(/input|output/, '');
            (isOutput ? outputs : inputs).set(key, await file.text());
        }
        const names = Array.from(inputs.keys()).sort((a, b) => a.localeCompare(b, 'en', { numeric: true }));
        if (names.length) add(names.map((name) => ({ input: inputs.get(name)!, output: outputs.get(name) ?? '' })));
        else setMessage({ text: t('No input files were found. Name them like 1.in and 1.out.'), bad: true });
    };

    const generate = async () => {
        setBusy(true);
        setMessage(null);
        try {
            const { data } = await axios.post<{ inputs: string[] }>('/staff/problems/generate-tests', {
                language,
                generator: code,
                count: Number(count),
            });
            add(data.inputs.map((input) => ({ input, output: '' })));
        } catch (error) {
            const errors = axios.isAxiosError(error) ? (error.response?.data?.errors as Record<string, string[]> | undefined) : undefined;
            const [text] = Object.entries(errors ?? {}).find(([name]) => name !== 'detail')?.[1] ?? [t('Something went wrong. Try again.')];
            setMessage({ text: t(text), detail: errors?.detail?.[0], bad: true });
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="grid grid-cols-1 gap-3 border-t pt-4">
            <div className="flex flex-wrap gap-2">
                <Button asChild variant="outline" size="sm">
                    <label className="focus-within:ring-ring/50 cursor-pointer focus-within:ring-[3px]">
                        <Upload />
                        {t('Add tests from files')}
                        <input
                            type="file"
                            multiple
                            className="sr-only"
                            accept=".in,.out,.ans,.a,.txt"
                            onChange={(e) => {
                                if (e.target.files?.length) read(e.target.files);
                                e.target.value = '';
                            }}
                        />
                    </label>
                </Button>
                {!sql && (
                    <Button type="button" variant="outline" size="sm" aria-expanded={open} onClick={() => setOpen(!open)}>
                        <WandSparkles />
                        {t('Make tests with code')}
                    </Button>
                )}
            </div>
            {open && (
                <div className="grid grid-cols-1 gap-3 rounded-md border p-3">
                    <p className="text-muted-foreground text-sm">
                        {t(
                            'This code runs once for each test. It reads the number of the test and prints its input. The right solution makes the outputs when you save.',
                        )}
                    </p>
                    <div className="flex flex-wrap items-end gap-3">
                        <SelectField
                            label={t('Language')}
                            options={['python', 'javascript'].map((value) => ({ value, label: LANGUAGES[value] }))}
                            value={language}
                            onChange={(value) => {
                                setLanguage(value);
                                if (code === GENERATORS[language]) setCode(GENERATORS[value]);
                            }}
                            className="w-40"
                        />
                        <InputField
                            label={t('How many tests')}
                            type="number"
                            min={1}
                            max={50}
                            value={count}
                            onChange={(e) => setCount(e.target.value)}
                            className="w-32"
                        />
                    </div>
                    <CodeEditor small language={language} label={t('Code that makes the tests')} value={code} onChange={setCode} />
                    <Button type="button" size="sm" className="justify-self-start" disabled={busy} onClick={generate}>
                        {busy && <LoaderCircle className="animate-spin" />}
                        {busy ? t('Making the tests') : t('Make the tests')}
                    </Button>
                </div>
            )}
            <div role="status" className="grid gap-2 empty:hidden">
                {message && <p className={message.bad ? 'text-destructive text-sm' : 'text-sm'}>{message.text}</p>}
                <Detail text={message?.detail} />
            </div>
        </div>
    );
}

function Options({
    options,
    onChange,
    errors,
}: {
    options: Option[];
    onChange: (options: Option[]) => void;
    errors: Record<string, string | undefined>;
}) {
    const change = (index: number, values: Partial<Option>) =>
        onChange(options.map((option, i) => (i === index ? { ...option, ...values } : option)));

    return (
        <div className="grid gap-4">
            {options.map((option, index) => (
                <div key={index} className="flex flex-wrap items-end gap-3">
                    <InputField
                        label={t('Option {n}', { n: index + 1 })}
                        dir="auto"
                        maxLength={300}
                        className="min-w-52 flex-1"
                        value={option.text}
                        onChange={(e) => change(index, { text: e.target.value })}
                        error={errors[`options.${index}.text`]}
                    />
                    <label className="flex h-9 items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="accent-primary size-4"
                            checked={option.correct}
                            onChange={(e) => change(index, { correct: e.target.checked })}
                        />
                        {t('Right answer')}
                    </label>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        disabled={options.length <= 2}
                        aria-label={t('Remove option {n}', { n: index + 1 })}
                        onClick={() => onChange(options.filter((_, i) => i !== index))}
                    >
                        <Trash2 />
                    </Button>
                </div>
            ))}
            <InputError message={errors.options} />
            <Button
                type="button"
                variant="outline"
                size="sm"
                className="justify-self-start"
                disabled={options.length >= 8}
                onClick={() => onChange([...options, { text: '', correct: false }])}
            >
                <Plus />
                {t('Add an option')}
            </Button>
        </div>
    );
}
