/** La media in decimi: 42 vale 4,2. È vuota se non c'è nessun voto. */
export type RatingScore = {
    average_tenths: number | null;
    votes: number;
    criteria: number;
};

/** I pezzi resi per difetto su quelli venduti; la percentuale è in decimi. */
export type DefectRate = {
    percent_tenths: number | null;
    sold: number;
    defective: number;
    /** Falso se i pezzi venduti sono pochi. */
    reliable: boolean;
};

/** Un prodotto da confrontare e la categoria da cui vengono i suoi criteri. */
export type RatingChoice = {
    id: number;
    name: string;
    criteria_from: { id: number; path: string } | null;
};

export type RatedProduct = RatingChoice & {
    brand: string;
    category: string;
    category_id: number;
    active: boolean;
    photo_url: string | null;
    score: RatingScore;
    defects: DefectRate;
};

export type SavedVote = {
    score: number;
    note: string | null;
    user: string;
    updated_at: string;
};

export type CriterionVote = {
    id: number;
    name: string;
    rating: SavedVote | null;
};

/** Un voto salvato che adesso non entra nella media. */
export type UnusedVote = SavedVote & {
    id: number;
    name: string;
    category: string;
    active: boolean;
};

export type EditedCriterion = {
    id: number;
    name: string;
    active: boolean;
    /** Quanti prodotti hanno un voto: con almeno uno non si elimina. */
    votes: number;
};

/** Costo medio in euro senza IVA e margine sul prezzo di adesso; vuoti se il costo non si conosce. */
export type ProductMargin = {
    average_cost: string | null;
    margin_cents: number | null;
    margin_tenths: number | null;
    /** Le taglie di cui si conosce il costo, su quante sono. */
    known: number;
    variants: number;
};

export type ComparedProduct = {
    id: number;
    name: string;
    brand: string;
    category: string;
    active: boolean;
    photo_url: string | null;
    price: {
        price_cents: number;
        list_price_cents: number;
        promotion: string | null;
        /** Il prezzo più alto, se le taglie hanno prezzi diversi. */
        up_to_cents: number | null;
    };
    score: RatingScore;
    defects: DefectRate;
    /** Manca per chi non può vedere i costi. */
    margin?: ProductMargin;
};

export type ComparedCriterion = {
    id: number;
    name: string;
    /** Per id del prodotto; vuoto se non è votato. */
    scores: Record<number, number | null>;
    /** I prodotti con il voto più alto. */
    best: number[];
};
