import { InputField, SelectField, TextareaField } from '@/components/field';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { t } from '@/lib/i18n';
import { type ListType, listUrl } from '@/lib/lists';
import { type Sheet, type Topic } from '@/types';
import { useForm } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { type FormEvent, useState } from 'react';

type ListForm = { title: string; description: string; visibility: Sheet['visibility']; tag_id: number | '' };

const TITLES = { sheet: 'Edit the sheet', topic: 'Edit the topic', roadmap: 'Edit the roadmap' };

interface EditListProps {
    type: ListType | 'roadmap';
    list: Pick<Sheet, 'id' | 'title' | 'description' | 'visibility'> | Topic;
    /** Tags that a topic can be about */
    tags?: Array<{ id: number; name: string }>;
}

/** The button and the form for the name, the text and the visitors of a sheet, topic or roadmap. */
export function EditList({ type, list, tags }: EditListProps) {
    const saved: ListForm = {
        title: list.title,
        description: list.description ?? '',
        visibility: list.visibility,
        // Only topics have one
        tag_id: 'tag_id' in list ? (list.tag_id ?? '') : '',
    };
    const [open, setOpen] = useState(false);
    const { data, setData, put, processing, errors, reset, clearErrors } = useForm(saved);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        put(listUrl({ type, id: list.id }), { preserveScroll: true, onSuccess: () => setOpen(false) });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                // What was typed and not saved is forgotten
                if (next) setData(saved);
                else reset();
                clearErrors();
            }}
        >
            <DialogTrigger asChild>
                <Button variant="outline" size="sm">
                    <Pencil /> {t('Edit')}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[85svh] overflow-y-auto">
                <DialogTitle>{t(TITLES[type])}</DialogTitle>
                <DialogDescription className="sr-only">{t('Its name, its text and who can see it.')}</DialogDescription>
                <form onSubmit={submit} className="grid gap-4">
                    <InputField
                        label={t('Name')}
                        dir="auto"
                        value={data.title}
                        onChange={(e) => setData('title', e.target.value)}
                        error={errors.title}
                        maxLength={255}
                        required
                    />
                    <TextareaField
                        label={t('Description')}
                        rows={4}
                        value={data.description}
                        onChange={(e) => setData('description', e.target.value)}
                        error={errors.description}
                        maxLength={5000}
                    />
                    {tags && (
                        <SelectField
                            label={t('What it is about')}
                            empty={t('The tag most of its problems have')}
                            options={tags.map((tag) => ({ value: tag.id, label: tag.name }))}
                            value={data.tag_id}
                            onChange={(value) => setData('tag_id', value ? Number(value) : '')}
                            error={errors.tag_id}
                        />
                    )}
                    <SelectField
                        label={t('Who can see it')}
                        options={[
                            { value: 'public', label: t('Everybody') },
                            { value: 'private', label: t('You, and those who have its link') },
                        ]}
                        value={data.visibility}
                        onChange={(value) => setData('visibility', value as Sheet['visibility'])}
                        error={errors.visibility}
                    />
                    {list.visibility === 'public' && data.visibility === 'private' && (
                        <p className="text-muted-foreground text-sm">{t('It gets a new link, and only those you send it to can open it.')}</p>
                    )}
                    <Button type="submit" disabled={processing} className="justify-self-start">
                        {t('Save changes')}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}
