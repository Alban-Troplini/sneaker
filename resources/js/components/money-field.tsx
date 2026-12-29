import { useId } from 'react';
import { FormField } from '@/components/form-field';
import { Input } from '@/components/ui/input';

type Props = {
    label: string;
    value: string;
    onChange: (value: string) => void;
    hint?: string;
    error?: string;
    autoFocus?: boolean;
};

/** Un importo in euro scritto a mano. Si legge con `inputToCents`. */
export function MoneyField({
    label,
    value,
    onChange,
    hint,
    error,
    autoFocus = false,
}: Props) {
    const id = useId();

    return (
        <FormField id={id} label={label} hint={hint} error={error}>
            <div className="relative">
                <Input
                    id={id}
                    inputMode="decimal"
                    autoComplete="off"
                    autoFocus={autoFocus}
                    placeholder="0,00"
                    className="h-12 pr-10 text-xl font-semibold tabular-nums md:text-xl pointer-coarse:h-12"
                    value={value}
                    aria-invalid={error ? true : undefined}
                    onFocus={(event) => event.target.select()}
                    onChange={(event) => onChange(event.target.value)}
                />
                <span
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-y-0 right-4 flex items-center text-muted-foreground"
                >
                    €
                </span>
            </div>
        </FormField>
    );
}
