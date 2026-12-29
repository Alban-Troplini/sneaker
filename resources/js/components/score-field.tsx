import { useId } from 'react';
import { cn } from '@/lib/utils';

const SCORES = [1, 2, 3, 4, 5];

type Props = {
    label: string;
    value: number | null;
    onChange: (score: number) => void;
};

/**
 * Un voto da 1 a 5. Sono pulsanti di scelta veri: da tastiera si entra con Tab e
 * si cambia con le frecce.
 */
export function ScoreField({ label, value, onChange }: Props) {
    const name = useId();

    return (
        <div
            role="radiogroup"
            aria-label={`Voto per ${label}, da 1 a 5`}
            className="grid max-w-80 flex-1 grid-cols-5 gap-2"
        >
            {SCORES.map((score) => (
                <label
                    key={score}
                    className={cn(
                        'relative flex h-12 cursor-pointer items-center justify-center rounded-md border border-input text-base font-semibold tabular-nums shadow-xs hover:bg-accent',
                        'has-focus-visible:border-ring has-focus-visible:ring-[3px] has-focus-visible:ring-ring',
                        value === score &&
                            'border-primary bg-primary text-primary-foreground hover:bg-primary/90',
                    )}
                >
                    <input
                        type="radio"
                        name={name}
                        value={score}
                        checked={value === score}
                        onChange={() => onChange(score)}
                        className="absolute inset-0 size-full cursor-pointer opacity-0"
                    />
                    {score}
                </label>
            ))}
        </div>
    );
}
