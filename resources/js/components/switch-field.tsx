interface SwitchFieldProps {
    label: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
}

/** A filter that is on or off, with its name beside it. */
export function SwitchField({ label, checked, onChange }: SwitchFieldProps) {
    return (
        <div className="flex items-center gap-2 text-sm whitespace-nowrap">
            <span aria-hidden="true">{label}</span>
            <button
                type="button"
                role="switch"
                aria-checked={checked}
                aria-label={label}
                onClick={() => onChange(!checked)}
                className={`relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors duration-300 ${
                    checked ? 'bg-green-600' : 'bg-gray-500'
                }`}
            >
                <span
                    className={`inline-block h-4 w-4 transform rounded-full bg-white transition-transform duration-300 ${
                        checked ? 'translate-x-6 rtl:-translate-x-6' : 'translate-x-1 rtl:-translate-x-1'
                    }`}
                />
            </button>
        </div>
    );
}
