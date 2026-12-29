import { Head, Link, router, usePoll } from '@inertiajs/react';
import { FileText, Search, SearchX } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { RowLink } from '@/components/row-link';
import { EmailStatusBadge, PrintStatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Warning } from '@/components/warning';
import { formatCents, formatDateTime } from '@/lib/format';
import { invoiceTitle } from '@/lib/invoices';
import { index, show } from '@/routes/invoices';
import type { InvoiceListItem, PaginationData } from '@/types';

/** Ogni quanto si aggiorna, finché una stampa o un'email è in attesa. */
const REFRESH_MS = 10000;

const columns: Column<InvoiceListItem>[] = [
    {
        key: 'label',
        header: 'Numero',
        cell: (invoice) => (
            <>
                <RowLink
                    href={show(invoice.id)}
                    label={invoiceTitle(invoice)}
                    detail={formatDateTime(invoice.issued_at)}
                    action="Apri"
                />
                {invoice.related && (
                    <Link
                        href={show(invoice.related.id)}
                        className="inline-flex min-h-11 items-center text-sm font-normal text-primary underline underline-offset-4"
                    >
                        su fattura {invoice.related.label}
                    </Link>
                )}
            </>
        ),
    },
    {
        key: 'customer',
        header: 'Cliente',
        cell: (invoice) => (
            <>
                <span className="block wrap-anywhere">{invoice.customer}</span>
                <span className="block text-xs text-muted-foreground">
                    {invoice.sale_code}
                </span>
            </>
        ),
    },
    {
        key: 'delivery',
        header: 'Stampa ed email',
        cell: (invoice) => (
            <span className="inline-grid grid-cols-[auto_auto] items-center justify-items-start gap-x-3 gap-y-1">
                <span className="text-xs text-muted-foreground">Stampa</span>
                <PrintStatusBadge status={invoice.print?.status ?? null} />
                <span className="text-xs text-muted-foreground">Email</span>
                <EmailStatusBadge status={invoice.email_status} />
            </span>
        ),
    },
    {
        key: 'total',
        header: 'Totale',
        numeric: true,
        cell: (invoice) => (
            <span className="font-semibold whitespace-nowrap">
                {formatCents(
                    invoice.type === 'nota_di_credito'
                        ? -invoice.total_cents
                        : invoice.total_cents,
                )}
            </span>
        ),
    },
];

type Props = {
    invoices: InvoiceListItem[];
    pagination: PaginationData;
    search: string;
    /** Email in attesa da troppo tempo. */
    late_emails: number;
};

export default function InvoicesIndex({
    invoices,
    pagination,
    search,
    late_emails: lateEmails,
}: Props) {
    const waiting = invoices.some(
        ({ print, email_status }) =>
            print?.status === 'in_attesa' || email_status === 'in_attesa',
    );
    const { start, stop } = usePoll(
        REFRESH_MS,
        { only: ['invoices', 'late_emails'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (waiting) {
            start();
        } else {
            stop();
        }

        return stop;
        // `start` e `stop` cambiano a ogni disegno della pagina.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [waiting]);

    return (
        <>
            <Head title="Fatture" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Fatture"
                    description="Fatture e note di credito, dalla più recente. Aprine una per ristamparla o inviarla."
                />
                {lateEmails > 0 && (
                    <Warning
                        title={
                            lateEmails === 1
                                ? 'Un’email è in attesa da più di 10 minuti'
                                : `${lateEmails} email sono in attesa da più di 10 minuti`
                        }
                    >
                        <p>
                            Controlla la connessione a internet e che sul server
                            sia accesa la coda. Poi partono da sole.
                        </p>
                    </Warning>
                )}
                <SearchForm key={search} search={search} />
                {invoices.length > 0 ? (
                    <DataTable
                        columns={columns}
                        rows={invoices}
                        rowKey={(invoice) => invoice.id}
                        caption="Fatture"
                    />
                ) : search === '' ? (
                    <EmptyState
                        icon={FileText}
                        title="Nessuna fattura"
                        description="Si emettono dalla cassa, scegliendo Fattura durante l’incasso."
                    />
                ) : (
                    <EmptyState
                        icon={SearchX}
                        title={`Nessun documento per “${search}”`}
                        description="Cerca un numero, per esempio 5 o 5/2027, oppure il nome del cliente."
                    />
                )}
                <Pagination pagination={pagination} />
            </div>
        </>
    );
}

function SearchForm({ search }: { search: string }) {
    const [text, setText] = useState(search);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const wanted = text.trim();
        router.get(index.url(), wanted === '' ? {} : { cerca: wanted });
    };

    return (
        <form
            role="search"
            onSubmit={submit}
            className="flex gap-2 md:max-w-md"
        >
            <Input
                type="search"
                aria-label="Numero o cliente"
                placeholder="Numero o cliente"
                autoComplete="off"
                className="h-11"
                value={text}
                onChange={(event) => setText(event.target.value)}
            />
            <Button
                type="submit"
                variant="outline"
                size="icon"
                className="size-11 shrink-0"
                aria-label="Cerca"
            >
                <Search />
            </Button>
        </form>
    );
}

InvoicesIndex.layout = {
    breadcrumbs: [{ title: 'Fatture', href: index() }],
};
