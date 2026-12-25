import { t } from '@/lib/i18n';
import { type ProblemState } from '@/types';
import { Check, CircleDashed } from 'lucide-react';

export const STATES = { solved: 'Solved', attempted: 'Tried', todo: 'Not tried' };

/** What the user did with a problem */
export function StateIcon({ state }: { state?: ProblemState | null }) {
    if (!state) return <span className="sr-only">{t(STATES.todo)}</span>;
    const Icon = state === 'solved' ? Check : CircleDashed;

    return (
        <span title={t(STATES[state])}>
            <Icon className={state === 'solved' ? 'size-4 text-green-600' : 'size-4 text-amber-600'} aria-hidden />
            <span className="sr-only">{t(STATES[state])}</span>
        </span>
    );
}
