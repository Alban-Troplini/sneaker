import { Head, usePage } from '@inertiajs/react';
import { ShoppingBag } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { start } from '@/routes';

export default function Start() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Inizio" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader title={`Ciao, ${auth.user.name}`} />
                <EmptyState
                    icon={ShoppingBag}
                    title="La cassa non è ancora pronta"
                    description="Qui compariranno cassa, giacenze, trasferimenti e resi."
                />
            </div>
        </>
    );
}

Start.layout = {
    breadcrumbs: [
        {
            title: 'Inizio',
            href: start(),
        },
    ],
};
