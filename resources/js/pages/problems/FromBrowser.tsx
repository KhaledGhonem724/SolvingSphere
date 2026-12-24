import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { browserButton, readSentPage, RECEIVE_PATH, type SentPage } from '@/lib/browser-button';
import { copyText } from '@/lib/clipboard';
import { t } from '@/lib/i18n';
import { Head, router, usePage } from '@inertiajs/react';
import { BookmarkPlus, ClipboardCopy, Plus } from 'lucide-react';
import { type ReactNode, useEffect, useMemo, useRef, useState } from 'react';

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
    const link = useRef<HTMLAnchorElement>(null);
    const [pressed, setPressed] = useState(false);
    const [copied, setCopied] = useState<boolean | null>(null);
    const code = useMemo(() => browserButton(window.location.origin), []);

    // React does not write addresses that hold code
    useEffect(() => link.current?.setAttribute('href', code), [code]);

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
                <ol className="grid gap-5">
                    <Step n={1} title={t('Put the button in your bookmarks, one time only')}>
                        <a
                            ref={link}
                            draggable
                            onClick={(e) => {
                                e.preventDefault();
                                setPressed(true);
                            }}
                            className="bg-primary text-primary-foreground inline-flex cursor-grab items-center gap-2 justify-self-start rounded-md px-4 py-2 text-sm font-medium"
                        >
                            <BookmarkPlus className="size-4" aria-hidden />
                            {t('Add to SolvingSphere')}
                        </a>
                        <p>{t('Drag it with the mouse to the bookmarks bar. If the bar is hidden, press Ctrl+Shift+B first.')}</p>
                        {pressed && (
                            <p role="status" className="font-medium">
                                {t('It works from the bookmarks bar, on the page of the problem. Drag it there.')}
                            </p>
                        )}
                        <details>
                            <summary className="text-muted-foreground cursor-pointer">{t('I cannot drag it, or I am on a phone')}</summary>
                            <div className="mt-2 grid justify-items-start gap-2">
                                <p>
                                    {t(
                                        'Copy the code, save any page in your bookmarks, then edit that bookmark and paste the code in place of its address.',
                                    )}
                                </p>
                                <Button size="sm" variant="outline" onClick={async () => setCopied(await copyText(code))}>
                                    <ClipboardCopy />
                                    {t('Copy the code of the button')}
                                </Button>
                                <p role="status" className="empty:hidden">
                                    {copied === true && t('Copied!')}
                                    {copied === false && t('The browser did not let us copy. Select the code and copy it yourself.')}
                                </p>
                            </div>
                        </details>
                    </Step>
                    <Step n={2} title={t('Open the problem on its site')}>
                        <p>{t('Wait until its text is on the screen.')}</p>
                    </Step>
                    <Step n={3} title={t('Press the button in your bookmarks')}>
                        <p>
                            {t('This page opens with the problem in it. Press “{button}”, and it is here for everybody.', {
                                button: t('Add the problem'),
                            })}
                        </p>
                    </Step>
                </ol>
                <p className="text-muted-foreground mt-5 border-t pt-4 text-xs leading-5">
                    {t(
                        'The button works only when you press it. It takes the text of the problem, its name and its link, and nothing of your account there.',
                    )}
                </p>
            </CardContent>
        </Card>
    );
}

function Step({ n, title, children }: { n: number; title: string; children: ReactNode }) {
    return (
        <li className="flex gap-3">
            <span aria-hidden className="bg-muted flex size-7 shrink-0 items-center justify-center rounded-full text-sm font-semibold">
                {n}
            </span>
            <div className="grid min-w-0 flex-1 gap-2 text-sm leading-6">
                <h2 className="font-semibold">{title}</h2>
                {children}
            </div>
        </li>
    );
}
