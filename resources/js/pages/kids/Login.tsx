import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import KidsLayout from '@/kids/layout';
import { t } from '@/lib/i18n';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

// Only the player number is kept on this device, never the secret one
const KEY = 'kids-player';

const input =
    'border-input bg-background h-14 w-full rounded-2xl border-2 px-4 text-center text-2xl tracking-widest outline-none focus-visible:ring-4';

export default function KidsLogin() {
    const { data, setData, post, processing, errors, reset } = useForm({ player_number: localStorage.getItem(KEY) ?? '', pin: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post('/kids/login', { onSuccess: () => localStorage.setItem(KEY, data.player_number), onError: () => reset('pin') });
    };

    return (
        <KidsLayout>
            <Head title={t('Kids')} />
            <form onSubmit={submit} className="mx-auto mt-6 grid max-w-sm gap-5 rounded-3xl border-2 bg-white p-6 dark:bg-slate-900">
                <div className="text-center">
                    <p className="text-6xl" aria-hidden>
                        🤖
                    </p>
                    <h1 className="mt-2 text-2xl font-bold">{t('Ready to play?')}</h1>
                </div>
                <label className="grid gap-2 text-lg font-medium">
                    {t('Player number')}
                    <input
                        className={input}
                        dir="ltr"
                        inputMode="numeric"
                        autoComplete="off"
                        maxLength={7}
                        required
                        value={data.player_number}
                        onChange={(e) => setData('player_number', e.target.value)}
                    />
                    <InputError message={errors.player_number} />
                </label>
                <label className="grid gap-2 text-lg font-medium">
                    {t('Secret number')}
                    <input
                        className={input}
                        dir="ltr"
                        type="password"
                        inputMode="numeric"
                        autoComplete="off"
                        maxLength={6}
                        required
                        value={data.pin}
                        onChange={(e) => setData('pin', e.target.value)}
                    />
                    <InputError message={errors.pin} className="text-base" />
                </label>
                <Button type="submit" className="h-14 rounded-2xl text-xl" disabled={processing}>
                    {t('Play')}
                </Button>
                <p className="text-muted-foreground text-center text-sm">
                    {t('No numbers yet? A parent makes them here:')}{' '}
                    <Link href="/children" className="text-foreground underline">
                        {t('For parents')}
                    </Link>
                </p>
            </form>
        </KidsLayout>
    );
}
