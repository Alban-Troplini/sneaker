import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { FormField } from '@/components/form-field';
import { SettingsSection } from '@/components/settings-section';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { returns } from '@/routes/shop-settings';

type Props = { days: number; maxDays: number };

export function ReturnsForm({ days, maxDays }: Props) {
    const { data, setData, errors, processing, submit } = useForm({
        return_days: String(days),
    });

    const save = (event: FormEvent) => {
        event.preventDefault();
        submit(returns(), { preserveScroll: true });
    };

    return (
        <SettingsSection
            title="Resi"
            description="Entro quando si può rendere un articolo per taglia o ripensamento. I difetti valgono sempre 2 anni."
        >
            <form onSubmit={save} className="grid gap-5" noValidate>
                <FormField
                    id="return_days"
                    label="Giorni per rendere"
                    hint={`Da 1 a ${maxDays}, senza contare il giorno della vendita. Vale subito, anche per le vendite già fatte.`}
                    error={errors.return_days}
                >
                    <Input
                        id="return_days"
                        className="h-11 max-w-32"
                        inputMode="numeric"
                        autoComplete="off"
                        value={data.return_days}
                        aria-invalid={errors.return_days ? true : undefined}
                        onChange={(event) =>
                            setData('return_days', event.target.value)
                        }
                    />
                </FormField>
                <div className="flex flex-col sm:flex-row">
                    <Button type="submit" size="lg" disabled={processing}>
                        {processing && <Spinner />}
                        Salva
                    </Button>
                </div>
            </form>
        </SettingsSection>
    );
}
