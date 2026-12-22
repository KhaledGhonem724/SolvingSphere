import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import StaffLayout, { DataTable } from '@/layouts/staff-layout';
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
        <StaffLayout title="Blogs">
            <DataTable columns={['Title', 'Author', 'Date', 'Status', 'Actions']} empty="There are no blogs yet.">
                {blogs.data.map((blog) => (
                    <tr key={blog.id}>
                        <td>
                            <Link href={`/blogs/${blog.id}`} className="hover:underline">
                                {blog.title}
                            </Link>
                        </td>
                        <td>{blog.owner_id}</td>
                        <td>{new Date(blog.created_at).toLocaleDateString()}</td>
                        <td>
                            <Badge variant={blog.status === 'visible' ? 'secondary' : 'destructive'}>
                                {blog.status === 'visible' ? 'Visible' : 'Hidden'}
                            </Badge>
                        </td>
                        <td>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => router.patch(`/staff/blogs/${blog.id}/toggle-status`, {}, { preserveScroll: true })}
                            >
                                {blog.status === 'visible' ? 'Hide' : 'Show again'}
                            </Button>
                        </td>
                    </tr>
                ))}
            </DataTable>
            <Pagination page={blogs} />
        </StaffLayout>
    );
}
