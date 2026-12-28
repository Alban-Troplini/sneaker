import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { FormActions } from '@/components/form-actions';
import { FormField } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { Input } from '@/components/ui/input';
import { destroy, index, store, update } from '@/routes/brands';
import type { Brand } from '@/types';

export default function BrandForm({ brand }: { brand: Brand | null }) {
    const { data, setData, errors, processing, submit } = useForm({
        name: brand?.name ?? '',
    });
    const title = brand?.name ?? 'Nuova marca';

    const save = (event: FormEvent) => {
        event.preventDefault();
        submit(brand ? update(brand.id) : store());
    };

    return (
        <>
            <Head title={title} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader title={title} />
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
                    <FormActions
                        submitLabel={brand ? 'Salva' : 'Crea marca'}
                        processing={processing}
                        cancelHref={index()}
                        deletion={
                            brand
                                ? {
                                      url: destroy.url(brand.id),
                                      title: `Eliminare la marca ${brand.name}?`,
                                  }
                                : undefined
                        }
                    />
                </form>
            </div>
        </>
    );
}

BrandForm.layout = {
    breadcrumbs: [{ title: 'Marche', href: index() }],
};
