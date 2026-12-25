import InputError from '@/components/input-error';
import ProblemHandleInput from '@/components/problem-handle-input';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { Plus, X } from 'lucide-react';
import { useState } from 'react';

interface ProblemListFieldProps {
    /** Handles, in order. Empty ones are boxes that were not filled in yet. */
    value: string[];
    onChange: (value: string[]) => void;
    /** All errors of the form: those of the list start with "problems" */
    errors: Partial<Record<string, string>>;
    max: number;
}

export const cleanHandles = (handles: string[]) => handles.map((handle) => handle.trim()).filter(Boolean);

/** The problems of an assignment, a contest or a week. */
export function ProblemListField({ value, onChange, errors, max }: ProblemListFieldProps) {
    // A box that was just added takes the keyboard
    const [added, setAdded] = useState(false);
    const add = () => {
        setAdded(true);
        onChange([...value, '']);
    };

    return (
        <fieldset className="grid gap-2">
            <legend className="mb-2 text-sm font-medium">{t('Problems')}</legend>
            {value.map((handle, index) => (
                <div key={index} className="flex items-center gap-2">
                    <span className="text-muted-foreground w-5 text-sm tabular-nums">{index + 1}</span>
                    <ProblemHandleInput
                        autoFocus={added && index === value.length - 1}
                        value={handle}
                        onChange={(next) => onChange(value.map((old, i) => (i === index ? next : old)))}
                    />
                    {value.length > 1 && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label={t('Remove')}
                            onClick={() => onChange(value.filter((_, i) => i !== index))}
                        >
                            <X />
                        </Button>
                    )}
                </div>
            ))}
            <InputError message={Object.entries(errors).find(([key]) => key.startsWith('problems'))?.[1]} />
            {value.length < max && (
                <Button type="button" variant="outline" size="sm" className="justify-self-start" onClick={add}>
                    <Plus /> {t('Add a problem')}
                </Button>
            )}
        </fieldset>
    );
}
