import { AnnouncementList, type Announcement } from '@/components/announcement-list';
import { readable } from '@/components/field';
import StaffLayout, { DataTable } from '@/layouts/staff-layout';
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
                        {task.title || `Task #${task.id}`}
                    </Link>
                </td>
                <td>{readable(task.type)}</td>
                <td>{task.authority && readable(task.authority.name)}</td>
                <td>{new Date(task.created_at).toLocaleDateString()}</td>
            </tr>
        ));
    const columns = ['Task', 'Type', 'Authority', 'Created'];

    return (
        <StaffLayout title="Overview">
            <section className="space-y-3">
                <h2 className="text-lg font-semibold">My tasks</h2>
                <DataTable columns={columns} empty="You have no open tasks.">
                    {rows(myTasks)}
                </DataTable>
            </section>
            <section className="space-y-3">
                <h2 className="text-lg font-semibold">Tasks you can take</h2>
                <DataTable columns={columns} empty="No task is waiting for someone with your authorities.">
                    {rows(openTasks)}
                </DataTable>
            </section>
            {announcements.length > 0 && (
                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">Announcements for admins</h2>
                    <AnnouncementList announcements={announcements} />
                </section>
            )}
        </StaffLayout>
    );
}
