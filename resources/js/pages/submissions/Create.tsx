import { LANGUAGE_HELP } from '@/components/answer-form';
import CodeEditor from '@/components/code-editor';
import { SelectField } from '@/components/field';
import InputError from '@/components/input-error';
import ProblemHandleInput from '@/components/problem-handle-input';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { LANGUAGES } from '@/lib/problems';
import { Head, useForm } from '@inertiajs/react';
import { Send } from 'lucide-react';
import { type FormEvent } from 'react';

/** For any problem. The page of a problem has its own editor. */
export default function CreateSubmission({ languages }: { languages: string[] }) {
    const { data, setData, post, processing, errors } = useForm({ problem_handle: '', code: '', language: 'python' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post('/submissions/create');
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Submissions'), href: '/submissions' },
                { title: t('Submit solution'), href: '/submissions/create' },
            ]}
        >
            <Head title={t('Submit solution')} />
            <form onSubmit={submit} className="grid min-w-0 gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-bold">{t('Submit solution')}</h1>
                    <p className="text-muted-foreground mt-2 text-sm">{t('It runs on the tests of the problem you choose.')}</p>
                </div>
                <ProblemHandleInput value={data.problem_handle} onChange={(value) => setData('problem_handle', value)} />
                <InputError message={errors.problem_handle} />
                <SelectField
                    label={t('Language')}
                    options={languages.map((language) => ({ value: language, label: LANGUAGES[language] }))}
                    value={data.language}
                    onChange={(language) => setData('language', language)}
                    className="max-w-48"
                />
                <CodeEditor language={data.language} label={t('Your solution')} value={data.code} onChange={(code) => setData('code', code)} />
                <p className="text-muted-foreground text-sm">{t(LANGUAGE_HELP[data.language])}</p>
                <InputError message={errors.code ?? errors.language} />
                <Button type="submit" disabled={processing || !data.problem_handle || !data.code.trim()} className="justify-self-start">
                    <Send className="rtl:-scale-x-100" />
                    {processing ? t('Submitting') : t('Submit solution')}
                </Button>
            </form>
        </AppLayout>
    );
}
