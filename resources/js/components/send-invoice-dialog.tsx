import { useForm } from '@inertiajs/react';
import { Mail } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { invoiceTitle } from '@/lib/invoices';
import { email as sendEmail } from '@/routes/invoices';
import type { InvoiceDocument } from '@/types';

type Props = {
    invoice: InvoiceDocument;
    mailReady: boolean;
};

/** Invia o reinvia una fattura o una nota di credito, anche a un altro indirizzo. */
export function SendInvoiceDialog({ invoice, mailReady }: Props) {
    const [open, setOpen] = useState(false);
    const { data, setData, errors, processing, submit, clearErrors } = useForm({
        email: invoice.email ?? '',
    });
    const sent = invoice.emails.length > 0;

    const send = (event: FormEvent) => {
        event.preventDefault();
        submit(sendEmail(invoice.id), {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                clearErrors();
                setOpen(next);
            }}
        >
            <DialogTrigger asChild>
                <Button size="lg" variant="outline" disabled={!mailReady}>
                    <Mail />
                    {sent ? 'Reinvia per email' : 'Invia per email'}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{invoiceTitle(invoice)} per email</DialogTitle>
                <DialogDescription>
                    Un indirizzo diverso vale solo per questo invio: il
                    documento non cambia.
                </DialogDescription>
                <form onSubmit={send} className="grid gap-4" noValidate>
                    <FormField
                        id="invoice-email"
                        label="Indirizzo"
                        error={errors.email}
                    >
                        <Input
                            id="invoice-email"
                            type="email"
                            inputMode="email"
                            autoComplete="off"
                            className="h-11"
                            value={data.email}
                            aria-invalid={errors.email ? true : undefined}
                            onChange={(event) =>
                                setData('email', event.target.value)
                            }
                        />
                    </FormField>
                    <Button type="submit" size="lg" disabled={processing}>
                        {processing && <Spinner />}
                        Invia
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}
