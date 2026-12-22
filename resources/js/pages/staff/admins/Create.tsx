import { InputField, SelectField } from '@/components/field';
import { Button } from '@/components/ui/button';
import StaffLayout from '@/layouts/staff-layout';
import { useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

const fields = [
    { name: 'user_handle', label: 'User handle', type: 'text' },
    { name: 'name', label: 'Name', type: 'text' },
    { name: 'email', label: 'Email', type: 'email' },
    { name: 'password', label: 'Password', type: 'password' },
    { name: 'password_confirmation', label: 'Repeat the password', type: 'password' },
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
        <StaffLayout title="New admin account" parent={{ title: 'Admins', href: '/staff/admins' }}>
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
                    label="Role"
                    value={data.role_id}
                    onChange={(value) => setData('role_id', value)}
                    empty="Choose a role"
                    options={roles.map((role) => ({ value: role.id, label: role.name }))}
                    error={errors.role_id}
                    required
                />
                <Button type="submit" disabled={processing} className="justify-self-start">
                    Create admin
                </Button>
            </form>
        </StaffLayout>
    );
}
