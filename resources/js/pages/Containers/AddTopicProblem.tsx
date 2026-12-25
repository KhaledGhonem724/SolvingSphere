import { Head, useForm, usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import InputError from '@/components/input-error';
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

  const { data, setData, post, processing, errors, clearErrors } = useForm({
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
    // The errors are kept by row number, and the rows have moved
    clearErrors();
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post(route('topics.add_problem'));
  };

  // The server names the errors of a row like "problems.0.handle"
  const rowErrors = errors as Record<string, string | undefined>;

  return (
    <AppLayout breadcrumbs={[{ title: t('Add Problems'), href: `/topics/${topic.id}/add-problem` }]}>
      <Head title={t('Add problems to {name}', { name: topic.title })} />

      <form onSubmit={handleSubmit} className="p-4 space-y-4">
        <Card>
          <CardHeader>
            <CardTitle><h1>{t('Add problems to {name}', { name: topic.title })}</h1></CardTitle>
          </CardHeader>

          <CardContent className="space-y-4">
            {data.problems.map((item, index) => (
              <div key={index} className="grid md:grid-cols-2 gap-2 items-start">
                <ProblemHandleInput
                  value={item.handle}
                  onChange={(value) => handleChange(index, 'handle', value)}
                  error={rowErrors[`problems.${index}.handle`]}
                />
                <div className="grid gap-2">
                  <Input
                    value={item.external_link}
                    onChange={(e) => handleChange(index, 'external_link', e.target.value)}
                    aria-label={t('Optional external link')}
                    aria-invalid={!!rowErrors[`problems.${index}.external_link`]}
                    placeholder={t('Optional external link')}
                    className="w-full"
                  />
                  <InputError role="alert" message={rowErrors[`problems.${index}.external_link`]} />
                </div>
                <div className="md:col-span-2">
                  {data.problems.length > 1 && (
                    <Button type="button" onClick={() => removeField(index)} variant="destructive">
                      {t('Remove')}
                    </Button>
                  )}
                </div>
              </div>
            ))}

            <InputError message={errors.problems} />

            <div className="flex flex-wrap gap-2">
              <Button type="button" onClick={addField} variant="secondary">
                {t('Add Another Problem')}
              </Button>
              <Button type="submit" disabled={processing}>
                {t('Submit')}
              </Button>
            </div>
          </CardContent>
        </Card>
      </form>
    </AppLayout>
  );
}
