import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type Bar = {
    key: string;
    label: string;
    value: number;
    /** Il valore scritto: la barra da sola non basta mai. */
    text: string;
    detail?: ReactNode;
};

/**
 * Un grafico a barre orizzontali, una riga per valore: su telefono c'è posto per
 * l'etichetta e per il numero. Un valore negativo ha il segno meno e la barra
 * vuota.
 */
export function BarList({ bars, label }: { bars: Bar[]; label: string }) {
    const max = Math.max(...bars.map(({ value }) => Math.abs(value)), 1);

    return (
        <ul
            aria-label={label}
            className="grid grid-cols-[auto_1fr_auto] items-center gap-x-3 gap-y-2 rounded-xl border bg-card p-4 text-sm"
        >
            {bars.map(({ key, label, value, text, detail }) => (
                <li
                    key={key}
                    className="col-span-3 grid grid-cols-subgrid items-center"
                >
                    <span className="whitespace-nowrap text-muted-foreground tabular-nums">
                        {label}
                    </span>
                    <span aria-hidden="true" className="h-4 min-w-0">
                        <span
                            className={cn(
                                'block h-full min-w-px rounded-sm',
                                value < 0
                                    ? 'border-2 border-destructive-foreground'
                                    : 'bg-primary',
                                value === 0 && 'bg-border',
                            )}
                            style={{
                                width: `${(Math.abs(value) / max) * 100}%`,
                            }}
                        />
                    </span>
                    <span className="text-right tabular-nums">
                        <span className="font-medium whitespace-nowrap">
                            {text}
                        </span>
                        {detail && (
                            <span className="block text-xs text-muted-foreground">
                                {detail}
                            </span>
                        )}
                    </span>
                </li>
            ))}
        </ul>
    );
}
