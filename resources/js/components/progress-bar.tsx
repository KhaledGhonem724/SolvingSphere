import { cn } from '@/lib/utils';

export function ProgressBar({ label, value, max = 100, className }: { label: string; value: number; max?: number; className?: string }) {
    return (
        <div
            role="progressbar"
            aria-label={label}
            aria-valuenow={value}
            aria-valuemin={0}
            aria-valuemax={max}
            className={cn('bg-muted h-2 overflow-hidden rounded-full', className)}
        >
            <div className="h-full rounded-full bg-green-600" style={{ width: `${max ? (value / max) * 100 : 0}%` }} />
        </div>
    );
}
