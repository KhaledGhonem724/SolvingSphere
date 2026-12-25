import { CommunityLogo, type CommunityType, TYPES } from '@/components/community';
import { CommunityArt } from '@/components/community-art';
import { LANDMARKS } from '@/components/community-landmarks';
import { InputField, SelectField, TextareaField } from '@/components/field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import ManageLayout, { type ManagedCommunity } from '@/layouts/manage-layout';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, router, useForm } from '@inertiajs/react';
import { type FormEvent, useEffect, useId, useMemo } from 'react';

interface FormProps {
    group: (ManagedCommunity & { tagline: string | null; description: string | null; art: string; is_public: boolean }) | null;
}

const memberships = [
    { value: 'open', label: t('Open: anyone can join') },
    { value: 'apply', label: t('By request: a coach accepts new members') },
    { value: 'invite', label: t('Private: only invited people can see and join it') },
];
const drawings = [
    { value: 'balloons', label: t('Contest balloons') },
    ...Object.entries(LANDMARKS)
        .map(([value, { governorate, landmark }]) => ({ value, label: `${t(governorate)}: ${t(landmark)}` }))
        .sort((a, b) => a.label.localeCompare(b.label)),
];

/** All dark enough for white text, which the server checks too. */
const COLORS = ['#A5152A', '#B0480A', '#8A5A00', '#107C4C', '#0F766E', '#1F4E79', '#1D5FAE', '#4B3F92', '#9D174D', '#374151'];

export default function GroupForm({ group }: FormProps) {
    const colorId = useId();
    const logoId = useId();
    const publicId = useId();
    const { data, setData, post, transform, processing, errors } = useForm({
        name: group?.name ?? '',
        slug: group?.slug ?? '',
        type: (group?.type ?? 'study_group') as CommunityType,
        city: group?.city ?? '',
        tagline: group?.tagline ?? '',
        description: group?.description ?? '',
        membership: group?.membership ?? 'open',
        is_public: group?.is_public ?? true,
        color: group?.color ?? '#1F4E79',
        art: group?.art ?? 'balloons',
        logo: null as File | null,
        remove_logo: false as boolean,
    });

    const picked = useMemo(() => data.logo && URL.createObjectURL(data.logo), [data.logo]);
    useEffect(() => () => void (picked && URL.revokeObjectURL(picked)), [picked]);
    const logo = picked ?? (data.remove_logo ? null : (group?.logo ?? null));

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (!group) return post('/groups');
        // A file cannot travel in a real PUT
        transform((fields) => ({ ...fields, _method: 'put' }));
        post(`/groups/${group.id}`, { forceFormData: true, preserveScroll: true, onSuccess: () => setData('logo', null) });
    };

    const form = (
        <form onSubmit={submit} className="grid max-w-2xl gap-5">
            <InputField
                label={t('Name')}
                value={data.name}
                onChange={(e) => setData('name', e.target.value)}
                error={errors.name}
                maxLength={100}
                required
            />
            {group?.isOwner && (
                <div className="grid gap-2">
                    <InputField
                        label={t('Name in the link')}
                        value={data.slug}
                        onChange={(e) => setData('slug', e.target.value)}
                        error={errors.slug}
                        maxLength={60}
                        dir="ltr"
                        required
                    />
                    <p className="text-muted-foreground text-sm">
                        <bdi dir="ltr">
                            {window.location.host}/c/{data.slug}
                        </bdi>
                        {data.slug !== group.slug && ` · ${t('The old link will stop working.')}`}
                    </p>
                </div>
            )}
            <div className="grid gap-5 sm:grid-cols-2">
                <SelectField
                    label={t('Kind')}
                    value={data.type}
                    onChange={(value) => setData('type', value as CommunityType)}
                    options={Object.entries(TYPES).map(([value, label]) => ({ value, label: t(label) }))}
                    error={errors.type}
                />
                <InputField
                    label={t('City')}
                    value={data.city}
                    onChange={(e) => setData('city', e.target.value)}
                    error={errors.city}
                    maxLength={60}
                />
            </div>
            {data.type === 'university' && (
                <p className="text-muted-foreground -mt-2 text-sm">{t('People who join a university community give their university number.')}</p>
            )}
            <SelectField
                label={t('Who can join')}
                value={data.membership}
                onChange={(value) => setData('membership', value as typeof data.membership)}
                options={memberships}
                error={errors.membership}
            />
            {data.membership !== 'invite' && (
                <div className="flex items-start gap-2">
                    <Checkbox
                        id={publicId}
                        checked={data.is_public}
                        onCheckedChange={(checked) => setData('is_public', checked === true)}
                        className="mt-0.5"
                    />
                    <div className="grid gap-1 text-sm">
                        <Label htmlFor={publicId}>{t('Open its page to visitors without an account')}</Label>
                        <p className="text-muted-foreground">
                            {t(
                                'They see what is written here, the number of members and the names and times of contests. Never the names of members.',
                            )}
                        </p>
                    </div>
                </div>
            )}

            <InputField
                label={t('Title of the page')}
                placeholder={t('For example: Train for the ICPC with us')}
                value={data.tagline}
                onChange={(e) => setData('tagline', e.target.value)}
                error={errors.tagline}
                maxLength={150}
                dir="auto"
            />
            <TextareaField
                label={t('Description')}
                value={data.description}
                onChange={(e) => setData('description', e.target.value)}
                error={errors.description}
                maxLength={2000}
            />

            <div className="grid gap-2">
                <Label htmlFor={colorId}>{t('Color')}</Label>
                <div className="flex flex-wrap items-center gap-2">
                    {COLORS.map((color) => (
                        <button
                            key={color}
                            type="button"
                            aria-label={color}
                            aria-pressed={data.color.toUpperCase() === color}
                            onClick={() => setData('color', color)}
                            style={{ backgroundColor: color }}
                            className={cn(
                                'ring-ring ring-offset-background size-8 rounded-full ring-offset-2 outline-none focus-visible:ring-2',
                                data.color.toUpperCase() === color && 'ring-foreground ring-2',
                            )}
                        />
                    ))}
                    <input
                        id={colorId}
                        type="color"
                        value={data.color}
                        onChange={(e) => setData('color', e.target.value)}
                        className="h-9 w-14 cursor-pointer rounded-md border p-1"
                    />
                </div>
                <InputError message={errors.color} />
            </div>

            <div className="grid gap-2">
                <Label htmlFor={logoId}>{t('Logo')}</Label>
                <div className="flex flex-wrap items-center gap-3">
                    <input
                        id={logoId}
                        type="file"
                        accept="image/png,image/jpeg,image/webp"
                        onChange={(e) => setData((fields) => ({ ...fields, logo: e.target.files?.[0] ?? null, remove_logo: false }))}
                        className="file:bg-secondary max-w-full text-sm file:me-3 file:rounded-md file:border-0 file:px-3 file:py-2 file:text-sm file:font-medium"
                    />
                    {group?.logo && !data.logo && !data.remove_logo && (
                        <Button type="button" variant="ghost" size="sm" onClick={() => setData('remove_logo', true)}>
                            {t('Remove the logo')}
                        </Button>
                    )}
                </div>
                <p className="text-muted-foreground text-sm">{t('PNG, JPG or WebP, up to 1 MB.')}</p>
                <InputError message={errors.logo} />
            </div>

            <SelectField
                label={t('Drawing on the page')}
                value={data.art}
                onChange={(value) => setData('art', value)}
                options={drawings}
                error={errors.art}
            />

            <figure
                aria-label={t('Preview')}
                style={{ backgroundColor: data.color }}
                className="flex flex-wrap items-center gap-4 rounded-lg p-5 text-white"
            >
                <span className="rounded-lg bg-white p-1.5">
                    <CommunityLogo community={{ name: data.name || '?', logo, color: data.color }} className="size-12" />
                </span>
                <span className="min-w-0 flex-1 basis-44 text-xl font-bold break-words" dir="auto">
                    {data.tagline || data.name || t('Preview')}
                </span>
                <CommunityArt art={data.art} color={data.color} className="mx-auto w-full max-w-56 shrink-0" />
            </figure>

            <Button type="submit" disabled={processing} className="justify-self-start">
                {group ? t('Save changes') : t('Create the community')}
            </Button>
        </form>
    );

    if (!group) {
        return (
            <AppLayout
                breadcrumbs={[
                    { title: t('Communities'), href: '/communities' },
                    { title: t('New community'), href: '/groups/create' },
                ]}
            >
                <Head title={t('New community')} />
                <div className="grid gap-5 p-4">
                    <h1 className="text-2xl font-bold">{t('New community')}</h1>
                    {form}
                </div>
            </AppLayout>
        );
    }

    return (
        <ManageLayout community={group} title={t('Page and look')}>
            {form}
            {group.isOwner && (
                <section className="grid max-w-2xl gap-3 border-t pt-6">
                    <h2 className="text-lg font-semibold">{t('Delete the community')}</h2>
                    <p className="text-muted-foreground text-sm">
                        {t('Its posts, assignments, contests and members list go with it. The solutions of people stay.')}
                    </p>
                    <Button
                        variant="destructive"
                        className="justify-self-start"
                        onClick={() => confirm(t('Delete this community? This cannot be undone.')) && router.delete(`/groups/${group.id}`)}
                    >
                        {t('Delete')}
                    </Button>
                </section>
            )}
        </ManageLayout>
    );
}
