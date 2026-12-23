import { Head, useForm, usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import ProblemHandleInput from '@/components/problem-handle-input';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { t } from '@/lib/i18n';

interface PageProps extends SharedData {
  topic: {
    id: number;
    title: string;
  };
}

export default function AddTopicProblem() {
  const { topic } = usePage<PageProps>().props;

  const { data, setData, post, processing, errors } = useForm({
    topic_id: topic.id,
    problems: [{ handle: '', external_link: '' }],
  });

  const handleChange = (index: number, field: 'handle' | 'external_link', value: string) => {
    const updated = [...data.problems];
    updated[index] = { ...updated[index], [field]: value };
    setData('problems', updated);
  };

  const addField = () => {
    setData('problems', [...data.problems, { handle: '', external_link: '' }]);
  };

  const removeField = (index: number) => {
    const updated = [...data.problems];
    updated.splice(index, 1);
    setData('problems', updated);
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post(route('topics.add_problem'));
  };

  return (
    <AppLayout breadcrumbs={[{ title: t('Add Problems'), href: `/topics/${topic.id}/add-problem` }]}>
      <Head title={t('Add problems to {name}', { name: topic.title })} />

      <form onSubmit={handleSubmit} className="p-4 space-y-4">
        <Card>
          <CardHeader>
            <CardTitle>{t('Add problems to {name}', { name: topic.title })}</CardTitle>
          </CardHeader>

          <CardContent className="space-y-4">
            {data.problems.map((item, index) => (
              <div key={index} className="grid md:grid-cols-2 gap-2 items-center">
                <ProblemHandleInput value={item.handle} onChange={(value) => handleChange(index, 'handle', value)} />
                <Input
                  value={item.external_link}
                  onChange={(e) => handleChange(index, 'external_link', e.target.value)}
                  placeholder={t('Optional external link')}
                  className="w-full"
                />
                <div className="md:col-span-2">
                  {data.problems.length > 1 && (
                    <Button type="button" onClick={() => removeField(index)} variant="destructive">
                      {t('Remove')}
                    </Button>
                  )}
                </div>
              </div>
            ))}

            <Button type="button" onClick={addField} variant="secondary">
              {t('Add Another Problem')}
            </Button>

            {errors.problems && (
              <p className="text-red-500">{errors.problems}</p>
            )}

            <Button type="submit" disabled={processing}>
              {t('Submit')}
            </Button>
          </CardContent>
        </Card>
      </form>
    </AppLayout>
  );
}
