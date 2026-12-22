import { InputField, SelectField } from '@/components/field';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import StaffLayout, { DataTable } from '@/layouts/staff-layout';
import { router, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Badge {
    id: number;
    title: string;
    goal: string | null;
    metric: string | null;
    threshold: number | null;
    users_count: number;
}

export default function StaffBadges({ badges, metrics }: { badges: Badge[]; metrics: Record<string, string> }) {
    const badge = useForm({ title: '', goal: '', metric: 'solved_problems', threshold: '' });
    const gift = useForm({ badge: '', user_handle: '' });

    const create = (e: FormEvent) => {
        e.preventDefault();
        badge.post('/staff/badges', { preserveScroll: true, onSuccess: () => badge.reset() });
    };

    const give = (e: FormEvent) => {
        e.preventDefault();
        gift.post(`/staff/badges/${gift.data.badge}/give`, { preserveScroll: true, onSuccess: () => gift.reset() });
    };

    return (
        <StaffLayout title="Badges">
            <DataTable columns={['Badge', 'Goal', 'Given', 'Users', 'Actions']} empty="There are no badges yet.">
                {badges.map((item) => (
                    <tr key={item.id}>
                        <td className="font-medium">{item.title}</td>
                        <td>{item.goal}</td>
                        <td>{item.metric ? `${metrics[item.metric]}: ${item.threshold}` : 'By staff'}</td>
                        <td>{item.users_count}</td>
                        <td>
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() =>
                                    confirm(`Delete "${item.title}"? ${item.users_count} users will lose it.`) &&
                                    router.delete(`/staff/badges/${item.id}`, { preserveScroll: true })
                                }
                            >
                                Delete
                            </Button>
                        </td>
                    </tr>
                ))}
            </DataTable>

            <div className="grid items-start gap-6 lg:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle>New badge</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={create} className="grid gap-4">
                            <InputField
                                label="Title"
                                value={badge.data.title}
                                onChange={(e) => badge.setData('title', e.target.value)}
                                error={badge.errors.title}
                                maxLength={60}
                                required
                            />
                            <InputField
                                label="What to do to get it"
                                value={badge.data.goal}
                                onChange={(e) => badge.setData('goal', e.target.value)}
                                error={badge.errors.goal}
                                required
                            />
                            <SelectField
                                label="Given automatically for"
                                value={badge.data.metric}
                                onChange={(value) => badge.setData('metric', value)}
                                empty="Nothing: staff give it by hand"
                                options={Object.entries(metrics).map(([value, label]) => ({ value, label }))}
                                error={badge.errors.metric}
                            />
                            {badge.data.metric && (
                                <InputField
                                    label="Number to reach"
                                    type="number"
                                    min={1}
                                    value={badge.data.threshold}
                                    onChange={(e) => badge.setData('threshold', e.target.value)}
                                    error={badge.errors.threshold}
                                    required
                                />
                            )}
                            <Button type="submit" disabled={badge.processing} className="justify-self-start">
                                Create badge
                            </Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Give a badge</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={give} className="grid gap-4">
                            <SelectField
                                label="Badge"
                                value={gift.data.badge}
                                onChange={(value) => gift.setData('badge', value)}
                                empty="Choose a badge"
                                options={badges.map((item) => ({ value: item.id, label: item.title }))}
                            />
                            <InputField
                                label="User handle"
                                value={gift.data.user_handle}
                                onChange={(e) => gift.setData('user_handle', e.target.value)}
                                error={gift.errors.user_handle}
                                autoComplete="off"
                                required
                            />
                            <Button type="submit" disabled={gift.processing || !gift.data.badge} className="justify-self-start">
                                Give badge
                            </Button>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </StaffLayout>
    );
}
