import CodeEditor from '@/components/code-editor';
import { InputField, SelectField, TextareaField } from '@/components/field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { LANGUAGES } from '@/lib/problems';
import { EXAMPLES, type Program, type ProgramName, SCRIPT_EXAMPLE } from '@/lib/workshop';
import { Plus, Trash2 } from 'lucide-react';
import { type ReactNode } from 'react';
import { type TabProps } from './types';

export function TestsTab({ data, setData, errors, languages, readOnly }: TabProps & { languages: string[]; readOnly: boolean }) {
    const program = (name: ProgramName, title: string, about: string) => (
        <ProgramBox
            title={title}
            about={about}
            name={name}
            value={data.programs[name]}
            onChange={(value) => setData('programs', { ...data.programs, [name]: value })}
            error={errors[`programs.${name}.code`] ?? errors[`programs.${name}.language`]}
            {...{ languages, readOnly }}
        />
    );

    return (
        <div className="grid grid-cols-1 gap-8">
            <Part title={t('Samples')} about={t('Everyone sees these. The main solution writes their output.')}>
                <Inputs name="samples" tests={data.samples} max={5} onChange={(tests) => setData('samples', tests)} {...{ errors, readOnly }} />
            </Part>

            {program(
                'validator',
                t('Validator'),
                t(
                    'It reads one input and prints OK, or what is wrong with it. Every test goes through it, and we also give it broken ones that it must refuse.',
                ),
            )}

            <Part
                title={t('Tests written by hand')}
                about={t('For the cases that you think of: the smallest input, equal values, no answer at all. The rest comes from the script.')}
            >
                <Inputs name="manual" tests={data.manual} max={50} onChange={(tests) => setData('manual', tests)} {...{ errors, readOnly }} />
            </Part>

            {program(
                'generator',
                t('Generator'),
                t('It reads one line of the script and prints one test. The same line must always give the same test, so the seed is in the line.'),
            )}
            <div className="grid grid-cols-1 gap-2">
                <TextareaField
                    label={t('Script')}
                    dir="ltr"
                    spellCheck={false}
                    rows={8}
                    className="[&_textarea]:font-mono"
                    placeholder={SCRIPT_EXAMPLE}
                    value={data.script}
                    onChange={(e) => setData('script', e.target.value)}
                    error={errors.script}
                />
                <p className="text-muted-foreground text-sm">
                    {t('One line for each test. [1..5] makes five tests of one line. A line that starts with # is a note.')}
                </p>
            </div>
            <div className="grid grid-cols-1 gap-2">
                <InputField
                    label={t('Small random tests')}
                    dir="ltr"
                    spellCheck={false}
                    className="[&_input]:font-mono"
                    placeholder="random [100..299] 6"
                    value={data.stress}
                    onChange={(e) => setData('stress', e.target.value)}
                    error={errors.stress}
                />
                <p className="text-muted-foreground text-sm">
                    {t(
                        'One line like those of the script, with small sizes and many seeds. The right solutions must agree on all of them. This finds mistakes that big tests hide.',
                    )}
                </p>
            </div>

            <Part title={t('Checking the answer')}>
                <SelectField
                    label={t('The output must be')}
                    options={[
                        { value: 'lines', label: t('The same, line by line') },
                        { value: 'numbers', label: t('The same words, with numbers up to 0.000001 away') },
                        { value: 'checker', label: t('Whatever my checker says OK to, because there are many right answers') },
                    ]}
                    value={data.compare}
                    onChange={(value) => setData('compare', value)}
                    error={errors.compare}
                    className="max-w-xl"
                />
            </Part>
            {data.compare === 'checker' &&
                program(
                    'checker',
                    t('Checker'),
                    t(
                        'It reads a line with three numbers: how many lines the input, the right answer and the given answer have. Then these lines, in this order. It prints OK, or what is wrong. It must not stop with an error, whatever the given answer is.',
                    ),
                )}
        </div>
    );
}

export function Part({ title, about, children }: { title: string; about?: string; children: ReactNode }) {
    return (
        <section className="grid grid-cols-1 gap-3">
            <div>
                <h2 className="text-lg font-semibold">{title}</h2>
                {about && <p className="text-muted-foreground text-sm">{about}</p>}
            </div>
            {children}
        </section>
    );
}

interface ProgramBoxProps {
    title: string;
    about: string;
    name: ProgramName;
    value: Program | null;
    onChange: (value: Program | null) => void;
    error?: string;
    languages: string[];
    readOnly: boolean;
}

function ProgramBox({ title, about, name, value, onChange, error, languages, readOnly }: ProgramBoxProps) {
    const examples = EXAMPLES[name];
    const first = languages.includes('cpp') ? 'cpp' : 'python';
    const change = (language: string) => {
        // An example that nobody touched goes with the language
        const untouched = value!.code === (examples[value!.language] ?? '');
        onChange({ language, code: untouched ? (examples[language] ?? '') : value!.code });
    };

    return (
        <Part title={title} about={about}>
            {value ? (
                <>
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <SelectField
                            label={t('Language')}
                            options={languages.map((language) => ({ value: language, label: LANGUAGES[language] }))}
                            value={value.language}
                            onChange={change}
                            className="w-44"
                        />
                        {!readOnly && (
                            <Button type="button" variant="ghost" size="sm" onClick={() => confirm(t('Remove this program?')) && onChange(null)}>
                                <Trash2 /> {t('Remove')}
                            </Button>
                        )}
                    </div>
                    <CodeEditor
                        key={value.language}
                        small
                        label={title}
                        language={value.language}
                        value={value.code}
                        onChange={(code) => onChange({ ...value, code })}
                        readOnly={readOnly}
                    />
                </>
            ) : readOnly ? (
                <p className="text-muted-foreground text-sm">{t('Not written yet.')}</p>
            ) : (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="justify-self-start"
                    onClick={() => onChange({ language: first, code: examples[first] })}
                >
                    <Plus /> {t('Start from an example')}
                </Button>
            )}
            <InputError message={error} />
        </Part>
    );
}

interface InputsProps {
    name: 'samples' | 'manual';
    tests: Array<{ input: string }>;
    max: number;
    onChange: (tests: Array<{ input: string }>) => void;
    errors: TabProps['errors'];
    readOnly: boolean;
}

function Inputs({ name, tests, max, onChange, errors, readOnly }: InputsProps) {
    return (
        <>
            {tests.length > 0 && (
                <div className="grid gap-4 sm:grid-cols-2">
                    {tests.map((test, index) => (
                        <div key={index} className="relative">
                            <TextareaField
                                label={t('Input {n}', { n: index + 1 })}
                                dir="ltr"
                                spellCheck={false}
                                rows={4}
                                className="[&_textarea]:font-mono"
                                value={test.input}
                                onChange={(e) => onChange(tests.map((one, i) => (i === index ? { input: e.target.value } : one)))}
                                error={errors[`${name}.${index}.input`]}
                            />
                            {!readOnly && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="absolute end-0 -top-2 size-7"
                                    title={t('Remove')}
                                    aria-label={t('Remove test {n}', { n: index + 1 })}
                                    onClick={() => onChange(tests.filter((_, i) => i !== index))}
                                >
                                    <Trash2 />
                                </Button>
                            )}
                        </div>
                    ))}
                </div>
            )}
            {tests.length === 0 && readOnly && <p className="text-muted-foreground text-sm">{t('Not written yet.')}</p>}
            <InputError message={errors[name]} />
            {!readOnly && tests.length < max && (
                <Button type="button" variant="outline" size="sm" className="justify-self-start" onClick={() => onChange([...tests, { input: '' }])}>
                    <Plus /> {t('Add a test')}
                </Button>
            )}
        </>
    );
}
