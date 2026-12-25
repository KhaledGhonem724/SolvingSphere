// File: resources/js/pages/Containers/sheet.tsx
import { RecommendedMark } from '@/components/recommended';
import { SwitchField } from '@/components/switch-field';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';

// ---------- List Page ----------
type Sheet = {
    id: number;
    title: string;
    problems_count: number;
    visibility: 'public' | 'private';
    share_token?: string | null;
    owner_id: string;
    recommended_at: string | null;
};

type IndexProps = {
    sheets: Sheet[];
    authHandle: string;
};

export default function SheetPage({ sheets, authHandle }: IndexProps) {
    const [search, setSearch] = useState('');
    const [onlyMine, setOnlyMine] = useState(false);
    const [onlyGood, setOnlyGood] = useState(false);

    const filteredSheets = sheets.filter((sheet) => {
        const matchesSearch = sheet.title.toLowerCase().includes(search.toLowerCase());
        const matchesOwner = onlyMine ? sheet.owner_id === authHandle : true;
        return matchesSearch && matchesOwner && (!onlyGood || sheet.recommended_at);
    });

    return (
        <AppLayout breadcrumbs={[{ title: t('Sheets'), href: '/sheet' }]}>
            <Head title={t('All Sheets')} />
            <div className="space-y-4 p-4">
                <h1 className="text-2xl font-bold">{t('Sheets')}</h1>
                <div className="flex flex-col items-start justify-between gap-4 md:flex-row md:items-center">
                    <Input
                        type="text"
                        aria-label={t('Search sheets...')}
                        placeholder={t('Search sheets...')}
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="w-full max-w-md"
                    />

                    <div className="flex w-full flex-col flex-wrap items-start gap-2 sm:w-auto sm:flex-row sm:items-center sm:gap-4">
                        <SwitchField label={t('Only recommended')} checked={onlyGood} onChange={setOnlyGood} />
                        <SwitchField label={t('Show only my sheets')} checked={onlyMine} onChange={setOnlyMine} />

                        <Link href={route('sheet.create')} className="w-full sm:w-auto">
                            <Button className="w-full sm:w-auto">{t('Create Sheet')}</Button>
                        </Link>
                    </div>
                </div>

                {filteredSheets.length === 0 && (
                    <p className="text-muted-foreground rounded-lg border p-8 text-center text-sm">
                        {sheets.length === 0 ? t('No sheets yet. A sheet is a list of problems to solve.') : t('No sheets match what you chose.')}
                    </p>
                )}

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 md:grid-cols-3">
                    {filteredSheets.map((sheet) => (
                        <Card key={sheet.id}>
                            <CardHeader>
                                <CardTitle>{sheet.title}</CardTitle>
                                {sheet.recommended_at && <RecommendedMark />}
                            </CardHeader>
                            <CardContent>
                                <p>{t('Problems: {n}', { n: sheet.problems_count })}</p>
                                {sheet.visibility === 'public' ? (
                                    <>
                                        <Link
                                            href={route('sheet.show', sheet.id)}
                                            className="mt-2 inline-block text-blue-700 hover:underline dark:text-blue-400"
                                        >
                                            {t('View Sheet')}
                                        </Link>
                                        <div className="text-muted-foreground mt-1 text-sm">
                                            {t('Link:')} <span className="break-all">{`${window.location.origin}/sheet/${sheet.id}`}</span>
                                        </div>
                                    </>
                                ) : (
                                    <>
                                        <Link
                                            href={route('sheet.shared', { token: sheet.share_token })}
                                            className="mt-2 inline-block text-blue-700 hover:underline dark:text-blue-400"
                                        >
                                            {t('View Sheet')}
                                        </Link>
                                        <div className="text-muted-foreground mt-1 text-sm">
                                            {t('Private Link:')}{' '}
                                            <span className="break-all">{`${window.location.origin}/sheet/shared/${sheet.share_token}`}</span>
                                        </div>
                                    </>
                                )}
                            </CardContent>
                        </Card>
                    ))}
                </div>
            </div>
        </AppLayout>
    );
}
