import { type Option, readable, SelectField, toOptions } from '@/components/field';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import StaffLayout, { DataTable } from '@/layouts/staff-layout';
import { formatDate, t } from '@/lib/i18n';
import { type Paginated } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';

export interface TaskOptions {
    statuses: string[];
    types: string[];
    authorities: { id: number; name: string }[];
    admins: { user_handle: string; name: string }[];
}

export interface Task {
    id: number;
    title: string | null;
    type: string;
    status: string;
    user_id: string | null;
    assignee_id: string | null;
    authority_id: number;
    report_id: number | null;
    user_note: string | null;
    manager_note: string | null;
    admin_note: string | null;
    created_at: string;
    assignee?: { user_handle: string; name: string } | null;
    authority?: { id: number; name: string } | null;
}

export const adminOptions = (admins: TaskOptions['admins']): Option[] =>
    admins.map((admin) => ({ value: admin.user_handle, label: `${admin.name} (${admin.user_handle})` }));
export const authorityOptions = (authorities: TaskOptions['authorities']): Option[] =>
    authorities.map((authority) => ({ value: authority.id, label: readable(authority.name) }));

type Filters = { status?: string; type?: string; assignee_id?: string; authority_id?: string };

interface TasksProps extends TaskOptions {
    tasks: Paginated<Task>;
    filters: Filters;
    /** Set when the page shows the tasks of one authority only. */
    authority: string | null;
}

export default function StaffTasks({ tasks, filters, authority, statuses, types, authorities, admins }: TasksProps) {
    const isManager = usePage().props.auth.authorities.includes('manage_tasks');

    const filter = (change: Filters) =>
        router.get('/staff/tasks', Object.fromEntries(Object.entries({ ...filters, ...change }).filter(([, value]) => value)), {
            preserveState: true,
        });

    return (
        <StaffLayout
            title={authority ? t('Tasks: {name}', { name: readable(authority) }) : t('Tasks')}
            actions={
                isManager && (
                    <Button asChild>
                        <Link href="/staff/tasks/create">{t('New task')}</Link>
                    </Button>
                )
            }
        >
            {!authority && (
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <SelectField
                        label={t('Status')}
                        value={filters.status ?? ''}
                        onChange={(status) => filter({ status })}
                        empty={t('All')}
                        options={toOptions(statuses)}
                    />
                    <SelectField
                        label={t('Type')}
                        value={filters.type ?? ''}
                        onChange={(type) => filter({ type })}
                        empty={t('All')}
                        options={toOptions(types)}
                    />
                    <SelectField
                        label={t('Assignee')}
                        value={filters.assignee_id ?? ''}
                        onChange={(assignee_id) => filter({ assignee_id })}
                        empty={t('All')}
                        options={adminOptions(admins)}
                    />
                    <SelectField
                        label={t('Authority')}
                        value={filters.authority_id ?? ''}
                        onChange={(authority_id) => filter({ authority_id })}
                        empty={t('All')}
                        options={authorityOptions(authorities)}
                    />
                </div>
            )}
            <DataTable columns={[t('Task'), t('Type'), t('Authority'), t('Assignee'), t('Status'), t('Created')]} empty={t('No tasks match.')}>
                {tasks.data.map((task) => (
                    <tr key={task.id}>
                        <td>
                            <Link href={`/staff/tasks/${task.id}`} className="font-medium hover:underline">
                                {task.title || t('Task #{id}', { id: task.id })}
                            </Link>
                        </td>
                        <td>{readable(task.type)}</td>
                        <td>{task.authority && readable(task.authority.name)}</td>
                        <td>{task.assignee?.name ?? t('Nobody')}</td>
                        <td>
                            <Badge variant="secondary">{readable(task.status)}</Badge>
                        </td>
                        <td>{formatDate(task.created_at)}</td>
                    </tr>
                ))}
            </DataTable>
            <Pagination page={tasks} />
        </StaffLayout>
    );
}
