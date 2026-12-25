import { InputField, SelectField, TextareaField, toOptions } from '@/components/field';
import { Button } from '@/components/ui/button';
import StaffLayout from '@/layouts/staff-layout';
import { t } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';
import { adminOptions, authorityOptions, type Task, type TaskOptions } from './Index';

interface FormProps extends TaskOptions {
    task: Task | null;
    /** The report a new task is made from. */
    report: { id: number; user_id: string; type: string; message: string | null } | null;
}

export default function TaskForm({ task, report, statuses, types, authorities, admins }: FormProps) {
    const { data, setData, post, put, processing, errors } = useForm({
        title: task?.title ?? '',
        type: task?.type ?? report?.type ?? types[0],
        status: task?.status ?? 'free',
        authority_id: String(task?.authority_id ?? ''),
        assignee_id: task?.assignee_id ?? '',
        manager_note: task?.manager_note ?? '',
        report_id: report?.id ?? null,
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (task) put(`/staff/tasks/${task.id}/edit`);
        else post('/staff/tasks/create');
    };

    return (
        <StaffLayout
            title={task ? t('Edit task #{id}', { id: task.id }) : report ? t('New task from report #{id}', { id: report.id }) : t('New task')}
            parent={{ title: t('Tasks'), href: '/staff/tasks' }}
        >
            <form onSubmit={submit} className="grid max-w-3xl gap-4 md:grid-cols-2">
                {report && (
                    <blockquote dir="auto" className="rounded-lg border p-4 text-sm break-words whitespace-pre-wrap md:col-span-2">
                        {report.message || t('The report has no message.')}
                    </blockquote>
                )}
                <InputField
                    label={t('Title')}
                    className="md:col-span-2"
                    value={data.title}
                    onChange={(e) => setData('title', e.target.value)}
                    error={errors.title}
                />
                <SelectField
                    label={t('Type')}
                    value={data.type}
                    onChange={(value) => setData('type', value)}
                    options={toOptions(types)}
                    error={errors.type}
                />
                <SelectField
                    label={t('Authority needed')}
                    value={data.authority_id}
                    onChange={(value) => setData('authority_id', value)}
                    empty={t('Choose an authority')}
                    options={authorityOptions(authorities)}
                    error={errors.authority_id}
                    required
                />
                <SelectField
                    label={t('Assignee')}
                    value={data.assignee_id}
                    onChange={(value) => setData('assignee_id', value)}
                    empty={t('Nobody: an admin with this authority can take it')}
                    options={adminOptions(admins)}
                    error={errors.assignee_id}
                />
                {task && (
                    <SelectField
                        label={t('Status')}
                        value={data.status}
                        onChange={(value) => setData('status', value)}
                        options={toOptions(statuses)}
                        error={errors.status}
                    />
                )}
                <TextareaField
                    label={t('Manager note')}
                    className="md:col-span-2"
                    value={data.manager_note}
                    onChange={(e) => setData('manager_note', e.target.value)}
                    error={errors.manager_note}
                />
                <Button type="submit" disabled={processing} className="justify-self-start">
                    {task ? t('Save changes') : t('Create task')}
                </Button>
            </form>
        </StaffLayout>
    );
}
