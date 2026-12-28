import { Head } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import Heading from '@/components/heading';
import { edit as editAppearance } from '@/routes/appearance';

export default function Appearance() {
    return (
        <>
            <Head title="Aspetto" />

            <h1 className="sr-only">Aspetto</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Aspetto"
                    description="Scegli il tema chiaro, scuro o quello del dispositivo"
                />
                <AppearanceTabs />
            </div>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [
        {
            title: 'Aspetto',
            href: editAppearance(),
        },
    ],
};
