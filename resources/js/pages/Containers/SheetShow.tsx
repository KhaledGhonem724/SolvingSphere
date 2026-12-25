import { ListProblems } from '@/components/list-problems';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type Sheet } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';

export default function SheetShow({ sheet }: { sheet: Sheet }) {
    const { delete: destroy } = useForm();
    const user = usePage().props.auth?.user;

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

            <div className="space-y-6 p-4">
                <div className="flex items-center justify-between">
                    <h1 className="text-2xl font-bold">{sheet.title}</h1>
                    {isOwner && (
                        <div className="flex gap-2">
                            <Button variant="destructive" onClick={handleDeleteSheet}>
                                {t('Delete Sheet')}
                            </Button>
                        </div>
                    )}
                </div>

                <p className="text-muted-foreground">{sheet.description}</p>

                {sheet.visibility === 'private' && sheet.share_token && (
                    <div className="text-muted-foreground text-sm">
                        {t('Private Link:')} <span className="break-all">{`${window.location.origin}/sheet/shared/${sheet.share_token}`}</span>
                    </div>
                )}

                <ListProblems type="sheet" id={sheet.id} problems={sheet.problems} canEdit={isOwner} />
            </div>
        </AppLayout>
    );
}
