import InputError from '@/components/input-error';
import { type PickedProblem, ProblemPicker } from '@/components/problem-picker';
import { SheetImport, type SheetProblem } from '@/components/sheet-import';
import { Button } from '@/components/ui/button';
import { DraftBadge } from '@/components/workshop/state-badge';
import { api } from '@/lib/api';
import { t } from '@/lib/i18n';
import { type DraftState } from '@/lib/workshop';
import { Link } from '@inertiajs/react';
import { ArrowUp, Lock, Plus, X } from 'lucide-react';
import { useEffect, useState } from 'react';

/** From the workshop. Those that somebody else put in the contest have no title here. */
export interface SecretProblem {
    problem_handle: string;
    title: string | null;
    state: DraftState | null;
}

interface ProblemListFieldProps {
    /** Handles, in order */
    value: string[];
    onChange: (value: string[]) => void;
    /** All errors of the form: those of the list start with "problems" */
    errors: Partial<Record<string, string>>;
    max: number;
    /** Problems that nobody else sees, for a contest */
    secret?: SecretProblem[];
    /** Only problems that are judged here, not on another site */
    here?: boolean;
    /** Only problems of the workshop that are ready, for a final */
    onlyNew?: boolean;
}

/** The problems of an assignment, a contest or a week. */
export function ProblemListField({ value, onChange, errors, max, secret = [], here, onlyNew = false }: ProblemListFieldProps) {
    const [picking, setPicking] = useState(value.length === 0 && !onlyNew);
    // The form keeps handles only
    const [titles, setTitles] = useState<Record<string, string>>(() =>
        Object.fromEntries(secret.map((problem) => [problem.problem_handle, problem.title ?? t('A secret problem')])),
    );
    const isSecret = (handle: string) => secret.some((problem) => problem.problem_handle === handle);
    const mine = secret.filter((problem) => problem.title !== null);
    const [taken, setTaken] = useState('');
    const know = (problems: SheetProblem[]) =>
        setTitles((now) => ({ ...now, ...Object.fromEntries(problems.map((problem) => [problem.problem_handle, problem.title])) }));

    useEffect(() => {
        if (value.length === 0) return;
        const query = new URLSearchParams(value.map((handle) => ['handles[]', handle]));
        // Without the titles the handles are shown
        api<{ problems: PickedProblem[] }>(`/problem-picker?${query}`)
            .then(({ problems }) => know(problems))
            .catch(() => {});
        // Only what the form starts with. The picker knows the titles of the others
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const toggle = (problem: PickedProblem, add: boolean) => {
        know([problem]);
        onChange(add ? [...value, problem.problem_handle] : value.filter((handle) => handle !== problem.problem_handle));
    };
    const takeSheet = (sheet: string, problems: SheetProblem[], leftOut: number) => {
        const fresh = problems.filter((problem) => !value.includes(problem.problem_handle));
        const added = fresh.slice(0, max - value.length);
        know(added);
        onChange([...value, ...added.map((problem) => problem.problem_handle)]);
        setTaken(
            [
                t('Taken from {name}: {n}.', { name: sheet, n: added.length }),
                fresh.length > added.length && t('There was no room for {n}.', { n: fresh.length - added.length }),
                leftOut > 0 && t('Left out, because we cannot know their result: {n}.', { n: leftOut }),
            ]
                .filter(Boolean)
                .join(' '),
        );
    };
    const moveUp = (index: number) => onChange([...value.slice(0, index - 1), value[index], value[index - 1], ...value.slice(index + 1)]);

    return (
        <fieldset className="grid min-w-0 grid-cols-1 gap-3">
            <legend className="mb-2 text-sm font-medium">
                {t('Problems')} <span className="text-muted-foreground font-normal">({t('{n} of {max}', { n: value.length, max })})</span>
            </legend>
            {value.length > 0 && (
                <ol className="grid min-w-0 divide-y rounded-lg border">
                    {value.map((handle, index) => {
                        const title = titles[handle] ?? handle;

                        return (
                            <li key={handle} className="flex min-w-0 items-center gap-2 px-3 py-1">
                                <span className="text-muted-foreground w-5 text-sm tabular-nums">{index + 1}</span>
                                <span className="min-w-0 flex-1 text-sm break-words">
                                    <bdi>{title}</bdi>
                                    {isSecret(handle) && <Lock className="text-muted-foreground ms-2 inline size-3.5" aria-label={t('Secret')} />}
                                </span>
                                {index > 0 && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        title={t('Move up')}
                                        aria-label={t('Move {name} up', { name: title })}
                                        onClick={() => moveUp(index)}
                                    >
                                        <ArrowUp />
                                    </Button>
                                )}
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    title={t('Remove')}
                                    aria-label={t('Take out {name}', { name: title })}
                                    onClick={() => onChange(value.filter((other) => other !== handle))}
                                >
                                    <X />
                                </Button>
                            </li>
                        );
                    })}
                </ol>
            )}
            <InputError message={Object.entries(errors).find(([key]) => key.startsWith('problems'))?.[1]} />
            {onlyNew && mine.length === 0 && (
                <p className="text-muted-foreground text-sm">
                    {t('The final takes only new problems, and none is open to you yet.')}{' '}
                    <Link href="/workshop" className="underline underline-offset-4">
                        {t('Go to the workshop')}
                    </Link>
                </p>
            )}
            <div className="flex flex-wrap gap-2" hidden={onlyNew}>
                {!picking && (
                    <Button type="button" variant="outline" size="sm" onClick={() => setPicking(true)}>
                        <Plus /> {t('Add problems')}
                    </Button>
                )}
                {value.length < max && <SheetImport onChoose={takeSheet} />}
            </div>
            <p role="status" className={taken ? 'text-muted-foreground text-sm' : 'sr-only'}>
                {taken}
            </p>
            {mine.length > 0 && (
                <div className="grid gap-2 rounded-lg border p-3">
                    <p className="text-sm font-medium">{t('Secret problems from the workshop')}</p>
                    <ul className="grid gap-1">
                        {mine.map((problem) => {
                            const inside = value.includes(problem.problem_handle);
                            const usable = problem.state === 'ready' || (problem.state === 'checked' && !onlyNew);
                            return (
                                <li key={problem.problem_handle} className="flex min-w-0 items-center gap-2 text-sm">
                                    <bdi className="min-w-0 flex-1 truncate">{problem.title}</bdi>
                                    <DraftBadge state={problem.state!} />
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={inside ? 'secondary' : 'outline'}
                                        disabled={!inside && (!usable || value.length >= max)}
                                        aria-pressed={inside}
                                        aria-label={t(inside ? 'Take out {name}' : 'Add {name}', { name: problem.title! })}
                                        onClick={() =>
                                            onChange(
                                                inside
                                                    ? value.filter((handle) => handle !== problem.problem_handle)
                                                    : [...value, problem.problem_handle],
                                            )
                                        }
                                    >
                                        {t(inside ? 'Added' : 'Add')}
                                    </Button>
                                </li>
                            );
                        })}
                    </ul>
                    <p className="text-muted-foreground text-xs">
                        {onlyNew
                            ? t(
                                  'A final takes a problem after its check passed and two reviewers approved it. Nobody else sees it until the final starts.',
                              )
                            : t('A problem can be used after its check passed. Nobody else sees it until the contest starts.')}
                    </p>
                </div>
            )}
            {picking && <ProblemPicker chosen={value} onToggle={toggle} full={value.length >= max} judged here={here} />}
        </fieldset>
    );
}
