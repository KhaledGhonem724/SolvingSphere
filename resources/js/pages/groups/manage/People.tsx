import { type Role, ROLES } from '@/components/community';
import { InputField } from '@/components/field';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import ManageLayout, { type ManagedCommunity } from '@/layouts/manage-layout';
import { t } from '@/lib/i18n';
import { type Paginated } from '@/types';
import { router, useForm } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

interface Person {
    user_handle: string;
    name: string;
    role: Role;
    university_number: string | null;
}

interface PeopleProps {
    community: ManagedCommunity;
    search: string;
    people: Paginated<Person>;
    invited: Person[];
}

const keepScroll = { preserveScroll: true };

export default function ManagePeople({ community, search, people, invited }: PeopleProps) {
    const [term, setTerm] = useState(search);
    const invite = useForm({ user_handle: '' });
    const url = `/groups/${community.id}`;

    const find = (e: FormEvent) => {
        e.preventDefault();
        router.get(`${url}/manage/people`, term.trim() ? { search: term } : {}, { preserveState: true });
    };
    const sendInvite = (e: FormEvent) => {
        e.preventDefault();
        invite.post(`${url}/invite`, { ...keepScroll, onSuccess: () => invite.reset() });
    };
    const remove = (person: Person, question: string) =>
        confirm(t(question, { name: person.name })) && router.delete(`${url}/members/${person.user_handle}`, keepScroll);

    // Only the owner touches admins
    const roles: Role[] = community.isOwner ? ['member', 'coach', 'admin'] : ['member', 'coach'];

    return (
        <ManageLayout community={community} title={t('People and roles')}>
            <dl className="grid gap-1 text-sm">
                {[
                    ['Coach', 'accepts join requests, and runs the training, assignments, contests and posts.'],
                    ['Admin', 'does what a coach does, and manages people, roles and the page.'],
                ].map(([role, text]) => (
                    <div key={role} className="flex gap-1">
                        <dt className="font-semibold">{t(role)}:</dt>
                        <dd className="text-muted-foreground">{t(text)}</dd>
                    </div>
                ))}
            </dl>

            <form onSubmit={find} role="search" className="flex gap-2">
                <Input
                    type="search"
                    aria-label={t('Search members')}
                    placeholder={community.asksNumber ? t('Name, handle or university number') : t('Name or handle')}
                    value={term}
                    maxLength={100}
                    onChange={(e) => setTerm(e.target.value)}
                    className="max-w-sm"
                />
                <Button type="submit" variant="outline">
                    {t('Search')}
                </Button>
            </form>

            {people.data.length === 0 ? (
                <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">{t('Nobody matches.')}</p>
            ) : (
                <ul className="divide-y rounded-lg border">
                    {people.data.map((person) => {
                        const isOwner = person.user_handle === community.owner_id;
                        const canChange = !isOwner && (community.isOwner || person.role !== 'admin');

                        return (
                            <PersonRow key={person.user_handle} person={person} asksNumber={community.asksNumber}>
                                {canChange ? (
                                    <>
                                        <select
                                            aria-label={t('Role of {name}', { name: person.name })}
                                            value={person.role}
                                            onChange={(e) =>
                                                router.patch(`${url}/members/${person.user_handle}`, { role: e.target.value }, keepScroll)
                                            }
                                            className="border-input bg-background focus-visible:ring-ring/50 h-9 rounded-md border px-3 text-sm outline-none focus-visible:ring-[3px]"
                                        >
                                            {roles.map((role) => (
                                                <option key={role} value={role}>
                                                    {t(ROLES[role])}
                                                </option>
                                            ))}
                                        </select>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            aria-label={`${t('Remove')} ${person.name}`}
                                            onClick={() => remove(person, 'Remove {name} from the community?')}
                                        >
                                            {t('Remove')}
                                        </Button>
                                    </>
                                ) : (
                                    <Badge variant="secondary">{t(ROLES[isOwner ? 'owner' : person.role])}</Badge>
                                )}
                            </PersonRow>
                        );
                    })}
                </ul>
            )}
            <Pagination page={people} />

            <section className="grid gap-4 border-t pt-6">
                <h2 className="text-lg font-semibold">{t('Invite somebody')}</h2>
                <form onSubmit={sendInvite} className="flex flex-wrap items-end gap-3">
                    <InputField
                        label={t('Invite by user handle')}
                        className="w-full max-w-sm"
                        value={invite.data.user_handle}
                        onChange={(e) => invite.setData('user_handle', e.target.value)}
                        error={invite.errors.user_handle}
                        autoComplete="off"
                        required
                    />
                    <Button type="submit" disabled={invite.processing}>
                        {t('Invite')}
                    </Button>
                </form>
                {invited.length > 0 && (
                    <>
                        <h3 className="text-sm font-medium">{t('Invited, no answer yet')}</h3>
                        <ul className="divide-y rounded-lg border">
                            {invited.map((person) => (
                                <PersonRow key={person.user_handle} person={person}>
                                    <Button variant="ghost" size="sm" onClick={() => remove(person, 'Take back the invitation of {name}?')}>
                                        {t('Cancel')}
                                    </Button>
                                </PersonRow>
                            ))}
                        </ul>
                    </>
                )}
            </section>
        </ManageLayout>
    );
}

function PersonRow({ person, asksNumber, children }: { person: Person; asksNumber?: boolean; children: React.ReactNode }) {
    return (
        <li className="flex flex-wrap items-center justify-between gap-3 p-4 text-sm">
            <div className="min-w-0 break-words">
                <p>
                    <bdi className="font-semibold">{person.name}</bdi> <bdi className="text-muted-foreground">@{person.user_handle}</bdi>
                </p>
                {asksNumber && (
                    <p className="text-muted-foreground mt-0.5">
                        {t('University number')}: <bdi>{person.university_number ?? '–'}</bdi>
                    </p>
                )}
            </div>
            <div className="flex items-center gap-2">{children}</div>
        </li>
    );
}
