interface Tagged {
    difficulty: string | null;
    tags: Array<{ id: number; name: string }>;
}

/** The tags without the one that only repeats the difficulty. */
export const topicTags = ({ difficulty, tags }: Tagged) => tags.filter((tag) => tag.name.toLowerCase() !== difficulty);
