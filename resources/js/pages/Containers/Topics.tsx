// File: resources/js/pages/Containers/Topics.tsx

import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { t } from '@/lib/i18n';

type Topic = {
  id: number;
  title: string;
  description: string;
  visibility: 'public' | 'private';
  share_token?: string | null;
  owner_id: string;
  problems_count: number;
};

type PageProps = {
  topics: Topic[];
  authHandle: string;
};

export default function TopicsPage({ topics, authHandle }: PageProps) {
  const [search, setSearch] = useState('');
  const [onlyMine, setOnlyMine] = useState(false);

  const filteredTopics = topics.filter(topic => {
    const matchesSearch = topic.title.toLowerCase().includes(search.toLowerCase());
    const matchesOwner = onlyMine ? topic.owner_id === authHandle : true;
    return matchesSearch && matchesOwner;
  });

  return (
    <AppLayout breadcrumbs={[{ title: t('Topics'), href: '/topics' }]}>
      <Head title={t('All Topics')} />

      <div className="p-4 space-y-4">
        <h1 className="text-2xl font-bold">{t('Topics')}</h1>
        <div className="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
          <Input
            type="text"
            aria-label={t('Search topics...')}
            placeholder={t('Search topics...')}
            value={search}
            onChange={e => setSearch(e.target.value)}
            className="w-full max-w-md"
          />

          <div className="flex flex-col sm:flex-row items-start sm:items-center gap-2 sm:gap-4 w-full sm:w-auto">
            <div className="flex items-center gap-2 text-sm">
              <span aria-hidden="true">{t('Show only my topics')}</span>
              <button
                type="button"
                role="switch"
                aria-checked={onlyMine}
                aria-label={t('Show only my topics')}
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

            <Link href={route('topics.create')} className="w-full sm:w-auto">
              <Button className="w-full sm:w-auto">{t('Create Topic')}</Button>
            </Link>
          </div>
        </div>

        {filteredTopics.length === 0 && (
          <p className="text-muted-foreground rounded-lg border p-8 text-center text-sm">
            {topics.length === 0
              ? t('No topics yet. A topic collects problems about one idea.')
              : t('No topics match what you chose.')}
          </p>
        )}

        <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4">
          {filteredTopics.map(topic => (
            <Card key={topic.id}>
              <CardHeader>
                <CardTitle>{topic.title}</CardTitle>
              </CardHeader>
              <CardContent>
                <p>{t('Problems: {n}', { n: topic.problems_count })}</p>
                <p className="text-muted-foreground text-sm">{topic.description}</p>

                {topic.visibility === 'public' ? (
  <>
    <Link
      href={route('topics.show', topic.id)}
      className="text-blue-700 dark:text-blue-400 hover:underline mt-2 inline-block"
    >
      {t('View Topic')}
    </Link>
    <div className="text-sm text-muted-foreground mt-1">
      {t('Link:')}{' '}
      <span className="break-all">
        {`${window.location.origin}/topics/${topic.id}`}
      </span>
    </div>
  </>
) : topic.share_token ? (
  <>
    <Link
      href={route('topics.shared', { token: topic.share_token })}
      className="text-blue-700 dark:text-blue-400 hover:underline mt-2 inline-block"
    >
      {t('View Topic')}
    </Link>
    <div className="text-sm text-muted-foreground mt-1">
      {t('Private Link:')}{' '}
      <span className="break-all">
        {`${window.location.origin}/topics/shared/${topic.share_token}`}
      </span>
    </div>
  </>
) : (
  <div className="text-sm text-red-600 dark:text-red-400 mt-2">
    {t('Private link not available')}
  </div>
)}

              </CardContent>
            </Card>
          ))}
        </div>
      </div>
    </AppLayout>
  );
}
