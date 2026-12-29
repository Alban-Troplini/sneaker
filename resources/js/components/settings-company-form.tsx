import { useForm } from '@inertiajs/react';
import { useRef } from 'react';
import type { ComponentProps, FormEvent } from 'react';
import { focusFirstError } from '@/components/customer-fields';
import { FormField } from '@/components/form-field';
import { SettingsSection } from '@/components/settings-section';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { company as saveCompany } from '@/routes/shop-settings';
import type { CompanySettings } from '@/types';

type Props = { company: CompanySettings; missing: string[] };

/** Il menu a tendina non accetta un valore vuoto. */
const UNDECIDED = 'da-definire';

export function CompanyForm({ company, missing }: Props) {
    const form = useRef<HTMLFormElement>(null);
    const { data, setData, errors, processing, submit } = useForm({
        name: company.name ?? '',
        address: company.address ?? '',
        zip: company.zip ?? '',
        city: company.city ?? '',
        province: company.province ?? '',
        vat_number: company.vat_number ?? '',
        tax_code: company.tax_code ?? '',
        phone: company.phone ?? '',
        email: company.email ?? '',
        tax_regime: company.tax_regime ?? '',
        rea: company.rea ?? '',
        notice: company.notice ?? '',
    });

    const save = (event: FormEvent) => {
        event.preventDefault();
        submit(saveCompany(), {
            preserveScroll: true,
            onError: () => focusFirstError(form.current),
        });
    };

    const field = (
        name: keyof typeof data,
        label: string,
        hint?: string,
        input?: ComponentProps<typeof Input>,
    ) => (
        <FormField
            id={`company-${name}`}
            label={label}
            hint={hint}
            error={errors[name]}
        >
            <Input
                id={`company-${name}`}
                className="h-11"
                autoComplete="off"
                spellCheck={false}
                value={data[name]}
                aria-invalid={errors[name] ? true : undefined}
                onChange={(event) => setData(name, event.target.value)}
                {...input}
            />
        </FormField>
    );

    return (
        <SettingsSection
            title="Azienda e fatture"
            description="Compaiono sulla fattura e in cima alla ricevuta. Le fatture già emesse non cambiano."
        >
            {missing.length > 0 && (
                <p className="rounded-lg bg-warning px-4 py-3 text-sm text-warning-foreground">
                    <strong>Non si possono ancora emettere fatture.</strong>{' '}
                    Manca: {missing.join(', ')}. Le ricevute si stampano lo
                    stesso.
                </p>
            )}
            <form ref={form} onSubmit={save} className="grid gap-5" noValidate>
                {field('name', 'Ragione sociale')}
                {field('address', 'Indirizzo e numero civico')}
                <div className="grid grid-cols-[6rem_minmax(0,1fr)_5rem] items-start gap-3">
                    {field('zip', 'CAP', undefined, {
                        inputMode: 'numeric',
                        maxLength: 5,
                    })}
                    {field('city', 'Comune')}
                    {field('province', 'Prov.', undefined, {
                        maxLength: 2,
                        autoCapitalize: 'characters',
                        className: 'h-11 uppercase',
                    })}
                </div>
                <div className="grid items-start gap-5 sm:grid-cols-2">
                    {field('vat_number', 'Partita IVA', undefined, {
                        inputMode: 'numeric',
                    })}
                    {field(
                        'tax_code',
                        'Codice fiscale',
                        'Per una società di solito è uguale alla partita IVA.',
                        { autoCapitalize: 'characters' },
                    )}
                    {field('phone', 'Telefono', 'Facoltativo.', {
                        inputMode: 'tel',
                    })}
                    {field('email', 'Email', 'Facoltativa.', {
                        inputMode: 'email',
                    })}
                    <FormField
                        id="company-tax_regime"
                        label="Regime fiscale"
                        hint="Servirà per la fattura elettronica. L’app calcola l’IVA del regime ordinario: il forfettario non è previsto."
                        error={errors.tax_regime}
                    >
                        <Select
                            value={data.tax_regime || UNDECIDED}
                            onValueChange={(value) =>
                                setData(
                                    'tax_regime',
                                    value === UNDECIDED ? '' : value,
                                )
                            }
                        >
                            <SelectTrigger
                                id="company-tax_regime"
                                className="h-11 w-full data-[size=default]:h-11"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={UNDECIDED}>
                                    Da definire
                                </SelectItem>
                                <SelectItem value="RF01">Ordinario</SelectItem>
                            </SelectContent>
                        </Select>
                    </FormField>
                    {field(
                        'rea',
                        'Numero REA',
                        'Facoltativo, per esempio MI-1234567.',
                        { autoCapitalize: 'characters' },
                    )}
                </div>
                <FormField
                    id="company-notice"
                    label="Dicitura in fondo alla fattura"
                    hint="Dice che il PDF è una copia di cortesia. Il testo definitivo va deciso con il commercialista."
                    error={errors.notice}
                >
                    <Textarea
                        id="company-notice"
                        rows={2}
                        value={data.notice}
                        aria-invalid={errors.notice ? true : undefined}
                        onChange={(event) =>
                            setData('notice', event.target.value)
                        }
                    />
                </FormField>
                <div className="flex flex-col sm:flex-row">
                    <Button type="submit" size="lg" disabled={processing}>
                        {processing && <Spinner />}
                        Salva i dati
                    </Button>
                </div>
            </form>
        </SettingsSection>
    );
}
