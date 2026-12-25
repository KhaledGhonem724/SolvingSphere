import { AnnouncementList, type Announcement } from '@/components/announcement-list';
import { readable } from '@/components/field';
import StaffLayout, { DataTable } from '@/layouts/staff-layout';
import { formatDate, t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';

interface Task {
    id: number;
    title: string | null;
    type: string;
    created_at: string;
    authority: { id: number; name: string } | null;
}

export default function StaffHome({ announcements, myTasks, openTasks }: { announcements: Announcement[]; myTasks: Task[]; openTasks: Task[] }) {
    const rows = (tasks: Task[]) =>
        tasks.map((task) => (
            <tr key={task.id}>
                <td>
                    <Link href={`/staff/tasks/${task.id}`} className="font-medium hover:underline">
                        {task.title || t('Task #{id}', { id: task.id })}
                    </Link>
                </td>
                <td>{readable(task.type)}</td>
                <td>{task.authority && readable(task.authority.name)}</td>
                <td>{formatDate(task.created_at)}</td>
            </tr>
        ));
    const columns = [t('Task'), t('Type'), t('Authority'), t('Created')];

    return (
        <StaffLayout title={t('Overview')}>
            <section className="space-y-3">
                <h2 className="text-lg font-semibold">{t('My tasks')}</h2>
                <DataTable columns={columns} empty={t('You have no open tasks.')}>
                    {rows(myTasks)}
                </DataTable>
            </section>
            <section className="space-y-3">
                <h2 className="text-lg font-semibold">{t('Tasks you can take')}</h2>
                <DataTable columns={columns} empty={t('No task is waiting for someone with your authorities.')}>
                    {rows(openTasks)}
                </DataTable>
            </section>
            {announcements.length > 0 && (
                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">{t('Announcements for admins')}</h2>
                    <AnnouncementList announcements={announcements} />
                </section>
            )}
        </StaffLayout>
    );
}
