import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { FormActions } from '@/components/form-actions';
import { FormField } from '@/components/form-field';
import { LocationSelect } from '@/components/location-select';
import { PageHeader } from '@/components/page-header';
import { ShortageDialog } from '@/components/shortage-dialog';
import { StockItemsField } from '@/components/stock-items-field';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useStockItems } from '@/hooks/use-stock-items';
import { formatPieces } from '@/lib/format';
import { stockAt } from '@/lib/stock';
import { index, store } from '@/routes/adjustments';
import type { StockLocation } from '@/types';

export default function AdjustmentForm({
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
    } = useForm({ location_id: '', direction: '', motive: '' });
    // Avviso e quantità non sono campi del modulo, ma gli errori arrivano qui.
    const messages: Record<string, string | undefined> = errors;
    const location = locations.find(
        ({ id }) => String(id) === data.location_id,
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
            <Head title="Nuova rettifica" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Nuova rettifica"
                    description="Corregge la giacenza di una sede. Una volta registrata non si modifica: si corregge con una rettifica contraria."
                />
                <form
                    onSubmit={save}
                    className="flex flex-col gap-6"
                    noValidate
                >
                    <div className="grid items-start gap-4 md:grid-cols-2 lg:grid-cols-3">
                        <LocationSelect
                            id="location_id"
                            label="Sede"
                            value={data.location_id}
                            locations={locations}
                            error={errors.location_id}
                            onChange={(value) => setData('location_id', value)}
                        />
                        <FormField
                            id="direction"
                            label="Cosa fare"
                            error={errors.direction}
                        >
                            <Select
                                value={data.direction}
                                onValueChange={(value) =>
                                    setData('direction', value)
                                }
                            >
                                <SelectTrigger
                                    id="direction"
                                    className="w-full"
                                >
                                    <SelectValue placeholder="Togliere o aggiungere" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="togli">
                                        Togliere pezzi
                                    </SelectItem>
                                    <SelectItem value="aggiungi">
                                        Aggiungere pezzi
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </FormField>
                        <FormField
                            id="motive"
                            label="Motivo"
                            hint="Per esempio: furto, pezzo rovinato, errore nel carico"
                            error={errors.motive}
                        >
                            <Input
                                id="motive"
                                autoComplete="off"
                                maxLength={255}
                                value={data.motive}
                                onChange={(event) =>
                                    setData('motive', event.target.value)
                                }
                            />
                        </FormField>
                    </div>
                    <StockItemsField
                        stock={stock}
                        errors={messages}
                        hint={
                            location &&
                            ((variant) =>
                                `ora ${stockAt(variant, location.id)}`)
                        }
                    />
                    {stock.items.length > 0 && (
                        <p className="font-medium tabular-nums">
                            Totale: {formatPieces(stock.pieces)}
                        </p>
                    )}
                    <FormActions
                        submitLabel="Registra rettifica"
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

AdjustmentForm.layout = {
    breadcrumbs: [{ title: 'Rettifiche', href: index() }],
};
