import { readable } from '@/components/field';
import { Button } from '@/components/ui/button';
import StaffLayout from '@/layouts/staff-layout';
import { formatDateTime, t } from '@/lib/i18n';
import { Link, router } from '@inertiajs/react';
import { type Report } from './Index';

export default function StaffReport({ report }: { report: Report }) {
    const url = `/staff/reports/${report.id}`;

    return (
        <StaffLayout
            title={t('Report #{id}', { id: report.id })}
            parent={{ title: t('Reports'), href: '/staff/reports' }}
            actions={
                <>
                    <Button asChild>
                        <Link href={`${url}/create-task`}>{t('Create task')}</Link>
                    </Button>
                    {report.status !== 'reviewed' && (
                        <Button variant="outline" onClick={() => router.post(`${url}/mark-reviewed`)}>
                            {t('Mark as reviewed')}
                        </Button>
                    )}
                    {report.status !== 'ignored' && (
                        <Button variant="outline" onClick={() => router.post(`${url}/mark-ignored`)}>
                            {t('Ignore')}
                        </Button>
                    )}
                </>
            }
        >
            <dl className="[&_dt]:text-muted-foreground grid gap-4 rounded-lg border p-4 text-sm sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <dt>{t('From')}</dt>
                    <dd>{report.user_id}</dd>
                </div>
                <div>
                    <dt>{t('Type')}</dt>
                    <dd>{readable(report.type)}</dd>
                </div>
                <div>
                    <dt>{t('Status')}</dt>
                    <dd>{readable(report.status)}</dd>
                </div>
                <div>
                    <dt>{t('About')}</dt>
                    <dd>
                        {report.about?.url ? (
                            <Link href={report.about.url} className="underline">
                                {report.about.label}
                            </Link>
                        ) : (
                            (report.about?.label ?? t('The site'))
                        )}
                    </dd>
                </div>
                <div>
                    <dt>{t('Date')}</dt>
                    <dd>{formatDateTime(report.created_at)}</dd>
                </div>
            </dl>
            {report.about?.text && (
                <section>
                    <h2 className="mb-2 font-semibold">{t('The reported message, by {name}', { name: report.about.author ?? '' })}</h2>
                    <p dir="auto" className="rounded-lg border p-4 text-sm break-words whitespace-pre-wrap">
                        {report.about.text}
                    </p>
                </section>
            )}
            <section>
                <h2 className="mb-2 font-semibold">{t('Message')}</h2>
                <p dir="auto" className="rounded-lg border p-4 text-sm break-words whitespace-pre-wrap">
                    {report.message || t('No message.')}
                </p>
            </section>
        </StaffLayout>
    );
}
