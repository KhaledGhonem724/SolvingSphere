import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { ClipboardCopy } from 'lucide-react';
import { useState } from 'react';

async function copy(text: string) {
    try {
        await navigator.clipboard.writeText(text);
        return true;
    } catch {
        // Phones on the local network have no clipboard for pages without https
        const box = Object.assign(document.createElement('textarea'), { value: text });
        document.body.append(box);
        box.select();
        const done = document.execCommand('copy');
        box.remove();
        return done;
    }
}

/** Copies a solution and opens the page where another site takes it. The user sends it there, signed in as themselves. */
export default function HandOver({ code, website, url }: { code: string; website: string; url: string }) {
    const [copied, setCopied] = useState<boolean | null>(null);
    const go = async () => {
        setCopied(await copy(code));
        window.open(url, '_blank', 'noopener');
    };

    return (
        <div className="grid gap-2">
            <Button type="button" variant="outline" className="justify-self-start" disabled={!code.trim()} onClick={go}>
                <ClipboardCopy />
                {t('Copy the code and send it on {site}', { site: website })}
            </Button>
            <p role="status" className="text-muted-foreground text-xs empty:hidden">
                {copied === true && t('The code is copied. Paste it there, choose the language and send it.')}
                {copied === false && t('The browser did not let us copy. Select the code and copy it yourself.')}
            </p>
        </div>
    );
}
