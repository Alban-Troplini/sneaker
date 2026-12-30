import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Star } from 'lucide-react';
import type { FormEvent } from 'react';
import { FormActions } from '@/components/form-actions';
import { FormField } from '@/components/form-field';
import { MinStockField } from '@/components/min-stock-field';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { destroy, index, store, update } from '@/routes/categories';
import { edit as editCriteria } from '@/routes/categories/criteria';
import type { CategoryOption, SizeSystem } from '@/types';

type Props = {
    category: {
        id: number;
        name: string;
        parent_id: number | null;
        size_system_id: number;
        min_stock: number | null;
    } | null;
    /** La soglia proposta per una categoria principale nuova. */
    defaultMinStock: number;
    parents: CategoryOption[];
    sizeSystems: SizeSystem[];
};

/** Il menu a tendina non accetta un valore vuoto. */
const NO_PARENT = 'nessuna';

export default function CategoryForm({
    category,
    defaultMinStock,
    parents,
    sizeSystems,
}: Props) {
    const { data, setData, errors, processing, submit } = useForm({
        name: category?.name ?? '',
        parent_id: category?.parent_id ? String(category.parent_id) : '',
        size_system_id: category ? String(category.size_system_id) : '',
        min_stock: String(
            (category ? category.min_stock : defaultMinStock) ?? '',
        ),
    });
    const { permissions } = usePage().props.auth.user;
    const title = category?.name ?? 'Nuova categoria';
    const sizes = sizeSystems.find(
        (system) => String(system.id) === data.size_system_id,
    )?.sizes;

    const chooseParent = (value: string) => {
        const parent = parents.find((option) => String(option.id) === value);

        setData({
            ...data,
            parent_id: parent ? value : '',
            // Di solito una sottocategoria ha le stesse taglie: si propongono e basta.
            size_system_id:
                data.size_system_id ||
                (parent ? String(parent.size_system_id) : ''),
            // Una sottocategoria nuova prende la soglia di sopra, se non se ne scrive una.
            min_stock:
                !category &&
                parent &&
                data.min_stock === String(defaultMinStock)
                    ? ''
                    : data.min_stock,
        });
    };

    const save = (event: FormEvent) => {
        event.preventDefault();
        submit(category ? update(category.id) : store());
    };

    return (
        <>
            <Head title={title} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={title}
                    actions={
                        category &&
                        permissions.includes('ratings.manage') && (
                            <Button size="lg" variant="outline" asChild>
                                <Link href={editCriteria(category.id)}>
                                    <Star />
                                    Criteri di rating
                                </Link>
                            </Button>
                        )
                    }
                />
                <form
                    onSubmit={save}
                    className="grid max-w-xl gap-6"
                    noValidate
                >
                    <FormField id="name" label="Nome" error={errors.name}>
                        <Input
                            id="name"
                            autoComplete="off"
                            value={data.name}
                            onChange={(event) =>
                                setData('name', event.target.value)
                            }
                        />
                    </FormField>

                    <FormField
                        id="parent_id"
                        label="Dentro la categoria"
                        error={errors.parent_id}
                    >
                        <Select
                            value={data.parent_id || NO_PARENT}
                            onValueChange={chooseParent}
                        >
                            <SelectTrigger id="parent_id" className="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={NO_PARENT}>
                                    Nessuna: è una categoria principale
                                </SelectItem>
                                {parents.map((parent) => (
                                    <SelectItem
                                        key={parent.id}
                                        value={String(parent.id)}
                                    >
                                        {parent.path}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>

                    <FormField
                        id="size_system_id"
                        label="Taglie"
                        hint={sizes?.join(' · ')}
                        error={errors.size_system_id}
                    >
                        <Select
                            value={data.size_system_id}
                            onValueChange={(value) =>
                                setData('size_system_id', value)
                            }
                        >
                            <SelectTrigger
                                id="size_system_id"
                                className="w-full"
                            >
                                <SelectValue placeholder="Scegli le taglie" />
                            </SelectTrigger>
                            <SelectContent>
                                {sizeSystems.map((system) => (
                                    <SelectItem
                                        key={system.id}
                                        value={String(system.id)}
                                    >
                                        {system.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>

                    <MinStockField
                        value={data.min_stock}
                        onChange={(value) => setData('min_stock', value)}
                        inherited={
                            data.parent_id
                                ? (parents.find(
                                      ({ id }) => String(id) === data.parent_id,
                                  )?.min_stock ?? null)
                                : undefined
                        }
                        from="categoria di sopra"
                        error={errors.min_stock}
                    />

                    <FormActions
                        submitLabel={category ? 'Salva' : 'Crea categoria'}
                        processing={processing}
                        cancelHref={index()}
                        deletion={
                            category
                                ? {
                                      url: destroy.url(category.id),
                                      title: `Eliminare la categoria ${category.name}?`,
                                  }
                                : undefined
                        }
                    />
                </form>
            </div>
        </>
    );
}

CategoryForm.layout = {
    breadcrumbs: [{ title: 'Categorie', href: index() }],
};
