import { Button } from '@/components/ui/button';
import { type Paginated } from '@/types';
import { Link } from '@inertiajs/react';

export function Pagination({ page }: { page: Paginated<unknown> }) {
    if (page.last_page < 2) return null;

    return (
        <nav aria-label="Pages" className="flex items-center justify-center gap-3 text-sm">
            {page.prev_page_url && (
                <Button asChild variant="outline" size="sm">
                    <Link href={page.prev_page_url}>Previous</Link>
                </Button>
            )}
            <span className="text-muted-foreground">
                Page {page.current_page} of {page.last_page}
            </span>
            {page.next_page_url && (
                <Button asChild variant="outline" size="sm">
                    <Link href={page.next_page_url}>Next</Link>
                </Button>
            )}
        </nav>
    );
}
