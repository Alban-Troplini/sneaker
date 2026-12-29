import { Head } from '@inertiajs/react';
import { CompanyForm } from '@/components/settings-company-form';
import { MailboxForm } from '@/components/settings-mailbox-form';
import { PrintFolderForm } from '@/components/settings-print-folder-form';
import { ReturnsForm } from '@/components/settings-returns-form';
import { PageHeader } from '@/components/page-header';
import { edit } from '@/routes/shop-settings';
import type { CompanySettings, MailboxSettings } from '@/types';

type Props = {
    settings: { print_folder: string; return_days: number };
    max_return_days: number;
    folder_problem: string | null;
    company: CompanySettings;
    /** I dati che mancano per emettere fattura. */
    missing: string[];
    mailbox: MailboxSettings;
    mail_ready: boolean;
};

export default function EditShopSettings({
    settings,
    max_return_days: maxReturnDays,
    folder_problem: folderProblem,
    company,
    missing,
    mailbox,
    mail_ready: mailReady,
}: Props) {
    return (
        <>
            <Head title="Impostazioni" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Impostazioni"
                    description="Valgono per tutto il negozio. Ogni riquadro si salva da solo."
                />
                <div className="grid max-w-3xl gap-6">
                    <CompanyForm company={company} missing={missing} />
                    <MailboxForm
                        mailbox={mailbox}
                        ready={mailReady}
                        shopEmail={company.email}
                    />
                    <ReturnsForm
                        days={settings.return_days}
                        maxDays={maxReturnDays}
                    />
                    <PrintFolderForm
                        folder={settings.print_folder}
                        problem={folderProblem}
                    />
                </div>
            </div>
        </>
    );
}

EditShopSettings.layout = {
    breadcrumbs: [{ title: 'Impostazioni', href: edit() }],
};
