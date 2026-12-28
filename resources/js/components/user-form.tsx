import type { InertiaFormProps } from '@inertiajs/react';
import { Link } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { FormField } from '@/components/form-field';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { roleLabel } from '@/lib/roles';
import { index } from '@/routes/users';
import type { RoleOption } from '@/types';

export type UserFormData = {
    name: string;
    role_id: string;
    email: string;
    password: string;
    pin: string;
    active: boolean;
};

type Props = {
    form: InertiaFormProps<UserFormData>;
    roles: RoleOption[];
    passwordRules: string;
    submitLabel: string;
    onSubmit: () => void;
    hasPassword?: boolean;
    hasPin?: boolean;
    /** Chi modifica sé stesso non può cambiarsi ruolo né disattivarsi. */
    isSelf?: boolean;
};

export function UserForm({
    form,
    roles,
    passwordRules,
    submitLabel,
    onSubmit,
    hasPassword = false,
    hasPin = false,
    isSelf = false,
}: Props) {
    const { data, setData, errors, processing } = form;
    const isAdmin =
        roles.find((role) => String(role.id) === data.role_id)?.name ===
        'admin';

    const submit = (event: FormEvent) => {
        event.preventDefault();
        onSubmit();
    };

    return (
        <form onSubmit={submit} className="grid max-w-xl gap-6" noValidate>
            <FormField
                id="name"
                label="Nome"
                hint="Come compare nell'accesso con PIN"
                error={errors.name}
            >
                <Input
                    id="name"
                    autoComplete="off"
                    value={data.name}
                    onChange={(event) => setData('name', event.target.value)}
                />
            </FormField>

            <FormField
                id="role_id"
                label="Ruolo"
                hint={isSelf ? 'Non puoi cambiare il tuo ruolo' : undefined}
                error={errors.role_id}
            >
                <Select
                    value={data.role_id}
                    onValueChange={(value) => setData('role_id', value)}
                    disabled={isSelf}
                >
                    <SelectTrigger id="role_id" className="w-full">
                        <SelectValue placeholder="Scegli un ruolo" />
                    </SelectTrigger>
                    <SelectContent>
                        {roles.map((role) => (
                            <SelectItem key={role.id} value={String(role.id)}>
                                {roleLabel(role.name)}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </FormField>

            <FormField
                id="pin"
                label={isAdmin ? 'PIN (facoltativo)' : 'PIN'}
                hint={
                    hasPin
                        ? 'Lascia vuoto per tenere quello attuale'
                        : 'Da 4 a 6 cifre'
                }
                error={errors.pin}
            >
                <PasswordInput
                    id="pin"
                    inputMode="numeric"
                    maxLength={6}
                    autoComplete="off"
                    value={data.pin}
                    onChange={(event) => setData('pin', event.target.value)}
                />
            </FormField>

            <FormField
                id="email"
                label={isAdmin ? 'Email' : 'Email (facoltativa)'}
                hint={
                    isAdmin
                        ? undefined
                        : "Serve solo se l'utente entra anche con la password"
                }
                error={errors.email}
            >
                <Input
                    id="email"
                    type="email"
                    autoComplete="off"
                    value={data.email}
                    onChange={(event) => setData('email', event.target.value)}
                />
            </FormField>

            <FormField
                id="password"
                label={isAdmin ? 'Password' : 'Password (facoltativa)'}
                hint={
                    hasPassword
                        ? 'Lascia vuoto per tenere quella attuale'
                        : undefined
                }
                error={errors.password}
            >
                <PasswordInput
                    id="password"
                    autoComplete="new-password"
                    passwordrules={passwordRules}
                    value={data.password}
                    onChange={(event) =>
                        setData('password', event.target.value)
                    }
                />
            </FormField>

            <div className="grid gap-2">
                <div className="flex min-h-11 items-center gap-3">
                    <Checkbox
                        id="active"
                        checked={data.active}
                        onCheckedChange={(checked) =>
                            setData('active', checked === true)
                        }
                        disabled={isSelf}
                    />
                    <Label htmlFor="active">Può entrare nell'app</Label>
                </div>
                <InputError message={errors.active} />
            </div>

            <div className="flex flex-col gap-2 sm:flex-row">
                <Button type="submit" disabled={processing}>
                    {processing && <Spinner />}
                    {submitLabel}
                </Button>
                <Button variant="secondary" asChild>
                    <Link href={index()}>Annulla</Link>
                </Button>
            </div>
        </form>
    );
}
