import { Head, Link, router } from '@inertiajs/react';
import { Plus, Search, Shirt } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { ProductPhoto } from '@/components/product-photo';
import { RowLink } from '@/components/row-link';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatCents } from '@/lib/format';
import { create, edit, index } from '@/routes/products';
import type { CategoryOption, PaginationData, ProductSummary } from '@/types';

type Props = {
    products: ProductSummary[];
    pagination: PaginationData;
    filters: { cerca: string; categoria: number | null };
    categories: CategoryOption[];
};

const ALL = 'tutte';

const columns: Column<ProductSummary>[] = [
    {
        key: 'name',
        header: 'Prodotto',
        cell: (product) => (
            <div className="flex items-center gap-3">
                <ProductPhoto url={product.photo_url} />
                <RowLink
                    href={edit(product.id)}
                    label={product.name}
                    detail={product.brand}
                />
            </div>
        ),
    },
    {
        key: 'category',
        header: 'Categoria',
        cell: (product) => product.category,
    },
    {
        key: 'active',
        header: 'Stato',
        cell: (product) => (
            <Badge variant={product.active ? 'default' : 'secondary'}>
                {product.active ? 'Attivo' : 'Disattivato'}
            </Badge>
        ),
    },
    {
        key: 'price',
        header: 'Prezzo',
        numeric: true,
        cell: (product) => formatCents(product.base_price_cents),
    },
];

export default function ProductsIndex({
    products,
    pagination,
    filters,
    categories,
}: Props) {
    const [search, setSearch] = useState(filters.cerca);
    const category = filters.categoria ? String(filters.categoria) : ALL;
    const filtered = filters.cerca !== '' || filters.categoria !== null;

    const apply = (categoria: string) => {
        router.get(
            index.url(),
            {
                ...(search.trim() && { cerca: search.trim() }),
                ...(categoria !== ALL && { categoria }),
            },
            { preserveState: true, replace: true },
        );
    };

    const submitSearch = (event: FormEvent) => {
        event.preventDefault();
        apply(category);
    };

    return (
        <>
            <Head title="Prodotti" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Prodotti"
                    description={
                        pagination.total === 1
                            ? '1 modello'
                            : `${pagination.total} modelli`
                    }
                    actions={
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                Nuovo prodotto
                            </Link>
                        </Button>
                    }
                />

                <div className="flex flex-col gap-2 lg:flex-row">
                    <form
                        onSubmit={submitSearch}
                        role="search"
                        className="flex flex-1 gap-2"
                    >
                        <Input
                            type="search"
                            aria-label="Cerca per nome o marca"
                            placeholder="Cerca per nome o marca"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            size="icon"
                            className="shrink-0"
                            aria-label="Cerca"
                        >
                            <Search />
                        </Button>
                    </form>
                    <Select value={category} onValueChange={apply}>
                        <SelectTrigger
                            aria-label="Categoria"
                            className="w-full lg:w-64"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>
                                Tutte le categorie
                            </SelectItem>
                            {categories.map((option) => (
                                <SelectItem
                                    key={option.id}
                                    value={String(option.id)}
                                >
                                    {option.path}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                {products.length > 0 ? (
                    <DataTable
                        columns={columns}
                        rows={products}
                        rowKey={(product) => product.id}
                        caption="Prodotti"
                    />
                ) : (
                    <EmptyState
                        icon={Shirt}
                        title={
                            filtered ? 'Nessun risultato' : 'Nessun prodotto'
                        }
                        description={
                            filtered
                                ? 'Prova con un altro nome o con tutte le categorie.'
                                : 'Crea il primo modello. Colori e taglie si aggiungono dopo.'
                        }
                    />
                )}
                <Pagination pagination={pagination} />
            </div>
        </>
    );
}

ProductsIndex.layout = {
    breadcrumbs: [{ title: 'Prodotti', href: index() }],
};
