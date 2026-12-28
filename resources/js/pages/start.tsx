import { Head, Link, usePage } from '@inertiajs/react';
import { ShoppingBag } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { start } from '@/routes';
import { index as articlesIndex } from '@/routes/articles';
import { create as createTransfer } from '@/routes/transfers';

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
                    description="Intanto puoi cercare un articolo e registrare i trasferimenti tra negozio e magazzino."
                    action={
                        <div className="flex flex-col gap-2 sm:flex-row">
                            <Button asChild>
                                <Link href={articlesIndex()}>
                                    Cerca articolo
                                </Link>
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href={createTransfer()}>
                                    Nuovo trasferimento
                                </Link>
                            </Button>
                        </div>
                    }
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
