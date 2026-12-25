import {
    type Community,
    type CommunityEvent,
    CommunityLogo,
    type CommunityType,
    JoinButton,
    type MemberStatus,
    type Role,
    ROLES,
    TYPES,
} from '@/components/community';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import PublicLayout from '@/layouts/public-layout';
import { formatDateTime, formatLength, t } from '@/lib/i18n';
import { type Paginated } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

interface Row extends Community {
    my_status: MemberStatus;
    my_role: Role | 'owner' | null;
    event: CommunityEvent | null;
}

interface IndexProps {
    mine: Row[];
    groups: Paginated<Row & { members_count: number }>;
    filters: { search: string; type: CommunityType | 'all'; open: boolean };
    contests: Array<CommunityEvent & { community: Pick<Community, 'name' | 'slug' | 'membership'> }>;
}

const FILTERS = { all: 'All', university: 'Universities', club: 'Clubs', study_group: 'Study groups' };

/** Members go inside, everybody else to the public page. */
const urlOf = (community: Row) => (community.my_status === 'active' ? `/groups/${community.id}` : `/c/${community.slug}`);

export default function CommunitiesIndex({ mine, groups, filters, contests }: IndexProps) {
    const user = usePage().props.auth.user;
    const [search, setSearch] = useState(filters.search);

    const apply = (changes: Partial<typeof filters>) => {
        const next = { ...filters, search, ...changes };
        const query = {
            ...(next.search && { search: next.search }),
            ...(next.type !== 'all' && { type: next.type }),
            ...(next.open && { open: 1 }),
        };
        router.get('/communities', query, { preserveState: true, preserveScroll: true });
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        apply({});
    };

    const filtered = filters.search || filters.type !== 'all' || filters.open;

    return (
        <PublicLayout breadcrumbs={[{ title: t('Communities'), href: '/communities' }]}>
            <Head title={t('Communities')}>
                <meta name="description" content={t('Universities, clubs and study groups that train together.')} />
            </Head>
            <div className="mx-auto flex w-full max-w-7xl flex-col gap-8 px-4 py-6 sm:px-6">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold">{t('Communities')}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">{t('Universities, clubs and study groups that train together.')}</p>
                    </div>
                    {user && (
                        <Button asChild>
                            <Link href="/groups/create">{t('Create a community')}</Link>
                        </Button>
                    )}
                </header>

                {mine.length > 0 && (
                    <section className="grid gap-3">
                        <h2 className="font-semibold">{t('My communities')}</h2>
                        <ul className="divide-y rounded-lg border">
                            {mine.map((community) => (
                                <CommunityRow key={community.id} community={community}>
                                    {community.my_status === 'active' ? (
                                        <Button asChild variant="outline" size="sm">
                                            <Link href={urlOf(community)} aria-label={`${t('Open')}: ${community.name}`}>
                                                {t('Open')}
                                            </Link>
                                        </Button>
                                    ) : (
                                        <JoinButton community={community} status={community.my_status} size="sm" variant="outline" />
                                    )}
                                </CommunityRow>
                            ))}
                        </ul>
                    </section>
                )}

                <section aria-label={t('All communities')} className="grid gap-4">
                    <div className="flex flex-wrap items-center gap-3">
                        <form onSubmit={submit} role="search" className="flex w-full gap-2 sm:w-auto">
                            <Input
                                type="search"
                                aria-label={t('Search communities')}
                                placeholder={t('Name or city')}
                                value={search}
                                maxLength={100}
                                onChange={(e) => setSearch(e.target.value)}
                                className="sm:w-64"
                            />
                            <Button type="submit" variant="outline">
                                {t('Search')}
                            </Button>
                        </form>
                        <div role="group" aria-label={t('Kind')} className="flex flex-wrap gap-1 rounded-md border p-1">
                            {Object.entries(FILTERS).map(([value, label]) => (
                                <Button
                                    key={value}
                                    size="sm"
                                    variant={value === filters.type ? 'secondary' : 'ghost'}
                                    aria-pressed={value === filters.type}
                                    onClick={() => apply({ type: value as CommunityType | 'all' })}
                                >
                                    {t(label)}
                                </Button>
                            ))}
                        </div>
                        <label className="flex min-h-9 items-center gap-2 text-sm lg:ms-auto">
                            <Checkbox checked={filters.open} onCheckedChange={(checked) => apply({ open: checked === true })} />
                            {t('Open to all')}
                        </label>
                    </div>

                    {groups.data.length === 0 ? (
                        <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">
                            {filtered ? t('No communities match.') : t('There are no communities yet.')}
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {groups.data.map((community) => (
                                <CommunityRow key={community.id} community={community} members={community.members_count}>
                                    <JoinButton community={community} status={community.my_status} size="sm" variant="outline" />
                                </CommunityRow>
                            ))}
                        </ul>
                    )}
                    <Pagination page={groups} />
                </section>

                {contests.length > 0 && (
                    <section className="grid grid-cols-1 gap-3">
                        <h2 className="font-semibold">{t('Contests of the communities')}</h2>
                        <div className="relative overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted">
                                    <tr>
                                        {['Contest', 'Community name', 'Starts', 'Length', 'Who can enter'].map((head) => (
                                            <th key={head} scope="col" className="p-3 text-start font-medium whitespace-nowrap">
                                                {t(head)}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {contests.map((contest) => (
                                        <tr key={contest.id} className="border-t">
                                            <td className="p-3 font-medium">
                                                <bdi>{contest.title}</bdi>
                                            </td>
                                            <td className="p-3">
                                                <Link href={`/c/${contest.community.slug}`} className="underline underline-offset-4">
                                                    <bdi>{contest.community.name}</bdi>
                                                </Link>
                                            </td>
                                            <td className="p-3 whitespace-nowrap">
                                                {contest.state === 'running' ? t('Running') : formatDateTime(contest.starts_at)}
                                            </td>
                                            <td className="p-3 whitespace-nowrap">{formatLength(contest.starts_at, contest.ends_at)}</td>
                                            <td className="p-3">
                                                {contest.community.membership === 'open' ? t('Everyone, after joining') : t('Members only')}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                )}
            </div>
        </PublicLayout>
    );
}

function CommunityRow({ community, members, children }: { community: Row; members?: number; children: React.ReactNode }) {
    const { event } = community;

    return (
        <li className="flex flex-wrap items-center gap-x-4 gap-y-3 p-4">
            <CommunityLogo community={community} />
            <div className="min-w-0 flex-1 basis-40">
                <p className="flex flex-wrap items-center gap-2">
                    <Link href={urlOf(community)} className="font-semibold break-words hover:underline">
                        <bdi>{community.name}</bdi>
                    </Link>
                    {community.my_status === 'active' && community.my_role && <Badge variant="secondary">{t(ROLES[community.my_role])}</Badge>}
                    {community.status === 'hidden' && <Badge variant="destructive">{t('Hidden')}</Badge>}
                </p>
                <p className="text-muted-foreground mt-0.5 text-sm">
                    {t(TYPES[community.type])}
                    {community.city && (
                        <>
                            {' · '}
                            <bdi>{community.city}</bdi>
                        </>
                    )}
                    {members !== undefined && ` · ${t('Members: {n}', { n: members })}`}
                    {event &&
                        ` · ${
                            event.state === 'running'
                                ? t('Now: {title}', { title: event.title })
                                : t('Next: {title}, {date}', { title: event.title, date: formatDateTime(event.starts_at) })
                        }`}
                </p>
            </div>
            {children}
        </li>
    );
}
