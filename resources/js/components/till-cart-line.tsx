import { Minus, Plus } from 'lucide-react';
import { useState } from 'react';
import { Price } from '@/components/price';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatCents } from '@/lib/format';
import type { CartLine } from '@/types';

type Props = {
    line: CartLine;
    onChange: (change: 1 | -1) => void;
    onSetQty: (qty: string) => void;
    onRemove: () => void;
};

/** Una riga del carrello, con gli avvisi che non bloccano la vendita. */
export function TillCartLine({ line, onChange, onSetQty, onRemove }: Props) {
    const name = `${line.name} ${line.color} ${line.size}`;
    /** Ciò che si sta scrivendo; altrove il campo segue il server. */
    const [draft, setDraft] = useState<string | null>(null);

    const save = () => {
        if (
            draft !== null &&
            draft.trim() !== '' &&
            Number(draft) !== line.qty
        ) {
            onSetQty(draft.trim());
        }

        setDraft(null);
    };

    return (
        <li className="flex flex-col gap-2 border-t px-4 py-3">
            <div className="flex items-start gap-3">
                <div className="min-w-0 flex-1">
                    <p className="font-medium wrap-anywhere">{line.name}</p>
                    <p className="text-xs wrap-anywhere text-muted-foreground">
                        {line.brand} · {line.color} · Taglia {line.size}
                    </p>
                    <p className="text-xs text-muted-foreground tabular-nums">
                        <Price price={line} /> al pezzo
                    </p>
                    {line.promotion && (
                        <p className="text-xs font-medium wrap-anywhere text-success-foreground">
                            {line.promotion}
                        </p>
                    )}
                </div>
                <p className="text-right font-semibold tabular-nums">
                    <Price
                        price={{
                            price_cents: line.total_cents,
                            list_price_cents: line.qty * line.list_price_cents,
                        }}
                        stacked
                    />
                </p>
            </div>
            <div className="flex items-center gap-2">
                <Button
                    variant="outline"
                    size="icon"
                    className="size-11"
                    aria-label={`Un pezzo in meno di ${name}`}
                    disabled={line.qty <= 1}
                    onClick={() => onChange(-1)}
                >
                    <Minus />
                </Button>
                <Input
                    inputMode="numeric"
                    autoComplete="off"
                    aria-label={`Pezzi di ${name}`}
                    className="h-11 w-14 px-1 text-center tabular-nums"
                    value={draft ?? line.qty}
                    onFocus={(event) => event.target.select()}
                    onChange={(event) => setDraft(event.target.value)}
                    onBlur={save}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') {
                            event.currentTarget.blur();
                        }
                    }}
                />
                <Button
                    variant="outline"
                    size="icon"
                    className="size-11"
                    aria-label={`Un pezzo in più di ${name}`}
                    disabled={!line.active}
                    onClick={() => onChange(1)}
                >
                    <Plus />
                </Button>
                <Button
                    variant="ghost"
                    className="ml-auto h-11 text-muted-foreground"
                    aria-label={`Elimina ${name}`}
                    onClick={onRemove}
                >
                    Elimina
                </Button>
            </div>
            {!line.active && (
                <Note>
                    Articolo disattivato: puoi venderlo, ma non aggiungere
                    pezzi. La vendita lo segnala.
                </Note>
            )}
            {line.old_price_cents !== null && (
                <Note>
                    Prezzo cambiato dopo la sospensione: era{' '}
                    {formatCents(line.old_price_cents)}, ora{' '}
                    {formatCents(line.price_cents)}
                    {line.promotion && ` con ${line.promotion}`}.
                </Note>
            )}
            {line.qty > line.in_shop && (
                <Note>
                    In negozio{' '}
                    {line.in_shop === 1
                        ? 'ne risulta 1'
                        : `ne risultano ${Math.max(0, line.in_shop)}`}
                    . Puoi continuare.
                </Note>
            )}
        </li>
    );
}

function Note({ children }: { children: React.ReactNode }) {
    return (
        <p className="rounded-md bg-warning px-2 py-1 text-xs text-warning-foreground">
            {children}
        </p>
    );
}
