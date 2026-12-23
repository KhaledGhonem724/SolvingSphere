import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { type Paginated } from '@/types';
import { Link } from '@inertiajs/react';

export function Pagination({ page }: { page: Paginated<unknown> }) {
    if (page.last_page < 2) return null;

    return (
        <nav aria-label={t('Pages')} className="flex items-center justify-center gap-3 text-sm">
            {page.prev_page_url && (
                <Button asChild variant="outline" size="sm">
                    <Link href={page.prev_page_url}>{t('Previous')}</Link>
                </Button>
            )}
            <span className="text-muted-foreground">{t('Page {n} of {total}', { n: page.current_page, total: page.last_page })}</span>
            {page.next_page_url && (
                <Button asChild variant="outline" size="sm">
                    <Link href={page.next_page_url}>{t('Next')}</Link>
                </Button>
            )}
        </nav>
    );
}
