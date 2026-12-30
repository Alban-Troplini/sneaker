import { t } from '@/lib/i18n';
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
            aria-label={t('Pagine')}
            className="flex items-center justify-between gap-4"
        >
            <PageButton url={pagination.previous_url} keepState={keepState}>
                <ChevronLeft />
                {t('Indietro')}
            </PageButton>
            <p className="text-sm text-muted-foreground tabular-nums">
                {t('Pagina :page di :last_page', {
                    page: pagination.page,
                    last_page: pagination.last_page,
                })}
            </p>
            <PageButton url={pagination.next_url} keepState={keepState}>
                {t('Avanti')}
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
