import { InputField, SelectField } from '@/components/field';
import { Button } from '@/components/ui/button';
import StaffLayout from '@/layouts/staff-layout';
import { t } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

const fields = [
    { name: 'user_handle', label: t('User handle'), type: 'text' },
    { name: 'name', label: t('Name'), type: 'text' },
    { name: 'email', label: t('Email'), type: 'email' },
    { name: 'password', label: t('Password'), type: 'password' },
    { name: 'password_confirmation', label: t('Repeat the password'), type: 'password' },
] as const;

export default function CreateAdmin({ roles }: { roles: { id: number; name: string }[] }) {
    const { data, setData, post, processing, errors } = useForm({
        user_handle: '',
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        role_id: '',
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post('/staff/admins');
    };

    return (
        <StaffLayout title={t('New admin account')} parent={{ title: t('Admins'), href: '/staff/admins' }}>
            <form onSubmit={submit} className="grid max-w-xl gap-4">
                {fields.map((field) => (
                    <InputField
                        key={field.name}
                        label={field.label}
                        type={field.type}
                        autoComplete={field.type === 'password' ? 'new-password' : 'off'}
                        value={data[field.name]}
                        onChange={(e) => setData(field.name, e.target.value)}
                        error={errors[field.name]}
                        required
                    />
                ))}
                <SelectField
                    label={t('Role')}
                    value={data.role_id}
                    onChange={(value) => setData('role_id', value)}
                    empty={t('Choose a role')}
                    options={roles.map((role) => ({ value: role.id, label: t(role.name) }))}
                    error={errors.role_id}
                    required
                />
                <Button type="submit" disabled={processing} className="justify-self-start">
                    {t('Create admin')}
                </Button>
            </form>
        </StaffLayout>
    );
}
