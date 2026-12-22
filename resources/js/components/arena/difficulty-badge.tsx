const COLORS: Record<string, string> = {
    easy: 'bg-green-100 text-green-800',
    medium: 'bg-yellow-100 text-yellow-800',
    hard: 'bg-red-100 text-red-800',
};

export default function DifficultyBadge({ difficulty }: { difficulty: string }) {
    return <span className={`rounded-full px-2 py-1 text-xs font-semibold capitalize ${COLORS[difficulty] ?? ''}`}>{difficulty}</span>;
}
