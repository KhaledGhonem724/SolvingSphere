import { Button } from '@/components/ui/button';
import StaffLayout, { DataTable } from '@/layouts/staff-layout';
import { t } from '@/lib/i18n';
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
            title={t('Admins')}
            actions={
                <>
                    <Button asChild>
                        <Link href="/staff/admins/promote">{t('Promote a user')}</Link>
                    </Button>
                    <Button asChild variant="outline">
                        <Link href="/staff/admins/create">{t('New admin account')}</Link>
                    </Button>
                </>
            }
        >
            <DataTable columns={[t('Name'), t('Handle'), t('Email'), t('Role'), t('Actions')]} empty={t('There are no admins yet.')}>
                {admins.map((admin) => (
                    <tr key={admin.user_handle}>
                        <td className="font-medium">{admin.name}</td>
                        <td>{admin.user_handle}</td>
                        <td>{admin.email}</td>
                        <td>{admin.role && t(admin.role)}</td>
                        <td>
                            {admin.user_handle !== me && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() =>
                                        confirm(t('Make {name} a regular user? The account stays.', { name: admin.name })) &&
                                        router.delete(`/staff/admins/${admin.user_handle}`)
                                    }
                                >
                                    {t('Remove role')}
                                </Button>
                            )}
                        </td>
                    </tr>
                ))}
            </DataTable>
        </StaffLayout>
    );
}
