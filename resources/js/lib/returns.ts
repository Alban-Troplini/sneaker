import { t } from '@/lib/i18n';
import type { PaymentMethod, ReturnCondition, ReturnReason } from '@/types';

export const returnReasons: Record<ReturnReason, string> = {
    taglia: t('Taglia'),
    ripensamento: t('Ripensamento'),
    difetto: t('Difetto'),
};

export const returnConditions: Record<ReturnCondition, string> = {
    vendibile: t('Vendibile'),
    difettoso: t('Difettoso'),
};

/**
 * Come dividere un rimborso tra i metodi con cui aveva pagato il cliente:
 * prima la carta, fin dove basta, e il resto in contanti. `min` e `max` dicono
 * di quanto si può cambiare la parte su carta.
 */
export function proposeRefund(
    cents: number,
    refundable: Record<PaymentMethod, number>,
): { card: number; min: number; max: number } {
    const max = Math.min(cents, refundable.carta);

    return { card: max, min: Math.max(0, cents - refundable.contanti), max };
}
