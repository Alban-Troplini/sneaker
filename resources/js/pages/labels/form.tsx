import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { FormActions } from '@/components/form-actions';
import { FormField } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { StockItemsField } from '@/components/stock-items-field';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { Warning } from '@/components/warning';
import { useStockItems } from '@/hooks/use-stock-items';
import { formatLabels } from '@/lib/format';
import { formatPaper } from '@/lib/printing';
import { create, store } from '@/routes/labels';
import { index as printersIndex } from '@/routes/printers';
import { index as printsIndex } from '@/routes/prints';
import { show as showReceipt } from '@/routes/receipts';
import type { LabelPrinter, StockProduct } from '@/types';

const choice =
    'h-11 data-[state=on]:bg-primary data-[state=on]:text-primary-foreground';

type Props = {
    receipt_id: number | null;
    /** Gli articoli del carico, con tante etichette quanti sono i pezzi. */
    products: StockProduct[];
    quantities: { variant_id: number; qty: number }[];
    printers: LabelPrinter[];
};

export default function LabelsForm({
    receipt_id: receiptId,
    products,
    quantities,
    printers,
}: Props) {
    const stock = useStockItems(
        undefined,
        products.map((product) => ({
            product,
            quantities: Object.fromEntries(
                quantities
                    .filter(({ variant_id }) =>
                        product.variants.some(({ id }) => id === variant_id),
                    )
                    .map(({ variant_id, qty }) => [variant_id, String(qty)]),
            ),
            focus: false,
        })),
    );
    const [first] = printers;
    const { data, setData, errors, processing, submit, transform } = useForm({
        // Con più stampanti la scelta è di chi stampa.
        printer_id: first && printers.length === 1 ? String(first.id) : '',
        promotion_prices: false,
    });
    // Le quantità non sono campi del modulo, ma gli errori arrivano qui.
    const messages: Record<string, string | undefined> = errors;
    const title = receiptId
        ? `Etichette del carico ${receiptId}`
        : 'Stampa etichette';

    const print = (event: FormEvent) => {
        event.preventDefault();
        transform((fields) => ({
            ...fields,
            receipt_id: receiptId,
            quantities: stock.quantities,
        }));
        submit(store(), { preserveScroll: true });
    };

    return (
        <>
            <Head title={title} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description={
                        receiptId
                            ? 'Un’etichetta per ogni pezzo arrivato: puoi cambiare i numeri o aggiungere articoli.'
                            : 'Scegli gli articoli e scrivi quante etichette servono per taglia. Con il lettore, ogni lettura ne aggiunge una.'
                    }
                />
                {printers.length === 0 && (
                    <Warning title="Nessuna stampante di etichette attiva">
                        <p>
                            Creane una o riattivala in{' '}
                            <Link href={printersIndex()} className="underline">
                                Stampanti
                            </Link>
                            .
                        </p>
                    </Warning>
                )}
                {messages.receipt_id && <Warning title={messages.receipt_id} />}
                <form
                    onSubmit={print}
                    className="flex flex-col gap-6"
                    noValidate
                >
                    {printers.length > 0 && (
                        <div className="max-w-xl">
                            <FormField
                                id="printer_id"
                                label="Stampante"
                                error={errors.printer_id}
                            >
                                <Select
                                    value={data.printer_id}
                                    onValueChange={(value) =>
                                        setData('printer_id', value)
                                    }
                                >
                                    <SelectTrigger
                                        id="printer_id"
                                        className="w-full"
                                    >
                                        <SelectValue placeholder="Scegli la stampante" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {printers.map((printer) => (
                                            <SelectItem
                                                key={printer.id}
                                                value={String(printer.id)}
                                            >
                                                {printer.name} (
                                                {formatPaper(printer)})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                        </div>
                    )}
                    <fieldset className="grid max-w-xl gap-2">
                        <legend className="mb-2 text-sm font-medium">
                            Prezzo sull’etichetta
                        </legend>
                        <ToggleGroup
                            type="single"
                            variant="outline"
                            aria-label="Prezzo sull’etichetta"
                            className="grid grid-cols-2"
                            value={
                                data.promotion_prices ? 'promozione' : 'pieno'
                            }
                            onValueChange={(value) => {
                                if (value !== '') {
                                    setData(
                                        'promotion_prices',
                                        value === 'promozione',
                                    );
                                }
                            }}
                        >
                            <ToggleGroupItem value="pieno" className={choice}>
                                Pieno
                            </ToggleGroupItem>
                            <ToggleGroupItem
                                value="promozione"
                                className={choice}
                            >
                                In promozione
                            </ToggleGroupItem>
                        </ToggleGroup>
                        <p className="text-sm text-muted-foreground">
                            {data.promotion_prices
                                ? 'Per gli articoli in promozione adesso: prezzo pieno barrato, prezzo scontato e prezzo più basso dei 30 giorni prima. Gli altri hanno il prezzo pieno.'
                                : 'Il prezzo di listino, anche per gli articoli in promozione.'}
                        </p>
                    </fieldset>
                    <StockItemsField stock={stock} errors={messages} />
                    {stock.items.length > 0 && (
                        <p className="font-medium tabular-nums">
                            Totale: {formatLabels(stock.pieces)}
                        </p>
                    )}
                    <FormActions
                        submitLabel="Stampa"
                        processing={processing}
                        cancelHref={
                            receiptId ? showReceipt(receiptId) : printsIndex()
                        }
                    />
                </form>
            </div>
        </>
    );
}

LabelsForm.layout = {
    breadcrumbs: [{ title: 'Etichette', href: create() }],
};
