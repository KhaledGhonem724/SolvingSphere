import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type ComponentProps, type ReactNode, useId } from 'react';

type FieldProps = { label: string; error?: string; className?: string };

function Field({ label, error, className, id, children }: FieldProps & { id: string; children: ReactNode }) {
    return (
        <div className={cn('grid gap-2', className)}>
            <Label htmlFor={id}>{label}</Label>
            {children}
            <InputError message={error} />
        </div>
    );
}

export function InputField({ label, error, className, ...props }: FieldProps & ComponentProps<'input'>) {
    const id = useId();
    return (
        <Field {...{ label, error, className, id }}>
            <Input id={id} aria-invalid={!!error} {...props} />
        </Field>
    );
}

export function TextareaField({ label, error, className, ...props }: FieldProps & ComponentProps<'textarea'>) {
    const id = useId();
    return (
        <Field {...{ label, error, className, id }}>
            <Textarea id={id} dir="auto" aria-invalid={!!error} {...(props as object)} />
        </Field>
    );
}

export type Option = { value: string | number; label: string };

interface SelectFieldProps extends FieldProps, Omit<ComponentProps<'select'>, 'onChange'> {
    options: Option[];
    /** Text of the empty choice. Without it a value is always selected. */
    empty?: string;
    onChange: (value: string) => void;
}

export function SelectField({ label, error, className, options, empty, onChange, ...props }: SelectFieldProps) {
    const id = useId();
    return (
        <Field {...{ label, error, className, id }}>
            <select
                id={id}
                aria-invalid={!!error}
                className="border-input bg-background focus-visible:ring-ring/50 h-9 w-full rounded-md border px-3 text-sm outline-none focus-visible:ring-[3px]"
                onChange={(e) => onChange(e.target.value)}
                {...props}
            >
                {empty !== undefined && <option value="">{empty}</option>}
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </Field>
    );
}

/** 'manage_tasks' → 'Manage tasks', in the visitor's language */
export const readable = (value: string) => t(value.charAt(0).toUpperCase() + value.slice(1).replaceAll('_', ' '));

export const toOptions = (values: string[]): Option[] => values.map((value) => ({ value, label: readable(value) }));
