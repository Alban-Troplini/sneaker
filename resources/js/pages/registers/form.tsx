import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { FormActions } from '@/components/form-actions';
import { FormField } from '@/components/form-field';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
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
import { index, store, update } from '@/routes/registers';
import type { Register } from '@/types';

type PrinterOption = { id: number; name: string; active: boolean };

type Props = {
    register: Register | null;
    receipt_printers: PrinterOption[];
    invoice_printers: PrinterOption[];
};

export default function RegisterForm({
    register,
    receipt_printers: receiptPrinters,
    invoice_printers: invoicePrinters,
}: Props) {
    const { data, setData, errors, processing, submit } = useForm<{
        name: string;
        receipt_printer_id: number | null;
        invoice_printer_id: number | null;
        active: boolean;
    }>({
        name: register?.name ?? '',
        receipt_printer_id: register
            ? register.receipt_printer_id
            : (receiptPrinters[0]?.id ?? null),
        invoice_printer_id: register
            ? register.invoice_printer_id
            : (invoicePrinters[0]?.id ?? null),
        active: register?.active ?? true,
    });
    const title = register?.name ?? 'Nuova cassa';

    const save = (event: FormEvent) => {
        event.preventDefault();
        submit(register ? update(register.id) : store());
    };

    return (
        <>
            <Head title={title} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description="Le casse non si eliminano: si disattivano."
                />
                <form
                    onSubmit={save}
                    className="grid max-w-3xl gap-6"
                    noValidate
                >
                    <div className="grid items-start gap-6 md:grid-cols-2">
                        <div className="md:col-span-2">
                            <FormField
                                id="name"
                                label="Nome"
                                error={errors.name}
                            >
                                <Input
                                    id="name"
                                    autoComplete="off"
                                    value={data.name}
                                    onChange={(event) =>
                                        setData('name', event.target.value)
                                    }
                                />
                            </FormField>
                        </div>
                        <PrinterField
                            id="receipt_printer_id"
                            label="Stampante delle ricevute"
                            printers={receiptPrinters}
                            value={data.receipt_printer_id}
                            error={errors.receipt_printer_id}
                            onChange={(id) => setData('receipt_printer_id', id)}
                        />
                        <PrinterField
                            id="invoice_printer_id"
                            label="Stampante delle fatture"
                            printers={invoicePrinters}
                            value={data.invoice_printer_id}
                            error={errors.invoice_printer_id}
                            onChange={(id) => setData('invoice_printer_id', id)}
                        />
                    </div>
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
                                Attiva, si può scegliere nella schermata Cassa
                            </Label>
                        </div>
                        {register?.active && !data.active && (
                            <p className="text-sm text-muted-foreground">
                                Se ha un carrello aperto, va tra i sospesi e si
                                riprende da un’altra cassa.
                            </p>
                        )}
                        <InputError message={errors.active} />
                    </div>
                    <FormActions
                        submitLabel={register ? 'Salva' : 'Crea cassa'}
                        processing={processing}
                        cancelHref={index()}
                    />
                </form>
            </div>
        </>
    );
}

type PrinterFieldProps = {
    id: string;
    label: string;
    printers: PrinterOption[];
    value: number | null;
    error?: string;
    onChange: (id: number | null) => void;
};

/** Il menu non accetta un valore vuoto. */
const NONE = 'nessuna';

function PrinterField({
    id,
    label,
    printers,
    value,
    error,
    onChange,
}: PrinterFieldProps) {
    return (
        <FormField id={id} label={label} error={error}>
            <Select
                value={value === null ? NONE : String(value)}
                onValueChange={(next) =>
                    onChange(next === NONE ? null : Number(next))
                }
            >
                <SelectTrigger id={id} className="w-full">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {printers.map((printer) => (
                        <SelectItem key={printer.id} value={String(printer.id)}>
                            {printer.active
                                ? printer.name
                                : `${printer.name} (disattivata)`}
                        </SelectItem>
                    ))}
                    <SelectItem value={NONE}>Nessuna</SelectItem>
                </SelectContent>
            </Select>
        </FormField>
    );
}

RegisterForm.layout = {
    breadcrumbs: [{ title: 'Casse', href: index() }],
};
