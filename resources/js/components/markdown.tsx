import { cn } from '@/lib/utils';

/** Text the server has already turned from Markdown into safe HTML. */
export function Markdown({ html, className }: { html: string; className?: string }) {
    return <div dir="auto" className={cn('markdown', className)} dangerouslySetInnerHTML={{ __html: html }} />;
}
