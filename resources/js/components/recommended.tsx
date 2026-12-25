import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { type Container } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { Star, StarOff } from 'lucide-react';
import { useState } from 'react';

/** Shows that the staff chose this sheet, topic or roadmap as a good one. */
export function RecommendedMark() {
    return (
        <Badge className="border-transparent bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200">
            <Star className="fill-current" aria-hidden /> {t('Recommended')}
        </Badge>
    );
}

interface RecommendButtonProps {
    type: 'sheet' | 'topic' | 'roadmap';
    list: Pick<Container, 'id' | 'visibility' | 'recommended_at'>;
}

/** Only for the staff who may recommend. */
export function RecommendButton({ type, list }: RecommendButtonProps) {
    const [busy, setBusy] = useState(false);
    if (!usePage().props.auth.authorities.includes('manage_containers')) return null;

    if (list.visibility !== 'public') {
        return <p className="text-muted-foreground w-full self-center text-xs sm:w-auto">{t('To recommend it, let everybody see it first.')}</p>;
    }

    const recommended = !!list.recommended_at;

    return (
        <Button
            variant="outline"
            size="sm"
            disabled={busy}
            onClick={() =>
                router.put(
                    `/recommended/${type}/${list.id}`,
                    { recommended: !recommended },
                    { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
                )
            }
        >
            {recommended ? <StarOff /> : <Star />} {t(recommended ? 'Stop recommending' : 'Recommend')}
        </Button>
    );
}
