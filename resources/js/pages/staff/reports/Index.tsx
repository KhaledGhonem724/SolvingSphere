import { InputField, readable, SelectField, toOptions } from '@/components/field';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import StaffLayout, { DataTable } from '@/layouts/staff-layout';
import { formatDate, t } from '@/lib/i18n';
import { type Paginated } from '@/types';
import { Link, router } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

export interface Report {
    id: number;
    user_id: string;
    type: string;
    status: 'new' | 'reviewed' | 'ignored';
    message: string | null;
    created_at: string;
    /** text and author: only for a chat message, which has no page to open */
    about: { label: string; url: string | null; text: string | null; author: string | null } | null;
}

interface ReportsProps {
    reports: Paginated<Report>;
    filters: { status: string; type: string; user: string };
    statuses: string[];
    types: string[];
}

export default function StaffReports({ reports, filters, statuses, types }: ReportsProps) {
    const [form, setForm] = useState(filters);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.get('/staff/reports', Object.fromEntries(Object.entries(form).filter(([, value]) => value)), { preserveState: true });
    };

    return (
        <StaffLayout title={t('Reports')}>
            <form onSubmit={submit} className="grid items-end gap-3 sm:grid-cols-4">
                <SelectField
                    label={t('Status')}
                    value={form.status}
                    onChange={(status) => setForm({ ...form, status })}
                    empty={t('All')}
                    options={toOptions(statuses)}
                />
                <SelectField
                    label={t('Type')}
                    value={form.type}
                    onChange={(type) => setForm({ ...form, type })}
                    empty={t('All')}
                    options={toOptions(types)}
                />
                <InputField label={t('Reporter handle')} value={form.user} onChange={(e) => setForm({ ...form, user: e.target.value })} />
                <Button type="submit" variant="outline">
                    {t('Filter')}
                </Button>
            </form>
            <DataTable columns={[t('Report'), t('Type'), t('From'), t('About'), t('Status'), t('Date')]} empty={t('No reports match.')}>
                {reports.data.map((report) => (
                    <tr key={report.id}>
                        <td>
                            <Link href={`/staff/reports/${report.id}`} className="font-medium hover:underline">
                                {t('Report #{id}', { id: report.id })}
                            </Link>
                        </td>
                        <td>{readable(report.type)}</td>
                        <td>{report.user_id}</td>
                        <td>{report.about?.label ?? t('The site')}</td>
                        <td>
                            <Badge variant={report.status === 'new' ? 'default' : 'secondary'}>{readable(report.status)}</Badge>
                        </td>
                        <td>{formatDate(report.created_at)}</td>
                    </tr>
                ))}
            </DataTable>
            <Pagination page={reports} />
        </StaffLayout>
    );
}
