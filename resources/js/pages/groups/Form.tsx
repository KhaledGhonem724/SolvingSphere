import { InputField, SelectField, TextareaField } from '@/components/field';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Head, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface FormProps {
    group: { id: number; name: string; description: string | null; membership: string } | null;
}

const memberships = [
    { value: 'open', label: 'Open: anyone can join' },
    { value: 'apply', label: 'By request: an admin accepts new members' },
    { value: 'invite', label: 'Private: only invited people can see and join it' },
];

export default function GroupForm({ group }: FormProps) {
    const title = group ? `Edit ${group.name}` : 'New group';
    const { data, setData, post, put, processing, errors } = useForm({
        name: group?.name ?? '',
        description: group?.description ?? '',
        membership: group?.membership ?? 'open',
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (group) put(`/groups/${group.id}`);
        else post('/groups');
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Groups', href: '/groups' },
                { title, href: group ? `/groups/${group.id}/edit` : '/groups/create' },
            ]}
        >
            <Head title={title} />
            <form onSubmit={submit} className="grid max-w-2xl gap-5 p-4">
                <h1 className="text-2xl font-bold">{title}</h1>
                <InputField
                    label="Name"
                    value={data.name}
                    onChange={(e) => setData('name', e.target.value)}
                    error={errors.name}
                    maxLength={100}
                    required
                />
                <TextareaField
                    label="Description"
                    value={data.description}
                    onChange={(e) => setData('description', e.target.value)}
                    error={errors.description}
                />
                <SelectField
                    label="Who can join"
                    value={data.membership}
                    onChange={(value) => setData('membership', value)}
                    options={memberships}
                    error={errors.membership}
                />
                <Button type="submit" disabled={processing} className="justify-self-start">
                    {group ? 'Save changes' : 'Create group'}
                </Button>
            </form>
        </AppLayout>
    );
}
