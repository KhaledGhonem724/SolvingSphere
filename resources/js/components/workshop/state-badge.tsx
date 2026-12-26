import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type DraftState, STATES } from '@/lib/workshop';

export function DraftBadge({ state }: { state: DraftState }) {
    const { label, color } = STATES[state];

    return <span className={cn('rounded-full px-2 py-1 text-xs font-semibold whitespace-nowrap', color)}>{t(label)}</span>;
}
