// The looks and words of what app/Services/KidsRewards.php counts.

export interface Streak {
    current: number;
    longest: number;
    total: number;
    today: boolean;
    week: Array<{ day: string; played: boolean }>;
}

export const BADGES: Record<string, { icon: string; title: string; how: string }> = {
    first: { icon: '🐣', title: 'First step', how: 'Solve your first level.' },
    three: { icon: '🌟', title: 'Three stars', how: 'Get three stars in one level.' },
    explorer: { icon: '🧭', title: 'Explorer', how: 'Solve a level in each of the three games.' },
    repeat: { icon: '🔁', title: 'Friend of loops', how: 'Solve "A long road" in the maze.' },
    if: { icon: '🤔', title: 'Thinks first', how: 'Solve "Is there a road?" in the maze.' },
    'streak-3': { icon: '🔥', title: 'Warm start', how: 'Reach a streak of 3 days.' },
    'streak-7': { icon: '🚀', title: 'Lift-off', how: 'Reach a streak of 7 days.' },
    'days-14': { icon: '📅', title: 'Old friend', how: 'Play on 14 days, in any order.' },
    'stars-20': { icon: '✨', title: '20 stars', how: 'Collect 20 stars.' },
    'stars-45': { icon: '💫', title: '45 stars', how: 'Collect 45 stars.' },
    order: { icon: '🧩', title: 'Tidy mind', how: 'Solve all the levels of putting in order.' },
    draw: { icon: '🎨', title: 'Artist', how: 'Solve all the drawing levels.' },
    maze: { icon: '🗺️', title: 'Knows every road', how: 'Solve all the levels of the maze.' },
    all: { icon: '🏆', title: 'Every star', how: 'Get three stars in every level.' },
};

export const HATS: Record<string, { icon: string; title: string }> = {
    cap: { icon: '🧢', title: 'Cap' },
    bow: { icon: '🎀', title: 'Bow' },
    headphones: { icon: '🎧', title: 'Headphones' },
    flower: { icon: '🌸', title: 'Flower' },
    helmet: { icon: '⛑️', title: 'Helmet' },
    graduate: { icon: '🎓', title: 'Graduation cap' },
    top: { icon: '🎩', title: 'Top hat' },
    crown: { icon: '👑', title: 'Crown' },
};

export const THEMES: Record<string, { title: string; page: string; dot: string }> = {
    sky: { title: 'Sky', page: 'from-sky-100 to-white dark:from-slate-900 dark:to-slate-950', dot: 'from-sky-300 to-sky-500' },
    candy: { title: 'Candy', page: 'from-pink-100 to-violet-50 dark:from-fuchsia-950 dark:to-slate-950', dot: 'from-pink-300 to-violet-400' },
    forest: { title: 'Forest', page: 'from-emerald-100 to-lime-50 dark:from-emerald-950 dark:to-slate-950', dot: 'from-emerald-400 to-lime-400' },
    sunset: { title: 'Sunset', page: 'from-orange-200 to-rose-50 dark:from-orange-950 dark:to-slate-950', dot: 'from-orange-400 to-rose-400' },
    space: { title: 'Space', page: 'from-indigo-200 to-violet-50 dark:from-indigo-950 dark:to-black', dot: 'from-indigo-600 to-violet-900' },
};

/** Names for how far a child is, by stars */
const RANKS = [
    { at: 0, icon: '🌱', title: 'Seed' },
    { at: 8, icon: '🌿', title: 'Sprout' },
    { at: 20, icon: '🌳', title: 'Tree' },
    { at: 36, icon: '⛰️', title: 'Mountain' },
    { at: 54, icon: '🌙', title: 'Moon' },
    { at: 72, icon: '☀️', title: 'Sun' },
];

export function rankOf(stars: number) {
    const at = RANKS.findLastIndex((rank) => stars >= rank.at);
    return { ...RANKS[at], next: RANKS[at + 1] ?? null };
}
