import { Head, Link } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { Button } from '@/components/ui/button';
import { home } from '@/routes';

export default function Forbidden() {
    return (
        <>
            <Head title="Accesso non consentito" />
            <div className="p-4 md:p-6">
                <EmptyState
                    icon={Lock}
                    title="Non hai accesso a questa pagina"
                    description="Se ti serve, chiedi all'amministratore."
                    action={
                        <Button asChild>
                            <Link href={home()}>Torna all'inizio</Link>
                        </Button>
                    }
                />
            </div>
        </>
    );
}
