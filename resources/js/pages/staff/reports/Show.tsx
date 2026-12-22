import { readable } from '@/components/field';
import { Button } from '@/components/ui/button';
import StaffLayout from '@/layouts/staff-layout';
import { Link, router } from '@inertiajs/react';
import { type Report } from './Index';

export default function StaffReport({ report }: { report: Report }) {
    const url = `/staff/reports/${report.id}`;

    return (
        <StaffLayout
            title={`Report #${report.id}`}
            parent={{ title: 'Reports', href: '/staff/reports' }}
            actions={
                <>
                    <Button asChild>
                        <Link href={`${url}/create-task`}>Create task</Link>
                    </Button>
                    {report.status !== 'reviewed' && (
                        <Button variant="outline" onClick={() => router.post(`${url}/mark-reviewed`)}>
                            Mark as reviewed
                        </Button>
                    )}
                    {report.status !== 'ignored' && (
                        <Button variant="outline" onClick={() => router.post(`${url}/mark-ignored`)}>
                            Ignore
                        </Button>
                    )}
                </>
            }
        >
            <dl className="[&_dt]:text-muted-foreground grid gap-4 rounded-lg border p-4 text-sm sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <dt>From</dt>
                    <dd>{report.user_id}</dd>
                </div>
                <div>
                    <dt>Type</dt>
                    <dd>{readable(report.type)}</dd>
                </div>
                <div>
                    <dt>Status</dt>
                    <dd>{readable(report.status)}</dd>
                </div>
                <div>
                    <dt>About</dt>
                    <dd>
                        {report.about?.url ? (
                            <Link href={report.about.url} className="underline">
                                {report.about.label}
                            </Link>
                        ) : (
                            (report.about?.label ?? 'The site')
                        )}
                    </dd>
                </div>
                <div>
                    <dt>Date</dt>
                    <dd>{new Date(report.created_at).toLocaleString()}</dd>
                </div>
            </dl>
            <section>
                <h2 className="mb-2 font-semibold">Message</h2>
                <p dir="auto" className="rounded-lg border p-4 text-sm break-words whitespace-pre-wrap">
                    {report.message || 'No message.'}
                </p>
            </section>
        </StaffLayout>
    );
}
