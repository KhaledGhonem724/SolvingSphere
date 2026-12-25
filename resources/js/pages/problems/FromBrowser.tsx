import BrowserButtonSteps from '@/components/browser-button-steps';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { readSentPage, RECEIVE_PATH, type SentPage } from '@/lib/browser-button';
import { t } from '@/lib/i18n';
import { Head, router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

const SITES = 'LeetCode, Codeforces';

/** Problems of sites that open only for people: a button in the bookmarks of the user sends the one on their screen. */
export default function FromBrowser() {
    const [sent] = useState(() => readSentPage(window.location.hash));

    useEffect(() => {
        // The problem is long, so it does not stay in the address. The router starts after this, so it is not used here.
        if (window.location.hash) window.history.replaceState(window.history.state, '', RECEIVE_PATH);
    }, []);

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Other sites'), href: '/sources' },
                { title: t('From your browser'), href: RECEIVE_PATH },
            ]}
        >
            <Head title={t('From your browser')} />
            <div className="mx-auto grid w-full max-w-2xl grid-cols-1 gap-4 p-4">{sent ? <Received page={sent} /> : <Setup />}</div>
        </AppLayout>
    );
}

function Received({ page }: { page: SentPage }) {
    const { errors } = usePage().props;
    const [busy, setBusy] = useState(false);
    // Only its text: what comes from the address is never put on the page as HTML
    const [name, text] = useMemo(() => {
        const body = new DOMParser().parseFromString(page.html, 'text/html').body;
        const title = body.querySelector('.problem-statement .title')?.textContent;
        body.querySelectorAll('.problem-statement .header, script:not([type^="math/tex"])').forEach((part) => part.remove());
        body.querySelectorAll('p, div, li, pre, body > a').forEach((block) => block.append(' '));
        return [title || page.title || page.url, (body.textContent ?? '').replace(/\s+/g, ' ').trim()];
    }, [page]);

    const add = () => router.post(RECEIVE_PATH, { ...page }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    return (
        <Card className="gap-3">
            <CardHeader>
                <CardTitle className="text-lg">
                    <bdi>{name}</bdi>
                </CardTitle>
                <p dir="ltr" className="text-muted-foreground truncate text-start text-xs">
                    {page.url}
                </p>
            </CardHeader>
            <CardContent className="grid gap-3">
                {text && (
                    <p dir="auto" className="text-muted-foreground line-clamp-4 text-sm leading-6">
                        {text.slice(0, 500)}
                    </p>
                )}
                <Button className="justify-self-start" disabled={busy} onClick={add}>
                    <Plus />
                    {busy ? t('Bringing the problem…') : t('Add the problem')}
                </Button>
                <InputError message={errors.url ?? errors.html ?? errors.title} />
            </CardContent>
        </Card>
    );
}

function Setup() {
    return (
        <Card>
            <CardHeader>
                <h1 className="text-xl font-semibold">{t('Bring a problem from your browser')}</h1>
                <p className="text-muted-foreground text-sm leading-6">
                    {t('{sites} open for people and stop programs. With this button, the problem on your screen comes here with its text.', {
                        sites: SITES,
                    })}
                </p>
            </CardHeader>
            <CardContent>
                <BrowserButtonSteps />
                <p className="text-muted-foreground mt-5 border-t pt-4 text-xs leading-5">
                    {t(
                        'The button works only when you press it. It takes the text of the problem, its name and its link, and nothing of your account there.',
                    )}
                </p>
            </CardContent>
        </Card>
    );
}
