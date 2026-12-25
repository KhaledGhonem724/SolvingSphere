import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { usePage } from '@inertiajs/react';

/** The message a controller leaves with ->with('success' | 'warning' | 'error', ...). */
export function FlashMessage() {
    const { flash } = usePage().props;
    const colors = {
        success: 'border-green-600/30 bg-green-50 text-green-900 dark:bg-green-950 dark:text-green-100',
        warning: 'border-amber-600/30 bg-amber-50 text-amber-900 dark:bg-amber-950 dark:text-amber-100',
        error: 'border-red-600/30 bg-red-50 text-red-900 dark:bg-red-950 dark:text-red-100',
    };

    return (['success', 'warning', 'error'] as const).map(
        (kind) =>
            flash[kind] && (
                <p
                    key={kind}
                    dir="auto"
                    role={kind === 'error' ? 'alert' : 'status'}
                    className={cn('mx-4 mt-4 rounded-md border px-4 py-2 text-sm', colors[kind])}
                >
                    {t(flash[kind])}
                </p>
            ),
    );
}
