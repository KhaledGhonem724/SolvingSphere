import InputError from '@/components/input-error';
import { type RowsProps } from '@/components/list-problems';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { reasonOf } from '@/lib/api';
import { t } from '@/lib/i18n';
import { setTopicLink } from '@/lib/lists';
import { type ListedProblem } from '@/types';
import { Link } from '@inertiajs/react';
import { Link2, X } from 'lucide-react';
import { type FormEvent, useState } from 'react';

export function TopicProblems({ topic, problems, canEdit, remove, refresh }: RowsProps & { topic: number }) {
    if (problems.length === 0)
        return <p className="text-muted-foreground rounded-lg border p-8 text-center text-sm">{t('No problems added yet.')}</p>;

    return (
        <ol className="grid min-w-0 divide-y rounded-lg border">
            {problems.map((problem, index) => (
                <li key={problem.id} className="flex min-w-0 items-start gap-3 px-3 py-2">
                    <span className="text-muted-foreground w-6 shrink-0 pt-1.5 text-end text-sm tabular-nums">{index + 1}</span>
                    <div className="grid min-w-0 flex-1 gap-1 py-1">
                        <Link href={`/problems/${problem.problem_handle}`} className="w-fit max-w-full font-medium break-words hover:underline">
                            <bdi>{problem.title}</bdi>
                        </Link>
                        <ExtraLink topic={topic} problem={problem} canEdit={canEdit} onSaved={refresh} />
                    </div>
                    {canEdit && (
                        <Button
                            variant="ghost"
                            size="icon"
                            title={t('Remove')}
                            aria-label={t('Take out {name}', { name: problem.title })}
                            onClick={() => remove(problem.problem_handle)}
                        >
                            <X />
                        </Button>
                    )}
                </li>
            ))}
        </ol>
    );
}

interface ExtraLinkProps {
    topic: number;
    problem: ListedProblem;
    canEdit: boolean;
    onSaved: () => Promise<void>;
}

/** Another page about a problem of a topic, such as an explanation. */
function ExtraLink({ topic, problem, canEdit, onSaved }: ExtraLinkProps) {
    const link = problem.pivot.external_link ?? '';
    const [value, setValue] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        setSaving(true);
        setError('');
        try {
            await setTopicLink(topic, problem.problem_handle, value!.trim());
            await onSaved();
            setValue(null);
        } catch (reason) {
            setError(reasonOf(reason));
        }
        setSaving(false);
    };

    if (value !== null) {
        return (
            <form onSubmit={submit} className="grid gap-2">
                <div className="flex flex-wrap gap-2">
                    <Input
                        type="url"
                        dir="ltr"
                        className="min-w-48 flex-1"
                        value={value}
                        onChange={(e) => setValue(e.target.value)}
                        aria-label={t('Link to an explanation')}
                        aria-invalid={!!error}
                        placeholder="https://"
                        autoFocus
                    />
                    <Button type="submit" size="sm" disabled={saving}>
                        {t('Save')}
                    </Button>
                    <Button type="button" variant="ghost" size="sm" onClick={() => setValue(null)}>
                        {t('Cancel')}
                    </Button>
                </div>
                <InputError role="alert" message={error && t(error)} />
            </form>
        );
    }

    return (
        <div className="flex min-w-0 flex-wrap items-center gap-x-3 text-sm">
            {link && (
                <a href={link} target="_blank" rel="noopener noreferrer" dir="ltr" className="text-muted-foreground break-all hover:underline">
                    {link}
                </a>
            )}
            {canEdit && (
                <button
                    type="button"
                    onClick={() => setValue(link)}
                    className="text-muted-foreground flex items-center gap-1 text-xs hover:underline"
                >
                    <Link2 className="size-3" aria-hidden />
                    {t(link ? 'Change the link' : 'Add a link to an explanation')}
                </button>
            )}
        </div>
    );
}
