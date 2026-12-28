import { InputField, TextareaField } from '@/components/field';
import InputError from '@/components/input-error';
import { LEVELS, type Note, type TrialCell } from '@/components/trial';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { router, useForm, usePage } from '@inertiajs/react';
import { Check, Clock } from 'lucide-react';
import { type FormEvent } from 'react';
import { Part } from './tests-tab';

export interface Reviewer {
    user_handle: string;
    name: string;
    note: string | null;
    /** The text as it is now */
    approved: boolean;
    /** The text as it was once */
    approvedOld: boolean;
}

/** Somebody who tried a contest with this problem before it started */
export interface Tester {
    id: number;
    name: string;
    contest: string;
    cell: TrialCell;
    note: Note | null;
}

interface ReviewersTabProps {
    url: string;
    reviewers: Reviewer[];
    testers: Tester[];
    author: { user_handle: string; name: string } | null;
    isAuthor: boolean;
    checked: boolean;
    needed: number;
}

export function ReviewersTab({ url, reviewers, testers, author, isAuthor, checked, needed }: ReviewersTabProps) {
    const { user } = usePage().props.auth;
    const mine = reviewers.find((reviewer) => reviewer.user_handle === user.user_handle);

    return (
        <div className="grid max-w-3xl grid-cols-1 gap-8">
            <Part
                title={t('Who knows this problem')}
                about={t(
                    'Only these people can open it. What they solve in a contest with it does not count, nor what their team solves, so choose people who will not play.',
                )}
            >
                <ul className="divide-y rounded-lg border text-sm">
                    <li className="flex items-center justify-between gap-3 p-3">
                        <bdi className="font-medium">{author?.name ?? t('Someone')}</bdi>
                        <span className="text-muted-foreground">{t('Author')}</span>
                    </li>
                    {reviewers.map((reviewer) => (
                        <li key={reviewer.user_handle} className="grid gap-2 p-3">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <span className="min-w-0">
                                    <bdi className="font-medium">{reviewer.name}</bdi>{' '}
                                    <bdi className="text-muted-foreground">@{reviewer.user_handle}</bdi>
                                </span>
                                <span className="flex items-center gap-3">
                                    <span className="flex items-center gap-1.5">
                                        {reviewer.approved ? (
                                            <Check className="size-4 text-green-700 dark:text-green-400" aria-hidden />
                                        ) : (
                                            <Clock className="text-muted-foreground size-4" aria-hidden />
                                        )}
                                        {reviewer.approved
                                            ? t('Approved it')
                                            : reviewer.approvedOld
                                              ? t('Approved it before it changed')
                                              : t('Did not approve it yet')}
                                    </span>
                                    {isAuthor && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            aria-label={t('Take out {name}', { name: reviewer.name })}
                                            onClick={() =>
                                                confirm(t('Take out {name}?', { name: reviewer.name })) &&
                                                router.delete(`${url}/reviewers/${reviewer.user_handle}`, {
                                                    preserveScroll: true,
                                                    preserveState: true,
                                                })
                                            }
                                        >
                                            {t('Take out')}
                                        </Button>
                                    )}
                                </span>
                            </div>
                            {reviewer.note && (
                                <p dir="auto" className="bg-muted rounded-md p-3 break-words whitespace-pre-wrap">
                                    {reviewer.note}
                                </p>
                            )}
                        </li>
                    ))}
                </ul>
                <p className="text-muted-foreground text-sm">
                    {t(
                        'A contest between communities takes only problems that {n} reviewers approved. A change of the problem needs their approval again.',
                        {
                            n: needed,
                        },
                    )}
                </p>
            </Part>
            {testers.length > 0 && (
                <Part title={t('Who tried it')} about={t('They saw it in the secret trial of a contest, so it does not count for them either.')}>
                    <ul className="divide-y rounded-lg border text-sm">
                        {testers.map((tester) => (
                            <li key={tester.id} className="grid gap-2 p-3">
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <span>
                                        <bdi className="font-medium">{tester.name}</bdi>
                                        <span className="text-muted-foreground">
                                            {' · '}
                                            <bdi>{tester.contest}</bdi>
                                        </span>
                                    </span>
                                    <span className="flex items-center gap-3">
                                        {tester.note?.level && <Badge variant="outline">{t(LEVELS[tester.note.level])}</Badge>}
                                        {tester.cell.state === 'solved'
                                            ? t('Solved after {n} minutes', { n: tester.cell.minutes ?? 0 })
                                            : tester.cell.state === 'tried'
                                              ? t('Not solved. Wrong tries: {n}', { n: tester.cell.wrong })
                                              : t('Not tried')}
                                    </span>
                                </div>
                                {tester.note?.text && (
                                    <p dir="auto" className="bg-muted rounded-md p-3 break-words whitespace-pre-wrap">
                                        {tester.note.text}
                                    </p>
                                )}
                            </li>
                        ))}
                    </ul>
                </Part>
            )}
            {isAuthor && <Invite url={url} />}
            {mine && <Review url={url} mine={mine} checked={checked} />}
        </div>
    );
}

function Invite({ url }: { url: string }) {
    const { data, setData, post, processing, errors, reset } = useForm({ user: '' });
    const send = () => post(`${url}/reviewers`, { preserveScroll: true, preserveState: true, onSuccess: () => reset() });

    return (
        <Part
            title={t('Invite a reviewer')}
            about={t('They read everything here, and write to you what they think. They cannot change the problem.')}
        >
            <div className="flex flex-wrap items-start gap-2">
                <InputField
                    label={t('Username')}
                    dir="ltr"
                    value={data.user}
                    onChange={(e) => setData('user', e.target.value)}
                    // This box is inside the form of the problem
                    onKeyDown={(e) => e.key === 'Enter' && (e.preventDefault(), send())}
                    error={errors.user}
                    className="min-w-56 flex-1 sm:max-w-xs"
                />
                <Button type="button" variant="outline" className="mt-[1.375rem]" disabled={processing || !data.user} onClick={send}>
                    {t('Invite')}
                </Button>
            </div>
        </Part>
    );
}

function Review({ url, mine, checked }: { url: string; mine: Reviewer; checked: boolean }) {
    const { data, setData, transform, put, processing, errors } = useForm({ note: mine.note ?? '' });
    const all = errors as Partial<Record<string, string>>;
    const send = (approve: boolean) => (e: FormEvent) => {
        e.preventDefault();
        transform((form) => ({ ...form, approve }));
        put(`${url}/review`, { preserveScroll: true, preserveState: true });
    };

    return (
        <Part
            title={t('What do you think?')}
            about={t('Solve it yourself first. Is the statement clear, are the limits right, and did you see it anywhere before?')}
        >
            <TextareaField
                label={t('Your notes for the author')}
                rows={5}
                maxLength={5000}
                value={data.note}
                onChange={(e) => setData('note', e.target.value)}
                error={all.note}
            />
            <div className="flex flex-wrap items-center gap-2">
                <Button type="button" disabled={processing || !checked || mine.approved} onClick={send(true)}>
                    <Check /> {mine.approved ? t('You approved it') : t('Approve the problem')}
                </Button>
                <Button type="button" variant="outline" disabled={processing} onClick={send(false)}>
                    {mine.approved ? t('Take the approval back') : t('Send the notes only')}
                </Button>
            </div>
            {!checked && <p className="text-muted-foreground text-sm">{t('You can approve it after the check passes.')}</p>}
            <InputError message={all.approve} />
        </Part>
    );
}
