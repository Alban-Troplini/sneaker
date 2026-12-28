import { Head, Link } from '@inertiajs/react';
import { ChartNoAxesColumn } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Warning } from '@/components/warning';
import { dashboard } from '@/routes';
import { index as printsIndex } from '@/routes/prints';

type Props = {
    /** Arriva dopo la pagina, quando la cartella di stampa è stata letta. */
    prints?: { failed: number; late: number } | null;
};

export default function Dashboard({ prints }: Props) {
    return (
        <>
            <Head title="Dashboard" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Dashboard"
                    description="La situazione del negozio in un colpo d'occhio"
                />
                {prints && <PrintsWarning {...prints} />}
                <EmptyState
                    icon={ChartNoAxesColumn}
                    title="Ancora nessun dato"
                    description="Qui compariranno incasso del giorno, articoli sotto scorta, anomalie."
                />
            </div>
        </>
    );
}

function PrintsWarning({ failed, late }: { failed: number; late: number }) {
    if (failed + late === 0) {
        return null;
    }

    return (
        <Warning title="Ci sono stampe da controllare">
            <p>
                In errore: {failed}. In attesa da più di 2 minuti: {late}.{' '}
                <Link href={printsIndex()} className="underline">
                    Apri le stampe
                </Link>
            </p>
        </Warning>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
