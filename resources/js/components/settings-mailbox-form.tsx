import { useForm } from '@inertiajs/react';
import { useRef } from 'react';
import type { FormEvent } from 'react';
import { focusFirstError } from '@/components/customer-fields';
import { FormField } from '@/components/form-field';
import PasswordInput from '@/components/password-input';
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
import { mailbox as saveMailbox } from '@/routes/shop-settings';
import { test as testMailbox } from '@/routes/shop-settings/mailbox';
import type { MailboxSettings } from '@/types';

type Props = {
    mailbox: MailboxSettings;
    ready: boolean;
    shopEmail: string | null;
};

const encryptions: {
    value: MailboxSettings['encryption'];
    label: string;
    port: string;
}[] = [
    { value: 'starttls', label: 'STARTTLS (porta 587)', port: '587' },
    { value: 'tls', label: 'SSL/TLS (porta 465)', port: '465' },
    { value: 'nessuna', label: 'Nessuna, solo per prove', port: '2525' },
];

export function MailboxForm({ mailbox, ready, shopEmail }: Props) {
    const form = useRef<HTMLFormElement>(null);
    const { data, setData, errors, processing, submit, reset } = useForm({
        host: mailbox.host ?? '',
        port: String(mailbox.port),
        encryption: mailbox.encryption,
        username: mailbox.username ?? '',
        password: '',
        from: mailbox.from ?? '',
    });

    const save = (event: FormEvent) => {
        event.preventDefault();
        submit(saveMailbox(), {
            preserveScroll: true,
            onSuccess: () => reset('password'),
            onError: () => focusFirstError(form.current),
        });
    };

    return (
        <SettingsSection
            title="Casella email"
            description="Da qui partono le fatture e il recupero della password. I dati li dà chi fornisce la casella."
        >
            <form ref={form} onSubmit={save} className="grid gap-5" noValidate>
                <div className="grid items-start gap-5 sm:grid-cols-2">
                    <FormField
                        id="mailbox-from"
                        label="Indirizzo della casella"
                        error={errors.from}
                    >
                        <Input
                            id="mailbox-from"
                            type="email"
                            inputMode="email"
                            autoComplete="off"
                            className="h-11"
                            value={data.from}
                            aria-invalid={errors.from ? true : undefined}
                            onChange={(event) =>
                                setData('from', event.target.value)
                            }
                        />
                    </FormField>
                    <FormField
                        id="mailbox-host"
                        label="Server SMTP"
                        hint="Per esempio smtp.esempio.it"
                        error={errors.host}
                    >
                        <Input
                            id="mailbox-host"
                            autoComplete="off"
                            spellCheck={false}
                            className="h-11"
                            value={data.host}
                            aria-invalid={errors.host ? true : undefined}
                            onChange={(event) =>
                                setData('host', event.target.value)
                            }
                        />
                    </FormField>
                    <FormField
                        id="mailbox-encryption"
                        label="Protezione"
                        error={errors.encryption}
                    >
                        <Select
                            value={data.encryption}
                            onValueChange={(value) => {
                                const chosen = encryptions.find(
                                    (option) => option.value === value,
                                );

                                if (chosen) {
                                    setData((current) => ({
                                        ...current,
                                        encryption: chosen.value,
                                        port: chosen.port,
                                    }));
                                }
                            }}
                        >
                            <SelectTrigger
                                id="mailbox-encryption"
                                className="h-11 w-full data-[size=default]:h-11"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {encryptions.map(({ value, label }) => (
                                    <SelectItem key={value} value={value}>
                                        {label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>
                    <FormField
                        id="mailbox-port"
                        label="Porta"
                        error={errors.port}
                    >
                        <Input
                            id="mailbox-port"
                            inputMode="numeric"
                            autoComplete="off"
                            className="h-11"
                            value={data.port}
                            aria-invalid={errors.port ? true : undefined}
                            onChange={(event) =>
                                setData('port', event.target.value)
                            }
                        />
                    </FormField>
                    <FormField
                        id="mailbox-username"
                        label="Nome utente"
                        hint="Di solito è l’indirizzo della casella."
                        error={errors.username}
                    >
                        <Input
                            id="mailbox-username"
                            autoComplete="off"
                            spellCheck={false}
                            className="h-11"
                            value={data.username}
                            aria-invalid={errors.username ? true : undefined}
                            onChange={(event) =>
                                setData('username', event.target.value)
                            }
                        />
                    </FormField>
                    <FormField
                        id="mailbox-password"
                        label="Password"
                        hint={
                            mailbox.has_password
                                ? 'È salvata, ma non si può rileggere. Lascia vuoto per tenerla.'
                                : 'Si salva cifrata.'
                        }
                        error={errors.password}
                    >
                        <PasswordInput
                            id="mailbox-password"
                            // Il browser non deve proporre la password dell'app.
                            autoComplete="new-password"
                            className="h-11"
                            value={data.password}
                            aria-invalid={errors.password ? true : undefined}
                            onChange={(event) =>
                                setData('password', event.target.value)
                            }
                        />
                    </FormField>
                </div>
                <div className="flex flex-col sm:flex-row">
                    <Button type="submit" size="lg" disabled={processing}>
                        {processing && <Spinner />}
                        Salva la casella
                    </Button>
                </div>
            </form>
            {ready && <TestForm recipient={shopEmail ?? mailbox.from ?? ''} />}
        </SettingsSection>
    );
}

/** Usa i dati salvati, non quelli ancora da salvare. */
function TestForm({ recipient }: { recipient: string }) {
    const { data, setData, errors, processing, submit, clearErrors } = useForm({
        email: recipient,
    });

    const send = (event: FormEvent) => {
        event.preventDefault();
        clearErrors();
        submit(testMailbox(), { preserveScroll: true });
    };

    return (
        <form onSubmit={send} className="border-t pt-5" noValidate>
            <FormField
                id="mailbox-test"
                label="Email di prova"
                hint="Usa i dati salvati."
                error={errors.email}
            >
                <div className="flex flex-col gap-2 sm:flex-row">
                    <Input
                        id="mailbox-test"
                        type="email"
                        inputMode="email"
                        autoComplete="off"
                        className="h-11"
                        value={data.email}
                        aria-invalid={errors.email ? true : undefined}
                        onChange={(event) =>
                            setData('email', event.target.value)
                        }
                    />
                    <Button
                        type="submit"
                        variant="outline"
                        size="lg"
                        disabled={processing}
                    >
                        {processing && <Spinner />}
                        Invia la prova
                    </Button>
                </div>
            </FormField>
        </form>
    );
}
