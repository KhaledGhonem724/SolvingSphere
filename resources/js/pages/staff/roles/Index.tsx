import { readable } from '@/components/field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import StaffLayout, { DataTable } from '@/layouts/staff-layout';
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
            title="Roles"
            actions={
                <Button asChild>
                    <Link href="/staff/roles/create">New role</Link>
                </Button>
            }
        >
            <DataTable columns={['Role', 'Can', 'Admins', 'Actions']} empty="There are no roles yet.">
                {roles.map((role) => (
                    <tr key={role.id}>
                        <td>
                            <p className="font-medium">{role.name}</p>
                            <p className="text-muted-foreground text-xs">{role.description}</p>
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
                                <Link href={`/staff/roles/${role.id}/edit`}>Edit</Link>
                            </Button>
                            {role.users_count === 0 && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => confirm(`Delete the role "${role.name}"?`) && router.delete(`/staff/roles/${role.id}`)}
                                >
                                    Delete
                                </Button>
                            )}
                        </td>
                    </tr>
                ))}
            </DataTable>
        </StaffLayout>
    );
}
