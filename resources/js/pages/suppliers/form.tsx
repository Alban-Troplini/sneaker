import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { FormActions } from '@/components/form-actions';
import { FormField } from '@/components/form-field';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { index, store, update } from '@/routes/suppliers';
import type { EditedSupplier } from '@/types';

export default function SupplierForm({
    supplier,
}: {
    supplier: EditedSupplier | null;
}) {
    const { data, setData, errors, processing, submit } = useForm({
        name: supplier?.name ?? '',
        vat_number: supplier?.vat_number ?? '',
        email: supplier?.email ?? '',
        phone: supplier?.phone ?? '',
        terms: supplier?.terms ?? '',
        active: supplier?.active ?? true,
    });
    const title = supplier?.name ?? 'Nuovo fornitore';

    const save = (event: FormEvent) => {
        event.preventDefault();
        submit(supplier ? update(supplier.id) : store());
    };

    return (
        <>
            <Head title={title} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description={
                        supplier
                            ? 'I fornitori non si eliminano: si disattivano, così i loro costi restano leggibili.'
                            : undefined
                    }
                />
                <form
                    onSubmit={save}
                    className="grid max-w-3xl gap-6"
                    noValidate
                >
                    <div className="grid items-start gap-6 md:grid-cols-2">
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
                            id="vat_number"
                            label="Partita IVA (facoltativa)"
                            error={errors.vat_number}
                        >
                            <Input
                                id="vat_number"
                                autoComplete="off"
                                value={data.vat_number}
                                onChange={(event) =>
                                    setData('vat_number', event.target.value)
                                }
                            />
                        </FormField>
                        <FormField
                            id="email"
                            label="Email (facoltativa)"
                            error={errors.email}
                        >
                            <Input
                                id="email"
                                type="email"
                                autoComplete="off"
                                value={data.email}
                                onChange={(event) =>
                                    setData('email', event.target.value)
                                }
                            />
                        </FormField>
                        <FormField
                            id="phone"
                            label="Telefono (facoltativo)"
                            error={errors.phone}
                        >
                            <Input
                                id="phone"
                                type="tel"
                                autoComplete="off"
                                value={data.phone}
                                onChange={(event) =>
                                    setData('phone', event.target.value)
                                }
                            />
                        </FormField>
                    </div>
                    <FormField
                        id="terms"
                        label="Condizioni (facoltative)"
                        hint="Per esempio pagamento a 60 giorni, trasporto gratuito oltre 500 €"
                        error={errors.terms}
                    >
                        <Textarea
                            id="terms"
                            value={data.terms}
                            onChange={(event) =>
                                setData('terms', event.target.value)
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
                            <Label htmlFor="active">
                                Attivo, si può collegare ai prodotti
                            </Label>
                        </div>
                        <InputError message={errors.active} />
                    </div>
                    <FormActions
                        submitLabel={supplier ? 'Salva' : 'Crea fornitore'}
                        processing={processing}
                        cancelHref={index()}
                    />
                </form>
            </div>
        </>
    );
}

SupplierForm.layout = {
    breadcrumbs: [{ title: 'Fornitori', href: index() }],
};
