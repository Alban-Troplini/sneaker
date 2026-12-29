import { Head, useForm } from '@inertiajs/react';
import { ArrowLeft, Delete } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/pin';
import type { RegisterOption } from '@/types';

type Person = {
    id: number;
    name: string;
};

const MIN_LENGTH = 4;
const MAX_LENGTH = 6;
const digits = ['1', '2', '3', '4', '5', '6', '7', '8', '9'];

type Props = {
    users: Person[];
    registers: RegisterOption[];
    /** La cassa ricordata da questo dispositivo, se c'è. */
    register_id: number | null;
};

export default function Pin({ users, registers, register_id }: Props) {
    const [person, setPerson] = useState<Person | null>(null);
    const [registerId, setRegisterId] = useState(register_id);

    return (
        <>
            <Head title="Entra con il PIN" />

            {users.length > 0 && registers.length > 0 && (
                <RegisterChoice
                    registers={registers}
                    value={registerId}
                    onChange={setRegisterId}
                />
            )}

            {person ? (
                <PinPad
                    key={person.id}
                    person={person}
                    registerId={registerId}
                    onBack={() => setPerson(null)}
                />
            ) : (
                <PeopleList users={users} onSelect={setPerson} />
            )}

            <div className="text-center text-sm">
                <TextLink href={login()}>Entra con email e password</TextLink>
            </div>
        </>
    );
}

/** Quale cassa è questo dispositivo. Si può scegliere anche dopo, in cassa. */
function RegisterChoice({
    registers,
    value,
    onChange,
}: {
    registers: RegisterOption[];
    value: number | null;
    onChange: (id: number) => void;
}) {
    return (
        <div className="grid gap-2">
            <Label id="register">Cassa</Label>
            <div
                role="group"
                aria-labelledby="register"
                className="grid grid-cols-2 gap-2"
            >
                {registers.map(({ id, name }) => (
                    <Button
                        key={id}
                        type="button"
                        variant={id === value ? 'default' : 'outline'}
                        className="h-11 min-w-0"
                        aria-pressed={id === value}
                        onClick={() => onChange(id)}
                    >
                        <span className="truncate">{name}</span>
                    </Button>
                ))}
            </div>
        </div>
    );
}

function PeopleList({
    users,
    onSelect,
}: {
    users: Person[];
    onSelect: (person: Person) => void;
}) {
    if (users.length === 0) {
        return (
            <p className="text-center text-sm text-muted-foreground">
                Nessuno ha ancora un PIN. Lo assegna l'amministratore dalla
                pagina Utenti.
            </p>
        );
    }

    return (
        <ul className="grid gap-2" aria-label="Chi sei?">
            {users.map((user) => (
                <li key={user.id}>
                    <Button
                        variant="outline"
                        className="h-14 w-full justify-start text-base"
                        onClick={() => onSelect(user)}
                    >
                        <span className="truncate">{user.name}</span>
                    </Button>
                </li>
            ))}
        </ul>
    );
}

function PinPad({
    person,
    registerId,
    onBack,
}: {
    person: Person;
    registerId: number | null;
    onBack: () => void;
}) {
    const form = useForm({ user_id: person.id, pin: '' });
    const { pin } = form.data;
    const registerError = (form.errors as Record<string, string>).register_id;

    const setPin = (value: string) => {
        form.clearErrors();
        form.setData('pin', value.replace(/\D/g, '').slice(0, MAX_LENGTH));
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, register_id: registerId }));
        form.submit(store(), { onError: () => form.setData('pin', '') });
    };

    return (
        <form onSubmit={submit} className="grid gap-4">
            <div className="flex items-center gap-2">
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-11"
                    onClick={onBack}
                    aria-label="Cambia persona"
                >
                    <ArrowLeft />
                </Button>
                <span className="truncate font-medium">{person.name}</span>
            </div>

            <div className="grid gap-2">
                <Label htmlFor="pin">PIN</Label>
                <Input
                    id="pin"
                    type="password"
                    inputMode="numeric"
                    autoComplete="off"
                    autoFocus
                    className="h-14 text-center text-2xl tracking-[0.5em] md:text-2xl"
                    value={pin}
                    onChange={(event) => setPin(event.target.value)}
                    aria-invalid={form.errors.pin ? true : undefined}
                />
                <InputError message={form.errors.pin ?? registerError} />
            </div>

            <div className="grid grid-cols-3 gap-2">
                {digits.map((digit) => (
                    <DigitButton
                        key={digit}
                        digit={digit}
                        onPress={() => setPin(pin + digit)}
                    />
                ))}
                <span />
                <DigitButton digit="0" onPress={() => setPin(`${pin}0`)} />
                <Button
                    type="button"
                    variant="ghost"
                    className="h-14"
                    onClick={() => setPin(pin.slice(0, -1))}
                    aria-label="Cancella l'ultima cifra"
                >
                    <Delete className="size-6" />
                </Button>
            </div>

            <Button
                type="submit"
                className="h-14 text-base"
                disabled={form.processing || pin.length < MIN_LENGTH}
            >
                {form.processing && <Spinner />}
                Entra
            </Button>
        </form>
    );
}

function DigitButton({
    digit,
    onPress,
}: {
    digit: string;
    onPress: () => void;
}) {
    return (
        <Button
            type="button"
            variant="outline"
            className="h-14 text-xl"
            onClick={onPress}
        >
            {digit}
        </Button>
    );
}

Pin.layout = {
    title: 'Entra con il PIN',
    description: 'Scegli il tuo nome e digita il PIN',
};
