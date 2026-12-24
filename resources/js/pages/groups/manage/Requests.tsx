import { Button } from '@/components/ui/button';
import ManageLayout, { type ManagedCommunity } from '@/layouts/manage-layout';
import { t, timeAgo } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { useState } from 'react';

interface JoinRequest {
    user_handle: string;
    name: string;
    solved_problems: number;
    university_number: string | null;
    /** Somebody else in the community gave the same number */
    sameNumber: boolean;
    asked_at: string;
}

export default function ManageRequests({ community, requests }: { community: ManagedCommunity; requests: JoinRequest[] }) {
    const [busy, setBusy] = useState(false);
    const url = `/groups/${community.id}/manage/requests`;
    const options = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };

    // The handles on this page, so nobody is accepted who asked after it was opened
    const accept = (people: JoinRequest[]) => router.post(url, { handles: people.map((person) => person.user_handle) }, options);
    const refuse = (person: JoinRequest) =>
        confirm(t('Refuse the request of {name}?', { name: person.name })) && router.delete(`${url}/${person.user_handle}`, options);

    return (
        <ManageLayout community={community} title={t('Join requests')}>
            {requests.length === 0 ? (
                <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">{t('No join requests are waiting.')}</p>
            ) : (
                <>
                    {requests.length > 1 && (
                        <Button
                            className="justify-self-start"
                            disabled={busy}
                            onClick={() => confirm(t('Accept all the requests on this page?')) && accept(requests)}
                        >
                            {t('Accept all ({n})', { n: requests.length })}
                        </Button>
                    )}
                    <ul className="divide-y rounded-lg border">
                        {requests.map((person) => (
                            <li key={person.user_handle} className="flex flex-wrap items-center justify-between gap-3 p-4 text-sm">
                                <div className="min-w-0 break-words">
                                    <p className="font-semibold">
                                        <bdi>{person.name}</bdi> <bdi className="text-muted-foreground font-normal">@{person.user_handle}</bdi>
                                    </p>
                                    <p className="text-muted-foreground mt-0.5">
                                        {community.asksNumber && (
                                            <>
                                                {t('University number')}: <bdi className="text-foreground">{person.university_number ?? '–'}</bdi>{' '}
                                                ·{' '}
                                            </>
                                        )}
                                        {t('Solved problems: {n}', { n: person.solved_problems })} · {timeAgo(person.asked_at)}
                                    </p>
                                    {person.sameNumber && (
                                        <p className="mt-1 font-medium text-amber-700 dark:text-amber-400">
                                            {t('Somebody else here gave the same university number.')}
                                        </p>
                                    )}
                                </div>
                                <div className="flex gap-2">
                                    <Button size="sm" disabled={busy} aria-label={`${t('Accept')} ${person.name}`} onClick={() => accept([person])}>
                                        {t('Accept')}
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        disabled={busy}
                                        aria-label={`${t('Refuse')} ${person.name}`}
                                        onClick={() => refuse(person)}
                                    >
                                        {t('Refuse')}
                                    </Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </ManageLayout>
    );
}
