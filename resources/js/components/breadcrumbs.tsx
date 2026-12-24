import { Breadcrumb, BreadcrumbItem, BreadcrumbLink, BreadcrumbList, BreadcrumbPage, BreadcrumbSeparator } from '@/components/ui/breadcrumb';
import { type BreadcrumbItem as BreadcrumbItemType } from '@/types';
import { Link } from '@inertiajs/react';
import { Fragment } from 'react';

export function Breadcrumbs({ breadcrumbs }: { breadcrumbs: BreadcrumbItemType[] }) {
    return (
        <>
            {breadcrumbs.length > 0 && (
                <Breadcrumb>
                    <BreadcrumbList>
                        {breadcrumbs.map((item, index) => {
                            const isLast = index === breadcrumbs.length - 1;
                            // The bar of a phone has room for two lines: this page and the one above it
                            const forPhones = index >= breadcrumbs.length - 2 ? 'max-w-full' : 'max-sm:hidden';
                            return (
                                <Fragment key={index}>
                                    <BreadcrumbItem className={forPhones}>
                                        {isLast ? (
                                            <BreadcrumbPage className="max-sm:line-clamp-1">
                                                <bdi>{item.title}</bdi>
                                            </BreadcrumbPage>
                                        ) : (
                                            <BreadcrumbLink asChild>
                                                <Link href={item.href} className="max-sm:line-clamp-1">
                                                    <bdi>{item.title}</bdi>
                                                </Link>
                                            </BreadcrumbLink>
                                        )}
                                    </BreadcrumbItem>
                                    {!isLast && <BreadcrumbSeparator className={forPhones} />}
                                </Fragment>
                            );
                        })}
                    </BreadcrumbList>
                </Breadcrumb>
            )}
        </>
    );
}
