import DifficultyBadge from '@/components/arena/difficulty-badge';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { api, reasonOf } from '@/lib/api';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Check, CircleDashed, Plus } from 'lucide-react';
import { useEffect, useState } from 'react';

export interface PickedProblem {
    problem_handle: string;
    title: string;
    website: string;
    difficulty: string | null;
    state: 'solved' | 'attempted' | null;
}

interface ProblemPickerProps {
    /** Handles that are in the list now */
    chosen: string[];
    /** One click adds, and another takes out again */
    onToggle: (problem: PickedProblem, add: boolean) => void;
    /** Only problems whose result we can know */
    judged?: boolean;
    /** No more can be added */
    full?: boolean;
}

type Search = { q: string; difficulty: string; tag: string; todo: boolean };
type Page = { problems: PickedProblem[]; more: boolean };

const SELECT =
    'border-input bg-background focus-visible:ring-ring/50 h-9 min-w-0 rounded-md border px-2 text-sm outline-none focus-visible:ring-[3px]';

const pickerPage = (query: Record<string, string>, signal?: AbortSignal) =>
    api<Page>(`/problem-picker?${new URLSearchParams(query)}`, 'GET', undefined, signal);

/** Finds problems by name, difficulty and tag, and adds them with one click. */
export function ProblemPicker({ chosen, onToggle, judged, full }: ProblemPickerProps) {
    const [search, setSearch] = useState<Search>({ q: '', difficulty: '', tag: '', todo: false });
    const [tags, setTags] = useState<Array<{ id: number; name: string }>>([]);
    const [found, setFound] = useState<Page | null>(null);
    const [page, setPage] = useState(1);
    const [error, setError] = useState('');

    const change = (values: Partial<Search>) => {
        setSearch((now) => ({ ...now, ...values }));
        setPage(1);
    };

    useEffect(() => {
        // Without them the other ways to search still work
        api<typeof tags>('/problem-tags')
            .then(setTags)
            .catch(() => {});
    }, []);

    useEffect(() => {
        const controller = new AbortController();
        const timer = setTimeout(
            () => {
                const { q, difficulty, tag, todo } = search;
                const query = { q, difficulty, tag, page: String(page), ...(todo && { todo: '1' }), ...(judged && { judged: '1' }) };
                pickerPage(query, controller.signal)
                    .then((next) => {
                        setFound((now) => (page > 1 && now ? { ...next, problems: [...now.problems, ...next.problems] } : next));
                        setError('');
                    })
                    .catch((reason) => !controller.signal.aborted && setError(reasonOf(reason)));
            },
            page === 1 && search.q ? 250 : 0,
        );

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [search, page, judged]);

    return (
        <div className="grid min-w-0 gap-3 rounded-lg border p-3">
            <div className="grid gap-2 sm:grid-cols-[1fr_auto_auto]">
                <Input
                    type="search"
                    dir="auto"
                    value={search.q}
                    onChange={(e) => change({ q: e.target.value })}
                    // It searches while typing, and may sit in a form that is not finished yet
                    onKeyDown={(e) => e.key === 'Enter' && e.preventDefault()}
                    aria-label={t('Search for a problem')}
                    placeholder={t('Search for a problem')}
                />
                <select
                    className={SELECT}
                    aria-label={t('Difficulty')}
                    value={search.difficulty}
                    onChange={(e) => change({ difficulty: e.target.value })}
                >
                    <option value="">{t('Any difficulty')}</option>
                    <option value="easy">{t('Easy')}</option>
                    <option value="medium">{t('Medium')}</option>
                    <option value="hard">{t('Hard')}</option>
                </select>
                <select
                    className={cn(SELECT, 'sm:max-w-44')}
                    aria-label={t('Tag')}
                    value={search.tag}
                    onChange={(e) => change({ tag: e.target.value })}
                >
                    <option value="">{t('Any tag')}</option>
                    {tags.map((tag) => (
                        <option key={tag.id} value={tag.id}>
                            {tag.name}
                        </option>
                    ))}
                </select>
            </div>
            <label className="flex items-center gap-2 text-sm">
                <Checkbox checked={search.todo} onCheckedChange={(on) => change({ todo: on === true })} />
                {t('Only what I did not try yet')}
            </label>
            <InputError role="alert" message={error && t(error)} />
            {found && (
                <ul aria-label={t('Problems')} className="grid max-h-80 min-w-0 overflow-y-auto">
                    {found.problems.map((problem) => {
                        const inside = chosen.includes(problem.problem_handle);

                        return (
                            <li key={problem.problem_handle} className="flex min-w-0 items-center gap-2 border-b px-1 py-1.5 last:border-0">
                                <span className="grid min-w-0 flex-1">
                                    <span className="flex min-w-0 items-center gap-1.5 text-sm">
                                        <bdi className="truncate">{problem.title}</bdi>
                                        <ProblemState state={problem.state} />
                                    </span>
                                    <span className="text-muted-foreground text-xs">{problem.website}</span>
                                </span>
                                {problem.difficulty && <DifficultyBadge difficulty={problem.difficulty} />}
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={inside ? 'secondary' : 'outline'}
                                    disabled={!inside && full}
                                    aria-pressed={inside}
                                    aria-label={t(inside ? 'Take out {name}' : 'Add {name}', { name: problem.title })}
                                    onClick={() => onToggle(problem, !inside)}
                                >
                                    {inside ? <Check /> : <Plus />}
                                    <span className="hidden sm:inline">{t(inside ? 'Added' : 'Add')}</span>
                                </Button>
                            </li>
                        );
                    })}
                </ul>
            )}
            {found?.problems.length === 0 && <p className="text-muted-foreground text-sm">{t('No problems match these filters.')}</p>}
            {found?.more && (
                <Button type="button" variant="ghost" size="sm" className="justify-self-start" onClick={() => setPage(page + 1)}>
                    {t('Show more')}
                </Button>
            )}
        </div>
    );
}

function ProblemState({ state }: { state: PickedProblem['state'] }) {
    if (!state) return null;
    const Icon = state === 'solved' ? Check : CircleDashed;

    return (
        <Icon
            className={cn('size-3.5 shrink-0', state === 'solved' ? 'text-green-600' : 'text-amber-600')}
            aria-label={t(state === 'solved' ? 'Solved' : 'Tried')}
        />
    );
}
