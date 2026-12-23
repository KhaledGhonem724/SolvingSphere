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
import { LoaderCircle, Plus, Trash2 } from 'lucide-react';
import { type FormEvent, type ReactNode } from 'react';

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

export default function EditProblem({ problem, allTags }: { problem: SavedProblem | null; allTags: string[] }) {
    const form = useForm<ProblemForm>(problem ? { ...NEW, ...problem, difficulty: problem.difficulty ?? '' } : NEW);
    const { data, setData, processing } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const own = problem?.own ?? true;
    const runs = !isQuiz(data.type);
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
            options={['python', 'javascript'].map((value) => ({ value, label: LANGUAGES[value] }))}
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
                            {t('This problem comes from {site}, so only its tests, tags and difficulty can change.', { site: problem!.website })}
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
                        <Section title={t('Sample tests')} about={t('Everyone sees these.')}>
                            <Tests name="samples" sql={data.type === 'sql'} tests={data.samples} max={5} {...{ setData, errors }} />
                        </Section>
                        <Section title={t('Hidden tests')} about={t('People only see how many of these they passed.')}>
                            <Tests name="hidden" sql={data.type === 'sql'} tests={data.hidden} max={30} {...{ setData, errors }} />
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
