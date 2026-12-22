import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import StaffLayout, { DataTable } from '@/layouts/staff-layout';
import { type Paginated } from '@/types';
import { router } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import { type AdminUser } from './Index';

interface PromoteProps {
    users: Paginated<AdminUser>;
    roles: { id: number; name: string }[];
    search: string;
}

export default function PromoteUser({ users, roles, search }: PromoteProps) {
    const [query, setQuery] = useState(search);
    const [chosen, setChosen] = useState<Record<string, string>>({});

    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.get('/staff/admins/promote', query ? { search: query } : {}, { preserveState: true });
    };

    return (
        <StaffLayout title="Promote a user" parent={{ title: 'Admins', href: '/staff/admins' }}>
            <form onSubmit={submit} role="search" className="flex gap-3">
                <Input
                    type="search"
                    aria-label="Search users"
                    placeholder="Search by name or handle"
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                    className="max-w-sm"
                />
                <Button type="submit" variant="outline">
                    Search
                </Button>
            </form>
            <DataTable columns={['Name', 'Handle', 'Email', 'Role']} empty="No users match.">
                {users.data.map((user) => (
                    <tr key={user.user_handle}>
                        <td className="font-medium">{user.name}</td>
                        <td>{user.user_handle}</td>
                        <td>{user.email}</td>
                        <td>
                            <div className="flex gap-2">
                                <select
                                    aria-label={`Role for ${user.name}`}
                                    className="border-input bg-background h-8 rounded-md border px-2 text-sm"
                                    value={chosen[user.user_handle] ?? ''}
                                    onChange={(e) => setChosen({ ...chosen, [user.user_handle]: e.target.value })}
                                >
                                    <option value="">Choose a role</option>
                                    {roles.map((role) => (
                                        <option key={role.id} value={role.id}>
                                            {role.name}
                                        </option>
                                    ))}
                                </select>
                                <Button
                                    size="sm"
                                    disabled={!chosen[user.user_handle]}
                                    onClick={() => router.post(`/staff/admins/promote/${user.user_handle}`, { role_id: chosen[user.user_handle] })}
                                >
                                    Promote
                                </Button>
                            </div>
                        </td>
                    </tr>
                ))}
            </DataTable>
            <Pagination page={users} />
        </StaffLayout>
    );
}
