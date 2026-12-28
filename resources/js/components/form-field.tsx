import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';

type Props = {
    /** Deve coincidere con l'id del campo contenuto. */
    id: string;
    label: string;
    hint?: string;
    error?: string;
    children: ReactNode;
};

export function FormField({ id, label, hint, error, children }: Props) {
    return (
        <div className="grid grid-cols-1 gap-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && !error && (
                <p className="text-sm text-muted-foreground">{hint}</p>
            )}
            <InputError message={error} />
        </div>
    );
}
