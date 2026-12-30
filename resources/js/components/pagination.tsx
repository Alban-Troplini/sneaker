import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { PaginationData } from '@/types';

type Props = {
    pagination: PaginationData;
    /** Cambia pagina senza perdere ciò che è scritto nei campi e la posizione. */
    keepState?: boolean;
};

/** Non compare quando i risultati stanno in una pagina sola. */
export function Pagination({ pagination, keepState = false }: Props) {
    if (pagination.last_page <= 1) {
        return null;
    }

    return (
        <nav
            aria-label="Pagine"
            className="flex items-center justify-between gap-4"
        >
            <PageButton url={pagination.previous_url} keepState={keepState}>
                <ChevronLeft />
                Indietro
            </PageButton>
            <p className="text-sm text-muted-foreground tabular-nums">
                Pagina {pagination.page} di {pagination.last_page}
            </p>
            <PageButton url={pagination.next_url} keepState={keepState}>
                Avanti
                <ChevronRight />
            </PageButton>
        </nav>
    );
}

function PageButton({
    url,
    keepState,
    children,
}: {
    url: string | null;
    keepState: boolean;
    children: React.ReactNode;
}) {
    if (url === null) {
        return (
            <Button variant="outline" size="lg" disabled>
                {children}
            </Button>
        );
    }

    return (
        <Button variant="outline" size="lg" asChild>
            <Link
                href={url}
                preserveState={keepState}
                preserveScroll={keepState}
            >
                {children}
            </Link>
        </Button>
    );
}
