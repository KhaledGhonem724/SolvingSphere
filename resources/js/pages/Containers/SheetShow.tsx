import { Head, Link, useForm, usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { type Sheet } from '@/types';
import { Card, CardHeader, CardTitle, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';

export default function SheetShow({ sheet }: { sheet: Sheet }) {
  const { delete: destroy } = useForm();
  const user = usePage().props.auth?.user;

  const handleDeleteProblem = (problemId: number) => {
    if (confirm(t('Are you sure you want to remove this problem from the sheet?'))) {
      destroy(route('sheet.remove_problem', { sheet: sheet.id, problem: problemId }), {
        preserveScroll: true,
      });
    }
  };

  const handleDeleteSheet = () => {
    if (confirm(t('Are you sure you want to delete this entire sheet?'))) {
      destroy(route('sheet.destroy', sheet.id));
    }
  };

  const isOwner = user?.user_handle === sheet.owner_id;

  return (
    <AppLayout
      breadcrumbs={[
        { title: t('Sheets'), href: '/sheet' },
        { title: sheet.title, href: `/sheet/${sheet.id}` },
      ]}
    >
      <Head title={sheet.title} />

      <div className="p-4 space-y-6">
        <div className="flex items-center justify-between">
          <h1 className="text-2xl font-bold">{sheet.title}</h1>
          {isOwner && (
            <div className="flex gap-2">
              <Link href={route('sheet.add_problem_view', { sheet: sheet.id })}>
                <Button>{t('Edit Problems')}</Button>
              </Link>
              <Button variant="destructive" onClick={handleDeleteSheet}>
                {t('Delete Sheet')}
              </Button>
            </div>
          )}
        </div>

        <p className="text-muted-foreground">{sheet.description}</p>

        <Card>
          <CardHeader>
            <CardTitle>{t('Problems')}</CardTitle>
          </CardHeader>
          <CardContent>
            {sheet.problems.length > 0 ? (
              <ul className="space-y-2">
                {sheet.problems.map((problem, index) => (
                  <li
                    key={index}
                    className="border p-2 rounded flex justify-between items-center transition"
                  >
                    <Link
                      href={route('problems.show', problem.problem_handle)}
                      className="text-blue-600 hover:underline"
                    >
                      {problem.title}
                    </Link>
                    {isOwner && (
                      <Button
                        variant="destructive"
                        size="sm"
                        onClick={() => handleDeleteProblem(problem.id)}
                      >
                        {t('Remove')}
                      </Button>
                    )}
                  </li>
                ))}
              </ul>
            ) : (
              <p className="text-muted-foreground">{t('No problems added yet.')}</p>
            )}
          </CardContent>
        </Card>
      </div>
    </AppLayout>
  );
}
