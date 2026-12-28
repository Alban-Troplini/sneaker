import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { FormActions } from '@/components/form-actions';
import { FormField } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { destroy, index, store, update } from '@/routes/size-systems';
import type { SizeSystem } from '@/types';

export default function SizeSystemForm({
    sizeSystem,
}: {
    sizeSystem: SizeSystem | null;
}) {
    const { data, setData, errors, processing, submit } = useForm({
        name: sizeSystem?.name ?? '',
        sizes: sizeSystem?.sizes.join('\n') ?? '',
    });
    const title = sizeSystem?.name ?? 'Nuovo elenco di taglie';

    // L'errore su una singola taglia arriva con la posizione: "sizes.3".
    const sizesError = Object.entries(errors).find(([field]) =>
        field.startsWith('sizes'),
    )?.[1];

    const save = (event: FormEvent) => {
        event.preventDefault();
        submit(sizeSystem ? update(sizeSystem.id) : store());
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
                    <FormField
                        id="sizes"
                        label="Taglie"
                        hint="Una per riga, nell'ordine in cui vanno mostrate"
                        error={sizesError}
                    >
                        <Textarea
                            id="sizes"
                            rows={12}
                            autoComplete="off"
                            value={data.sizes}
                            onChange={(event) =>
                                setData('sizes', event.target.value)
                            }
                        />
                    </FormField>
                    <FormActions
                        submitLabel={sizeSystem ? 'Salva' : 'Crea elenco'}
                        processing={processing}
                        cancelHref={index()}
                        deletion={
                            sizeSystem
                                ? {
                                      url: destroy.url(sizeSystem.id),
                                      title: `Eliminare le taglie ${sizeSystem.name}?`,
                                  }
                                : undefined
                        }
                    />
                </form>
            </div>
        </>
    );
}

SizeSystemForm.layout = {
    breadcrumbs: [{ title: 'Taglie', href: index() }],
};
