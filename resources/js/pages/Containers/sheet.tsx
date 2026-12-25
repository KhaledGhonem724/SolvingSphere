// File: resources/js/pages/Containers/sheet.tsx
import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { t } from '@/lib/i18n';

// ---------- List Page ----------
type Sheet = {
  id: number;
  title: string;
  problems_count: number;
  visibility: 'public' | 'private';
  share_token?: string | null;
  owner_id: string;
};

type IndexProps = {
  sheets: Sheet[];
  authHandle: string;
};

export default function SheetPage({ sheets, authHandle }: IndexProps) {
  const [search, setSearch] = useState('');
  const [onlyMine, setOnlyMine] = useState(false);

  const filteredSheets = sheets.filter(sheet => {
    const matchesSearch = sheet.title.toLowerCase().includes(search.toLowerCase());
    const matchesOwner = onlyMine ? sheet.owner_id === authHandle : true;
    return matchesSearch && matchesOwner;
  });

  return (
    <AppLayout breadcrumbs={[{ title: t('Sheets'), href: '/sheet' }]}>  
      <Head title={t('All Sheets')} />
      <div className="p-4 space-y-4">
        <h1 className="text-2xl font-bold">{t('Sheets')}</h1>
        <div className="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
          <Input
            type="text"
            aria-label={t('Search sheets...')}
            placeholder={t('Search sheets...')}
            value={search}
            onChange={e => setSearch(e.target.value)}
            className="w-full max-w-md"
          />

          <div className="flex flex-col sm:flex-row items-start sm:items-center gap-2 sm:gap-4 w-full sm:w-auto">
            <div className="flex items-center gap-2 text-sm">
              <span aria-hidden="true">{t('Show only my sheets')}</span>
              <button
                type="button"
                role="switch"
                aria-checked={onlyMine}
                aria-label={t('Show only my sheets')}
                onClick={() => setOnlyMine(!onlyMine)}
                className={`relative inline-flex h-6 w-11 items-center rounded-full transition-colors duration-300 ${
                  onlyMine ? 'bg-green-600' : 'bg-gray-500'
                }`}
              >
                <span
                  className={`inline-block h-4 w-4 transform rounded-full bg-white transition-transform duration-300 ${
                    onlyMine ? 'translate-x-6 rtl:-translate-x-6' : 'translate-x-1 rtl:-translate-x-1'
                  }`}
                />
              </button>
            </div>

            <Link href={route('sheet.create')} className="w-full sm:w-auto">
              <Button className="w-full sm:w-auto">{t('Create Sheet')}</Button>
            </Link>
          </div>
        </div>

        {filteredSheets.length === 0 && (
          <p className="text-muted-foreground rounded-lg border p-8 text-center text-sm">
            {sheets.length === 0
              ? t('No sheets yet. A sheet is a list of problems to solve.')
              : t('No sheets match what you chose.')}
          </p>
        )}

        <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4">
          {filteredSheets.map(sheet => (
            <Card key={sheet.id}>
              <CardHeader>
                <CardTitle>{sheet.title}</CardTitle>
              </CardHeader>
              <CardContent>
                <p>{t('Problems: {n}', { n: sheet.problems_count })}</p>
                {sheet.visibility === 'public' ? (
                  <>
                    <Link
                      href={route('sheet.show', sheet.id)}
                      className="text-blue-700 dark:text-blue-400 hover:underline mt-2 inline-block"
                    >
                      {t('View Sheet')}
                    </Link>
                    <div className="text-sm text-muted-foreground mt-1">
                      {t('Link:')}{' '}
                      <span className="break-all">
                        {`${window.location.origin}/sheet/${sheet.id}`}
                      </span>
                    </div>
                  </>
                ) : (
                  <>
                    <Link
                      href={route('sheet.shared', { token: sheet.share_token })}
                      className="text-blue-700 dark:text-blue-400 hover:underline mt-2 inline-block"
                    >
                      {t('View Sheet')}
                    </Link>
                    <div className="text-sm text-muted-foreground mt-1">
                      {t('Private Link:')}{' '}
                      <span className="break-all">
                        {`${window.location.origin}/sheet/shared/${sheet.share_token}`}
                      </span>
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
