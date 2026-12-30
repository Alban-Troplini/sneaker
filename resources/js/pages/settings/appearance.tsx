import { t } from '@/lib/i18n';
import { Head } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import Heading from '@/components/heading';
import { edit as editAppearance } from '@/routes/appearance';

export default function Appearance() {
    return (
        <>
            <Head title={t('Aspetto')} />

            <h1 className="sr-only">{t('Aspetto')}</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={t('Aspetto')}
                    description={t(
                        'Scegli il tema chiaro, scuro o quello del dispositivo',
                    )}
                />
                <AppearanceTabs />
            </div>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [
        {
            title: t('Aspetto'),
            href: editAppearance(),
        },
    ],
};
