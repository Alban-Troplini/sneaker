import { Head } from '@inertiajs/react';
import { ChartNoAxesColumn } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { dashboard } from '@/routes';

export default function Dashboard() {
    return (
        <>
            <Head title="Dashboard" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Dashboard"
                    description="La situazione del negozio in un colpo d'occhio"
                />
                <EmptyState
                    icon={ChartNoAxesColumn}
                    title="Ancora nessun dato"
                    description="Qui compariranno incasso del giorno, articoli sotto scorta, anomalie e stampe in errore."
                />
            </div>
        </>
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
