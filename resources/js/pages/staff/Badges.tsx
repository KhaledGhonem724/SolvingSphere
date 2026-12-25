import { InputField, SelectField } from '@/components/field';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import StaffLayout, { DataTable } from '@/layouts/staff-layout';
import { t } from '@/lib/i18n';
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
        <StaffLayout title={t('Badges')}>
            <DataTable columns={[t('Badge'), t('Goal'), t('Given'), t('Users'), t('Actions')]} empty={t('There are no badges yet.')}>
                {badges.map((item) => (
                    <tr key={item.id}>
                        <td className="font-medium">{t(item.title)}</td>
                        <td>{item.goal && t(item.goal)}</td>
                        <td>{item.metric ? `${t(metrics[item.metric])}: ${item.threshold}` : t('By staff')}</td>
                        <td>{item.users_count}</td>
                        <td>
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() =>
                                    confirm(t('Delete "{name}"? Users who will lose it: {n}.', { name: t(item.title), n: item.users_count })) &&
                                    router.delete(`/staff/badges/${item.id}`, { preserveScroll: true })
                                }
                            >
                                {t('Delete')}
                            </Button>
                        </td>
                    </tr>
                ))}
            </DataTable>

            <div className="grid items-start gap-6 lg:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle>{t('New badge')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={create} className="grid gap-4">
                            <InputField
                                label={t('Title')}
                                value={badge.data.title}
                                onChange={(e) => badge.setData('title', e.target.value)}
                                error={badge.errors.title}
                                maxLength={60}
                                required
                            />
                            <InputField
                                label={t('What to do to get it')}
                                value={badge.data.goal}
                                onChange={(e) => badge.setData('goal', e.target.value)}
                                error={badge.errors.goal}
                                required
                            />
                            <SelectField
                                label={t('Given automatically for')}
                                value={badge.data.metric}
                                onChange={(value) => badge.setData('metric', value)}
                                empty={t('Nothing: staff give it by hand')}
                                options={Object.entries(metrics).map(([value, label]) => ({ value, label: t(label) }))}
                                error={badge.errors.metric}
                            />
                            {badge.data.metric && (
                                <InputField
                                    label={t('Number to reach')}
                                    type="number"
                                    min={1}
                                    value={badge.data.threshold}
                                    onChange={(e) => badge.setData('threshold', e.target.value)}
                                    error={badge.errors.threshold}
                                    required
                                />
                            )}
                            <Button type="submit" disabled={badge.processing} className="justify-self-start">
                                {t('Create badge')}
                            </Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Give a badge')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={give} className="grid gap-4">
                            <SelectField
                                label={t('Badge')}
                                value={gift.data.badge}
                                onChange={(value) => gift.setData('badge', value)}
                                empty={t('Choose a badge')}
                                options={badges.map((item) => ({ value: item.id, label: t(item.title) }))}
                            />
                            <InputField
                                label={t('User handle')}
                                value={gift.data.user_handle}
                                onChange={(e) => gift.setData('user_handle', e.target.value)}
                                error={gift.errors.user_handle}
                                autoComplete="off"
                                required
                            />
                            <Button type="submit" disabled={gift.processing || !gift.data.badge} className="justify-self-start">
                                {t('Give badge')}
                            </Button>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </StaffLayout>
    );
}
