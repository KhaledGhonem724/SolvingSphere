interface Tagged {
    difficulty: string | null;
    tags: Array<{ id: number; name: string }>;
}

/** The tags without the one that only repeats the difficulty. */
export const topicTags = ({ difficulty, tags }: Tagged) => tags.filter((tag) => tag.name.toLowerCase() !== difficulty);

/** Answered without writing code. */
export const isQuiz = (type: string) => type === 'output' || type === 'choice';

export const PROBLEM_TYPES: Record<string, string> = {
    code: 'Write a program',
    fix: 'Fix the code',
    output: 'Predict the output',
    choice: 'Multiple choice',
    sql: 'SQL query',
};

export const LANGUAGES: Record<string, string> = {
    python: 'Python',
    javascript: 'JavaScript',
    sql: 'SQL',
    cpp: 'C++',
    java: 'Java',
    text: 'Quiz answer',
};
