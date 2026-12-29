import { Head } from '@inertiajs/react';
import { ScanLine, SearchX } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { LowestPrice, Price } from '@/components/price';
import { ProductPhoto } from '@/components/product-photo';
import { ScanField } from '@/components/scan-field';
import { StockBySize } from '@/components/stock-by-size';
import { Badge } from '@/components/ui/badge';
import { index } from '@/routes/articles';
import type { PaginationData, StockLocation, StockProduct } from '@/types';

type Props = {
    search: string;
    problem: string | null;
    products: StockProduct[];
    locations: StockLocation[];
    pagination: PaginationData;
};

export default function ArticlesIndex({
    search,
    problem,
    products,
    locations,
    pagination,
}: Props) {
    return (
        <>
            <Head title="Cerca articolo" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader title="Cerca articolo" />
                <ScanField search={search} />
                <div role="status" className="empty:hidden">
                    {problem && (
                        <EmptyState
                            icon={SearchX}
                            title={problem}
                            description="Controlla il testo, oppure il codice scritto sotto il QR, e riprova."
                        />
                    )}
                    {search === '' && (
                        <EmptyState
                            icon={ScanLine}
                            title="Scansiona un'etichetta"
                            description="Senza lettore scrivi il nome, la marca o il numero del codice, per esempio 1234."
                        />
                    )}
                </div>
                {!problem && search !== '' && (
                    <>
                        <ul className="flex flex-col gap-4">
                            {products.map((product) => (
                                <li
                                    key={product.id}
                                    className="flex flex-col gap-4 rounded-xl border bg-card p-4"
                                >
                                    <ProductHeader product={product} />
                                    {product.promotion && (
                                        <p className="rounded-lg bg-success px-3 py-2 text-sm wrap-anywhere text-success-foreground">
                                            In promozione:{' '}
                                            <strong>{product.promotion}</strong>
                                            .{' '}
                                            <LowestPrice
                                                lowest={product.lowest}
                                            />
                                            .
                                        </p>
                                    )}
                                    <StockBySize
                                        product={product}
                                        locations={locations}
                                    />
                                </li>
                            ))}
                        </ul>
                        <Pagination pagination={pagination} />
                    </>
                )}
            </div>
        </>
    );
}

function ProductHeader({ product }: { product: StockProduct }) {
    return (
        <div className="flex items-center gap-3">
            <ProductPhoto url={product.photo_url} />
            <div className="min-w-0 flex-1">
                <h2 className="font-semibold wrap-anywhere">{product.name}</h2>
                <p className="text-sm wrap-anywhere text-muted-foreground">
                    {product.brand}
                </p>
                {!product.active && (
                    <Badge variant="destructive">Disattivato</Badge>
                )}
            </div>
            <p className="text-right text-lg font-semibold tabular-nums">
                <Price price={product} stacked />
            </p>
        </div>
    );
}

ArticlesIndex.layout = {
    breadcrumbs: [{ title: 'Cerca articolo', href: index() }],
};
