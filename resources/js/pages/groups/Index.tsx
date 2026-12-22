import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type Paginated } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

interface Group {
    id: number;
    name: string;
    description: string | null;
    membership: 'open' | 'apply' | 'invite';
    status: 'visible' | 'hidden';
    members_count: number;
    my_status: 'active' | 'requested' | 'invited' | null;
}

const membershipLabels = { open: 'Open', apply: 'By request', invite: 'Private' };
const myLabels = { active: 'Member', requested: 'Request sent', invited: 'You are invited' };

export default function GroupsIndex({ groups, filters }: { groups: Paginated<Group>; filters: { search: string; mine: boolean } }) {
    const [search, setSearch] = useState(filters.search);

    const apply = (next: { search?: string; mine?: boolean }) => {
        const query = { search, mine: filters.mine, ...next };
        router.get('/groups', { ...(query.search && { search: query.search }), ...(query.mine && { mine: 1 }) }, { preserveState: true });
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        apply({});
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Groups', href: '/groups' }]}>
            <Head title="Groups" />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-2xl font-bold">Groups</h1>
                    <Button asChild>
                        <Link href="/groups/create">New group</Link>
                    </Button>
                </div>

                <form onSubmit={submit} role="search" className="flex flex-wrap items-center gap-3">
                    <Input
                        type="search"
                        aria-label="Search groups"
                        placeholder="Search by name"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="max-w-sm"
                    />
                    <Button type="submit" variant="outline">
                        Search
                    </Button>
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={filters.mine} onCheckedChange={(checked) => apply({ mine: checked === true })} />
                        Only my groups
                    </label>
                </form>

                {groups.data.length === 0 ? (
                    <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">
                        {filters.search || filters.mine ? 'No groups match.' : 'There are no groups yet. Create the first one.'}
                    </p>
                ) : (
                    <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {groups.data.map((group) => (
                            <li key={group.id}>
                                <Card className="h-full gap-3">
                                    <CardHeader>
                                        <CardTitle dir="auto">
                                            <Link href={`/groups/${group.id}`} className="hover:underline">
                                                {group.name}
                                            </Link>
                                        </CardTitle>
                                        <div className="flex flex-wrap gap-2">
                                            <Badge variant="secondary">{membershipLabels[group.membership]}</Badge>
                                            {group.my_status && <Badge>{myLabels[group.my_status]}</Badge>}
                                            {group.status === 'hidden' && <Badge variant="destructive">Hidden</Badge>}
                                        </div>
                                    </CardHeader>
                                    <CardContent className="text-sm">
                                        <p dir="auto" className="text-muted-foreground line-clamp-3 break-words">
                                            {group.description}
                                        </p>
                                        <p className="mt-2">
                                            {group.members_count} {group.members_count === 1 ? 'member' : 'members'}
                                        </p>
                                    </CardContent>
                                </Card>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination page={groups} />
            </div>
        </AppLayout>
    );
}
