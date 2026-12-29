import { Head, Link } from '@inertiajs/react';
import { BadgePercent, Plus } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { PromotionStatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { create, edit, index } from '@/routes/promotions';
import type { PaginationData, PromotionSummary } from '@/types';

type Props = {
    running: PromotionSummary[];
    planned: PromotionSummary[];
    inactive: PromotionSummary[];
    ended: PromotionSummary[];
    pagination: PaginationData;
};

export default function PromotionsIndex({
    running,
    planned,
    inactive,
    ended,
    pagination,
}: Props) {
    const none =
        [running, planned, inactive].every((list) => list.length === 0) &&
        pagination.total === 0;

    return (
        <>
            <Head title="Promozioni" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Promozioni"
                    description="Cominciano e finiscono da sole all’ora scelta. Se più promozioni valgono per lo stesso articolo si applica solo la più conveniente."
                    actions={
                        <Button asChild className="h-11">
                            <Link href={create()}>
                                <Plus />
                                Nuova promozione
                            </Link>
                        </Button>
                    }
                />
                {none ? (
                    <EmptyState
                        icon={BadgePercent}
                        title="Nessuna promozione"
                        description="Crea la prima: scegli lo sconto, le date e gli articoli o le categorie."
                    />
                ) : (
                    <>
                        <Group
                            title="In corso"
                            empty="Adesso nessun articolo è in promozione."
                            promotions={running}
                        />
                        <Group
                            title="Future"
                            empty="Nessuna promozione in programma."
                            promotions={planned}
                        />
                        {inactive.length > 0 && (
                            <Group title="Non attive" promotions={inactive} />
                        )}
                        {pagination.total > 0 && (
                            <Group title="Finite" promotions={ended} />
                        )}
                        <Pagination pagination={pagination} />
                    </>
                )}
            </div>
        </>
    );
}

function Group({
    title,
    empty,
    promotions,
}: {
    title: string;
    empty?: string;
    promotions: PromotionSummary[];
}) {
    return (
        <section className="flex flex-col gap-3">
            <h2 className="text-lg font-semibold">{title}</h2>
            {promotions.length === 0 ? (
                <p className="text-sm text-muted-foreground">{empty}</p>
            ) : (
                <ul className="grid gap-3 lg:grid-cols-2">
                    {promotions.map((promotion) => (
                        <li key={promotion.id}>
                            <Card promotion={promotion} />
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

/** Quanti articoli nominare prima di dire "e altri". */
const SHOWN = 3;

function Card({ promotion }: { promotion: PromotionSummary }) {
    const more = promotion.items.length - SHOWN;

    return (
        <Link
            href={edit(promotion.id)}
            className="flex h-full items-start justify-between gap-4 rounded-xl border bg-card p-4 outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50"
        >
            <span className="grid min-w-0 gap-1 text-sm">
                <span className="text-base font-medium wrap-anywhere">
                    {promotion.name}
                </span>
                <span className="text-muted-foreground">
                    Dal {formatDateTime(promotion.starts_at)} al{' '}
                    {formatDateTime(promotion.ends_at)}
                    {promotion.stopped && ', fermata a mano'}
                </span>
                <span className="wrap-anywhere">
                    {promotion.items.slice(0, SHOWN).join(', ')}
                    {more > 0 &&
                        ` e ${more === 1 ? 'un altro' : `altri ${more}`}`}
                </span>
            </span>
            <span className="grid shrink-0 justify-items-end gap-2">
                <span className="text-xl font-semibold tabular-nums">
                    {promotion.discount}
                </span>
                <PromotionStatusBadge status={promotion.status} />
            </span>
        </Link>
    );
}

PromotionsIndex.layout = {
    breadcrumbs: [{ title: 'Promozioni', href: index() }],
};
