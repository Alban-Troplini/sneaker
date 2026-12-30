import { Link, router } from '@inertiajs/react';
import { ChartNoAxesColumn } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { Pagination } from '@/components/pagination';
import { ReportPage } from '@/components/report-page';
import { RowLink } from '@/components/row-link';
import { StatTile } from '@/components/stat-tile';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Warning } from '@/components/warning';
import { formatCents, formatPercent, formatPieces } from '@/lib/format';
import { periodQuery } from '@/lib/reports';
import { show as showCosts } from '@/routes/products/costs';
import { index, margins } from '@/routes/reports';
import type {
    MarginFigures,
    MarginRow,
    MarginView,
    PaginationData,
    ReportPeriod,
} from '@/types';

type Filters = {
    vista: MarginView;
    categoria: number | null;
    marca: number | null;
};

type Props = {
    period: ReportPeriod;
    rows: MarginRow[];
    pagination: PaginationData;
    total: MarginFigures;
    filters: Filters;
    /** Dalla categoria più grande a quella aperta. */
    path: { id: number; name: string }[];
    categories: { id: number; path: string }[];
    brands: { id: number; name: string }[];
};

const ALL = 'tutte';

const views: Record<MarginView, string> = {
    categoria: 'Categoria',
    marca: 'Marca',
    prodotto: 'Prodotto',
};

/** Pezzi che contano nell'incasso ma non nel margine. */
function hasUnknown(figures: MarginFigures): boolean {
    return figures.unknown_pieces !== 0 || figures.unknown_cents !== 0;
}

/** Solo ciò che non è già il valore di partenza: l'indirizzo resta corto. */
function filterQuery({
    vista,
    categoria,
    marca,
}: Filters): Record<string, string | number> {
    return {
        ...(vista !== 'categoria' && { vista }),
        ...(categoria && { categoria }),
        ...(marca && { marca }),
    };
}

export default function ReportMargins({
    period,
    rows,
    pagination,
    total,
    filters,
    path,
    categories,
    brands,
}: Props) {
    const url = (changes: Partial<Filters>) =>
        margins.url({
            query: {
                ...periodQuery(period),
                ...filterQuery({ ...filters, ...changes }),
            },
        });
    const apply = (changes: Partial<Filters>) =>
        router.get(url(changes), {}, { preserveScroll: true });

    const columns: Column<MarginRow>[] = [
        {
            key: 'label',
            header: {
                categoria: 'Categoria',
                marca: 'Marca',
                prodotto: 'Prodotto',
            }[filters.vista],
            cell: (row) => <RowName row={row} filters={filters} url={url} />,
        },
        {
            key: 'pieces',
            header: 'Pezzi',
            numeric: true,
            cell: ({ figures }) => figures.pieces,
        },
        {
            key: 'gross',
            header: 'Incasso netto',
            numeric: true,
            cell: ({ figures }) => <Amount cents={figures.gross_cents} />,
        },
        {
            key: 'revenue',
            header: 'Ricavo senza IVA',
            numeric: true,
            cell: ({ figures }) => <Amount cents={figures.revenue_cents} />,
        },
        {
            key: 'cost',
            header: 'Costo',
            numeric: true,
            cell: ({ figures }) => <Amount cents={figures.cost_cents} />,
        },
        {
            key: 'margin',
            header: 'Margine',
            numeric: true,
            cell: ({ figures }) => <Margin figures={figures} />,
        },
    ];

    return (
        <ReportPage
            section="margini"
            title="Margini"
            description="Senza IVA e già tolti i resi, con prezzi e costi del momento della vendita."
            period={period}
            query={filterQuery(filters)}
        >
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <StatTile
                    label="Margine"
                    value={
                        total.margin_cents === null
                            ? '–'
                            : formatCents(total.margin_cents)
                    }
                >
                    {total.margin_tenths !== null
                        ? `${formatPercent(total.margin_tenths)} del ricavo`
                        : 'Nessun ricavo con il costo conosciuto'}
                </StatTile>
                <StatTile
                    label="Ricavo senza IVA"
                    value={formatCents(total.revenue_cents)}
                >
                    Solo i pezzi con il costo conosciuto
                </StatTile>
                <StatTile label="Costo" value={formatCents(total.cost_cents)} />
                <StatTile
                    label="Incasso netto"
                    value={formatCents(total.gross_cents)}
                >
                    IVA inclusa, {formatPieces(total.pieces)}
                </StatTile>
            </div>

            {hasUnknown(total) && (
                <Warning title="Di alcuni pezzi non si conosce il costo">
                    <p>
                        {formatPieces(total.unknown_pieces)}, per{' '}
                        {formatCents(total.unknown_cents)} IVA inclusa, già
                        tolti i resi: contano nell’incasso ma non nel margine.
                        Alla vendita l’articolo non aveva ancora un carico.
                    </p>
                </Warning>
            )}

            <div className="grid gap-2 sm:grid-cols-2 lg:flex">
                <div
                    role="group"
                    aria-label="Dividi per"
                    className="grid grid-cols-3 gap-2 sm:col-span-2"
                >
                    {(Object.keys(views) as MarginView[]).map((view) => (
                        <Button
                            key={view}
                            variant={
                                view === filters.vista ? 'default' : 'outline'
                            }
                            className="h-auto min-h-11 whitespace-normal"
                            asChild
                        >
                            <Link
                                href={url({ vista: view })}
                                aria-current={
                                    view === filters.vista ? 'true' : undefined
                                }
                                preserveScroll
                            >
                                {views[view]}
                            </Link>
                        </Button>
                    ))}
                </div>
                <Filter
                    label="Categoria"
                    all="Tutte le categorie"
                    value={filters.categoria}
                    options={categories.map(({ id, path: name }) => ({
                        id,
                        name,
                    }))}
                    onChange={(categoria) => apply({ categoria })}
                />
                <Filter
                    label="Marca"
                    all="Tutte le marche"
                    value={filters.marca}
                    options={brands}
                    onChange={(marca) => apply({ marca })}
                />
            </div>

            {path.length > 0 && filters.vista === 'categoria' && (
                <nav
                    aria-label="Categoria aperta"
                    className="flex flex-wrap items-center gap-x-2 text-sm"
                >
                    <PathLink href={url({ categoria: null })}>Tutte</PathLink>
                    {path.map(({ id, name }, position) => (
                        <span key={id} className="flex items-center gap-2">
                            <span aria-hidden="true">/</span>
                            {position === path.length - 1 ? (
                                <span
                                    aria-current="true"
                                    className="font-medium"
                                >
                                    {name}
                                </span>
                            ) : (
                                <PathLink href={url({ categoria: id })}>
                                    {name}
                                </PathLink>
                            )}
                        </span>
                    ))}
                </nav>
            )}

            {rows.length > 0 ? (
                <>
                    <DataTable
                        wide
                        columns={columns}
                        rows={rows}
                        rowKey={({ id, own }) => `${id}${own}`}
                        caption={`Margini per ${views[filters.vista].toLowerCase()}`}
                        total={{
                            id: 0,
                            label:
                                pagination.last_page > 1
                                    ? `Totale di ${pagination.total} righe, tutte le pagine`
                                    : 'Totale',
                            detail: null,
                            own: true,
                            drill: false,
                            figures: total,
                        }}
                    />
                    <Pagination pagination={pagination} keepState />
                    <p className="text-sm text-muted-foreground">
                        Ogni pezzo si arrotonda al centesimo una volta sola,
                        quindi le righe sommano sempre al totale. Categoria e
                        marca sono quelle di adesso.
                    </p>
                </>
            ) : (
                <EmptyState
                    icon={ChartNoAxesColumn}
                    title="Nessuna vendita e nessun reso"
                    description="Prova con un altro periodo o senza filtri."
                />
            )}
        </ReportPage>
    );
}

/** Il nome apre il livello sotto: le sottocategorie, poi i prodotti, poi i costi. */
function RowName({
    row,
    filters,
    url,
}: {
    row: MarginRow;
    filters: Filters;
    url: (changes: Partial<Filters>) => string;
}) {
    // Il totale, che non si apre.
    if (row.id === 0) {
        return row.label;
    }

    if (row.own) {
        return (
            <>
                <span className="block font-medium">{row.label}</span>
                <span className="block text-xs font-normal text-muted-foreground">
                    Senza sottocategoria
                </span>
            </>
        );
    }

    if (filters.vista === 'prodotto') {
        return (
            <RowLink
                href={showCosts(row.id)}
                label={row.label}
                detail={row.detail ?? undefined}
                action="Costi di"
            />
        );
    }

    return (
        <RowLink
            href={
                filters.vista === 'marca'
                    ? url({ vista: 'prodotto', marca: row.id })
                    : url(
                          row.drill
                              ? { categoria: row.id }
                              : { vista: 'prodotto', categoria: row.id },
                      )
            }
            label={row.label}
            detail={row.drill ? 'Sottocategorie comprese' : undefined}
            action={row.drill ? 'Sottocategorie di' : 'Prodotti di'}
        />
    );
}

function Amount({ cents }: { cents: number }) {
    return <span className="whitespace-nowrap">{formatCents(cents)}</span>;
}

function Margin({ figures }: { figures: MarginFigures }) {
    return (
        <>
            <span className="block font-semibold whitespace-nowrap">
                {figures.margin_cents === null
                    ? 'Costo non conosciuto'
                    : formatCents(figures.margin_cents)}
            </span>
            {figures.margin_tenths !== null && (
                <span className="block text-xs font-normal text-muted-foreground">
                    {formatPercent(figures.margin_tenths)}
                    {(figures.margin_cents ?? 0) < 0 && ', sotto costo'}
                </span>
            )}
            {hasUnknown(figures) && (
                <span className="block text-xs font-normal text-warning-foreground">
                    senza costo: {formatPieces(figures.unknown_pieces)},{' '}
                    {formatCents(figures.unknown_cents)}
                </span>
            )}
        </>
    );
}

function PathLink({ href, children }: { href: string; children: string }) {
    return (
        <Link
            href={href}
            preserveScroll
            className="inline-flex min-h-11 items-center text-primary underline underline-offset-4"
        >
            {children}
        </Link>
    );
}

function Filter({
    label,
    all,
    value,
    options,
    onChange,
}: {
    label: string;
    all: string;
    value: number | null;
    options: { id: number; name: string }[];
    onChange: (id: number | null) => void;
}) {
    return (
        <Select
            value={value === null ? ALL : String(value)}
            onValueChange={(next) =>
                onChange(next === ALL ? null : Number(next))
            }
        >
            <SelectTrigger
                aria-label={label}
                className="w-full data-[size=default]:h-11 lg:w-52"
            >
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={ALL}>{all}</SelectItem>
                {options.map(({ id, name }) => (
                    <SelectItem key={id} value={String(id)}>
                        {name}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

ReportMargins.layout = {
    breadcrumbs: [
        { title: 'Report', href: index() },
        { title: 'Margini', href: margins() },
    ],
};
