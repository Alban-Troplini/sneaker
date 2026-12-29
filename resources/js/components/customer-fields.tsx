import { Building2, User } from 'lucide-react';
import type { ComponentProps } from 'react';
import { FormField } from '@/components/form-field';
import { Input } from '@/components/ui/input';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import type { CustomerForm, CustomerKind } from '@/types';

type Props = {
    value: CustomerForm;
    errors: Partial<Record<keyof CustomerForm, string>>;
    onChange: (field: keyof CustomerForm, value: string) => void;
};

const kinds: { value: CustomerKind; label: string; icon: typeof User }[] = [
    { value: 'privato', label: 'Privato', icon: User },
    { value: 'azienda', label: 'Azienda', icon: Building2 },
];

/** I dati del cliente di una fattura, uguali in cassa e da /vendite. */
export function CustomerFields({ value, errors, onChange }: Props) {
    const company = value.kind === 'azienda';

    const field = (
        name: keyof CustomerForm,
        label: string,
        hint?: string,
        input?: ComponentProps<typeof Input>,
    ) => (
        <FormField
            id={`customer-${name}`}
            label={label}
            hint={hint}
            error={errors[name]}
        >
            <Input
                id={`customer-${name}`}
                // I dati di un cliente non vanno suggeriti a quello dopo.
                autoComplete="off"
                spellCheck={false}
                className="h-11"
                value={value[name]}
                aria-invalid={errors[name] ? true : undefined}
                onChange={(event) => onChange(name, event.target.value)}
                {...input}
            />
        </FormField>
    );
    const code = { autoCapitalize: 'characters' };

    return (
        <div className="grid gap-4">
            <ToggleGroup
                type="single"
                variant="outline"
                aria-label="Tipo di cliente"
                className="grid grid-cols-2"
                value={value.kind}
                onValueChange={(kind) => kind !== '' && onChange('kind', kind)}
            >
                {kinds.map(({ value: kind, label, icon: Icon }) => (
                    <ToggleGroupItem
                        key={kind}
                        value={kind}
                        className="h-12 text-base data-[state=on]:bg-primary data-[state=on]:text-primary-foreground"
                    >
                        <Icon aria-hidden="true" />
                        {label}
                    </ToggleGroupItem>
                ))}
            </ToggleGroup>
            {company ? (
                <>
                    {field('name', 'Ragione sociale')}
                    <div className="grid items-start gap-4 sm:grid-cols-2">
                        {field('vat_number', 'Partita IVA', undefined, {
                            inputMode: 'numeric',
                        })}
                        {field(
                            'tax_code',
                            'Codice fiscale',
                            'Se è diverso, o se non c’è la partita IVA.',
                            code,
                        )}
                    </div>
                </>
            ) : (
                <>
                    <div className="grid items-start gap-4 sm:grid-cols-2">
                        {field('first_name', 'Nome')}
                        {field('last_name', 'Cognome')}
                    </div>
                    {field('tax_code', 'Codice fiscale', undefined, code)}
                </>
            )}
            {field('address', 'Indirizzo e numero civico')}
            <div className="grid grid-cols-[6rem_minmax(0,1fr)_5rem] items-start gap-3">
                {field('zip', 'CAP', undefined, {
                    inputMode: 'numeric',
                    maxLength: 5,
                })}
                {field('city', 'Comune')}
                {field('province', 'Prov.', undefined, {
                    ...code,
                    maxLength: 2,
                    className: 'h-11 uppercase',
                })}
            </div>
            {company && (
                <div className="grid items-start gap-4 sm:grid-cols-2">
                    {field(
                        'sdi_code',
                        'Codice destinatario',
                        'Facoltativo, 7 caratteri.',
                        code,
                    )}
                    {field('pec', 'PEC', 'Facoltativa.', {
                        inputMode: 'email',
                    })}
                </div>
            )}
            {field(
                'email',
                'Email',
                'Facoltativa: serve per inviare la fattura.',
                {
                    inputMode: 'email',
                },
            )}
        </div>
    );
}

/** Porta il cursore sul primo campo sbagliato, nell'ordine in cui si vedono. */
export function focusFirstError(form: HTMLElement | null) {
    // Dopo il disegno degli errori.
    requestAnimationFrame(() =>
        form?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus(),
    );
}
