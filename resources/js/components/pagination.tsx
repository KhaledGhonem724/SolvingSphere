import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { type Paginated } from '@/types';
import { Link } from '@inertiajs/react';

/** With "keep", what the page remembers (such as chosen rows) stays when going to another one. */
export function Pagination({ page, keep = false }: { page: Paginated<unknown>; keep?: boolean }) {
    if (page.last_page < 2) return null;

    return (
        <nav aria-label={t('Pages')} className="flex items-center justify-center gap-3 text-sm">
            {page.prev_page_url && (
                <Button asChild variant="outline" size="sm">
                    <Link href={page.prev_page_url} preserveState={keep}>
                        {t('Previous')}
                    </Link>
                </Button>
            )}
            <span className="text-muted-foreground">{t('Page {n} of {total}', { n: page.current_page, total: page.last_page })}</span>
            {page.next_page_url && (
                <Button asChild variant="outline" size="sm">
                    <Link href={page.next_page_url} preserveState={keep}>
                        {t('Next')}
                    </Link>
                </Button>
            )}
        </nav>
    );
}
