import { type Announcement } from '@/components/announcement-list';
import { InputField, readable, SelectField, TextareaField } from '@/components/field';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import StaffLayout from '@/layouts/staff-layout';
import { formatDateTime, t } from '@/lib/i18n';
import { type Paginated } from '@/types';
import { router, useForm } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

interface StaffAnnouncement extends Announcement {
    audience: 'everyone' | 'admins';
    authority_id: number | null;
    authority: { id: number; name: string } | null;
    author: { user_handle: string; name: string };
}

interface AnnouncementsProps {
    announcements: Paginated<StaffAnnouncement>;
    authorities: { id: number; name: string }[];
}

const blank = { title: '', content: '', audience: 'everyone', authority_id: '' };

export default function StaffAnnouncements({ announcements, authorities }: AnnouncementsProps) {
    const [editing, setEditing] = useState<number | null>(null);
    const { data, setData, post, put, processing, errors, clearErrors } = useForm(blank);

    const stop = () => {
        setEditing(null);
        setData(blank);
        clearErrors();
    };

    const edit = (item: StaffAnnouncement) => {
        setEditing(item.id);
        setData({ title: item.title, content: item.content, audience: item.audience, authority_id: String(item.authority_id ?? '') });
        clearErrors();
        window.scrollTo({ top: 0 });
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: stop };
        if (editing) put(`/staff/announcements/${editing}`, options);
        else post('/staff/announcements', options);
    };

    return (
        <StaffLayout title={t('Announcements')}>
            <Card>
                <CardHeader>
                    <CardTitle>{editing ? t('Edit announcement') : t('New announcement')}</CardTitle>
                </CardHeader>
                <CardContent>
                    <form onSubmit={submit} className="grid gap-4 md:grid-cols-2">
                        <InputField
                            label={t('Title')}
                            className="md:col-span-2"
                            value={data.title}
                            onChange={(e) => setData('title', e.target.value)}
                            error={errors.title}
                            required
                        />
                        <TextareaField
                            label={t('Text')}
                            className="md:col-span-2"
                            value={data.content}
                            onChange={(e) => setData('content', e.target.value)}
                            error={errors.content}
                            required
                        />
                        <SelectField
                            label={t('Who sees it')}
                            value={data.audience}
                            onChange={(value) => setData('audience', value)}
                            options={[
                                { value: 'everyone', label: t('All users, on their home page') },
                                { value: 'admins', label: t('Admins only') },
                            ]}
                            error={errors.audience}
                        />
                        {data.audience === 'admins' && (
                            <SelectField
                                label={t('Only admins who can')}
                                value={data.authority_id}
                                onChange={(value) => setData('authority_id', value)}
                                empty={t('All admins')}
                                options={authorities.map((authority) => ({ value: authority.id, label: readable(authority.name) }))}
                                error={errors.authority_id}
                            />
                        )}
                        <div className="flex gap-2 md:col-span-2">
                            <Button type="submit" disabled={processing}>
                                {editing ? t('Save changes') : t('Publish')}
                            </Button>
                            {editing && (
                                <Button type="button" variant="outline" onClick={stop}>
                                    {t('Cancel')}
                                </Button>
                            )}
                        </div>
                    </form>
                </CardContent>
            </Card>

            {announcements.data.length === 0 && <p className="text-muted-foreground text-sm">{t('Nothing has been announced yet.')}</p>}
            <ul className="grid gap-3">
                {announcements.data.map((item) => (
                    <li key={item.id} className="rounded-lg border p-4 text-sm">
                        <div className="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <h2 dir="auto" className="font-semibold">
                                    {item.title}
                                </h2>
                                <p className="text-muted-foreground text-xs">
                                    {item.author.name} · {formatDateTime(item.created_at)}
                                </p>
                            </div>
                            <div className="flex items-center gap-1">
                                <Badge variant="secondary">
                                    {item.audience === 'everyone'
                                        ? t('Everyone')
                                        : item.authority
                                          ? t('Admins: {name}', { name: readable(item.authority.name) })
                                          : t('All admins')}
                                </Badge>
                                <Button variant="ghost" size="sm" onClick={() => edit(item)}>
                                    {t('Edit')}
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() =>
                                        confirm(t('Delete this announcement?')) &&
                                        router.delete(`/staff/announcements/${item.id}`, { preserveScroll: true, onSuccess: stop })
                                    }
                                >
                                    {t('Delete')}
                                </Button>
                            </div>
                        </div>
                        <p dir="auto" className="mt-2 break-words whitespace-pre-wrap">
                            {item.content}
                        </p>
                    </li>
                ))}
            </ul>
            <Pagination page={announcements} />
        </StaffLayout>
    );
}
