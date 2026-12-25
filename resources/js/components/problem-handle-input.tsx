import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import { useEffect, useId, useState } from 'react';

interface Suggestion {
    problem_handle: string;
    title: string;
}

interface ProblemHandleInputProps {
    value: string;
    onChange: (value: string) => void;
    error?: string;
    autoFocus?: boolean;
}

/** Text input for a problem handle that suggests matches from the server while typing. */
export default function ProblemHandleInput({ value, onChange, error, autoFocus }: ProblemHandleInputProps) {
    const listId = useId();
    const [suggestions, setSuggestions] = useState<Suggestion[]>([]);
    const query = value.trim();

    useEffect(() => {
        if (query.length < 2) {
            setSuggestions([]);
            return;
        }

        const controller = new AbortController();
        const timer = setTimeout(() => {
            fetch(`/problem-search?q=${encodeURIComponent(query)}`, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            })
                .then((response) => (response.ok ? response.json() : []))
                .then(setSuggestions)
                // Suggestions are optional: typing a full handle still works without them.
                .catch(() => {});
        }, 250);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [query]);

    return (
        <div className="grid w-full gap-2">
            <Input
                value={value}
                onChange={(e) => onChange(e.target.value)}
                list={listId}
                autoComplete="off"
                autoFocus={autoFocus}
                aria-label={t('Problem handle')}
                aria-invalid={!!error}
                placeholder={t('Search by title or handle')}
                className="w-full"
            />
            <datalist id={listId}>
                {suggestions.map((problem) => (
                    <option key={problem.problem_handle} value={problem.problem_handle}>
                        {problem.title}
                    </option>
                ))}
            </datalist>
            <InputError role="alert" message={error} />
        </div>
    );
}
