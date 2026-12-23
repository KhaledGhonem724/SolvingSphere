import { InputField } from '@/components/field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { AVATARS, WORLDS } from '@/kids/avatars';
import AppLayout from '@/layouts/app-layout';
import { formatDays, t, timeAgo } from '@/lib/i18n';
import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Play, Plus, Star, Trash2 } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface Child {
    id: number;
    nickname: string;
    avatar: string;
    player_number: string;
    last_played_at: string | null;
    stars: number;
    streak: number;
    badges: number;
    worlds: Array<{ world: keyof typeof WORLDS; solved: number; total: number }>;
}

interface ParentsProps {
    children: Child[];
    avatars: string[];
    limit: number;
}

export default function Parents({ children, avatars, limit }: ParentsProps) {
    return (
        <AppLayout breadcrumbs={[{ title: t('Kids'), href: '/children' }]}>
            <Head title={t('Kids')} />
            <div className="grid grid-cols-1 gap-4 p-4">
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div className="grid max-w-2xl gap-1">
                        <h1 className="text-2xl font-bold">{t('Kids')}</h1>
                        <p className="text-muted-foreground text-sm leading-6">
                            {t(
                                'Games that teach programming with blocks: a maze, drawing and putting steps in order. Each child has an account that opens the games only.',
                            )}
                        </p>
                    </div>
                    {children.length < limit && (
                        <ChildDialog avatars={avatars}>
                            <Button>
                                <Plus />
                                {t('Add a child')}
                            </Button>
                        </ChildDialog>
                    )}
                </header>

                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {children.map((child) => (
                        <ChildCard key={child.id} child={child} avatars={avatars} />
                    ))}
                </div>
                {children.length === 0 && (
                    <p className="text-muted-foreground rounded-lg border p-8 text-center text-sm">{t('You have not added a child yet.')}</p>
                )}

                <Card className="gap-3">
                    <CardHeader>
                        <CardTitle>{t('How children are kept safe')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <ul className="list-disc space-y-1 ps-5 text-sm leading-6">
                            <li>
                                {t(
                                    'There is no chat, no messages, no comments and no search. While a child is signed in, the rest of the site does not open.',
                                )}
                            </li>
                            <li>
                                {t(
                                    'We keep only a nickname, a cartoon and its look, the stars, the blocks of the answers and the days of play. No name, age, email or photo.',
                                )}
                            </li>
                            <li>{t('Only you see how your child is doing.')}</li>
                            <li>
                                {t(
                                    'Badges and streaks are there for fun: one missed day does not end a streak, badges are never lost, and we send no reminders.',
                                )}
                            </li>
                            <li>
                                {t(
                                    'When a child leaves the games, the browser shows the site as any visitor sees it. For the rest of the internet, use the parental controls of the device.',
                                )}
                            </li>
                        </ul>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

function ChildCard({ child, avatars }: { child: Child; avatars: string[] }) {
    return (
        <Card className="gap-4">
            <CardHeader>
                <CardTitle className="flex items-center gap-3 text-lg">
                    <span className="text-4xl" aria-hidden>
                        {AVATARS[child.avatar]}
                    </span>
                    <bdi className="flex-1">{child.nickname}</bdi>
                    <span className="flex items-center gap-1 text-base text-amber-600 dark:text-amber-400">
                        <Star className="size-5 fill-current" aria-hidden />
                        <span className="sr-only">{t('Stars')}</span>
                        {child.stars}
                    </span>
                </CardTitle>
            </CardHeader>
            <CardContent className="grid gap-4 text-sm">
                <p>
                    {t('Player number')}:{' '}
                    <bdi dir="ltr" className="font-mono text-lg font-semibold">
                        {child.player_number}
                    </bdi>
                    <span className="text-muted-foreground block">
                        {t('On another device, your child signs in from the "Kids\' login" link on the login page.')}
                    </span>
                </p>
                <ul className="grid gap-2">
                    {child.worlds.map(({ world, solved, total }) => (
                        <li key={world} className="grid gap-1">
                            <span className="flex justify-between">
                                <span>
                                    <span aria-hidden>{WORLDS[world].icon}</span> {t(WORLDS[world].title)}
                                </span>
                                <bdi dir="ltr">
                                    {solved} / {total}
                                </bdi>
                            </span>
                            <span className="bg-muted h-2 overflow-hidden rounded-full" aria-hidden>
                                <span className="bg-primary block h-full rounded-full" style={{ width: `${(100 * solved) / total}%` }} />
                            </span>
                        </li>
                    ))}
                </ul>
                <p className="flex flex-wrap gap-x-4 gap-y-1">
                    <span>
                        <span aria-hidden>🔥</span> {t('Streak: {days}', { days: formatDays(child.streak) })}
                    </span>
                    <span>
                        <span aria-hidden>🏅</span> {t('Badges')}: {child.badges}
                    </span>
                </p>
                <p className="text-muted-foreground">
                    {child.last_played_at ? t('Last played {time}', { time: timeAgo(child.last_played_at) }) : t('Has not played yet')}
                </p>
                <div className="flex flex-wrap gap-2">
                    <Confirm
                        title={t('Hand this device to {name}?', { name: child.nickname })}
                        text={t('You will be signed out here, so that your account stays yours.')}
                        action={t('Start the games')}
                        onConfirm={() => router.post(`/children/${child.id}/play`)}
                    >
                        <Button size="sm">
                            <Play />
                            {t('Play on this device')}
                        </Button>
                    </Confirm>
                    <ChildDialog avatars={avatars} child={child}>
                        <Button size="sm" variant="outline">
                            <Pencil />
                            {t('Edit')}
                        </Button>
                    </ChildDialog>
                    <Confirm
                        destructive
                        title={t('Delete the account of {name}?', { name: child.nickname })}
                        text={t('The stars and answers are deleted with it. This cannot be undone.')}
                        action={t('Delete')}
                        onConfirm={() => router.delete(`/children/${child.id}`, { preserveScroll: true })}
                    >
                        <Button size="sm" variant="ghost" aria-label={t('Delete')}>
                            <Trash2 />
                        </Button>
                    </Confirm>
                </div>
            </CardContent>
        </Card>
    );
}

interface ConfirmProps {
    title: string;
    text: string;
    action: string;
    destructive?: boolean;
    onConfirm: () => void;
    children: React.ReactNode;
}

function Confirm({ title, text, action, destructive, onConfirm, children }: ConfirmProps) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent>
                <DialogTitle>{title}</DialogTitle>
                <DialogDescription>{text}</DialogDescription>
                <div className="flex justify-end gap-2">
                    <Button variant="ghost" onClick={() => setOpen(false)}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        variant={destructive ? 'destructive' : 'default'}
                        onClick={() => {
                            setOpen(false);
                            onConfirm();
                        }}
                    >
                        {action}
                    </Button>
                </div>
            </DialogContent>
        </Dialog>
    );
}

function ChildDialog({ avatars, child, children }: { avatars: string[]; child?: Child; children: React.ReactNode }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ nickname: child?.nickname ?? '', avatar: child?.avatar ?? avatars[0], pin: '', consent: false as boolean });
    const { data, setData, errors, processing } = form;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                form.reset('pin', 'consent');
                if (!child) form.reset();
            },
        };
        if (child) form.put(`/children/${child.id}`, options);
        else form.post('/children', options);
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <DialogTitle>{child ? t('Edit the account') : t('Add a child')}</DialogTitle>
                <DialogDescription>{t('Choose a nickname, not the real name.')}</DialogDescription>
                <form onSubmit={submit} className="grid gap-4">
                    <InputField
                        label={t('Nickname')}
                        required
                        maxLength={20}
                        dir="auto"
                        autoComplete="off"
                        value={data.nickname}
                        error={errors.nickname}
                        onChange={(e) => setData('nickname', e.target.value)}
                    />
                    <fieldset>
                        <legend className="mb-2 text-sm font-medium">{t('Cartoon')}</legend>
                        <div className="flex flex-wrap gap-2">
                            {avatars.map((avatar) => (
                                <button
                                    key={avatar}
                                    type="button"
                                    aria-label={avatar}
                                    aria-pressed={data.avatar === avatar}
                                    className="aria-pressed:border-primary aria-pressed:bg-accent rounded-xl border-2 border-transparent p-1 text-3xl"
                                    onClick={() => setData('avatar', avatar)}
                                >
                                    {AVATARS[avatar]}
                                </button>
                            ))}
                        </div>
                    </fieldset>
                    <InputField
                        label={child ? t('New secret number (leave empty to keep the old one)') : t('Secret number, 6 digits')}
                        required={!child}
                        dir="ltr"
                        inputMode="numeric"
                        maxLength={6}
                        autoComplete="off"
                        value={data.pin}
                        error={errors.pin}
                        onChange={(e) => setData('pin', e.target.value)}
                    />
                    {!child && (
                        <div>
                            <label className="flex items-start gap-2 text-sm leading-6">
                                <Checkbox className="mt-1" checked={data.consent} onCheckedChange={(on) => setData('consent', on === true)} />
                                {t('I am the parent or guardian of this child, and I agree to make this account.')}
                            </label>
                            <InputError message={errors.consent && 'Please confirm this first.'} />
                        </div>
                    )}
                    <Button type="submit" disabled={processing}>
                        {child ? t('Save') : t('Make the account')}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}
