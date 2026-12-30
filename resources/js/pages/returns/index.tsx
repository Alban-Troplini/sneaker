import { t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { Plus, Undo2 } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { RowLink } from '@/components/row-link';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatCents, formatDateTime, formatPieces } from '@/lib/format';
import { create, index, show, unlock } from '@/routes/returns';
import type { PaginationData, ReturnListItem } from '@/types';

/** "Rimborso", oppure cosa ha pagato o ricevuto il cliente in un cambio. */
function describeOutcome({
    outcome,
    difference_cents: difference,
}: ReturnListItem): string {
    if (outcome === 'rimborso') {
        return t('Rimborso');
    }

    return difference === 0
        ? t('Cambio alla pari')
        : difference > 0
          ? t('Cambio, pagati :amount', { amount: formatCents(difference) })
          : t('Cambio, resi :amount', { amount: formatCents(-difference) });
}

const columns: Column<ReturnListItem>[] = [
    {
        key: 'code',
        header: t('Reso'),
        cell: (row) => (
            <RowLink
                href={show(row.id)}
                label={row.code}
                detail={formatDateTime(row.returned_at)}
                action={t('Apri')}
            />
        ),
    },
    {
        key: 'sale',
        header: t('Vendita'),
        cell: (row) => (
            <>
                <span className="block">{row.sale_code}</span>
                <span className="block text-xs text-muted-foreground">
                    {formatPieces(row.pieces)}
                </span>
                {row.credit_note && (
                    <Badge variant="outline" className="mt-1">
                        {t('Nota :number', { number: row.credit_note })}
                    </Badge>
                )}
            </>
        ),
    },
    {
        key: 'user',
        header: t('Registrato da'),
        cell: (row) => (
            <>
                <span className="block wrap-anywhere">{row.user}</span>
                <span className="block text-xs wrap-anywhere text-muted-foreground">
                    {row.register}
                </span>
            </>
        ),
    },
    {
        key: 'total',
        header: t('Valore reso'),
        numeric: true,
        cell: (row) => (
            <>
                <span className="block font-semibold whitespace-nowrap">
                    {formatCents(row.total_cents)}
                </span>
                <span className="block text-xs text-muted-foreground">
                    {describeOutcome(row)}
                </span>
            </>
        ),
    },
];

type Props = {
    returns: ReturnListItem[];
    pagination: PaginationData;
    /** Vero se ci sono i resi di tutti, non solo i propri. */
    all: boolean;
    /** Vero se quelli di tutti si vedono dopo aver confermato la password. */
    locked: boolean;
};

export default function ReturnsIndex({
    returns,
    pagination,
    all,
    locked,
}: Props) {
    return (
        <>
            <Head title={t('Resi')} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={t('Resi')}
                    description={
                        all
                            ? t('I resi e i cambi di tutti, dal più recente.')
                            : t(
                                  'I resi e i cambi che hai registrato, dal più recente.',
                              )
                    }
                    actions={
                        <Button asChild size="lg">
                            <Link href={create()}>
                                <Plus />
                                {t('Nuovo reso')}
                            </Link>
                        </Button>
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
                                'Conferma la password per vedere quelli di tutti',
                            )}
                        </Link>
                    </p>
                )}
                {returns.length > 0 ? (
                    <DataTable
                        columns={columns}
                        rows={returns}
                        rowKey={(row) => row.id}
                        caption={t('Resi')}
                    />
                ) : (
                    <EmptyState
                        icon={Undo2}
                        title={t('Nessun reso')}
                        description={t(
                            'Leggi in cassa il QR di una ricevuta, oppure premi Nuovo reso.',
                        )}
                    />
                )}
                <Pagination pagination={pagination} />
            </div>
        </>
    );
}

ReturnsIndex.layout = {
    breadcrumbs: [{ title: t('Resi'), href: index() }],
};
