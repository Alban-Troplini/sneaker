import { Users } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { ReportPage } from '@/components/report-page';
import { Badge } from '@/components/ui/badge';
import { formatCents, formatTenths } from '@/lib/format';
import { index, sellers as sellersRoute } from '@/routes/reports';
import type { ReportFigures, ReportPeriod, SellerFigures } from '@/types';

type Props = {
    period: ReportPeriod;
    sellers: SellerFigures[];
    total: ReportFigures;
};

const columns: Column<SellerFigures>[] = [
    {
        key: 'name',
        header: 'Venditore',
        cell: (seller) => (
            <span className="flex flex-wrap items-center gap-2 wrap-anywhere">
                {seller.name}
                {!seller.active && (
                    <Badge variant="secondary">Disattivato</Badge>
                )}
            </span>
        ),
    },
    {
        key: 'net',
        header: 'Incasso netto',
        numeric: true,
        cell: (seller) => (
            <span className="font-semibold whitespace-nowrap">
                {formatCents(seller.net_cents)}
            </span>
        ),
    },
    {
        key: 'sold',
        header: 'Venduto',
        numeric: true,
        cell: (seller) => (
            <>
                <span className="block whitespace-nowrap">
                    {formatCents(seller.sold_cents)}
                </span>
                {seller.exchanges > 0 && (
                    <span className="block text-xs font-normal text-muted-foreground">
                        {seller.exchanges} da cambi
                    </span>
                )}
            </>
        ),
    },
    {
        key: 'returned',
        header: 'Reso',
        numeric: true,
        cell: (seller) => (
            <>
                <span className="block whitespace-nowrap">
                    {formatCents(seller.returned_cents)}
                </span>
                {seller.returns > 0 && (
                    <span className="block text-xs font-normal text-muted-foreground">
                        {seller.returns}{' '}
                        {seller.returns === 1 ? 'reso' : 'resi'}
                    </span>
                )}
            </>
        ),
    },
    {
        key: 'receipts',
        header: 'Scontrini',
        numeric: true,
        cell: (seller) => seller.receipts,
    },
    {
        key: 'average',
        header: 'Scontrino medio',
        numeric: true,
        cell: (seller) =>
            seller.average_receipt_cents === null ? (
                <NoReceipts />
            ) : (
                <span className="whitespace-nowrap">
                    {formatCents(seller.average_receipt_cents)}
                </span>
            ),
    },
    {
        key: 'pieces',
        header: 'Pezzi per scontrino',
        numeric: true,
        cell: (seller) =>
            seller.pieces_per_receipt_tenths === null ? (
                <NoReceipts />
            ) : (
                formatTenths(seller.pieces_per_receipt_tenths)
            ),
    },
];

export default function ReportSellers({ period, sellers, total }: Props) {
    return (
        <ReportPage
            section="venditori"
            title="Venditori"
            description="In ordine di nome. Un reso si toglie a chi aveva fatto la vendita, chiunque lo registri."
            period={period}
        >
            {sellers.length > 0 ? (
                <>
                    <DataTable
                        wide
                        columns={columns}
                        rows={sellers}
                        rowKey={({ id }) => id}
                        caption="Venditori"
                        total={{
                            ...total,
                            id: 0,
                            name: 'Totale',
                            active: true,
                        }}
                    />
                    <p className="text-sm text-muted-foreground">
                        Scontrino medio e pezzi si calcolano sugli scontrini
                        come sono stati fatti, senza togliere i resi. La nuova
                        vendita di un cambio conta nell’incasso di chi la
                        registra, ma non è uno scontrino.
                    </p>
                </>
            ) : (
                <EmptyState
                    icon={Users}
                    title="Nessuna vendita e nessun reso"
                    description="Prova con un altro periodo."
                />
            )}
        </ReportPage>
    );
}

/** Solo resi o cambi: una media non c'è, e non è zero. */
function NoReceipts() {
    return (
        <span className="text-muted-foreground">
            <span aria-hidden="true">–</span>
            <span className="sr-only">Nessuno scontrino</span>
        </span>
    );
}

ReportSellers.layout = {
    breadcrumbs: [
        { title: 'Report', href: index() },
        { title: 'Venditori', href: sellersRoute() },
    ],
};
