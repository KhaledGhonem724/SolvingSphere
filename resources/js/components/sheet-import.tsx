import InputError from '@/components/input-error';
import { RecommendedMark } from '@/components/recommended';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { api, reasonOf } from '@/lib/api';
import { t } from '@/lib/i18n';
import { FileText, Lock } from 'lucide-react';
import { useEffect, useState } from 'react';

interface SheetCard {
    id: number;
    title: string;
    visibility: 'public' | 'private';
    problems_count: number;
    recommended_at: string | null;
}

export type SheetProblem = { problem_handle: string; title: string };

interface SheetImportProps {
    /** Gets the problems in the order of the sheet, and how many cannot be used here */
    onChoose: (sheet: string, problems: SheetProblem[], leftOut: number) => void;
}

/** Takes the problems of a sheet into a week or a contest. Later changes to the sheet do not come with them. */
export function SheetImport({ onChoose }: SheetImportProps) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button type="button" variant="outline" size="sm">
                    <FileText /> {t('Take them from a sheet')}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[85svh] grid-cols-1 overflow-y-auto">
                <DialogTitle>{t('Take them from a sheet')}</DialogTitle>
                <DialogDescription>{t('Its problems are copied here. Changing the sheet later does not change them.')}</DialogDescription>
                <Sheets
                    onChoose={(...chosen) => {
                        setOpen(false);
                        onChoose(...chosen);
                    }}
                />
            </DialogContent>
        </Dialog>
    );
}

function Sheets({ onChoose }: SheetImportProps) {
    const [search, setSearch] = useState('');
    const [sheets, setSheets] = useState<SheetCard[] | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        const controller = new AbortController();
        const timer = setTimeout(
            () =>
                api<SheetCard[]>(`/sheet-picker?${new URLSearchParams({ q: search })}`, 'GET', undefined, controller.signal)
                    .then((found) => {
                        setSheets(found);
                        setError('');
                    })
                    .catch((reason) => !controller.signal.aborted && setError(reasonOf(reason))),
            search ? 250 : 0,
        );

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [search]);

    const choose = async (sheet: SheetCard) => {
        setBusy(true);
        setError('');
        try {
            const { problems, left_out } = await api<{ problems: SheetProblem[]; left_out: number }>(`/sheet/${sheet.id}/problems`);
            onChoose(sheet.title, problems, left_out);
        } catch (reason) {
            setError(reasonOf(reason));
            setBusy(false);
        }
    };

    return (
        <div className="grid min-w-0 gap-3">
            <Input
                type="search"
                dir="auto"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                aria-label={t('Search sheets...')}
                placeholder={t('Search sheets...')}
            />
            <InputError role="alert" message={error && t(error)} />
            <ul className="grid max-h-80 min-w-0 gap-1 overflow-y-auto">
                {sheets?.map((sheet) => (
                    <li key={sheet.id} className="min-w-0">
                        <button
                            type="button"
                            disabled={busy}
                            onClick={() => choose(sheet)}
                            className="hover:bg-accent focus-visible:ring-ring/50 flex w-full min-w-0 items-center gap-3 rounded-md px-2 py-2 text-start text-sm outline-none focus-visible:ring-[3px]"
                        >
                            <span className="min-w-0 flex-1 truncate">
                                <bdi>{sheet.title}</bdi>
                            </span>
                            {sheet.recommended_at && <RecommendedMark />}
                            {sheet.visibility === 'private' && <Lock className="text-muted-foreground size-3.5 shrink-0" aria-label={t('Private')} />}
                            <span className="text-muted-foreground shrink-0 text-xs">{t('Problems: {n}', { n: sheet.problems_count })}</span>
                        </button>
                    </li>
                ))}
            </ul>
            {sheets?.length === 0 && (
                <p className="text-muted-foreground text-sm">
                    {t(search ? 'No sheets match what you chose.' : 'There is no sheet with problems yet.')}
                </p>
            )}
        </div>
    );
}
