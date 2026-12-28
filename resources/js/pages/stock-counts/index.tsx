import { Head, useForm } from '@inertiajs/react';
import { ClipboardList } from 'lucide-react';
import type { FormEvent } from 'react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { LocationSelect } from '@/components/location-select';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { RowLink } from '@/components/row-link';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { index, show, store } from '@/routes/stock-counts';
import type {
    PaginationData,
    StockCountListItem,
    StockLocation,
} from '@/types';

const columns: Column<StockCountListItem>[] = [
    {
        key: 'location',
        header: 'Sede',
        cell: (count) => (
            <RowLink
                href={show(count.id)}
                label={count.location}
                action="Apri l'inventario di"
            />
        ),
    },
    {
        key: 'created_at',
        header: 'Aperto',
        cell: (count) => (
            <>
                {formatDateTime(count.created_at)}
                <span className="block text-xs text-muted-foreground">
                    {count.user}
                </span>
            </>
        ),
    },
    {
        key: 'status',
        header: 'Stato',
        cell: (count) => (
            <Badge variant={count.confirmed ? 'default' : 'secondary'}>
                {count.confirmed ? 'Confermato' : 'Aperto'}
            </Badge>
        ),
    },
    {
        key: 'counted',
        header: 'Taglie contate',
        numeric: true,
        cell: (count) => count.counted,
    },
];

type Props = {
    counts: StockCountListItem[];
    pagination: PaginationData;
    locations: StockLocation[];
};

export default function StockCountsIndex({
    counts,
    pagination,
    locations,
}: Props) {
    const { data, setData, errors, processing, submit } = useForm({
        location_id: '',
    });

    const open = (event: FormEvent) => {
        event.preventDefault();
        submit(store());
    };

    return (
        <>
            <Head title="Inventari" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Inventari"
                    description="Conta i pezzi di una sede, guarda le differenze e conferma. Si può contare anche solo una parte."
                />
                <form
                    onSubmit={open}
                    className="flex max-w-xl flex-col gap-2 rounded-xl border bg-card p-4"
                    noValidate
                >
                    <LocationSelect
                        id="location_id"
                        label="Nuovo inventario di"
                        value={data.location_id}
                        locations={locations}
                        error={errors.location_id}
                        onChange={(value) => setData('location_id', value)}
                    />
                    <Button type="submit" disabled={processing}>
                        Comincia a contare
                    </Button>
                </form>
                {counts.length > 0 ? (
                    <DataTable
                        columns={columns}
                        rows={counts}
                        rowKey={(count) => count.id}
                        caption="Inventari"
                    />
                ) : (
                    <EmptyState
                        icon={ClipboardList}
                        title="Nessun inventario"
                        description="Scegli la sede e comincia a contare."
                    />
                )}
                <Pagination pagination={pagination} />
            </div>
        </>
    );
}

StockCountsIndex.layout = {
    breadcrumbs: [{ title: 'Inventari', href: index() }],
};
