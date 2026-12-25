export const AVATARS: Record<string, string> = {
    lion: '🦁',
    cat: '🐱',
    panda: '🐼',
    fox: '🦊',
    rabbit: '🐰',
    owl: '🦉',
    turtle: '🐢',
    whale: '🐳',
    robot: '🤖',
    rocket: '🚀',
};

export const WORLDS = {
    maze: { icon: '🤖', title: 'The maze', color: 'bg-sky-100 border-sky-300 dark:bg-sky-950 dark:border-sky-800' },
    draw: { icon: '✏️', title: 'Drawing', color: 'bg-amber-100 border-amber-300 dark:bg-amber-950 dark:border-amber-800' },
    order: { icon: '🧩', title: 'Put in order', color: 'bg-emerald-100 border-emerald-300 dark:bg-emerald-950 dark:border-emerald-800' },
} as const;
