import { Head, Link, useForm } from '@inertiajs/react';
import { Euro, Palette, Shirt } from 'lucide-react';
import type { FormEvent } from 'react';
import { EmptyState } from '@/components/empty-state';
import { FormActions } from '@/components/form-actions';
import { FormField } from '@/components/form-field';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { PhotoField } from '@/components/photo-field';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { centsToInput } from '@/lib/format';
import { create as createBrand } from '@/routes/brands';
import { create as createCategory } from '@/routes/categories';
import { index, store, update } from '@/routes/products';
import { edit as editPrices } from '@/routes/products/prices';
import { edit as editVariants } from '@/routes/products/variants';
import type { Brand, CategoryOption, EditedProduct } from '@/types';

type Props = {
    product: EditedProduct | null;
    brands: Brand[];
    categories: CategoryOption[];
    sizesBySystem: Record<string, string[]>;
    vatRates: number[];
};

type ProductFormData = {
    name: string;
    brand_id: string;
    category_id: string;
    season: string;
    materials: string;
    description: string;
    base_price: string;
    vat_rate: string;
    active: boolean;
    photo: File | null;
    remove_photo: boolean;
};

export default function ProductForm(props: Props) {
    const { product, brands, categories } = props;
    const title = product?.name ?? 'Nuovo prodotto';

    return (
        <>
            <Head title={title} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description={
                        product
                            ? 'I prodotti non si eliminano: si disattivano, così vendite e movimenti restano leggibili.'
                            : undefined
                    }
                    actions={
                        product && (
                            <div className="flex flex-col gap-2 sm:flex-row md:flex-col lg:flex-row">
                                <Button variant="outline" asChild>
                                    <Link href={editVariants(product.id)}>
                                        <Palette />
                                        Colori e taglie
                                    </Link>
                                </Button>
                                <Button variant="outline" asChild>
                                    <Link href={editPrices(product.id)}>
                                        <Euro />
                                        Prezzi e storico
                                    </Link>
                                </Button>
                            </div>
                        )
                    }
                />
                {brands.length > 0 && categories.length > 0 ? (
                    <Fields {...props} />
                ) : (
                    <EmptyState
                        icon={Shirt}
                        title="Prima servono una marca e una categoria"
                        description="Ogni prodotto ha una marca, e la categoria decide le sue taglie."
                        action={
                            <div className="flex flex-col gap-2 sm:flex-row">
                                {brands.length === 0 && (
                                    <Button asChild>
                                        <Link href={createBrand()}>
                                            Nuova marca
                                        </Link>
                                    </Button>
                                )}
                                {categories.length === 0 && (
                                    <Button asChild>
                                        <Link href={createCategory()}>
                                            Nuova categoria
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        }
                    />
                )}
            </div>
        </>
    );
}

function Fields({
    product,
    brands,
    categories,
    sizesBySystem,
    vatRates,
}: Props) {
    const form = useForm<ProductFormData>({
        name: product?.name ?? '',
        brand_id: product ? String(product.brand_id) : '',
        category_id: product ? String(product.category_id) : '',
        season: product?.season ?? '',
        materials: product?.materials ?? '',
        description: product?.description ?? '',
        base_price: product ? centsToInput(product.base_price_cents) : '',
        vat_rate: String(product?.vat_rate ?? vatRates[0]),
        active: product?.active ?? true,
        photo: null,
        remove_photo: false,
    });
    const { data, setData, errors, processing } = form;

    const category = categories.find(
        (option) => String(option.id) === data.category_id,
    );
    const sizes = category && sizesBySystem[category.size_system_id];

    const save = (event: FormEvent) => {
        event.preventDefault();

        if (!product) {
            form.submit(store());

            return;
        }

        // PHP legge i file solo nelle richieste POST: il metodo vero viaggia in _method.
        form.transform((values) => ({ ...values, _method: 'put' }));
        form.post(update.url(product.id));
    };

    return (
        <form onSubmit={save} className="grid max-w-3xl gap-6" noValidate>
            <PhotoField
                savedUrl={
                    data.remove_photo ? null : (product?.photo_url ?? null)
                }
                file={data.photo}
                onChange={(photo) =>
                    setData((values) => ({
                        ...values,
                        photo,
                        remove_photo: false,
                    }))
                }
                onRemove={() =>
                    setData((values) => ({
                        ...values,
                        photo: null,
                        remove_photo: true,
                    }))
                }
                error={errors.photo}
            />

            <FormField id="name" label="Nome del modello" error={errors.name}>
                <Input
                    id="name"
                    autoComplete="off"
                    value={data.name}
                    onChange={(event) => setData('name', event.target.value)}
                />
            </FormField>

            <div className="grid items-start gap-6 md:grid-cols-2">
                <FormField id="brand_id" label="Marca" error={errors.brand_id}>
                    <Select
                        value={data.brand_id}
                        onValueChange={(value) => setData('brand_id', value)}
                    >
                        <SelectTrigger id="brand_id" className="w-full">
                            <SelectValue placeholder="Scegli una marca" />
                        </SelectTrigger>
                        <SelectContent>
                            {brands.map((brand) => (
                                <SelectItem
                                    key={brand.id}
                                    value={String(brand.id)}
                                >
                                    {brand.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FormField>

                <FormField
                    id="category_id"
                    label="Categoria"
                    hint={sizes && `Taglie: ${sizes.join(' · ')}`}
                    error={errors.category_id}
                >
                    <Select
                        value={data.category_id}
                        onValueChange={(value) => setData('category_id', value)}
                    >
                        <SelectTrigger id="category_id" className="w-full">
                            <SelectValue placeholder="Scegli una categoria" />
                        </SelectTrigger>
                        <SelectContent>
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
                </FormField>

                <FormField
                    id="base_price"
                    label="Prezzo in euro"
                    hint="IVA inclusa, per esempio 129,90"
                    error={errors.base_price}
                >
                    <Input
                        id="base_price"
                        inputMode="decimal"
                        autoComplete="off"
                        value={data.base_price}
                        onChange={(event) =>
                            setData('base_price', event.target.value)
                        }
                    />
                </FormField>

                <FormField id="vat_rate" label="IVA" error={errors.vat_rate}>
                    <Select
                        value={data.vat_rate}
                        onValueChange={(value) => setData('vat_rate', value)}
                    >
                        <SelectTrigger id="vat_rate" className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {vatRates.map((rate) => (
                                <SelectItem key={rate} value={String(rate)}>
                                    {rate}%
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FormField>

                <FormField
                    id="season"
                    label="Stagione (facoltativa)"
                    hint="Per esempio Autunno-inverno 2026"
                    error={errors.season}
                >
                    <Input
                        id="season"
                        value={data.season}
                        onChange={(event) =>
                            setData('season', event.target.value)
                        }
                    />
                </FormField>

                <FormField
                    id="materials"
                    label="Materiali (facoltativi)"
                    hint="Per esempio pelle e gomma"
                    error={errors.materials}
                >
                    <Input
                        id="materials"
                        value={data.materials}
                        onChange={(event) =>
                            setData('materials', event.target.value)
                        }
                    />
                </FormField>
            </div>

            <FormField
                id="description"
                label="Descrizione (facoltativa)"
                error={errors.description}
            >
                <Textarea
                    id="description"
                    value={data.description}
                    onChange={(event) =>
                        setData('description', event.target.value)
                    }
                />
            </FormField>

            <div className="grid gap-2">
                <div className="flex min-h-11 items-center gap-3">
                    <Checkbox
                        id="active"
                        checked={data.active}
                        onCheckedChange={(checked) =>
                            setData('active', checked === true)
                        }
                    />
                    <Label htmlFor="active">Attivo, si può vendere</Label>
                </div>
                <InputError message={errors.active} />
            </div>

            <FormActions
                submitLabel={product ? 'Salva' : 'Crea prodotto'}
                processing={processing}
                cancelHref={index()}
            />
        </form>
    );
}

ProductForm.layout = {
    breadcrumbs: [{ title: 'Prodotti', href: index() }],
};
