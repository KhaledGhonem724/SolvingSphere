import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { t } from '@/lib/i18n';
import { navGroups } from '@/lib/navigation';
import { cn } from '@/lib/utils';
import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { type KeyboardEvent, useEffect, useId, useState } from 'react';

interface Result {
    type: string;
    title: string;
    url: string;
}

const TYPES: Record<string, string> = {
    page: 'Page',
    problem: 'Problem',
    arena: 'Prompt Arena',
    blog: 'Blog',
    group: 'Community name',
    sheet: 'Sheet',
    topic: 'Topic',
    roadmap: 'Roadmap',
};

const pages: Result[] = navGroups.flatMap((group) => group.items).map((item) => ({ type: 'page', title: item.title, url: item.href }));

export function SiteSearch() {
    const [open, setOpen] = useState(false);

    useEffect(() => {
        const onKey = (e: globalThis.KeyboardEvent) => {
            // e.code is the physical key, so it also works with an Arabic keyboard layout
            if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey && e.code === 'KeyK') {
                e.preventDefault();
                setOpen((now) => !now);
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <Button variant="outline" size="sm" className="text-muted-foreground font-normal" aria-label={t('Search')} onClick={() => setOpen(true)}>
                <Search />
                <span className="hidden sm:inline">{t('Search')}</span>
                <kbd dir="ltr" className="bg-muted text-foreground hidden rounded px-1.5 text-[10px] md:inline">
                    Ctrl K
                </kbd>
            </Button>
            <DialogContent className="top-24 translate-y-0 gap-0 overflow-hidden p-0 sm:max-w-xl">
                <DialogTitle className="sr-only">{t('Search the site')}</DialogTitle>
                <DialogDescription className="sr-only">{t('Type, then use the arrow keys and Enter.')}</DialogDescription>
                <SearchBox close={() => setOpen(false)} />
            </DialogContent>
        </Dialog>
    );
}

function SearchBox({ close }: { close: () => void }) {
    const [term, setTerm] = useState('');
    const [found, setFound] = useState<Result[]>([]);
    const [state, setState] = useState<'idle' | 'loading' | 'failed'>('idle');
    const [active, setActive] = useState(0);
    const listId = useId();
    const query = term.trim();

    useEffect(() => {
        setActive(0);
        if (query.length < 2) {
            setFound([]);
            setState('idle');
            return;
        }

        const request = new AbortController();
        setState('loading');
        const timer = setTimeout(async () => {
            try {
                const response = await fetch(`/search?${new URLSearchParams({ q: query })}`, {
                    headers: { Accept: 'application/json' },
                    signal: request.signal,
                });
                if (!response.ok) throw new Error(String(response.status));
                setFound(await response.json());
                setState('idle');
            } catch {
                if (!request.signal.aborted) setState('failed');
            }
        }, 200);

        return () => {
            clearTimeout(timer);
            request.abort();
        };
    }, [query]);

    const matchingPages = pages.filter((page) => `${t(page.title)} ${page.title}`.toLowerCase().includes(query.toLowerCase()));
    const results = [...matchingPages, ...found];

    const go = (result?: Result) => {
        if (!result) return;
        close();
        router.visit(result.url);
    };

    const onKeyDown = (e: KeyboardEvent) => {
        // Enter also confirms a word in some keyboards
        if (e.nativeEvent.isComposing) return;
        if (e.key === 'Enter') go(results[active]);
        else if (e.key === 'ArrowDown') setActive((active + 1) % Math.max(1, results.length));
        else if (e.key === 'ArrowUp') setActive((active - 1 + results.length) % Math.max(1, results.length));
        else return;
        e.preventDefault();
    };

    return (
        <>
            <div className="border-b ps-4 pe-12">
                <input
                    autoFocus
                    dir="auto"
                    role="combobox"
                    aria-expanded={results.length > 0}
                    aria-controls={listId}
                    aria-activedescendant={results[active] && `${listId}-${active}`}
                    aria-label={t('Search the site')}
                    placeholder={t('Search problems, blogs, communities and sheets')}
                    value={term}
                    onChange={(e) => setTerm(e.target.value)}
                    onKeyDown={onKeyDown}
                    className="w-full bg-transparent py-4 text-sm outline-none"
                />
            </div>
            <ul id={listId} role="listbox" aria-label={t('Results')} className="max-h-80 overflow-y-auto p-2">
                {results.map((result, index) => (
                    <li
                        key={result.url}
                        id={`${listId}-${index}`}
                        role="option"
                        aria-selected={index === active}
                        ref={(row) => {
                            if (index === active) row?.scrollIntoView({ block: 'nearest' });
                        }}
                        onMouseMove={() => setActive(index)}
                        onClick={() => go(result)}
                        className={cn(
                            'flex cursor-pointer items-center justify-between gap-3 rounded-md px-3 py-2 text-sm',
                            index === active && 'bg-accent',
                        )}
                    >
                        <span className="truncate">{result.type === 'page' ? t(result.title) : result.title}</span>
                        <span className="text-muted-foreground shrink-0 text-xs">{t(TYPES[result.type])}</span>
                    </li>
                ))}
            </ul>
            <p role="status" className="text-muted-foreground px-4 pb-4 text-center text-sm empty:hidden">
                {state === 'failed' && t('The search did not work. Try again.')}
                {state === 'loading' && results.length === 0 && t('Searching')}
                {state === 'idle' && results.length === 0 && t('Nothing matches "{term}".', { term: query })}
            </p>
        </>
    );
}
