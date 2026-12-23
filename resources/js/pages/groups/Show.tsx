import { InputField, SelectField } from '@/components/field';
import { GroupEvents, type GroupEventSummary, GroupRanking, type RankingRow } from '@/components/group-events';
import { GroupPosts, type PostPage } from '@/components/group-posts';
import { MessageButton } from '@/components/message-button';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { MessagesSquare } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface Person {
    user_handle: string;
    name: string;
    role: 'admin' | 'member';
    status: 'active' | 'requested' | 'invited';
}

interface Item {
    type: 'sheets' | 'topics' | 'blogs';
    id: number;
    title: string;
    owner_id: string;
    url: string;
}

interface ShowProps {
    group: {
        id: number;
        name: string;
        description: string | null;
        membership: 'open' | 'apply' | 'invite';
        owner_id: string;
        status: 'visible' | 'hidden';
        members_count: number;
    };
    me: { status: Person['status'] | null; isAdmin: boolean; isOwner: boolean; isStaff: boolean };
    canSee: boolean;
    members: Person[];
    pending: Person[];
    tab: keyof typeof TABS;
    posts: PostPage | null;
    events: GroupEventSummary[];
    ranking: RankingRow[];
    period: 'week' | 'month' | 'all';
    items: Item[];
    shareable: Pick<Item, 'type' | 'id' | 'title'>[];
}

const TABS = { posts: 'Posts', events: 'Assignments and contests', ranking: 'Ranking', shared: 'Shared', members: 'Members' };
const typeLabels = { sheets: 'Sheet', topics: 'Topic', blogs: 'Blog' };

export default function GroupShow({ group, me, canSee, tab, posts, events, ranking, period, members, pending, items, shareable }: ShowProps) {
    const url = `/groups/${group.id}`;
    const myHandle = usePage().props.auth.user.user_handle;
    const invite = useForm({ user_handle: '' });
    const [chosen, setChosen] = useState('');
    const keepScroll = { preserveScroll: true };

    const sendInvite = (e: FormEvent) => {
        e.preventDefault();
        invite.post(`${url}/invite`, { ...keepScroll, onSuccess: () => invite.reset() });
    };

    const share = (e: FormEvent) => {
        e.preventDefault();
        const [type, id] = chosen.split(':');
        router.post(`${url}/items`, { type, id }, { ...keepScroll, onSuccess: () => setChosen('') });
    };

    const setMember = (person: Person, action: 'approve' | 'promote' | 'demote') =>
        router.patch(`${url}/members/${person.user_handle}`, { action }, keepScroll);

    const removeMember = (person: Person) => {
        if (person.status !== 'active' || confirm(t('Remove {name} from the group?', { name: person.name }))) {
            router.delete(`${url}/members/${person.user_handle}`, keepScroll);
        }
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Groups'), href: '/groups' },
                { title: group.name, href: url },
            ]}
        >
            <Head title={group.name} />
            <div className="flex flex-col gap-6 p-4">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0">
                        <h1 dir="auto" className="flex flex-wrap items-center gap-2 text-2xl font-bold break-words">
                            {group.name}
                            {group.status === 'hidden' && <Badge variant="destructive">{t('Hidden by staff')}</Badge>}
                        </h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {t('By {name}', { name: group.owner_id })} · {t('Members: {n}', { n: group.members_count })}
                        </p>
                        {group.description && (
                            <p dir="auto" className="mt-3 max-w-prose text-sm break-words whitespace-pre-wrap">
                                {group.description}
                            </p>
                        )}
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {(me.status === null || me.status === 'invited') && (group.membership !== 'invite' || me.status) && (
                            <Button onClick={() => router.post(`${url}/join`, {}, keepScroll)}>
                                {me.status === 'invited' ? t('Accept invitation') : group.membership === 'open' ? t('Join') : t('Ask to join')}
                            </Button>
                        )}
                        {me.status === 'active' && (
                            <Button onClick={() => router.post(`${url}/chat`)}>
                                <MessagesSquare /> {t('Chat')}
                            </Button>
                        )}
                        {me.status && !me.isOwner && (
                            <Button
                                variant="outline"
                                onClick={() => (me.status !== 'active' || confirm(t('Leave this group?'))) && router.delete(`${url}/leave`)}
                            >
                                {t({ active: 'Leave', requested: 'Cancel request', invited: 'Decline' }[me.status])}
                            </Button>
                        )}
                        {me.isOwner && (
                            <>
                                <Button asChild variant="outline">
                                    <Link href={`${url}/edit`}>{t('Edit')}</Link>
                                </Button>
                                <Button
                                    variant="destructive"
                                    onClick={() => confirm(t('Delete this group? This cannot be undone.')) && router.delete(url)}
                                >
                                    {t('Delete')}
                                </Button>
                            </>
                        )}
                        {me.isStaff && (
                            <Button variant="outline" onClick={() => router.patch(`${url}/toggle-status`, {}, keepScroll)}>
                                {group.status === 'visible' ? t('Hide (staff)') : t('Show again (staff)')}
                            </Button>
                        )}
                        {!me.isOwner && (
                            <Button asChild variant="ghost">
                                <Link href={`/reports/create?type=group&id=${group.id}`}>{t('Report')}</Link>
                            </Button>
                        )}
                    </div>
                </header>

                {!canSee ? (
                    <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">
                        {t('Members and shared content appear after you join.')}
                    </p>
                ) : (
                    <>
                        <nav aria-label={t('Sections of the group')} className="flex flex-wrap gap-1 border-b">
                            {Object.entries(TABS).map(([value, label]) => (
                                <Link
                                    key={value}
                                    href={`${url}?tab=${value}`}
                                    preserveScroll
                                    aria-current={value === tab ? 'page' : undefined}
                                    className={cn(
                                        '-mb-px border-b-2 px-3 py-2 text-sm',
                                        value === tab
                                            ? 'border-primary font-semibold'
                                            : 'text-muted-foreground hover:text-foreground border-transparent',
                                    )}
                                >
                                    {t(label)}
                                    {value === 'members' && me.isAdmin && pending.length > 0 && ` (${pending.length})`}
                                </Link>
                            ))}
                        </nav>
                        {tab === 'posts' && posts && (
                            <GroupPosts
                                url={url}
                                page={posts}
                                isMember={me.status === 'active'}
                                isAdmin={me.isAdmin}
                                canDelete={me.isAdmin || me.isStaff}
                            />
                        )}
                        {tab === 'events' && <GroupEvents url={url} events={events} isAdmin={me.isAdmin} />}
                        {tab === 'ranking' && <GroupRanking url={url} rows={ranking} period={period} />}
                        {tab === 'shared' && (
                            <Card className="max-w-3xl">
                                <CardHeader>
                                    <CardTitle>{t('Shared with the group')}</CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-5">
                                    {items.length === 0 ? (
                                        <p className="text-muted-foreground text-sm">{t('Nothing has been shared yet.')}</p>
                                    ) : (
                                        <ul className="divide-y">
                                            {items.map((item) => (
                                                <li key={`${item.type}-${item.id}`} className="flex items-center justify-between gap-3 py-2 text-sm">
                                                    <span className="min-w-0">
                                                        <Badge variant="secondary" className="me-2">
                                                            {t(typeLabels[item.type])}
                                                        </Badge>
                                                        <Link href={item.url} className="break-words hover:underline">
                                                            {item.title}
                                                        </Link>
                                                        <span className="text-muted-foreground"> · {item.owner_id}</span>
                                                    </span>
                                                    {(me.isAdmin || item.owner_id === myHandle) && (
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            aria-label={`${t('Remove')} ${item.title}`}
                                                            onClick={() => router.delete(`${url}/items/${item.type}/${item.id}`, keepScroll)}
                                                        >
                                                            {t('Remove')}
                                                        </Button>
                                                    )}
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    {shareable.length > 0 && (
                                        <form onSubmit={share} className="flex flex-wrap items-end gap-3 border-t pt-4">
                                            <SelectField
                                                label={t('Share something of yours')}
                                                className="min-w-56 flex-1"
                                                value={chosen}
                                                onChange={setChosen}
                                                empty={t('Choose a sheet, topic or blog')}
                                                options={shareable.map((item) => ({
                                                    value: `${item.type}:${item.id}`,
                                                    label: `${t(typeLabels[item.type])}: ${item.title}`,
                                                }))}
                                            />
                                            <Button type="submit" disabled={!chosen}>
                                                {t('Share')}
                                            </Button>
                                            <p className="text-muted-foreground w-full text-xs">
                                                {t('Members can open a private sheet or topic you share.')}
                                            </p>
                                        </form>
                                    )}
                                </CardContent>
                            </Card>
                        )}
                        {tab === 'members' && (
                            <Card className="max-w-3xl">
                                <CardHeader>
                                    <CardTitle>{t('Members')}</CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-5 text-sm">
                                    <PersonList
                                        people={members}
                                        ownerId={group.owner_id}
                                        actions={(person) => {
                                            const isOther = person.user_handle !== myHandle;
                                            if (person.user_handle === group.owner_id)
                                                return isOther && <MessageButton handle={person.user_handle} variant="ghost" />;
                                            return (
                                                <>
                                                    {isOther && <MessageButton handle={person.user_handle} variant="ghost" />}
                                                    {me.isOwner && (
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() => setMember(person, person.role === 'admin' ? 'demote' : 'promote')}
                                                        >
                                                            {person.role === 'admin' ? t('Make member') : t('Make admin')}
                                                        </Button>
                                                    )}
                                                    {me.isAdmin && (me.isOwner || person.role === 'member') && (
                                                        <Button variant="ghost" size="sm" onClick={() => removeMember(person)}>
                                                            {t('Remove')}
                                                        </Button>
                                                    )}
                                                </>
                                            );
                                        }}
                                    />
                                    {me.isAdmin && (
                                        <>
                                            {pending.length > 0 && (
                                                <section className="border-t pt-4">
                                                    <h3 className="mb-2 font-medium">{t('Waiting')}</h3>
                                                    <PersonList
                                                        people={pending}
                                                        ownerId={group.owner_id}
                                                        actions={(person) => (
                                                            <>
                                                                {person.status === 'requested' && (
                                                                    <Button size="sm" onClick={() => setMember(person, 'approve')}>
                                                                        {t('Accept')}
                                                                    </Button>
                                                                )}
                                                                <Button variant="ghost" size="sm" onClick={() => removeMember(person)}>
                                                                    {person.status === 'requested' ? t('Refuse') : t('Cancel')}
                                                                </Button>
                                                            </>
                                                        )}
                                                    />
                                                </section>
                                            )}
                                            <form onSubmit={sendInvite} className="space-y-3 border-t pt-4">
                                                <InputField
                                                    label={t('Invite by user handle')}
                                                    value={invite.data.user_handle}
                                                    onChange={(e) => invite.setData('user_handle', e.target.value)}
                                                    error={invite.errors.user_handle}
                                                    autoComplete="off"
                                                    required
                                                />
                                                <Button type="submit" size="sm" disabled={invite.processing}>
                                                    {t('Invite')}
                                                </Button>
                                            </form>
                                        </>
                                    )}
                                </CardContent>
                            </Card>
                        )}
                    </>
                )}
            </div>
        </AppLayout>
    );
}

function PersonList({ people, ownerId, actions }: { people: Person[]; ownerId: string; actions: (person: Person) => React.ReactNode }) {
    return (
        <ul className="divide-y">
            {people.map((person) => (
                <li key={person.user_handle} className="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span className="min-w-0 break-words">
                        {person.name} <span className="text-muted-foreground">@{person.user_handle}</span>{' '}
                        {person.user_handle === ownerId ? (
                            <Badge>{t('Owner')}</Badge>
                        ) : person.status !== 'active' ? (
                            <Badge variant="outline">{person.status === 'invited' ? t('Invited') : t('Asked to join')}</Badge>
                        ) : (
                            person.role === 'admin' && <Badge variant="secondary">{t('Admin')}</Badge>
                        )}
                    </span>
                    <span className="flex gap-1">{actions(person)}</span>
                </li>
            ))}
        </ul>
    );
}
