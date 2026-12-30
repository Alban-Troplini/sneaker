import { t, tn } from '@/lib/i18n';
import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { FormActions } from '@/components/form-actions';
import { LocationSelect } from '@/components/location-select';
import { PageHeader } from '@/components/page-header';
import { ShortageDialog } from '@/components/shortage-dialog';
import { StockItemsField } from '@/components/stock-items-field';
import { useStockItems } from '@/hooks/use-stock-items';

import { stockAt } from '@/lib/stock';
import { index, store } from '@/routes/transfers';
import type { StockLocation } from '@/types';

export default function TransferForm({
    locations,
}: {
    locations: StockLocation[];
}) {
    const stock = useStockItems();
    const {
        data,
        setData,
        errors,
        clearErrors,
        processing,
        submit,
        transform,
    } = useForm({ from_location_id: '', to_location_id: '' });
    // Avviso e quantità non sono campi del modulo, ma gli errori arrivano qui.
    const messages: Record<string, string | undefined> = errors;
    const from = locations.find(
        ({ id }) => String(id) === data.from_location_id,
    );

    const send = (acceptShortage: boolean) => {
        transform((fields) => ({
            ...fields,
            quantities: stock.quantities,
            accept_shortage: acceptShortage,
        }));
        submit(store(), { preserveScroll: true });
    };

    const save = (event: FormEvent) => {
        event.preventDefault();
        send(false);
    };

    return (
        <>
            <Head title={t('Nuovo trasferimento')} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={t('Nuovo trasferimento')}
                    description={t(
                        'Con il lettore, ogni lettura aggiunge un pezzo. Senza, tocca un articolo e scrivi quanti pezzi per taglia.',
                    )}
                />
                <form
                    onSubmit={save}
                    className="flex flex-col gap-6"
                    noValidate
                >
                    <div className="grid items-start gap-4 md:grid-cols-2">
                        <LocationSelect
                            id="from_location_id"
                            label={t('Da [sede]')}
                            value={data.from_location_id}
                            locations={locations}
                            error={errors.from_location_id}
                            onChange={(value) =>
                                setData('from_location_id', value)
                            }
                        />
                        <LocationSelect
                            id="to_location_id"
                            label={t('A [sede]')}
                            value={data.to_location_id}
                            locations={locations}
                            error={errors.to_location_id}
                            onChange={(value) =>
                                setData('to_location_id', value)
                            }
                        />
                    </div>
                    <StockItemsField
                        stock={stock}
                        errors={messages}
                        hint={
                            from &&
                            ((variant) =>
                                t('di :qty', {
                                    qty: stockAt(variant, from.id),
                                }))
                        }
                    />
                    {stock.items.length > 0 && (
                        <p className="font-medium tabular-nums">
                            {tn(
                                'Totale: :count pezzo|Totale: :count pezzi',
                                stock.pieces,
                            )}
                        </p>
                    )}
                    <FormActions
                        submitLabel={t('Trasferisci')}
                        processing={processing}
                        cancelHref={index()}
                    />
                </form>
                <ShortageDialog
                    message={messages.shortage}
                    processing={processing}
                    onCancel={() => clearErrors()}
                    onConfirm={() => send(true)}
                />
            </div>
        </>
    );
}

TransferForm.layout = {
    breadcrumbs: [{ title: t('Trasferimenti'), href: index() }],
};
