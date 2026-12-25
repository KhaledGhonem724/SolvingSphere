import { InputField, SelectField } from '@/components/field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { reasonOf } from '@/lib/api';
import { t } from '@/lib/i18n';
import { setTopicResources } from '@/lib/lists';
import { youtubeId, youtubeStart } from '@/lib/youtube';
import { type Resource, type Topic } from '@/types';
import { router } from '@inertiajs/react';
import { Ellipsis, ExternalLink, FileText, Play, Plus, SquarePlay } from 'lucide-react';
import { type FormEvent, type ReactNode, useState } from 'react';

const MOST = 50;

/** The videos and articles of a topic. Its owner adds and changes them here, and each change is saved at once. */
export function TopicResources({ topic, canEdit }: { topic: Topic; canEdit: boolean }) {
    const resources = topic.resources ?? [];
    // The place of the one that is changed, or "new"
    const [editing, setEditing] = useState<number | 'new' | null>(null);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');
    if (resources.length === 0 && !canEdit) return null;

    /** Says whether it was saved */
    const save = async (next: Resource[]) => {
        setSaving(true);
        setError('');
        try {
            await setTopicResources(topic.id, next);
            await new Promise<void>((resolve) => router.reload({ only: ['topic'], onFinish: () => resolve() }));
            return true;
        } catch (reason) {
            setError(reasonOf(reason));
            return false;
        } finally {
            setSaving(false);
        }
    };
    const submit = async (resource: Resource) => {
        const next = editing === 'new' ? [...resources, resource] : resources.map((other, i) => (i === editing ? resource : other));
        if (await save(next)) setEditing(null);
    };
    const open = (which: number | 'new' | null) => {
        setError('');
        setEditing(which);
    };

    const form = (resource?: Resource) => (
        <ResourceForm key={String(editing)} resource={resource} saving={saving} error={error} onSave={submit} onCancel={() => open(null)} />
    );
    const group = (type: Resource['type']) => resources.map((resource, index) => ({ resource, index })).filter((one) => one.resource.type === type);
    /** Its place is among those of its type */
    const menu = (type: Resource['type'], place: number) => {
        const all = group(type);
        const { resource, index } = all[place];
        const swap = (other: number) => {
            const next = [...resources];
            [next[index], next[other]] = [next[other], next[index]];
            void save(next);
        };

        return (
            canEdit && (
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button
                            variant="ghost"
                            size="icon"
                            className="size-8 shrink-0"
                            disabled={saving}
                            aria-label={t('Change {name}', { name: resource.title })}
                        >
                            <Ellipsis />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuItem onSelect={() => setTimeout(() => open(index))}>{t('Edit')}</DropdownMenuItem>
                        {place > 0 && <DropdownMenuItem onSelect={() => swap(all[place - 1].index)}>{t('Move up')}</DropdownMenuItem>}
                        {place < all.length - 1 && <DropdownMenuItem onSelect={() => swap(all[place + 1].index)}>{t('Move down')}</DropdownMenuItem>}
                        <DropdownMenuItem
                            onSelect={() => {
                                open(null);
                                if (confirm(t('Take out {name}?', { name: resource.title }))) void save(resources.filter((_, i) => i !== index));
                            }}
                        >
                            {t('Remove')}
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            )
        );
    };
    const videos = group('video');
    const articles = group('article');

    return (
        <section className="grid min-w-0 grid-cols-1 gap-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-lg font-semibold">{t('Videos and articles')}</h2>
                {canEdit && editing === null && resources.length < MOST && (
                    <Button variant="outline" size="sm" onClick={() => open('new')}>
                        <Plus /> {t('Add a video or article')}
                    </Button>
                )}
            </div>
            {editing === 'new' && form()}
            {editing === null && <InputError role="alert" message={error && t(error)} />}
            {resources.length === 0 && editing === null && (
                <p className="text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">
                    {t('Paste the link of a video or an article that explains the idea well.')}
                </p>
            )}
            {videos.length > 0 && (
                <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {videos.map(({ resource, index }, place) => (
                        <li key={`${index}-${resource.url}`} className={editing === index ? 'sm:col-span-full' : 'min-w-0'}>
                            {editing === index ? form(resource) : <Video resource={resource} menu={menu('video', place)} />}
                        </li>
                    ))}
                </ul>
            )}
            {articles.length > 0 && (
                <ul className="grid min-w-0 divide-y rounded-lg border">
                    {articles.map(({ resource, index }, place) => (
                        <li key={`${index}-${resource.url}`} className="min-w-0 px-3 py-2">
                            {editing === index ? (
                                form(resource)
                            ) : (
                                <div className="flex min-w-0 items-center gap-3">
                                    <FileText className="text-muted-foreground size-4 shrink-0" aria-hidden />
                                    <Outside resource={resource} />
                                    {menu('article', place)}
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

const siteOf = (url: string) => {
    try {
        return new URL(url).hostname.replace(/^www\./, '');
    } catch {
        return url;
    }
};

/** A link to another site, with its name */
function Outside({ resource }: { resource: Resource }) {
    return (
        <a href={resource.url} target="_blank" rel="noopener noreferrer" className="group grid min-w-0 flex-1 py-1">
            <span className="font-medium break-words group-hover:underline">
                <bdi>{resource.title}</bdi>
                <span className="sr-only"> {t('(opens in a new tab)')}</span>
            </span>
            <span className="text-muted-foreground flex items-center gap-1 text-xs">
                <bdi>{siteOf(resource.url)}</bdi> <ExternalLink className="size-3" aria-hidden />
            </span>
        </a>
    );
}

/** Plays here when it is on YouTube. Their player is loaded only when somebody asks for it. */
function Video({ resource, menu }: { resource: Resource; menu: ReactNode }) {
    const [playing, setPlaying] = useState(false);
    const id = youtubeId(resource.url);

    return (
        <div className="grid min-w-0 gap-2">
            {id && (
                <div className="bg-muted relative aspect-video overflow-hidden rounded-lg border">
                    {playing ? (
                        <iframe
                            src={`https://www.youtube-nocookie.com/embed/${id}?${new URLSearchParams({ autoplay: '1', start: String(youtubeStart(resource.url)) })}`}
                            title={resource.title}
                            allow="autoplay; encrypted-media; fullscreen; picture-in-picture"
                            referrerPolicy="strict-origin-when-cross-origin"
                            allowFullScreen
                            className="size-full"
                        />
                    ) : (
                        <button
                            type="button"
                            onClick={() => setPlaying(true)}
                            aria-label={t('Play {name}', { name: resource.title })}
                            className="group focus-visible:ring-ring/50 grid size-full place-items-center outline-none focus-visible:ring-[3px] focus-visible:ring-inset"
                        >
                            <img
                                src={`https://i.ytimg.com/vi/${id}/hqdefault.jpg`}
                                alt=""
                                loading="lazy"
                                referrerPolicy="no-referrer"
                                className="absolute inset-0 size-full object-cover"
                                onError={(e) => (e.currentTarget.hidden = true)}
                            />
                            <span className="relative grid size-12 place-items-center rounded-full bg-black/70 text-white transition-colors group-hover:bg-black">
                                <Play className="size-5 fill-current" aria-hidden />
                            </span>
                        </button>
                    )}
                </div>
            )}
            <div className="flex min-w-0 items-center gap-3">
                {!id && <SquarePlay className="text-muted-foreground size-4 shrink-0" aria-hidden />}
                <Outside resource={resource} />
                {menu}
            </div>
        </div>
    );
}

interface ResourceFormProps {
    resource?: Resource;
    saving: boolean;
    error: string;
    onSave: (resource: Resource) => void;
    onCancel: () => void;
}

function ResourceForm({ resource, saving, error, onSave, onCancel }: ResourceFormProps) {
    const [url, setUrl] = useState(resource?.url ?? '');
    const [title, setTitle] = useState(resource?.title ?? '');
    // Null until it is chosen, and then the link decides
    const [chosen, setChosen] = useState<Resource['type'] | null>(resource?.type ?? null);
    const type = chosen ?? (youtubeId(url) || /(^|\.)(youtube|vimeo)\.com$/.test(siteOf(url)) ? 'video' : 'article');

    const submit = (e: FormEvent) => {
        e.preventDefault();
        onSave({ type, title: title.trim(), url: url.trim() });
    };

    return (
        <form onSubmit={submit} className="grid min-w-0 gap-3 rounded-lg border p-3">
            <div className="grid min-w-0 gap-3 sm:grid-cols-[2fr_2fr_1fr]">
                <InputField
                    label={t('Link')}
                    type="url"
                    dir="ltr"
                    value={url}
                    onChange={(e) => setUrl(e.target.value)}
                    placeholder="https://"
                    maxLength={2048}
                    autoFocus
                    required
                />
                <InputField label={t('Name')} dir="auto" value={title} onChange={(e) => setTitle(e.target.value)} maxLength={200} required />
                <SelectField
                    label={t('Type')}
                    options={[
                        { value: 'video', label: t('Video') },
                        { value: 'article', label: t('Article') },
                    ]}
                    value={type}
                    onChange={(value) => setChosen(value as Resource['type'])}
                />
            </div>
            <InputError role="alert" message={error && t(error)} />
            <div className="flex gap-2">
                <Button type="submit" size="sm" disabled={saving}>
                    {t('Save')}
                </Button>
                <Button type="button" variant="ghost" size="sm" onClick={onCancel}>
                    {t('Cancel')}
                </Button>
            </div>
        </form>
    );
}
