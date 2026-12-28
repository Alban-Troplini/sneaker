import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { PaginationData } from '@/types';

/** Non compare quando i risultati stanno in una pagina sola. */
export function Pagination({ pagination }: { pagination: PaginationData }) {
    if (pagination.last_page <= 1) {
        return null;
    }

    return (
        <nav
            aria-label="Pagine"
            className="flex items-center justify-between gap-4"
        >
            <PageButton url={pagination.previous_url}>
                <ChevronLeft />
                Indietro
            </PageButton>
            <p className="text-sm text-muted-foreground tabular-nums">
                Pagina {pagination.page} di {pagination.last_page}
            </p>
            <PageButton url={pagination.next_url}>
                Avanti
                <ChevronRight />
            </PageButton>
        </nav>
    );
}

function PageButton({
    url,
    children,
}: {
    url: string | null;
    children: React.ReactNode;
}) {
    if (url === null) {
        return (
            <Button variant="outline" disabled>
                {children}
            </Button>
        );
    }

    return (
        <Button variant="outline" asChild>
            <Link href={url}>{children}</Link>
        </Button>
    );
}
