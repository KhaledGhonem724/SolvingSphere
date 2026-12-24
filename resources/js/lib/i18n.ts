import ar from '@/lang/ar';

/** Set by the server from the "locale" cookie. Changing it reloads the page, so it never changes while a page is open. */
export const locale = typeof document !== 'undefined' && document.documentElement.lang === 'ar' ? 'ar' : 'en';
export const isRtl = locale === 'ar';

// Numbers in the text are written with Latin digits, so dates use them too
const intl = isRtl ? 'ar-EG-u-nu-latn' : 'en';

/**
 * The text in the visitor's language. The English text is the key, and is shown when there is no translation.
 * t('{n} members', { n: 3 }) → '3 members'
 */
export function t(text: string, values: Record<string, string | number> = {}): string {
    const translated = (isRtl && (ar as Record<string, string>)[text]) || text;

    return translated.replace(/\{(\w+)\}/g, (match, name) => String(values[name] ?? match));
}

export function setLocale(next: 'en' | 'ar') {
    document.cookie = `locale=${next};path=/;max-age=${365 * 24 * 60 * 60};SameSite=Lax`;
    window.location.reload();
}

export const formatDate = (date: string) => new Date(date).toLocaleDateString(intl, { dateStyle: 'medium' });
export const formatDateTime = (date: string) => new Date(date).toLocaleString(intl, { dateStyle: 'medium', timeStyle: 'short' });
export const formatDay = (date: string) => new Date(`${date}T00:00:00`).toLocaleDateString(intl, { day: 'numeric', month: 'short' });
export const formatWeekday = (date: string) => new Date(`${date}T00:00:00`).toLocaleDateString(intl, { weekday: 'short' });

/** '3 days', with the right Arabic plural */
export const formatDays = (days: number) => new Intl.NumberFormat(intl, { style: 'unit', unit: 'day', unitDisplay: 'long' }).format(days);

/** '5 minutes ago' */
export function timeAgo(date: string): string {
    const seconds = Math.max(0, (Date.now() - new Date(date).getTime()) / 1000);
    const units = [
        ['year', 31536000],
        ['month', 2592000],
        ['week', 604800],
        ['day', 86400],
        ['hour', 3600],
        ['minute', 60],
    ] as const;
    const unit = units.find(([, size]) => seconds >= size);

    return new Intl.RelativeTimeFormat(intl, { numeric: 'auto' }).format(unit ? -Math.floor(seconds / unit[1]) : 0, unit?.[0] ?? 'second');
}

/** '3 hours', '1.5 hours' or '2 days', with the right Arabic plural */
export function formatLength(from: string, to: string): string {
    const hours = (new Date(to).getTime() - new Date(from).getTime()) / 3600000;
    const [amount, unit] = hours >= 48 ? [hours / 24, 'day'] : hours >= 1 ? [hours, 'hour'] : [hours * 60, 'minute'];

    return new Intl.NumberFormat(intl, { style: 'unit', unit, unitDisplay: 'long', maximumFractionDigits: 1 }).format(amount);
}
