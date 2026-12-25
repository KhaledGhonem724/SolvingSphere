import { readable } from '@/components/field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import StaffLayout, { DataTable } from '@/layouts/staff-layout';
import { t } from '@/lib/i18n';
import { Link, router } from '@inertiajs/react';

interface Role {
    id: number;
    name: string;
    description: string | null;
    users_count: number;
    authorities: { id: number; name: string }[];
}

export default function Roles({ roles }: { roles: Role[] }) {
    return (
        <StaffLayout
            title={t('Roles')}
            actions={
                <Button asChild>
                    <Link href="/staff/roles/create">{t('New role')}</Link>
                </Button>
            }
        >
            <DataTable columns={[t('Role'), t('Can'), t('Admins'), t('Actions')]} empty={t('There are no roles yet.')}>
                {roles.map((role) => (
                    <tr key={role.id}>
                        <td>
                            <p className="font-medium">{t(role.name)}</p>
                            <p className="text-muted-foreground text-xs">{role.description && t(role.description)}</p>
                        </td>
                        <td>
                            <div className="flex flex-wrap gap-1">
                                {role.authorities.map((authority) => (
                                    <Badge key={authority.id} variant="secondary">
                                        {readable(authority.name)}
                                    </Badge>
                                ))}
                            </div>
                        </td>
                        <td>{role.users_count}</td>
                        <td className="whitespace-nowrap">
                            <Button asChild variant="ghost" size="sm">
                                <Link href={`/staff/roles/${role.id}/edit`}>{t('Edit')}</Link>
                            </Button>
                            {role.users_count === 0 && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() =>
                                        confirm(t('Delete the role "{name}"?', { name: t(role.name) })) && router.delete(`/staff/roles/${role.id}`)
                                    }
                                >
                                    {t('Delete')}
                                </Button>
                            )}
                        </td>
                    </tr>
                ))}
            </DataTable>
        </StaffLayout>
    );
}
