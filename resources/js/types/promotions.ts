/** I due prezzi di un articolo, uguali se non è in promozione. */
export type PriceQuote = {
    /** Quello da pagare adesso. */
    price_cents: number;
    list_price_cents: number;
    /** Il nome della promozione applicata. */
    promotion: string | null;
};

/** Il prezzo più basso dei 30 giorni prima di una promozione. */
export type LowestPrice = {
    cents: number;
    /** Se era in vendita da meno di 30 giorni: da quando. */
    since: string | null;
};

/** I valori di App\Enums\PromotionType. */
export type PromotionType = 'percentuale' | 'prezzo_fisso';

/** I valori di App\Enums\PromotionStatus. */
export type PromotionStatus = 'non_attiva' | 'futura' | 'in_corso' | 'finita';

export type PromotionSummary = {
    id: number;
    name: string;
    status: PromotionStatus;
    /** Per esempio "−20%" oppure "49,90 €". */
    discount: string;
    starts_at: string;
    ends_at: string;
    /** Fermata a mano prima della fine prevista. */
    stopped: boolean;
    /** Categorie e prodotti, per nome. */
    items: string[];
};

export type PromotionProduct = {
    id: number;
    name: string;
    brand: string;
    base_price_cents: number;
};

/** I valori del modulo; le date sono nell'ora del negozio, senza fuso. */
export type PromotionFields = {
    name: string;
    type: PromotionType;
    /** Percentuale o centesimi, secondo il tipo. */
    value: number;
    starts_at: string;
    ends_at: string;
    active: boolean;
    products: PromotionProduct[];
    category_ids: number[];
};

export type EditedPromotion = PromotionFields & {
    id: number;
    status: PromotionStatus;
    discount: string;
    stopped: boolean;
    user: string;
};

export type PreviewRow = {
    key: string;
    name: string;
    brand: string;
    /** Solo per una variante con un prezzo suo. */
    variant: string | null;
    list_price_cents: number;
    price_cents: number;
    lowest: LowestPrice | null;
    /** Un'altra promozione che nello stesso periodo vince su questa. */
    better: {
        name: string;
        price_cents: number;
        starts_at: string;
        ends_at: string;
    } | null;
    /** Manca per chi non può vedere i costi. */
    below_cost?: boolean;
};

export type PromotionPreview = {
    /** L'inizio è già passato: salvando comincia subito. */
    starts_now: boolean;
    products: number;
    total: number;
    /** Prima gli articoli con un avviso; al massimo 300. */
    rows: PreviewRow[];
    better: number;
    unchanged: number;
    below_cost?: number;
};

/** Uno sconto in corso o già deciso, nella pagina dei prezzi di un prodotto. */
export type ProductPromotion = {
    id: number;
    promotion_id: number;
    name: string;
    variant: string | null;
    running: boolean;
    list_price_cents: number;
    price_cents: number;
    lowest: LowestPrice | null;
    valid_from: string;
    valid_to: string;
};
