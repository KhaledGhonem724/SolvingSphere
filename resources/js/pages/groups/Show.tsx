import { type ChampionshipNotice, ChampionshipNotices } from '@/components/championship';
import { type Community, CommunityLogo, JoinButton, type MemberStatus, type Role, ROLES } from '@/components/community';
import { SelectField } from '@/components/field';
import { GroupEvents, type GroupEventSummary, GroupRanking, type RankingRow } from '@/components/group-events';
import { GroupPosts, type PostPage } from '@/components/group-posts';
import { MessageButton } from '@/components/message-button';
import { Teams, type TeamsData } from '@/components/teams';
import { type MyTraining, MyTrainingCard, type TrainingOutline, TrainingOutlines } from '@/components/training';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { MessagesSquare } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface Person {
    user_handle: string;
    name: string;
    role: Role;
}

interface Item {
    type: 'sheets' | 'topics' | 'blogs';
    id: number;
    title: string;
    owner_id: string;
    url: string;
}

interface ShowProps {
    group: Community & { description: string | null; owner_id: string; members_count: number };
    me: { status: MemberStatus; isCoach: boolean; isOwner: boolean; isStaff: boolean };
    /** A member of a university who has not given the number yet */
    needsNumber: boolean;
    canSee: boolean;
    members: Person[];
    /** How many people wait for an answer. Only coaches are told. */
    requests: number;
    tab: keyof typeof TABS;
    posts: PostPage | null;
    trainings: Array<TrainingOutline & { coach: string | null; mine: 'enrolled' | 'finished' | null }>;
    /** The levels I take now */
    mine: MyTraining[];
    events: GroupEventSummary[];
    championships: ChampionshipNotice[];
    /** Only when its tab is open */
    teams: TeamsData | null;
    ranking: RankingRow[];
    period: 'week' | 'month' | 'all';
    items: Item[];
    shareable: Pick<Item, 'type' | 'id' | 'title'>[];
}

const TABS = {
    posts: 'Posts',
    training: 'Training',
    events: 'Assignments and contests',
    teams: 'Teams',
    ranking: 'Ranking',
    shared: 'Shared',
    members: 'Members',
};
const typeLabels = { sheets: 'Sheet', topics: 'Topic', blogs: 'Blog' };

export default function GroupShow(props: ShowProps) {
    const {
        group,
        me,
        needsNumber,
        canSee,
        tab,
        posts,
        trainings,
        mine,
        events,
        championships,
        teams,
        ranking,
        period,
        members,
        requests,
        items,
        shareable,
    } = props;
    const url = `/groups/${group.id}`;
    const myHandle = usePage().props.auth.user.user_handle;
    const [chosen, setChosen] = useState('');
    const keepScroll = { preserveScroll: true };

    const share = (e: FormEvent) => {
        e.preventDefault();
        const [type, id] = chosen.split(':');
        router.post(`${url}/items`, { type, id }, { ...keepScroll, onSuccess: () => setChosen('') });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Communities'), href: '/communities' },
                { title: group.name, href: url },
            ]}
        >
            <Head title={group.name} />
            <div className="flex flex-col gap-6 p-4">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="flex min-w-0 gap-4">
                        <CommunityLogo community={group} className="size-14" />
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
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <JoinButton community={group} status={me.status} />
                        {me.status === 'active' && (
                            <Button onClick={() => router.post(`${url}/chat`)}>
                                <MessagesSquare /> {t('Chat')}
                            </Button>
                        )}
                        {me.status && !me.isOwner && (
                            <Button
                                variant="outline"
                                onClick={() => (me.status !== 'active' || confirm(t('Leave this community?'))) && router.delete(`${url}/leave`)}
                            >
                                {t({ active: 'Leave', requested: 'Cancel request', invited: 'Decline' }[me.status])}
                            </Button>
                        )}
                        {me.isCoach && (
                            <Button asChild variant="outline">
                                <Link href={`${url}/manage`}>
                                    {t('Manage')}
                                    {requests > 0 && <Badge className="tabular-nums">{requests}</Badge>}
                                </Link>
                            </Button>
                        )}
                        <Button asChild variant="ghost">
                            <Link href={`/c/${group.slug}`}>{t('Public page')}</Link>
                        </Button>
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

                {needsNumber && (
                    <p className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-4 text-sm">
                        {t('Your coaches need your university number.')}
                        <Button asChild size="sm" variant="outline">
                            <Link href={`/c/${group.slug}/join`}>{t('Add it')}</Link>
                        </Button>
                    </p>
                )}

                {!canSee ? (
                    <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">
                        {t('Members and shared content appear after you join.')}
                    </p>
                ) : (
                    <>
                        <nav aria-label={t('Sections of the community')} className="flex flex-wrap gap-1 border-b">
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
                                </Link>
                            ))}
                        </nav>
                        {mine.length > 0 && (
                            <div className={cn('grid gap-4', mine.length > 1 ? 'xl:grid-cols-2' : 'max-w-3xl')}>
                                {mine.map((training) => (
                                    <MyTrainingCard key={training.id} training={training} />
                                ))}
                            </div>
                        )}
                        {tab === 'training' && (
                            <section className="grid max-w-3xl gap-3">
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <h2 className="text-lg font-semibold">{t('Training levels')}</h2>
                                    {me.isCoach && (
                                        <Button asChild size="sm" variant="outline">
                                            <Link href={`${url}/manage/trainings`}>{t('Manage')}</Link>
                                        </Button>
                                    )}
                                </div>
                                {trainings.length === 0 ? (
                                    <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">{t('There are no levels yet.')}</p>
                                ) : (
                                    <TrainingOutlines trainings={trainings} canOpen />
                                )}
                            </section>
                        )}
                        {tab === 'posts' && posts && (
                            <GroupPosts
                                url={url}
                                page={posts}
                                isMember={me.status === 'active'}
                                isCoach={me.isCoach}
                                canDelete={me.isCoach || me.isStaff}
                            />
                        )}
                        <ChampionshipNotices rows={championships} />
                        {tab === 'events' && <GroupEvents url={url} events={events} isCoach={me.isCoach} />}
                        {tab === 'teams' && teams && <Teams url={url} data={teams} color={group.color} isCoach={me.isCoach} />}
                        {tab === 'ranking' && <GroupRanking url={url} rows={ranking} period={period} />}
                        {tab === 'shared' && (
                            <Card className="max-w-3xl">
                                <CardHeader>
                                    <CardTitle>{t('Shared with the community')}</CardTitle>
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
                                                    {(me.isCoach || item.owner_id === myHandle) && (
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
                                <CardContent className="text-sm">
                                    <ul className="divide-y">
                                        {members.map((person) => {
                                            const role = person.user_handle === group.owner_id ? 'owner' : person.role;

                                            return (
                                                <li key={person.user_handle} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                                    <span className="min-w-0 break-words">
                                                        <bdi>{person.name}</bdi> <bdi className="text-muted-foreground">@{person.user_handle}</bdi>{' '}
                                                        {role !== 'member' && <Badge variant="secondary">{t(ROLES[role])}</Badge>}
                                                    </span>
                                                    {person.user_handle !== myHandle && <MessageButton handle={person.user_handle} variant="ghost" />}
                                                </li>
                                            );
                                        })}
                                    </ul>
                                </CardContent>
                            </Card>
                        )}
                    </>
                )}
            </div>
        </AppLayout>
    );
}
