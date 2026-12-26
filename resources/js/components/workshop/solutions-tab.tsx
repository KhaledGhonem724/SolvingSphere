import CodeEditor from '@/components/code-editor';
import { InputField, SelectField } from '@/components/field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { LANGUAGES } from '@/lib/problems';
import { type Kind, KINDS, type Solution } from '@/lib/workshop';
import { Plus, Trash2 } from 'lucide-react';
import { type TabProps } from './types';

const NAMES: Record<Kind, string> = { main: 'Main', right: 'Another way', slow: 'Slow', wrong: 'Wrong' };

export function SolutionsTab({ data, setData, errors, languages, readOnly }: TabProps & { languages: string[]; readOnly: boolean }) {
    const { solutions } = data;
    const change = (index: number, values: Partial<Solution>) =>
        setData(
            'solutions',
            solutions.map((solution, i) => (i === index ? { ...solution, ...values } : solution)),
        );
    const add = (kind: Kind) => {
        const base = t(NAMES[kind]);
        let name = base;
        for (let n = 2; solutions.some((solution) => solution.name === name); n++) name = `${base} ${n}`;
        const language = solutions[0]?.language ?? (languages.includes('cpp') ? 'cpp' : 'python');
        setData('solutions', [...solutions, { name, kind, language, code: '' }]);
    };
    const hasMain = solutions.some((solution) => solution.kind === 'main');

    return (
        <div className="grid grid-cols-1 gap-6">
            <p className="text-muted-foreground max-w-3xl text-sm">
                {t(
                    'Say what each solution should do, and the check proves it. A problem needs a second right solution, best of another person, and wrong ones with the mistakes that people will make.',
                )}
            </p>
            {solutions.map((solution, index) => (
                <section key={index} className="grid grid-cols-1 gap-3 rounded-lg border p-4">
                    <div className="grid items-start gap-3 sm:grid-cols-[1fr_1fr_10rem_auto]">
                        <InputField
                            label={t('Name')}
                            dir="auto"
                            maxLength={60}
                            value={solution.name}
                            onChange={(e) => change(index, { name: e.target.value })}
                            error={errors[`solutions.${index}.name`]}
                        />
                        <SelectField
                            label={t('What it does')}
                            options={(Object.keys(KINDS) as Kind[])
                                .filter((kind) => kind !== 'main' || !hasMain || solution.kind === 'main')
                                .map((kind) => ({ value: kind, label: t(KINDS[kind].label) }))}
                            value={solution.kind}
                            onChange={(kind) => change(index, { kind: kind as Kind })}
                            error={errors[`solutions.${index}.kind`]}
                        />
                        <SelectField
                            label={t('Language')}
                            options={languages.map((language) => ({ value: language, label: LANGUAGES[language] }))}
                            value={solution.language}
                            onChange={(language) => change(index, { language })}
                            error={errors[`solutions.${index}.language`]}
                        />
                        {!readOnly && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="self-end"
                                title={t('Remove')}
                                aria-label={t('Remove "{name}"', { name: solution.name })}
                                onClick={() =>
                                    (!solution.code || confirm(t('Remove "{name}"?', { name: solution.name }))) &&
                                    setData(
                                        'solutions',
                                        solutions.filter((_, i) => i !== index),
                                    )
                                }
                            >
                                <Trash2 />
                            </Button>
                        )}
                    </div>
                    <p className="text-muted-foreground text-sm">{t(KINDS[solution.kind].about)}</p>
                    <CodeEditor
                        // The editor keeps its language and starts with its text
                        key={`${index}-${solutions.length}-${solution.language}`}
                        small
                        label={solution.name}
                        language={solution.language}
                        value={solution.code}
                        onChange={(code) => change(index, { code })}
                        readOnly={readOnly}
                    />
                    <InputError message={errors[`solutions.${index}.code`]} />
                </section>
            ))}
            {solutions.length === 0 && readOnly && <p className="text-muted-foreground text-sm">{t('Not written yet.')}</p>}
            <InputError message={errors.solutions} />
            {!readOnly && solutions.length < 20 && (
                <div className="flex flex-wrap gap-2">
                    {(Object.keys(KINDS) as Kind[])
                        .filter((kind) => kind !== 'main' || !hasMain)
                        .map((kind) => (
                            <Button key={kind} type="button" variant="outline" size="sm" onClick={() => add(kind)}>
                                <Plus /> {t(KINDS[kind].label)}
                            </Button>
                        ))}
                </div>
            )}
        </div>
    );
}
