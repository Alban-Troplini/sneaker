import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { FormField } from '@/components/form-field';
import { SettingsSection } from '@/components/settings-section';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Warning } from '@/components/warning';
import { update } from '@/routes/shop-settings';

type Props = { folder: string; problem: string | null };

export function PrintFolderForm({ folder, problem }: Props) {
    const { data, setData, errors, processing, submit } = useForm({
        print_folder: folder,
    });

    const save = (event: FormEvent) => {
        event.preventDefault();
        submit(update(), { preserveScroll: true });
    };

    return (
        <SettingsSection
            title="Stampa"
            description="L’app ci scrive i PDF e il servizio di stampa li legge."
        >
            {problem && (
                <Warning title={problem}>
                    <p>
                        Creala sul computer dove gira l’app, oppure scrivine
                        un’altra e salva.
                    </p>
                </Warning>
            )}
            <form onSubmit={save} className="grid gap-5" noValidate>
                <FormField
                    id="print_folder"
                    label="Cartella di stampa"
                    hint="Per una cartella di rete: \\computer\scontrini"
                    error={errors.print_folder}
                >
                    <Input
                        id="print_folder"
                        className="h-11"
                        autoComplete="off"
                        spellCheck={false}
                        value={data.print_folder}
                        onChange={(event) =>
                            setData('print_folder', event.target.value)
                        }
                    />
                </FormField>
                <div className="flex flex-col sm:flex-row">
                    <Button type="submit" size="lg" disabled={processing}>
                        {processing && <Spinner />}
                        Prova e salva
                    </Button>
                </div>
            </form>
        </SettingsSection>
    );
}
