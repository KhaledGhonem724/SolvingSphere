import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { t } from '@/lib/i18n';
import { Head, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

const LABELS: Record<string, string> = {
    comment: 'Comments on my blogs',
    reply: 'Replies to my comments and posts',
    answer: 'When my answer is chosen as the best',
    blog: 'New blogs by people I follow',
    group_invite: 'Invitations to communities',
    group_request: 'Requests to join my communities',
    group_joined: 'When a community accepts me',
    group_post: 'New posts in my communities',
    group_event: 'New assignments and contests in my communities',
    team_invite: 'Invitations to a team',
    team_joined: 'When somebody joins my team',
    contest_answer: 'Answers to my questions in a contest',
    contest_entered: 'When a captain enters me in a contest',
    contest_joined: 'When somebody joins my team in a contest',
    contest_moved: 'When a contest I am in gets a new time',
    championship_qualified: 'When my team reaches a final',
    championship_out: 'When my team loses its place in a final',
    contest_void: 'When a solution of mine stops counting in a contest',
    trial_invite: 'When I am asked to try a contest in secret',
    trial_opened: 'When a tester can read my secret problem',
    review_request: 'Invitations to review a problem',
    review: 'When somebody reviews my problem',
    training: 'When a coach adds me to a training',
    training_done: 'When I finish a training',
    badge: 'New badges',
    announcement: 'Site announcements',
};

export default function NotificationSettings({ kinds, muted }: { kinds: string[]; muted: string[] }) {
    const { data, setData, put, processing, errors } = useForm({ muted });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        put('/settings/notifications', { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title: t('Notification settings'), href: '/settings/notifications' }]}>
            <Head title={t('Notification settings')} />
            <SettingsLayout>
                <form onSubmit={submit} className="space-y-6">
                    <HeadingSmall title={t('Notifications')} description={t('Choose what appears in your bell.')} />
                    <fieldset className="grid gap-3">
                        <legend className="sr-only">{t('Notify me about')}</legend>
                        {kinds.map((kind) => (
                            <label key={kind} className="flex items-center gap-3 text-sm">
                                <Checkbox
                                    checked={!data.muted.includes(kind)}
                                    onCheckedChange={(on) =>
                                        setData('muted', on ? data.muted.filter((other) => other !== kind) : [...data.muted, kind])
                                    }
                                />
                                {t(LABELS[kind])}
                            </label>
                        ))}
                    </fieldset>
                    <InputError message={errors.muted} />
                    <Button type="submit" disabled={processing}>
                        {t('Save')}
                    </Button>
                </form>
            </SettingsLayout>
        </AppLayout>
    );
}
