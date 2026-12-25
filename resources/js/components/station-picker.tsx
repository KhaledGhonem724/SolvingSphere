import InputError from '@/components/input-error';
import { RecommendedMark } from '@/components/recommended';
import { Input } from '@/components/ui/input';
import { reasonOf } from '@/lib/api';
import { t } from '@/lib/i18n';
import { addStation, findTopics, type TopicCard } from '@/lib/lists';
import { Check, Lock, Plus } from 'lucide-react';
import { type ReactNode, useEffect, useState } from 'react';

interface StationPickerProps {
    roadmap: number;
    /** Topics that are stations already */
    chosen: number[];
    onAdded: () => Promise<void>;
}

/** Finds a topic by name and makes it a station, or makes a new topic with that name. */
export function StationPicker({ roadmap, chosen, onAdded }: StationPickerProps) {
    const [search, setSearch] = useState('');
    const [topics, setTopics] = useState<TopicCard[] | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const name = search.trim();

    useEffect(() => {
        const controller = new AbortController();
        const timer = setTimeout(
            () =>
                findTopics(search, controller.signal)
                    .then((found) => {
                        setTopics(found);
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

    const add = async (topic: { id: number } | { title: string }) => {
        setBusy(true);
        setError('');
        try {
            await addStation(roadmap, topic);
            await onAdded();
            if ('title' in topic) setSearch('');
        } catch (reason) {
            setError(reasonOf(reason));
        }
        setBusy(false);
    };

    return (
        <div className="grid min-w-0 gap-3 rounded-lg border p-3">
            <Input
                type="search"
                dir="auto"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                aria-label={t('Write the name of a topic')}
                placeholder={t('Write the name of a topic')}
                maxLength={200}
                autoFocus
            />
            <InputError role="alert" message={error && t(error)} />
            <ul className="grid max-h-72 min-w-0 gap-1 overflow-y-auto">
                {topics?.map((topic) => {
                    const added = chosen.includes(topic.id);

                    return (
                        <Choice key={topic.id} disabled={busy || added} onChoose={() => add({ id: topic.id })} icon={added ? <Check /> : <Plus />}>
                            <span className="min-w-0 flex-1 break-words">
                                <bdi>{topic.title}</bdi>
                                {topic.visibility === 'private' && !added && (
                                    <span className="text-muted-foreground flex items-center gap-1 text-xs">
                                        <Lock className="size-3 shrink-0" aria-label={t('Private')} /> {t('Those who see the path can open it')}
                                    </span>
                                )}
                            </span>
                            {topic.recommended_at && <RecommendedMark />}
                            <span className="text-muted-foreground shrink-0 text-xs">
                                {added ? t('In the path') : t('Problems: {n}', { n: topic.problems_count })}
                            </span>
                        </Choice>
                    );
                })}
                {name && (
                    <Choice disabled={busy} onChoose={() => add({ title: name })} icon={<Plus />}>
                        <span className="min-w-0 flex-1 break-words">
                            {t('Make a new topic: {name}', { name })}
                            <span className="text-muted-foreground block text-xs">{t('You write its lesson later')}</span>
                        </span>
                    </Choice>
                )}
            </ul>
        </div>
    );
}

function Choice({ disabled, onChoose, icon, children }: { disabled: boolean; onChoose: () => void; icon: ReactNode; children: ReactNode }) {
    return (
        <li className="min-w-0">
            <button
                type="button"
                disabled={disabled}
                onClick={onChoose}
                className="hover:bg-accent focus-visible:ring-ring/50 flex w-full min-w-0 items-center gap-3 rounded-md px-2 py-2 text-start text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-inset disabled:pointer-events-none"
            >
                <span className="text-muted-foreground shrink-0 [&_svg]:size-4" aria-hidden>
                    {icon}
                </span>
                {children}
            </button>
        </li>
    );
}
