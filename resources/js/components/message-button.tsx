import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { MessageCircle } from 'lucide-react';

/** Opens the private chat with someone. */
export function MessageButton({ handle, variant = 'outline' }: { handle: string; variant?: 'outline' | 'ghost' }) {
    return (
        <Button
            variant={variant}
            size="sm"
            onClick={() => router.post('/chat', { user_handle: handle }, { preserveScroll: true, onError: (errors) => alert(t(errors.user_handle)) })}
        >
            <MessageCircle /> {t('Send message')}
        </Button>
    );
}
