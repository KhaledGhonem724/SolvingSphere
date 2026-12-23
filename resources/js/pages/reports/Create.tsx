import { SelectField, TextareaField, readable, toOptions } from '@/components/field';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { Head, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface CreateReportProps {
    reportableType: string | null;
    reportableId: string | null;
    types: string[];
}

export default function CreateReport({ reportableType, reportableId, types }: CreateReportProps) {
    const { data, setData, post, processing, errors } = useForm({
        type: types[0],
        message: '',
        reportable_type: reportableType ?? '',
        reportable_id: reportableId ?? '',
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post('/reports/create');
    };

    return (
        <AppLayout breadcrumbs={[{ title: t('Send a report'), href: '/reports/create' }]}>
            <Head title={t('Send a report')} />
            <form onSubmit={submit} className="grid max-w-2xl gap-5 p-4">
                <div>
                    <h1 className="text-2xl font-bold">{t('Send a report')}</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {reportableType ? `${t('About')}: ${t(readable(reportableType))} #${reportableId}. ` : ''}
                        {t('The staff will review it.')}
                    </p>
                </div>
                <SelectField
                    label={t('Kind of problem')}
                    value={data.type}
                    onChange={(value) => setData('type', value)}
                    options={toOptions(types)}
                    error={errors.type}
                />
                <TextareaField
                    label={t('What is wrong?')}
                    value={data.message}
                    onChange={(e) => setData('message', e.target.value)}
                    maxLength={2000}
                    error={errors.message ?? errors.reportable_type ?? errors.reportable_id}
                />
                <Button type="submit" disabled={processing} className="justify-self-start">
                    {t('Send report')}
                </Button>
            </form>
        </AppLayout>
    );
}
