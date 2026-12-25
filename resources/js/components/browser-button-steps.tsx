import { Button } from '@/components/ui/button';
import { browserButton } from '@/lib/browser-button';
import { copyText } from '@/lib/clipboard';
import { t } from '@/lib/i18n';
import { BookmarkPlus, ClipboardCopy, ExternalLink } from 'lucide-react';
import { type ReactNode, useEffect, useMemo, useRef, useState } from 'react';

/** How to bring a problem with the button in the bookmarks. With a problem, the second step opens it. */
export default function BrowserButtonSteps({ problem }: { problem?: { website: string; link: string } }) {
    return (
        <ol className="grid gap-5">
            <Step n={1} title={t('Put the button in your bookmarks, one time only')}>
                <TheButton />
            </Step>
            <Step n={2} title={t('Open the problem on its site')}>
                {problem && (
                    <Button asChild size="sm" variant="outline" className="justify-self-start">
                        <a href={problem.link} target="_blank" rel="noopener noreferrer">
                            <ExternalLink />
                            {t('Open on {site}', { site: problem.website })}
                        </a>
                    </Button>
                )}
                <p>{t('Wait until its text is on the screen.')}</p>
            </Step>
            <Step n={3} title={t('Press the button in your bookmarks')}>
                <p>
                    {t('A page opens here with the problem in it. Press “{button}”, and it is here for everybody.', {
                        button: t('Add the problem'),
                    })}
                </p>
            </Step>
        </ol>
    );
}

function TheButton() {
    const link = useRef<HTMLAnchorElement>(null);
    const [pressed, setPressed] = useState(false);
    const [copied, setCopied] = useState<boolean | null>(null);
    const code = useMemo(() => browserButton(window.location.origin), []);

    // React does not write addresses that hold code
    useEffect(() => link.current?.setAttribute('href', code), [code]);

    return (
        <>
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
                    <p>{t('Copy the code, save any page in your bookmarks, then edit that bookmark and paste the code in place of its address.')}</p>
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
        </>
    );
}

function Step({ n, title, children }: { n: number; title: string; children: ReactNode }) {
    return (
        <li className="flex gap-3">
            <span aria-hidden className="bg-muted flex size-7 shrink-0 items-center justify-center rounded-full text-sm font-semibold">
                {n}
            </span>
            <div className="grid min-w-0 flex-1 gap-2 text-sm leading-6">
                <p className="font-semibold">{title}</p>
                {children}
            </div>
        </li>
    );
}
