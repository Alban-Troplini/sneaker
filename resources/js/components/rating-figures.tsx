import { Badge } from '@/components/ui/badge';
import { formatPercent, formatTenths } from '@/lib/format';
import type { DefectRate, RatingScore } from '@/types';

/** "4,2 (3 su 5)", oppure "Non votato". */
export function Average({ score }: { score: RatingScore }) {
    if (score.criteria === 0) {
        return <span className="text-muted-foreground">Senza criteri</span>;
    }

    if (score.average_tenths === null) {
        return <Badge variant="outline">Non votato</Badge>;
    }

    return (
        <span className="whitespace-nowrap tabular-nums">
            <span className="font-semibold">
                {formatTenths(score.average_tenths)}
            </span>{' '}
            <span className="text-muted-foreground">
                ({score.votes} su {score.criteria})
            </span>
        </span>
    );
}

/** "4% (2 su 50)", con un avviso se i pezzi venduti sono pochi. */
export function Defects({ defects }: { defects: DefectRate }) {
    if (defects.percent_tenths === null) {
        return <span className="text-muted-foreground">Nessuna vendita</span>;
    }

    return (
        <span className="inline-flex flex-wrap items-center justify-end gap-x-2 gap-y-1 tabular-nums">
            <span className="whitespace-nowrap">
                {defects.defective > 0 && defects.percent_tenths === 0
                    ? 'meno di 0,1%'
                    : formatPercent(defects.percent_tenths)}{' '}
                <span className="text-muted-foreground">
                    ({defects.defective} su {defects.sold})
                </span>
            </span>
            {!defects.reliable && (
                <Badge
                    variant="outline"
                    className="border-transparent bg-warning text-warning-foreground"
                >
                    Pochi dati
                </Badge>
            )}
        </span>
    );
}

/** Cosa vuol dire la percentuale, una volta per pagina. */
export function DefectsNote({ reliableFrom }: { reliableFrom: number }) {
    return (
        <p className="text-sm text-muted-foreground">
            Resi per difetto: pezzi tornati con motivo “difetto” su tutti quelli
            venduti da sempre. “Pochi dati” vuol dire meno di {reliableFrom}{' '}
            pezzi venduti: un solo reso cambia molto la percentuale.
        </p>
    );
}
