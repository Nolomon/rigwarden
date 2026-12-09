import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';

/**
 * Previous and next links under a paginated list. Renders nothing when
 * everything fits on one page.
 */
export default function PaginationNav<T>({
    page,
    label,
}: {
    page: Paginated<T>;
    label: string;
}) {
    if (page.last_page <= 1) {
        return null;
    }

    return (
        <nav
            aria-label={label}
            className="flex items-center justify-between gap-4 text-sm"
        >
            <PageLink href={page.prev_page_url} rel="prev">
                <ChevronLeft />
                Previous
            </PageLink>
            <span className="text-muted-foreground">
                Page {page.current_page} of {page.last_page}
            </span>
            <PageLink href={page.next_page_url} rel="next">
                Next
                <ChevronRight />
            </PageLink>
        </nav>
    );
}

function PageLink({
    href,
    rel,
    children,
}: {
    href: string | null;
    rel: 'prev' | 'next';
    children: React.ReactNode;
}) {
    if (href === null) {
        return (
            <Button variant="ghost" size="sm" disabled>
                {children}
            </Button>
        );
    }

    return (
        <Button variant="ghost" size="sm" asChild>
            <Link href={href} rel={rel} preserveScroll>
                {children}
            </Link>
        </Button>
    );
}
