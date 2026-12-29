import type { RatingChoice } from '@/types';

/** Gli stessi limiti di App\Support\RatingComparison. */
export const MIN_COMPARED = 2;
export const MAX_COMPARED = 4;

/** Perché i prodotti scelti non si possono confrontare. Il controllo vero è sul server. */
export function comparisonProblem(chosen: RatingChoice[]): string | null {
    const without = chosen.find((product) => product.criteria_from === null);

    if (without) {
        return `${without.name} non ha criteri di rating: aggiungili nella sua categoria.`;
    }

    const [first] = chosen;
    const other = chosen.find(
        (product) => product.criteria_from?.id !== first?.criteria_from?.id,
    );

    return first && other
        ? `Non si possono confrontare: ${first.name} si valuta con i criteri di ${first.criteria_from?.path}, ${other.name} con quelli di ${other.criteria_from?.path}. I voti non dicono la stessa cosa.`
        : null;
}
