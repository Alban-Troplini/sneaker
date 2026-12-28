import { Head } from '@inertiajs/react';
import { ScanLine, SearchX } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { ScanField } from '@/components/scan-field';
import { index } from '@/routes/articles';

export default function ArticlesIndex({ problem }: { problem: string | null }) {
    return (
        <>
            <Head title="Cerca articolo" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader title="Cerca articolo" />
                <ScanField />
                <div role="status">
                    {problem ? (
                        <EmptyState
                            icon={SearchX}
                            title={problem}
                            description="Controlla il codice scritto sotto il QR e riprova."
                        />
                    ) : (
                        <EmptyState
                            icon={ScanLine}
                            title="Scansiona un'etichetta"
                            description="Senza lettore puoi scrivere anche solo il numero, per esempio 1234."
                        />
                    )}
                </div>
            </div>
        </>
    );
}

ArticlesIndex.layout = {
    breadcrumbs: [{ title: 'Cerca articolo', href: index() }],
};
