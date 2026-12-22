import { InputField, readable, SelectField, toOptions } from '@/components/field';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import StaffLayout, { DataTable } from '@/layouts/staff-layout';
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
    about: { label: string; url: string | null } | null;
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
        <StaffLayout title="Reports">
            <form onSubmit={submit} className="grid items-end gap-3 sm:grid-cols-4">
                <SelectField
                    label="Status"
                    value={form.status}
                    onChange={(status) => setForm({ ...form, status })}
                    empty="All"
                    options={toOptions(statuses)}
                />
                <SelectField label="Type" value={form.type} onChange={(type) => setForm({ ...form, type })} empty="All" options={toOptions(types)} />
                <InputField label="Reporter handle" value={form.user} onChange={(e) => setForm({ ...form, user: e.target.value })} />
                <Button type="submit" variant="outline">
                    Filter
                </Button>
            </form>
            <DataTable columns={['Report', 'Type', 'From', 'About', 'Status', 'Date']} empty="No reports match.">
                {reports.data.map((report) => (
                    <tr key={report.id}>
                        <td>
                            <Link href={`/staff/reports/${report.id}`} className="font-medium hover:underline">
                                Report #{report.id}
                            </Link>
                        </td>
                        <td>{readable(report.type)}</td>
                        <td>{report.user_id}</td>
                        <td>{report.about?.label ?? 'The site'}</td>
                        <td>
                            <Badge variant={report.status === 'new' ? 'default' : 'secondary'}>{readable(report.status)}</Badge>
                        </td>
                        <td>{new Date(report.created_at).toLocaleDateString()}</td>
                    </tr>
                ))}
            </DataTable>
            <Pagination page={reports} />
        </StaffLayout>
    );
}
