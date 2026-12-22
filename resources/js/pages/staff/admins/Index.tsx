import { Button } from '@/components/ui/button';
import StaffLayout, { DataTable } from '@/layouts/staff-layout';
import { Link, router, usePage } from '@inertiajs/react';

export interface AdminUser {
    user_handle: string;
    name: string;
    email: string;
    role: string | null;
}

export default function Admins({ admins }: { admins: AdminUser[] }) {
    const me = usePage().props.auth.user.user_handle;

    return (
        <StaffLayout
            title="Admins"
            actions={
                <>
                    <Button asChild>
                        <Link href="/staff/admins/promote">Promote a user</Link>
                    </Button>
                    <Button asChild variant="outline">
                        <Link href="/staff/admins/create">New admin account</Link>
                    </Button>
                </>
            }
        >
            <DataTable columns={['Name', 'Handle', 'Email', 'Role', 'Actions']} empty="There are no admins yet.">
                {admins.map((admin) => (
                    <tr key={admin.user_handle}>
                        <td className="font-medium">{admin.name}</td>
                        <td>{admin.user_handle}</td>
                        <td>{admin.email}</td>
                        <td>{admin.role}</td>
                        <td>
                            {admin.user_handle !== me && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() =>
                                        confirm(`Make ${admin.name} a regular user? The account stays.`) &&
                                        router.delete(`/staff/admins/${admin.user_handle}`)
                                    }
                                >
                                    Remove role
                                </Button>
                            )}
                        </td>
                    </tr>
                ))}
            </DataTable>
        </StaffLayout>
    );
}
