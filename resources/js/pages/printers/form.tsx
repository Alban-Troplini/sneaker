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
import { printerTypes } from '@/lib/printing';
import { index, store, update } from '@/routes/printers';
import type { Printer, PrinterType, PrinterTypeOption } from '@/types';

type Props = {
    printer: Printer | null;
    types: PrinterTypeOption[];
};

export default function PrinterForm({ printer, types }: Props) {
    const { data, setData, errors, processing, submit } = useForm<{
        name: string;
        type: PrinterType;
        paper_width_mm: string;
        paper_height_mm: string;
        system_name: string;
        active: boolean;
    }>({
        name: printer?.name ?? '',
        type: printer?.type ?? 'etichette',
        paper_width_mm: printer?.paper_width_mm.toString() ?? '',
        paper_height_mm: printer?.paper_height_mm?.toString() ?? '',
        system_name: printer?.system_name ?? '',
        active: printer?.active ?? true,
    });
    const title = printer?.name ?? 'Nuova stampante';
    const hasHeight = types.find(
        ({ value }) => value === data.type,
    )?.has_height;

    const save = (event: FormEvent) => {
        event.preventDefault();
        submit(printer ? update(printer.id) : store());
    };

    return (
        <>
            <Head title={title} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description={
                        printer
                            ? `Numero ${printer.id}, ${printerTypes[printer.type].toLowerCase()}. Le stampanti non si eliminano: si disattivano.`
                            : 'Il numero lo assegna l’app: poi va scritto nel servizio di stampa.'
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
                            id="system_name"
                            label="Modello o nome in Windows (facoltativo)"
                            error={errors.system_name}
                        >
                            <Input
                                id="system_name"
                                autoComplete="off"
                                value={data.system_name}
                                onChange={(event) =>
                                    setData('system_name', event.target.value)
                                }
                            />
                        </FormField>
                        {!printer && (
                            <FormField
                                id="type"
                                label="Cosa stampa"
                                hint="Dopo la creazione non si cambia."
                                error={errors.type}
                            >
                                <Select
                                    value={data.type}
                                    onValueChange={(value: PrinterType) =>
                                        setData('type', value)
                                    }
                                >
                                    <SelectTrigger id="type" className="w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {types.map(({ value }) => (
                                            <SelectItem
                                                key={value}
                                                value={value}
                                            >
                                                {printerTypes[value]}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                        )}
                        <FormField
                            id="paper_width_mm"
                            label="Larghezza della carta (mm)"
                            error={errors.paper_width_mm}
                        >
                            <Input
                                id="paper_width_mm"
                                inputMode="numeric"
                                autoComplete="off"
                                value={data.paper_width_mm}
                                onChange={(event) =>
                                    setData(
                                        'paper_width_mm',
                                        event.target.value,
                                    )
                                }
                            />
                        </FormField>
                        {hasHeight && (
                            <FormField
                                id="paper_height_mm"
                                label="Altezza della carta (mm)"
                                error={errors.paper_height_mm}
                            >
                                <Input
                                    id="paper_height_mm"
                                    inputMode="numeric"
                                    autoComplete="off"
                                    value={data.paper_height_mm}
                                    onChange={(event) =>
                                        setData(
                                            'paper_height_mm',
                                            event.target.value,
                                        )
                                    }
                                />
                            </FormField>
                        )}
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
                                Attiva, si può scegliere per stampare
                            </Label>
                        </div>
                        <InputError message={errors.active} />
                    </div>
                    <FormActions
                        submitLabel={printer ? 'Salva' : 'Crea stampante'}
                        processing={processing}
                        cancelHref={index()}
                    />
                </form>
            </div>
        </>
    );
}

PrinterForm.layout = {
    breadcrumbs: [{ title: 'Stampanti', href: index() }],
};
