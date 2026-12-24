import { InputField, SelectField } from '@/components/field';
import { FilterDialog, TagPicker } from '@/components/filter-dialog';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { activeFilters } from '@/lib/filters';
import { t, timeAgo } from '@/lib/i18n';
import { type Paginated } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface Blog {
    id: number;
    title: string;
    excerpt: string;
    is_draft: boolean;
    is_answered: boolean;
    comments_count: number;
    score: number;
    blog_type: string;
    owner: { user_handle: string; name: string };
    tags: Array<{ id: number; name: string }>;
    created_at: string;
}

type Filters = {
    title: string;
    blog_type: string;
    owner_id: string;
    tags: number[];
    match_all_tags: boolean;
    my_blogs_only: boolean;
    saved: boolean;
    following: boolean;
};

interface BlogIndexProps {
    blogs: Paginated<Blog>;
    allTags: Array<{ id: number; name: string }>;
    filters: Filters;
}

const NONE: Filters = {
    title: '',
    blog_type: '',
    owner_id: '',
    tags: [],
    match_all_tags: false,
    my_blogs_only: false,
    saved: false,
    following: false,
};
const LISTS = { following: 'People I follow', saved: 'Saved blogs', my_blogs_only: 'My blogs' } as const;
const TYPES: Record<string, [label: string, color: string]> = {
    discussion: ['Discussion', 'bg-yellow-100 text-yellow-800 dark:bg-yellow-950 dark:text-yellow-200'],
    question: ['Question', 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-200'],
    explain: ['Explanation', 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200'],
};

export default function BlogIndex({ blogs, allTags, filters: given }: BlogIndexProps) {
    const { user } = usePage().props.auth;
    // Laravel turns empty text in the address into null
    const applied = { ...given, title: given.title ?? '', blog_type: given.blog_type ?? '', owner_id: given.owner_id ?? '' };
    const [filters, setFilters] = useState<Filters>(applied);
    const change = (values: Partial<Filters>) => setFilters((now) => ({ ...now, ...values }));
    const count = [applied.blog_type, applied.owner_id].filter(Boolean).length + applied.tags.length;

    const filtered = Object.keys(activeFilters(applied)).length > 0;

    const show = (next: Filters) => {
        setFilters(next);
        router.get('/blogs', activeFilters(next), { preserveState: true, preserveScroll: true });
    };

    const search = (e: FormEvent) => {
        e.preventDefault();
        show(filters);
    };

    return (
        <AppLayout breadcrumbs={[{ title: t('Blogs'), href: '/blogs' }]}>
            <Head title={t('Blogs')} />
            <div className="flex flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-2xl font-bold">{t('Blogs')}</h1>
                    <Button asChild>
                        <Link href="/blogs/create">
                            <Plus />
                            {t('Write a blog')}
                        </Link>
                    </Button>
                </div>

                <form onSubmit={search} role="search" className="flex flex-wrap gap-2">
                    <Input
                        className="min-w-48 flex-1 sm:max-w-sm"
                        aria-label={t('Title')}
                        placeholder={t('Title')}
                        value={filters.title}
                        onChange={(e) => change({ title: e.target.value })}
                    />
                    <Button type="submit" variant="secondary">
                        <Search />
                        {t('Search')}
                    </Button>
                    <FilterDialog count={count} onApply={() => show(filters)} onReset={() => show(NONE)}>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <SelectField
                                label={t('Type')}
                                empty={t('All')}
                                options={Object.entries(TYPES).map(([value, [label]]) => ({ value, label: t(label) }))}
                                value={filters.blog_type}
                                onChange={(blog_type) => change({ blog_type })}
                            />
                            <InputField label={t('Username')} value={filters.owner_id} onChange={(e) => change({ owner_id: e.target.value })} />
                        </div>
                        <TagPicker
                            tags={allTags}
                            selected={filters.tags}
                            onChange={(tags) => change({ tags })}
                            matchAll={filters.match_all_tags}
                            onMatchAll={(match_all_tags) => change({ match_all_tags })}
                        />
                    </FilterDialog>
                    {user &&
                        (Object.keys(LISTS) as Array<keyof typeof LISTS>).map((list) => (
                            <Button
                                key={list}
                                type="button"
                                variant={applied[list] ? 'default' : 'outline'}
                                aria-pressed={applied[list]}
                                // One list at a time
                                onClick={() => show({ ...applied, following: false, saved: false, my_blogs_only: false, [list]: !applied[list] })}
                            >
                                {t(LISTS[list])}
                            </Button>
                        ))}
                </form>

                {blogs.data.length === 0 && (
                    <p className="text-muted-foreground rounded-lg border p-8 text-center text-sm">
                        {filtered ? t('No blogs match these filters.') : t('No blogs yet.')}
                    </p>
                )}
                <ul className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {blogs.data.map((blog) => {
                        const [label, color] = TYPES[blog.blog_type] ?? [blog.blog_type, ''];
                        return (
                            <li key={blog.id}>
                                <Card className="h-full gap-3">
                                    <CardHeader className="flex flex-row items-start justify-between gap-3">
                                        <CardTitle className="min-w-0 leading-6 break-words">
                                            <Link href={`/blogs/${blog.id}`} className="hover:underline">
                                                <bdi>{blog.title}</bdi>
                                            </Link>
                                        </CardTitle>
                                        <Badge variant="outline" className={color}>
                                            {t(label)}
                                        </Badge>
                                    </CardHeader>
                                    <CardContent className="flex-1 space-y-3">
                                        <p dir="auto" className="text-muted-foreground line-clamp-3 text-sm break-words">
                                            {blog.excerpt}
                                        </p>
                                        <div className="flex flex-wrap gap-1">
                                            {blog.is_draft && <Badge>{t('Draft')}</Badge>}
                                            {blog.is_answered && blog.blog_type === 'question' && <Badge variant="outline">{t('Answered')}</Badge>}
                                            {blog.tags.map((tag) => (
                                                <Badge key={tag.id} variant="secondary">
                                                    {tag.name}
                                                </Badge>
                                            ))}
                                        </div>
                                    </CardContent>
                                    <CardFooter className="text-muted-foreground text-xs">
                                        {t('By {name}', { name: blog.owner.name })} · {timeAgo(blog.created_at)} ·{' '}
                                        {t('Comments: {n}', { n: blog.comments_count })} · {t('Score: {n}', { n: blog.score })}
                                    </CardFooter>
                                </Card>
                            </li>
                        );
                    })}
                </ul>
                <Pagination page={blogs} />
            </div>
        </AppLayout>
    );
}
