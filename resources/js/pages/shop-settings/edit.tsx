import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { FormField } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Warning } from '@/components/warning';
import { edit, update } from '@/routes/shop-settings';

type Props = {
    settings: { print_folder: string };
    folder_problem: string | null;
};

export default function EditShopSettings({
    settings,
    folder_problem: folderProblem,
}: Props) {
    const { data, setData, errors, processing, submit } = useForm({
        print_folder: settings.print_folder,
    });

    const save = (event: FormEvent) => {
        event.preventDefault();
        submit(update(), { preserveScroll: true });
    };

    return (
        <>
            <Head title="Impostazioni" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Impostazioni"
                    description="Valgono per tutto il negozio."
                />
                {folderProblem && (
                    <Warning title={folderProblem}>
                        <p>
                            Creala sul computer dove gira l’app, oppure scrivine
                            un’altra e salva.
                        </p>
                    </Warning>
                )}
                <form
                    onSubmit={save}
                    className="grid max-w-xl gap-6"
                    noValidate
                >
                    <FormField
                        id="print_folder"
                        label="Cartella di stampa"
                        hint="L’app ci scrive i PDF e il servizio di stampa li legge. Per una cartella di rete: \\computer\scontrini"
                        error={errors.print_folder}
                    >
                        <Input
                            id="print_folder"
                            autoComplete="off"
                            spellCheck={false}
                            value={data.print_folder}
                            onChange={(event) =>
                                setData('print_folder', event.target.value)
                            }
                        />
                    </FormField>
                    <div className="flex flex-col sm:flex-row">
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            Prova e salva
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

EditShopSettings.layout = {
    breadcrumbs: [{ title: 'Impostazioni', href: edit() }],
};
