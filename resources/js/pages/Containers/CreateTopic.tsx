// File: resources/js/pages/Containers/CreateTopic.tsx
import { Head, useForm } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { t } from '@/lib/i18n';

export default function CreateTopic() {
  const { data, setData, post, processing, errors } = useForm({
    title: '',
    description: '',
    visibility: 'public',
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post(route('topics.store'));
  };

  return (
    <AppLayout breadcrumbs={[{ title: t('Create Topic'), href: '/topics/create' }]}>
      <Head title={t('Create Topic')} />
      <form onSubmit={handleSubmit} className="p-4 space-y-4">
        <Card>
          <CardHeader>
            <CardTitle><h1>{t('Create New Topic')}</h1></CardTitle>
          </CardHeader>
          <CardContent className="space-y-4">
            <Input
              aria-label={t('Title')}
              placeholder={t('Title')}
              value={data.title}
              onChange={e => setData('title', e.target.value)}
            />
            <InputError message={errors.title} />
            <Input
              aria-label={t('Description')}
              placeholder={t('Description')}
              value={data.description}
              onChange={e => setData('description', e.target.value)}
            />
            <InputError message={errors.description} />
            <select
              aria-label={t('Visibility')}
              value={data.visibility}
              onChange={e => setData('visibility', e.target.value)}
              className="w-full rounded-md border border-black bg-white text-black dark:bg-black dark:text-white dark:border-white p-2"
            >
              <option value="public">{t('Public')}</option>
              <option value="private">{t('Private')}</option>
            </select>

            <Button type="submit" disabled={processing} className="mt-4">
              {t('Create Topic')}
            </Button>
          </CardContent>
        </Card>
      </form>
    </AppLayout>
  );
}
