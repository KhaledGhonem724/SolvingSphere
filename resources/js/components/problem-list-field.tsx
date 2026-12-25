import InputError from '@/components/input-error';
import { type PickedProblem, ProblemPicker } from '@/components/problem-picker';
import { SheetImport, type SheetProblem } from '@/components/sheet-import';
import { Button } from '@/components/ui/button';
import { api } from '@/lib/api';
import { t } from '@/lib/i18n';
import { ArrowUp, Plus, X } from 'lucide-react';
import { useEffect, useState } from 'react';

interface ProblemListFieldProps {
    /** Handles, in order */
    value: string[];
    onChange: (value: string[]) => void;
    /** All errors of the form: those of the list start with "problems" */
    errors: Partial<Record<string, string>>;
    max: number;
}

/** The problems of an assignment, a contest or a week. */
export function ProblemListField({ value, onChange, errors, max }: ProblemListFieldProps) {
    const [picking, setPicking] = useState(value.length === 0);
    // The form keeps handles only
    const [titles, setTitles] = useState<Record<string, string>>({});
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
            <div className="flex flex-wrap gap-2">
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
            {picking && <ProblemPicker chosen={value} onToggle={toggle} full={value.length >= max} judged />}
        </fieldset>
    );
}
