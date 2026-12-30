import { t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeftRight, Plus } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { RowLink } from '@/components/row-link';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { create, index, show } from '@/routes/transfers';
import type { PaginationData, TransferListItem } from '@/types';

const columns: Column<TransferListItem>[] = [
    {
        key: 'route',
        header: t('Trasferimento'),
        cell: (transfer) => (
            <RowLink
                href={show(transfer.id)}
                label={`${transfer.from} → ${transfer.to}`}
                action={t('Apri')}
            />
        ),
    },
    {
        key: 'created_at',
        header: t('Data'),
        cell: (transfer) => formatDateTime(transfer.created_at),
    },
    {
        key: 'user',
        header: t('Registrato da'),
        cell: (transfer) => transfer.user,
    },
    {
        key: 'pieces',
        header: t('Pezzi'),
        numeric: true,
        cell: (transfer) => transfer.pieces,
    },
];

type Props = {
    transfers: TransferListItem[];
    pagination: PaginationData;
};

export default function TransfersIndex({ transfers, pagination }: Props) {
    return (
        <>
            <Head title={t('Trasferimenti')} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={t('Trasferimenti')}
                    description={t("La merce spostata da una sede all'altra.")}
                    actions={
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                {t('Nuovo trasferimento')}
                            </Link>
                        </Button>
                    }
                />
                {transfers.length > 0 ? (
                    <DataTable
                        columns={columns}
                        rows={transfers}
                        rowKey={(transfer) => transfer.id}
                        caption={t('Trasferimenti')}
                    />
                ) : (
                    <EmptyState
                        icon={ArrowLeftRight}
                        title={t('Nessun trasferimento')}
                        description={t(
                            'Registra il primo spostamento, per esempio dal magazzino al negozio.',
                        )}
                    />
                )}
                <Pagination pagination={pagination} />
            </div>
        </>
    );
}

TransfersIndex.layout = {
    breadcrumbs: [{ title: t('Trasferimenti'), href: index() }],
};
