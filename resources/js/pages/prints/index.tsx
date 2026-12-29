import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import { Printer, RotateCw, Tags, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Warning } from '@/components/warning';
import { formatDateTime, formatLabels } from '@/lib/format';
import { invoiceTitle } from '@/lib/invoices';
import { create as createLabels } from '@/routes/labels';
import { show as showInvoice } from '@/routes/invoices';
import { cancel, index, repeat } from '@/routes/prints';
import { show as showReceipt } from '@/routes/receipts';
import { show as showReturn } from '@/routes/returns';
import { show as showSale } from '@/routes/sales';
import { edit as editSettings } from '@/routes/shop-settings';
import type { PaginationData, PrintJob, PrintStatus } from '@/types';

/** Ogni quanto si rilegge la cartella, finché c'è una stampa in attesa. */
const REFRESH_MS = 5000;

const statuses: Record<
    PrintStatus,
    {
        label: string;
        variant: 'default' | 'secondary' | 'destructive' | 'outline';
    }
> = {
    in_attesa: { label: 'In attesa', variant: 'secondary' },
    stampata: { label: 'Stampata', variant: 'default' },
    errore: { label: 'In errore', variant: 'destructive' },
    annullata: { label: 'Annullata', variant: 'outline' },
};

function problemOf(job: PrintJob): string | null {
    if (job.status === 'errore') {
        return job.error ?? 'Il servizio di stampa non è riuscito a stamparla.';
    }

    return job.late ? 'In attesa da più di 2 minuti.' : null;
}

const columns: Column<PrintJob>[] = [
    {
        key: 'document',
        header: 'Stampa',
        cell: (job) => <PrintName job={job} />,
    },
    {
        key: 'sent_at',
        header: 'Inviata',
        cell: (job) => (
            <>
                <span className="lg:whitespace-nowrap">
                    {formatDateTime(job.sent_at)}
                </span>
                <span className="block text-xs wrap-anywhere text-muted-foreground">
                    {job.user}
                </span>
            </>
        ),
    },
    {
        key: 'status',
        header: 'Stato',
        cell: (job) => (
            <div className="flex max-w-64 flex-col items-end gap-1 md:items-start">
                <Badge variant={statuses[job.status].variant}>
                    {statuses[job.status].label}
                </Badge>
                {problemOf(job) && (
                    <span className="text-xs wrap-break-word text-destructive">
                        {problemOf(job)}
                    </span>
                )}
            </div>
        ),
    },
    {
        key: 'actions',
        header: 'Azioni',
        cell: (job) => (
            <div className="flex gap-2 md:max-lg:flex-col">
                <RepeatButton job={job} />
                {(job.status === 'in_attesa' || job.status === 'errore') && (
                    <CancelButton job={job} />
                )}
            </div>
        ),
    },
];

type Props = {
    jobs: PrintJob[];
    pagination: PaginationData;
    pending: boolean;
    late: number;
    folder_problem: string | null;
};

export default function PrintsIndex({
    jobs,
    pagination,
    pending,
    late,
    folder_problem: folderProblem,
}: Props) {
    const { start, stop } = usePoll(
        REFRESH_MS,
        { only: ['jobs', 'pending', 'late', 'folder_problem'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (pending) {
            start();
        } else {
            stop();
        }

        return stop;
        // `start` e `stop` cambiano a ogni disegno della pagina.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [pending]);

    return (
        <>
            <Head title="Stampe" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Stampe"
                    description="Lo stato si aggiorna da solo, leggendo la cartella di stampa."
                    actions={
                        <Button asChild>
                            <Link href={createLabels()}>
                                <Tags />
                                Stampa etichette
                            </Link>
                        </Button>
                    }
                />
                {folderProblem && <FolderWarning problem={folderProblem} />}
                {late > 0 && (
                    <Warning
                        title={
                            late === 1
                                ? 'Una stampa è in attesa da più di 2 minuti'
                                : `${late} stampe sono in attesa da più di 2 minuti`
                        }
                    >
                        <p>
                            Controlla che la stampante e il servizio di stampa
                            siano accesi, poi ripeti la stampa. Se non serve
                            più, annullala.
                        </p>
                    </Warning>
                )}
                {jobs.length > 0 ? (
                    <DataTable
                        columns={columns}
                        rows={jobs}
                        rowKey={(job) => job.id}
                        caption="Stampe"
                    />
                ) : (
                    <EmptyState
                        icon={Printer}
                        title="Nessuna stampa"
                        description="Qui compaiono etichette, ricevute e fatture mandate in stampa."
                    />
                )}
                <Pagination pagination={pagination} />
            </div>
        </>
    );
}

function FolderWarning({ problem }: { problem: string }) {
    const { auth } = usePage().props;

    return (
        <Warning title={problem}>
            <p>
                Finché non è a posto non si stampa niente.
                {auth.user.permissions.includes('settings.manage') && (
                    <>
                        {' '}
                        La cartella si cambia nelle{' '}
                        <Link href={editSettings()} className="underline">
                            Impostazioni
                        </Link>
                        .
                    </>
                )}
            </p>
        </Warning>
    );
}

function contentOf(job: PrintJob): string {
    switch (job.document) {
        case 'ricevuta':
            return 'Ricevuta';
        case 'fattura':
            return invoiceTitle({
                type: job.credit_note ? 'nota_di_credito' : 'fattura',
                label: job.invoice ?? '',
            });
        case 'reso':
            return 'Ricevuta di reso';
        default:
            return formatLabels(job.pages);
    }
}

function PrintName({ job }: { job: PrintJob }) {
    const { auth } = usePage().props;
    const canOpenReceipt =
        auth.user.permissions.includes('goods.receive') &&
        auth.user.permissions.includes('costs.view');

    return (
        <span className="block min-w-28">
            <span className="block font-medium">{contentOf(job)}</span>
            {job.document === 'ricevuta' && job.document_id !== null && (
                <Link
                    href={showSale(job.document_id)}
                    className="flex min-h-11 items-center text-sm font-normal text-primary underline underline-offset-4"
                >
                    Vendita {job.sale_code}
                </Link>
            )}
            {job.document === 'reso' && job.document_id !== null && (
                <Link
                    href={showReturn(job.document_id)}
                    className="flex min-h-11 items-center text-sm font-normal text-primary underline underline-offset-4"
                >
                    Reso {job.return_code}
                </Link>
            )}
            {job.document === 'fattura' && job.document_id !== null && (
                <Link
                    href={showInvoice(job.document_id)}
                    className="flex min-h-11 items-center text-sm font-normal text-primary underline underline-offset-4"
                >
                    Apri {job.credit_note ? 'la nota' : 'la fattura'}
                </Link>
            )}
            {job.document === 'etichette' && job.document_id !== null && (
                <span className="block text-sm font-normal">
                    {canOpenReceipt ? (
                        <Link
                            href={showReceipt(job.document_id)}
                            className="text-primary underline underline-offset-4"
                        >
                            Carico {job.document_id}
                        </Link>
                    ) : (
                        `Carico ${job.document_id}`
                    )}
                </span>
            )}
            <span className="block text-xs font-normal wrap-anywhere text-muted-foreground">
                {job.printer} · {job.file_name}
            </span>
        </span>
    );
}

function RepeatButton({ job }: { job: PrintJob }) {
    const [processing, setProcessing] = useState(false);

    return (
        <ConfirmDialog
            trigger={
                <Button
                    variant="outline"
                    size="icon"
                    className="size-11"
                    aria-label={`Ripeti la stampa di ${contentOf(job)} ${job.sale_code ?? job.return_code ?? ''}`}
                    disabled={
                        processing || (job.status === 'in_attesa' && !job.late)
                    }
                >
                    <RotateCw />
                </Button>
            }
            title="Ripetere la stampa?"
            description={
                job.document === 'etichette'
                    ? `${formatLabels(job.pages)} su ${job.printer}, con i prezzi di adesso.`
                    : `${contentOf(job)} ${job.sale_code ?? job.return_code ?? ''} su ${job.printer}, con gli importi di allora.`
            }
            confirmLabel="Ripeti"
            onConfirm={() =>
                router.post(
                    repeat(job.id),
                    {},
                    {
                        preserveScroll: true,
                        onStart: () => setProcessing(true),
                        onFinish: () => setProcessing(false),
                    },
                )
            }
        />
    );
}

function CancelButton({ job }: { job: PrintJob }) {
    const [processing, setProcessing] = useState(false);
    const name =
        `${contentOf(job)} ${job.sale_code ?? job.return_code ?? ''}`.trim();

    return (
        <ConfirmDialog
            trigger={
                <Button
                    variant="outline"
                    size="icon"
                    className="size-11"
                    aria-label={`Annulla la stampa di ${name}`}
                    disabled={processing}
                >
                    <X />
                </Button>
            }
            title="Annullare la stampa?"
            description={`${name}, su ${job.printer}: il file si toglie dalla cartella di stampa. ${job.document === 'etichette' ? 'Se servono, si possono ripetere.' : 'Il documento resta valido e si può ristampare.'}`}
            confirmLabel="Annulla la stampa"
            cancelLabel="Lascia in elenco"
            destructive
            onConfirm={() =>
                router.post(
                    cancel(job.id),
                    {},
                    {
                        preserveScroll: true,
                        onStart: () => setProcessing(true),
                        onFinish: () => setProcessing(false),
                    },
                )
            }
        />
    );
}

PrintsIndex.layout = {
    breadcrumbs: [{ title: 'Stampe', href: index() }],
};
