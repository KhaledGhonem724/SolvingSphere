import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

const LEVELS: Record<string, [label: string, color: string]> = {
    easy: ['Easy', 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200'],
    medium: ['Medium', 'bg-yellow-100 text-yellow-800 dark:bg-yellow-950 dark:text-yellow-200'],
    hard: ['Hard', 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200'],
};

export default function DifficultyBadge({ difficulty }: { difficulty: string }) {
    const [label, color] = LEVELS[difficulty] ?? [difficulty, ''];

    return <span className={cn('rounded-full px-2 py-1 text-xs font-semibold', color)}>{t(label)}</span>;
}
