import { InputField } from '@/components/field';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { copyText } from '@/lib/clipboard';
import { t, timeAgo } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { router, useForm, usePoll } from '@inertiajs/react';
import { Check, Copy, ExternalLink, RefreshCw } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';

const NUMBERS = {
    rating: 'Rating',
    best_rating: 'Highest rating',
    title: 'Rank title',
    contests: 'Rated contests',
    solved: 'Solved Problems',
    place: 'Place by solved problems',
    submissions: 'Solutions Submitted',
    points: 'Points',
};

export interface Account {
    website: string;
    /** Whether the site tells which problems were solved, and not only how many */
    lists_solved: boolean;
    handle: string | null;
    url: string | null;
    /** The code that shows the account is theirs, and where it goes. Null once that is done. */
    proof: { code: string; page: string; box: string } | null;
    status: 'unproven' | 'waiting' | 'done' | 'failed' | null;
    error: string | null;
    synced_at: string | null;
    /** The solved ones that are marked here */
    solved: number | null;
    /** What the site shows about the user. A number it does not give is left out. */
    profile: Partial<Record<keyof typeof NUMBERS, number | string>> | null;
}

/** The accounts of the user on other sites: link them, and see their numbers. */
export function LinkedAccounts({ accounts, wide = false }: { accounts: Account[]; wide?: boolean }) {
    const waiting = accounts.some((account) => account.status === 'waiting');
    const { start, stop } = usePoll(3000, { only: ['accounts', 'problems'] }, { autoStart: false });

    useEffect(() => {
        if (waiting) start();
        return stop;
        // The functions are new on every render
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [waiting]);

    return (
        <Card className="gap-3">
            <CardHeader>
                <CardTitle>{t('Your accounts on other sites')}</CardTitle>
                <p className="text-muted-foreground text-sm">
                    {t('Write your user name there, then show that the account is yours with a code. We never ask for its password.')}
                </p>
            </CardHeader>
            <CardContent className={cn('grid gap-5', wide && 'lg:grid-cols-3')}>
                {accounts.map((account) => (
                    <AccountForm key={account.website} account={account} />
                ))}
            </CardContent>
        </Card>
    );
}

function AccountForm({ account }: { account: Account }) {
    const { data, setData, post, processing, errors } = useForm({ website: account.website, handle: account.handle ?? '' });
    const waiting = account.status === 'waiting';
    const same = account.handle !== null && data.handle === account.handle;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post('/sources/accounts', { preserveScroll: true, preserveState: true });
    };

    return (
        <form onSubmit={submit} className="grid content-start gap-2">
            <InputField
                label={account.website}
                aria-label={t('User name on {site}', { site: account.website })}
                dir="ltr"
                required
                maxLength={50}
                autoComplete="off"
                value={data.handle}
                error={errors.handle}
                onChange={(e) => setData('handle', e.target.value)}
            />
            {same && account.proof && <Proof website={account.website} {...account.proof} />}
            <div className="flex flex-wrap gap-2">
                <Button type="submit" size="sm" variant="secondary" disabled={processing || (waiting && same)}>
                    {same && <RefreshCw className={cn(waiting && 'animate-spin')} />}
                    {!same ? t('Link the account') : account.proof ? t('I saved the code, check it') : t('Read again')}
                </Button>
                {account.handle && (
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        onClick={() =>
                            router.delete(`/sources/accounts/${account.website}`, { preserveScroll: true, onSuccess: () => setData('handle', '') })
                        }
                    >
                        {t('Remove')}
                    </Button>
                )}
            </div>
            {account.status && (account.status !== 'unproven' || account.error) && (
                <div role="status" className="text-muted-foreground grid gap-1 text-xs">
                    {waiting && <p>{t('Reading your account…')}</p>}
                    {!waiting && account.error && <p className="text-destructive">{t(account.error)}</p>}
                    {account.status === 'done' && account.solved !== null && (
                        <p>{t('Solved problems marked here: {n}', { n: account.solved })}</p>
                    )}
                    {account.status === 'done' && account.synced_at && (
                        <p>
                            {t('Last updated:')} {timeAgo(account.synced_at)}
                        </p>
                    )}
                </div>
            )}
            {account.profile && Object.keys(account.profile).length > 0 && <Numbers profile={account.profile} />}
            {account.status === 'done' && !account.lists_solved && (
                <p className="text-muted-foreground text-xs">
                    {t('{site} does not say which problems you solved before, so mark those here yourself.', { site: account.website })}
                </p>
            )}
            {account.status === 'done' && account.url && (
                <a href={account.url} target="_blank" rel="noopener noreferrer" className="flex items-center gap-1 text-xs hover:underline">
                    <ExternalLink className="size-3" aria-hidden />
                    {t('Your page on {site}', { site: account.website })}
                </a>
            )}
        </form>
    );
}

function Proof({ website, code, page, box }: { website: string } & NonNullable<Account['proof']>) {
    const [copied, setCopied] = useState(false);
    const copy = async () => setCopied(await copyText(code));

    return (
        <div className="bg-muted/50 grid gap-2 rounded-lg border p-3 text-xs leading-5">
            <p className="font-medium">{t('Show that this account is yours')}</p>
            <ol className="list-decimal space-y-1 ps-4">
                <li>{t('Copy this code:')}</li>
                <li>
                    <a href={page} target="_blank" rel="noopener noreferrer" className="underline">
                        {t('Open your settings on {site}', { site: website })}
                    </a>{' '}
                    {t('then put the code in the “{box}” box and save.', { box })}
                </li>
                <li>{t('Come back and press the button below. You can remove the code there afterwards.')}</li>
            </ol>
            <div className="flex flex-wrap items-center gap-2">
                <code dir="ltr" className="bg-background rounded border px-2 py-1 font-mono text-sm select-all">
                    {code}
                </code>
                <Button type="button" size="sm" variant="outline" onClick={copy}>
                    {copied ? <Check /> : <Copy />}
                    {copied ? t('Copied!') : t('Copy the code')}
                </Button>
            </div>
        </div>
    );
}

function Numbers({ profile }: { profile: NonNullable<Account['profile']> }) {
    return (
        <dl className="divide-y rounded-lg border text-sm">
            {(Object.keys(NUMBERS) as (keyof typeof NUMBERS)[]).map((name) => {
                const value = profile[name];

                return (
                    value !== undefined && (
                        <div key={name} className="flex flex-wrap items-baseline justify-between gap-x-3 px-3 py-1.5">
                            <dt className="text-muted-foreground">{t(NUMBERS[name])}</dt>
                            <dd className="font-medium">
                                <bdi>{typeof value === 'number' ? value.toLocaleString('en') : value}</bdi>
                            </dd>
                        </div>
                    )
                );
            })}
        </dl>
    );
}
