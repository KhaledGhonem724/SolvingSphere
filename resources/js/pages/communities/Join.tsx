import { type Community, CommunityLogo, type MemberStatus } from '@/components/community';
import { InputField } from '@/components/field';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface JoinProps {
    group: Community;
    status: MemberStatus;
    needsNumber: boolean;
}

export default function CommunityJoin({ group, status, needsNumber }: JoinProps) {
    const { data, setData, post, processing, errors } = useForm({ university_number: '' });
    const waiting = status === 'requested' && !needsNumber;
    const asks = group.membership === 'apply' && status !== 'invited' && status !== 'active';
    const title =
        status === 'active'
            ? t('Add your university number')
            : asks
              ? t('Ask to join {name}', { name: group.name })
              : t('Join {name}', { name: group.name });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post(`/groups/${group.id}/join`);
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Communities'), href: '/communities' },
                { title: group.name, href: `/c/${group.slug}` },
                { title: status === 'active' ? title : t('Join'), href: `/c/${group.slug}/join` },
            ]}
        >
            <Head title={title} />
            <div className="grid w-full max-w-lg gap-5 p-4">
                <div className="flex items-center gap-3">
                    <CommunityLogo community={group} className="size-12" />
                    <h1 className="min-w-0 text-2xl font-bold break-words">{title}</h1>
                </div>
                {waiting ? (
                    <p className="rounded-lg border p-4 text-sm">{t('Request sent. A coach will answer it.')}</p>
                ) : (
                    <form onSubmit={submit} className="grid gap-5">
                        {needsNumber && (
                            <div className="grid gap-2">
                                <InputField
                                    label={t('University number')}
                                    value={data.university_number}
                                    onChange={(e) => setData('university_number', e.target.value)}
                                    error={errors.university_number}
                                    maxLength={30}
                                    dir="ltr"
                                    autoComplete="off"
                                    required
                                />
                                <p className="text-muted-foreground text-sm">
                                    {t('The number on your student card. Only the coaches and admins of this community see it.')}
                                </p>
                            </div>
                        )}
                        {asks && <p className="text-sm">{t('A coach reads your request, and you get a notification when you are accepted.')}</p>}
                        <div className="flex flex-wrap gap-2">
                            <Button type="submit" disabled={processing}>
                                {status === 'active' ? t('Save changes') : asks ? t('Send request') : t('Join')}
                            </Button>
                            <Button asChild variant="ghost">
                                <Link href={`/c/${group.slug}`}>{t('Cancel')}</Link>
                            </Button>
                        </div>
                    </form>
                )}
            </div>
        </AppLayout>
    );
}
