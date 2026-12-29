import { Head, useForm } from '@inertiajs/react';
import { Mail, Printer } from 'lucide-react';
import { useRef } from 'react';
import type { FormEvent } from 'react';
import { CustomerFields, focusFirstError } from '@/components/customer-fields';
import { emailDetail, OptionRow } from '@/components/option-row';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Warning } from '@/components/warning';
import { formatCents, formatDateTime } from '@/lib/format';
import { emptyCustomer, invoicingProblem } from '@/lib/invoices';
import { index } from '@/routes/sales';
import { store } from '@/routes/sales/invoice';
import type { Invoicing } from '@/types';

type Props = {
    sale: { id: number; code: string; sold_at: string; total_cents: number };
    invoicing: Invoicing;
};

/** La fattura di una vendita già chiusa con la ricevuta, nello stesso giorno. */
export default function InvoiceSale({ sale, invoicing }: Props) {
    const form = useRef<HTMLFormElement>(null);
    const { data, setData, errors, processing, submit, transform } = useForm({
        ...emptyCustomer,
        print_invoice: true,
        email_invoice: true,
    });
    const problem = invoicingProblem(invoicing);
    const canEmail = invoicing.mail_ready && data.email.trim() !== '';

    transform((current) => ({
        ...current,
        email_invoice: current.email_invoice && canEmail,
    }));

    const save = (event: FormEvent) => {
        event.preventDefault();
        submit(store(sale.id), {
            preserveScroll: true,
            onError: () => focusFirstError(form.current),
        });
    };

    return (
        <>
            <Head title={`Fattura per ${sale.code}`} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Fai la fattura"
                    description={`${sale.code}, ${formatDateTime(sale.sold_at)}, ${formatCents(sale.total_cents)}. Una fattura emessa non si modifica.`}
                />
                {problem && <Warning title={problem} />}
                <form
                    ref={form}
                    onSubmit={save}
                    className="grid max-w-xl gap-4"
                    noValidate
                >
                    <CustomerFields
                        value={data}
                        errors={errors}
                        onChange={(field, value) => setData(field, value)}
                    />
                    <div className="grid gap-2 sm:grid-cols-2">
                        <OptionRow
                            label="Stampa"
                            detail="In A4"
                            icon={<Printer />}
                            checked={data.print_invoice}
                            onChange={(checked) =>
                                setData('print_invoice', checked)
                            }
                        />
                        <OptionRow
                            label="Invia per email"
                            detail={emailDetail(
                                data.email.trim(),
                                invoicing.mail_ready,
                            )}
                            icon={<Mail />}
                            checked={data.email_invoice && canEmail}
                            disabled={!canEmail}
                            onChange={(checked) =>
                                setData('email_invoice', checked)
                            }
                        />
                    </div>
                    <Button
                        type="submit"
                        size="lg"
                        className="h-12 text-base"
                        disabled={processing || problem !== null}
                    >
                        {processing && <Spinner />}
                        Emetti fattura
                    </Button>
                </form>
            </div>
        </>
    );
}

InvoiceSale.layout = {
    breadcrumbs: [{ title: 'Vendite', href: index() }],
};
