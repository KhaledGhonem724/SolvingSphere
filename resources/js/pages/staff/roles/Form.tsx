import { InputField, readable, TextareaField } from '@/components/field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import StaffLayout from '@/layouts/staff-layout';
import { t } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface FormProps {
    role: { id: number; name: string; description: string | null; authorities: number[] } | null;
    authorities: { id: number; name: string; description: string | null }[];
}

export default function RoleForm({ role, authorities }: FormProps) {
    const { data, setData, post, put, processing, errors } = useForm({
        name: role?.name ?? '',
        description: role?.description ?? '',
        authorities: role?.authorities ?? ([] as number[]),
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (role) put(`/staff/roles/${role.id}`);
        else post('/staff/roles');
    };

    const toggle = (id: number, checked: boolean) =>
        setData('authorities', checked ? [...data.authorities, id] : data.authorities.filter((other) => other !== id));

    return (
        <StaffLayout
            title={role ? t('Edit role: {name}', { name: t(role.name) }) : t('New role')}
            parent={{ title: t('Roles'), href: '/staff/roles' }}
        >
            <form onSubmit={submit} className="grid max-w-3xl gap-5">
                <InputField label={t('Name')} value={data.name} onChange={(e) => setData('name', e.target.value)} error={errors.name} required />
                <TextareaField
                    label={t('Description')}
                    value={data.description}
                    onChange={(e) => setData('description', e.target.value)}
                    error={errors.description}
                />
                <fieldset className="grid gap-3 sm:grid-cols-2">
                    <legend className="mb-3 text-sm font-medium">{t('Admins with this role can')}</legend>
                    {authorities.map((authority) => (
                        <label key={authority.id} className="flex items-start gap-2 text-sm">
                            <Checkbox
                                className="mt-0.5"
                                checked={data.authorities.includes(authority.id)}
                                onCheckedChange={(checked) => toggle(authority.id, checked === true)}
                            />
                            <span>
                                {readable(authority.name)}
                                <span className="text-muted-foreground block text-xs">{authority.description && t(authority.description)}</span>
                            </span>
                        </label>
                    ))}
                    <InputError message={errors.authorities} />
                </fieldset>
                <Button type="submit" disabled={processing} className="justify-self-start">
                    {role ? t('Save changes') : t('Create role')}
                </Button>
            </form>
        </StaffLayout>
    );
}
