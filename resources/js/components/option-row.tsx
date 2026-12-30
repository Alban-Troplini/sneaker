import { t } from '@/lib/i18n';
import { useId } from 'react';
import type { ReactNode } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { cn } from '@/lib/utils';

type Props = {
    label: string;
    detail?: string;
    icon?: ReactNode;
    checked: boolean;
    disabled?: boolean;
    onChange: (checked: boolean) => void;
};

/** Una scelta sì o no, comoda da toccare: vale tutta la riga. */
export function OptionRow({
    label,
    detail,
    icon,
    checked,
    disabled = false,
    onChange,
}: Props) {
    const id = useId();

    return (
        <label
            htmlFor={id}
            className={cn(
                'flex min-h-14 cursor-pointer items-center gap-3 rounded-lg border px-3 py-2',
                disabled && 'cursor-default bg-muted/50',
            )}
        >
            <Checkbox
                id={id}
                className="size-5"
                checked={checked}
                disabled={disabled}
                onCheckedChange={(value) => onChange(value === true)}
            />
            <span className="min-w-0 flex-1 text-sm">
                <span className="block font-medium">{label}</span>
                {detail && (
                    <span className="block text-xs wrap-anywhere text-muted-foreground">
                        {detail}
                    </span>
                )}
            </span>
            {icon && (
                <span
                    aria-hidden="true"
                    className="text-muted-foreground [&_svg]:size-5"
                >
                    {icon}
                </span>
            )}
        </label>
    );
}

/** Perché l'email non si può scegliere, oppure a chi va. */
export function emailDetail(email: string | null, mailReady: boolean): string {
    if (!mailReady) {
        return t('La casella del negozio non è impostata.');
    }

    return email || t('Manca l’email tra i dati del cliente.');
}
