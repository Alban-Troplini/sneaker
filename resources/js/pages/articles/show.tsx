import { rich, t } from '@/lib/i18n';
import { Head, Link, usePage } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import { LowestPrice, Price } from '@/components/price';
import { ProductPhoto } from '@/components/product-photo';
import { ScanField } from '@/components/scan-field';
import { StockBySize } from '@/components/stock-by-size';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index, qr } from '@/routes/articles';
import { edit as editVariants } from '@/routes/products/variants';
import type { Article, StockLocation, StockProduct } from '@/types';

type Props = {
    article: Article;
    product: StockProduct;
    locations: StockLocation[];
};

export default function ShowArticle({ article, product, locations }: Props) {
    const { auth } = usePage().props;
    const canEdit = auth.user.permissions.includes('catalog.manage');

    const details = [
        { label: t('Colore'), value: article.color },
        { label: t('Taglia'), value: article.size },
        { label: t('Prezzo'), value: <Price price={article} /> },
    ];

    return (
        <>
            <Head title={`${article.name} ${article.color} ${article.size}`} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <ScanField />
                <PageHeader
                    title={article.name}
                    description={`${article.brand} · ${article.category}`}
                    actions={
                        canEdit && (
                            <Button variant="outline" asChild>
                                <Link href={editVariants(article.product_id)}>
                                    {t('Colori e taglie')}
                                </Link>
                            </Button>
                        )
                    }
                />
                {!article.active && (
                    <Badge variant="destructive">
                        {t('Disattivato: non è in vendita')}
                    </Badge>
                )}
                <dl className="grid max-w-3xl grid-cols-2 gap-3 md:grid-cols-3">
                    {details.map((detail) => (
                        <div
                            key={detail.label}
                            className="rounded-xl border bg-card p-4 last:col-span-2 md:last:col-span-1"
                        >
                            <dt className="text-sm text-muted-foreground">
                                {detail.label}
                            </dt>
                            <dd className="text-2xl font-semibold wrap-anywhere tabular-nums">
                                {detail.value}
                            </dd>
                        </div>
                    ))}
                </dl>
                {article.promotion && (
                    <p className="max-w-3xl rounded-lg bg-success px-4 py-3 text-sm wrap-anywhere text-success-foreground">
                        {rich('In promozione: :name.', {
                            name: <strong>{article.promotion}</strong>,
                        })}{' '}
                        <LowestPrice lowest={article.lowest} />.
                    </p>
                )}
                <section className="flex flex-col gap-3">
                    <h2 className="text-lg font-semibold">
                        {t('Dove si trova')}
                    </h2>
                    <StockBySize
                        product={product}
                        locations={locations}
                        currentId={article.id}
                    />
                </section>
                <div className="grid max-w-3xl grid-cols-2 gap-3">
                    <ProductPhoto
                        url={article.photo_url}
                        alt={t('Foto di :name', { name: article.name })}
                        className="aspect-square size-full rounded-xl"
                    />
                    <figure className="flex flex-col items-center justify-center gap-1 rounded-xl border bg-white p-2 text-black">
                        <img
                            src={qr.url(article.code)}
                            alt={t('QR del codice :code', {
                                code: article.code,
                            })}
                            className="w-full max-w-56"
                        />
                        <figcaption className="font-mono text-sm">
                            {article.code}
                        </figcaption>
                    </figure>
                </div>
            </div>
        </>
    );
}

ShowArticle.layout = {
    breadcrumbs: [{ title: t('Cerca articolo'), href: index() }],
};
