import { type Program, type ProgramName, type Solution } from '@/lib/workshop';

export type DraftForm = {
    title: string;
    statement: string;
    difficulty: string;
    tags: string[];
    explanation: string;
    time_limit: string;
    memory_limit: string;
    compare: string;
    samples: Array<{ input: string }>;
    manual: Array<{ input: string }>;
    script: string;
    stress: string;
    programs: Record<ProgramName, Program | null>;
    solutions: Solution[];
};

export interface TabProps {
    data: DraftForm;
    setData: <K extends keyof DraftForm>(field: K, value: DraftForm[K]) => void;
    errors: Partial<Record<string, string>>;
}
