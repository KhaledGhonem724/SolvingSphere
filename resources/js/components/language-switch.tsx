import { Button } from '@/components/ui/button';
import { isRtl, setLocale } from '@/lib/i18n';

export function LanguageSwitch({ className }: { className?: string }) {
    const next = isRtl ? 'en' : 'ar';

    return (
        <Button variant="ghost" size="sm" lang={next} className={className} onClick={() => setLocale(next)}>
            {isRtl ? 'English' : 'العربية'}
        </Button>
    );
}
