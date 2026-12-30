import { t } from '@/lib/i18n';
import { Minus, Plus } from 'lucide-react';
import { Price } from '@/components/price';
import { Button } from '@/components/ui/button';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { VariantName } from '@/components/variant-name';
import { returnConditions, returnReasons } from '@/lib/returns';
import { cn } from '@/lib/utils';
import type {
    ReturnableLine,
    ReturnableSale,
    ReturnCondition,
    ReturnReason,
} from '@/types';

/** I pezzi che tornano per lo stesso motivo e nella stessa condizione. */
export type ReturnRow = {
    key: number;
    line_id: number;
    qty: number;
    reason: ReturnReason | null;
    condition: ReturnCondition | null;
};

const choice = cn(
    'h-11 flex-auto px-2 data-[state=on]:bg-primary data-[state=on]:text-primary-foreground',
);

type Props = {
    line: ReturnableLine;
    rows: ReturnRow[];
    terms: ReturnableSale['terms'];
    onAdd: () => void;
    onChange: (key: number, change: Partial<ReturnRow>) => void;
    onRemove: (key: number) => void;
};

/** Un articolo venduto: quanti pezzi tornano, perché e come sono. */
export function ReturnLineEditor({
    line,
    rows,
    terms,
    onAdd,
    onChange,
    onRemove,
}: Props) {
    const chosen = rows.reduce((sum, { qty }) => sum + qty, 0);
    const left = line.remaining - chosen;
    const allowed = (reason: ReturnReason) =>
        reason === 'difetto' ? terms.warranty_open : terms.open;

    return (
        <li className="flex flex-col gap-3 border-t p-4 first:border-t-0">
            <div className="flex items-start justify-between gap-3">
                <VariantName variant={line} withSize />
                <p className="shrink-0 text-right text-sm">
                    <span className="block font-semibold tabular-nums">
                        <Price
                            price={{
                                price_cents: line.unit_price_cents,
                                list_price_cents: line.list_price_cents,
                            }}
                        />
                    </span>
                    <span className="block text-xs text-muted-foreground">
                        {t('al pezzo')}
                    </span>
                </p>
            </div>
            <dl className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                <Count label={t('Venduti')} value={line.qty} />
                <Count label={t('Già resi')} value={line.returned} />
                <Count label={t('Da rendere')} value={line.remaining} />
            </dl>
            {rows.map((row) => (
                <div
                    key={row.key}
                    role="group"
                    aria-label={t('Reso di :name :color :size', {
                        name: line.name,
                        color: line.color,
                        size: line.size,
                    })}
                    className="grid gap-3 rounded-lg border bg-muted/40 p-3"
                >
                    <div className="flex items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            className="size-11"
                            aria-label={t('Un pezzo in meno')}
                            disabled={row.qty <= 1}
                            onClick={() =>
                                onChange(row.key, { qty: row.qty - 1 })
                            }
                        >
                            <Minus />
                        </Button>
                        <span
                            className="min-w-10 text-center text-lg font-semibold tabular-nums"
                            aria-live="polite"
                        >
                            {row.qty}
                        </span>
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            className="size-11"
                            aria-label={t('Un pezzo in più')}
                            disabled={left <= 0}
                            onClick={() =>
                                onChange(row.key, { qty: row.qty + 1 })
                            }
                        >
                            <Plus />
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            className="ml-auto h-11 text-muted-foreground"
                            onClick={() => onRemove(row.key)}
                        >
                            {t('Togli')}
                        </Button>
                    </div>
                    <Choice
                        label={t('Motivo')}
                        value={row.reason}
                        options={returnReasons}
                        allowed={allowed}
                        onChange={(reason) => onChange(row.key, { reason })}
                    />
                    <Choice
                        label={t('Condizione')}
                        value={row.condition}
                        options={returnConditions}
                        onChange={(condition) =>
                            onChange(row.key, { condition })
                        }
                    />
                </div>
            ))}
            {left > 0 && terms.warranty_open && (
                <Button
                    type="button"
                    variant="outline"
                    className="h-11 sm:self-start"
                    aria-label={t('Rendi :name :color :size', {
                        name: line.name,
                        color: line.color,
                        size: line.size,
                    })}
                    onClick={onAdd}
                >
                    {rows.length === 0
                        ? t('Rendi')
                        : t('Rendi altri per un motivo diverso')}
                </Button>
            )}
        </li>
    );
}

function Count({ label, value }: { label: string; value: number }) {
    return (
        <div className="flex gap-1">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-semibold tabular-nums">{value}</dd>
        </div>
    );
}

type ChoiceProps<Value extends string> = {
    label: string;
    value: Value | null;
    options: Record<Value, string>;
    allowed?: (value: Value) => boolean;
    onChange: (value: Value) => void;
};

function Choice<Value extends string>({
    label,
    value,
    options,
    allowed = () => true,
    onChange,
}: ChoiceProps<Value>) {
    const entries = Object.entries(options) as [Value, string][];

    return (
        <div className="grid gap-1.5">
            <p className="text-sm font-medium">{label}</p>
            <ToggleGroup
                type="single"
                variant="outline"
                aria-label={label}
                className="flex w-full bg-background"
                value={value ?? ''}
                onValueChange={(next) => {
                    if (next !== '') {
                        onChange(next as Value);
                    }
                }}
            >
                {entries.map(([option, name]) => (
                    <ToggleGroupItem
                        key={option}
                        value={option}
                        className={choice}
                        disabled={!allowed(option)}
                    >
                        {name}
                    </ToggleGroupItem>
                ))}
            </ToggleGroup>
        </div>
    );
}
