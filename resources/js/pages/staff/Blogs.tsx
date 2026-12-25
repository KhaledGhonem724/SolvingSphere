import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import StaffLayout, { DataTable } from '@/layouts/staff-layout';
import { formatDate, t } from '@/lib/i18n';
import { type Paginated } from '@/types';
import { Link, router } from '@inertiajs/react';

interface Blog {
    id: number;
    title: string;
    owner_id: string;
    status: 'visible' | 'hidden';
    created_at: string;
}

export default function StaffBlogs({ blogs }: { blogs: Paginated<Blog> }) {
    return (
        <StaffLayout title={t('Blogs')}>
            <DataTable columns={[t('Title'), t('Author'), t('Date'), t('Status'), t('Actions')]} empty={t('There are no blogs yet.')}>
                {blogs.data.map((blog) => (
                    <tr key={blog.id}>
                        <td>
                            <Link href={`/blogs/${blog.id}`} className="hover:underline">
                                {blog.title}
                            </Link>
                        </td>
                        <td>{blog.owner_id}</td>
                        <td>{formatDate(blog.created_at)}</td>
                        <td>
                            <Badge variant={blog.status === 'visible' ? 'secondary' : 'destructive'}>
                                {blog.status === 'visible' ? t('Visible') : t('Not shown')}
                            </Badge>
                        </td>
                        <td>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => router.patch(`/staff/blogs/${blog.id}/toggle-status`, {}, { preserveScroll: true })}
                            >
                                {blog.status === 'visible' ? t('Hide') : t('Show again')}
                            </Button>
                        </td>
                    </tr>
                ))}
            </DataTable>
            <Pagination page={blogs} />
        </StaffLayout>
    );
}
