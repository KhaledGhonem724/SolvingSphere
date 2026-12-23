import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import Tagify from '@yaireo/tagify';
import '@yaireo/tagify/dist/tagify.css';
import { useEffect, useId, useRef } from 'react';

interface TagInputProps {
    value: string[];
    onChange: (tags: string[]) => void;
    suggestions: string[];
    error?: string;
}

export default function TagInput({ value, onChange, suggestions, error }: TagInputProps) {
    const id = useId();
    const input = useRef<HTMLInputElement>(null);
    const changed = useRef(onChange);
    changed.current = onChange;

    useEffect(() => {
        if (!input.current) return;
        const tagify = new Tagify(input.current, {
            whitelist: suggestions,
            maxTags: 10,
            dropdown: { maxItems: 20, classname: 'tags-look', enabled: 0, closeOnSelect: false },
            placeholder: t('Add tags'),
        });
        tagify.on('change', (e) => {
            const tags: Array<{ value: string }> = e.detail.value ? JSON.parse(e.detail.value) : [];
            changed.current(tags.map((tag) => tag.value));
        });

        return () => tagify.destroy();
        // Tagify owns the box after it starts: it reads the first value from the input
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{t('Tags')}</Label>
            <Input id={id} ref={input} className="h-auto min-h-9" defaultValue={value.join(', ')} />
            <InputError message={error} />
        </div>
    );
}
