import { t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { ReceiptText } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { RowLink } from '@/components/row-link';
import { Badge } from '@/components/ui/badge';
import { formatCents, formatDateTime, formatPieces } from '@/lib/format';
import { describeSale } from '@/lib/payments';
import { index, show, unlock } from '@/routes/sales';
import type { PaginationData, SaleListItem } from '@/types';

const columns: Column<SaleListItem>[] = [
    {
        key: 'code',
        header: t('Vendita'),
        cell: (sale) => (
            <RowLink
                href={show(sale.id)}
                label={sale.code}
                detail={formatDateTime(sale.sold_at)}
                action={t('Apri')}
            />
        ),
    },
    {
        key: 'user',
        header: t('Venditore'),
        cell: (sale) => (
            <>
                <span className="block wrap-anywhere">{sale.user}</span>
                <span className="block text-xs wrap-anywhere text-muted-foreground">
                    {sale.register}
                </span>
            </>
        ),
    },
    {
        key: 'register',
        header: t('Cassa'),
        cell: (sale) => <span className="wrap-anywhere">{sale.register}</span>,
    },
    {
        key: 'payments',
        header: t('Pagamento'),
        cell: (sale) => (
            <>
                <span className="block">{describeSale(sale)}</span>
                <span className="block text-xs text-muted-foreground">
                    {formatPieces(sale.pieces)}
                </span>
                {sale.invoice && (
                    <Badge variant="outline" className="mt-1">
                        {t('Fattura :number', { number: sale.invoice })}
                    </Badge>
                )}
                {sale.returned > 0 && (
                    <Badge
                        variant="outline"
                        className="mt-1 border-transparent bg-warning text-warning-foreground"
                    >
                        {sale.returned === sale.pieces
                            ? t('Reso [vendita]')
                            : t('Resi :returned su :pieces', {
                                  returned: sale.returned,
                                  pieces: sale.pieces,
                              })}
                    </Badge>
                )}
            </>
        ),
    },
    {
        key: 'total',
        header: t('Totale'),
        numeric: true,
        cell: (sale) => (
            <span className="font-semibold whitespace-nowrap">
                {formatCents(sale.total_cents)}
            </span>
        ),
    },
];

type Props = {
    sales: SaleListItem[];
    pagination: PaginationData;
    /** Vero se ci sono le vendite di tutti, non solo le proprie. */
    all: boolean;
    /** Vero se quelle di tutti si vedono dopo aver confermato la password. */
    locked: boolean;
};

export default function SalesIndex({ sales, pagination, all, locked }: Props) {
    return (
        <>
            <Head title={t('Vendite')} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={t('Vendite')}
                    description={
                        all
                            ? t('Le vendite di tutti, dalla più recente.')
                            : t(
                                  'Le tue vendite, dalla più recente. Apri una vendita per ristampare ricevuta o fattura.',
                              )
                    }
                />
                {locked && (
                    <p className="text-sm">
                        {t('Sei entrato con il PIN.')}{' '}
                        <Link
                            href={unlock()}
                            className="inline-flex min-h-11 items-center text-primary underline underline-offset-4"
                        >
                            {t(
                                'Conferma la password per vedere quelle di tutti',
                            )}
                        </Link>
                    </p>
                )}
                {sales.length > 0 ? (
                    <DataTable
                        // Con tutti i venditori la cassa sta sotto il nome.
                        columns={columns.filter(
                            ({ key }) => key !== (all ? 'register' : 'user'),
                        )}
                        rows={sales}
                        rowKey={(sale) => sale.id}
                        caption={t('Vendite')}
                    />
                ) : (
                    <EmptyState
                        icon={ReceiptText}
                        title={t('Nessuna vendita')}
                        description={t(
                            'Qui compaiono le vendite incassate dalla cassa.',
                        )}
                    />
                )}
                <Pagination pagination={pagination} />
            </div>
        </>
    );
}

SalesIndex.layout = {
    breadcrumbs: [{ title: t('Vendite'), href: index() }],
};
