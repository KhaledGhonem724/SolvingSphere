import { readable, TextareaField } from '@/components/field';
import { Button } from '@/components/ui/button';
import StaffLayout from '@/layouts/staff-layout';
import { Link, router, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';
import { type Task } from './Index';

interface ShowProps {
    task: Task;
    isManager: boolean;
    isAssignee: boolean;
    canAccept: boolean;
}

export default function TaskShow({ task, isManager, isAssignee, canAccept }: ShowProps) {
    const url = `/staff/tasks/${task.id}`;
    const note = useForm({ admin_note: task.admin_note ?? '' });
    const setStatus = (status: string) => router.post(`${url}/update-status/${status}`);

    const saveNote = (e: FormEvent) => {
        e.preventDefault();
        note.post(`${url}/add-note`, { preserveScroll: true });
    };

    return (
        <StaffLayout
            title={task.title || `Task #${task.id}`}
            parent={isManager ? { title: 'Tasks', href: '/staff/tasks' } : undefined}
            actions={
                <>
                    {canAccept && <Button onClick={() => setStatus('assigned')}>Take this task</Button>}
                    {isAssignee && task.status === 'assigned' && (
                        <>
                            <Button onClick={() => setStatus('solved')}>Mark as solved</Button>
                            <Button variant="outline" onClick={() => setStatus('dismissed')}>
                                Could not complete
                            </Button>
                            <Button variant="outline" onClick={() => setStatus('refused')}>
                                Decline
                            </Button>
                        </>
                    )}
                    {isManager && (
                        <>
                            <Button asChild variant="outline">
                                <Link href={`${url}/edit`}>Edit</Link>
                            </Button>
                            <Button variant="destructive" onClick={() => confirm('Delete this task?') && router.delete(`${url}/delete`)}>
                                Delete
                            </Button>
                        </>
                    )}
                </>
            }
        >
            <dl className="[&_dt]:text-muted-foreground grid gap-4 rounded-lg border p-4 text-sm sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <dt>Status</dt>
                    <dd>{readable(task.status)}</dd>
                </div>
                <div>
                    <dt>Type</dt>
                    <dd>{readable(task.type)}</dd>
                </div>
                <div>
                    <dt>Authority</dt>
                    <dd>{task.authority && readable(task.authority.name)}</dd>
                </div>
                <div>
                    <dt>Assignee</dt>
                    <dd>{task.assignee_id ?? 'Nobody'}</dd>
                </div>
                <div>
                    <dt>Created</dt>
                    <dd>{new Date(task.created_at).toLocaleString()}</dd>
                </div>
            </dl>
            {task.report_id && isManager && (
                <Link href={`/staff/reports/${task.report_id}`} className="text-sm underline">
                    Open the original report
                </Link>
            )}
            {(
                [
                    ['User message', task.user_note],
                    ['Manager note', task.manager_note],
                    ['Admin note', isAssignee ? null : task.admin_note],
                ] as const
            ).map(
                ([label, text]) =>
                    text && (
                        <section key={label}>
                            <h2 className="mb-2 font-semibold">{label}</h2>
                            <p dir="auto" className="rounded-lg border p-4 text-sm break-words whitespace-pre-wrap">
                                {text}
                            </p>
                        </section>
                    ),
            )}
            {isAssignee && (
                <form onSubmit={saveNote} className="grid max-w-3xl gap-3">
                    <TextareaField
                        label="Your note"
                        value={note.data.admin_note}
                        onChange={(e) => note.setData('admin_note', e.target.value)}
                        error={note.errors.admin_note}
                        required
                    />
                    <Button type="submit" variant="outline" disabled={note.processing} className="justify-self-start">
                        Save note
                    </Button>
                </form>
            )}
        </StaffLayout>
    );
}
