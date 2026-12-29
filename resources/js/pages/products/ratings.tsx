import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Star, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { ProductLinks } from '@/components/product-links';
import { Average, Defects } from '@/components/rating-figures';
import { ScoreField } from '@/components/score-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatDateTime } from '@/lib/format';
import { edit as editCriteria } from '@/routes/categories/criteria';
import { update } from '@/routes/products/ratings';
import { index } from '@/routes/ratings';
import type {
    CriterionVote,
    DefectRate,
    RatingScore,
    SavedVote,
    UnusedVote,
} from '@/types';

type Props = {
    product: {
        id: number;
        name: string;
        brand: string;
        category: string;
        category_id: number;
    };
    score: RatingScore;
    defects: DefectRate;
    /** La categoria da cui vengono i criteri. */
    criteria_from: string | null;
    criteria: CriterionVote[];
    others: UnusedVote[];
};

type Edit = { score: number | null; note: string };

export default function ProductRatings({
    product,
    score,
    defects,
    criteria_from: criteriaFrom,
    criteria,
    others,
}: Props) {
    return (
        <>
            <Head title={`Rating di ${product.name}`} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={product.name}
                    description={`${product.brand} · ${product.category}`}
                    actions={
                        <ProductLinks
                            productId={product.id}
                            current="ratings"
                        />
                    }
                />

                <dl className="grid max-w-2xl grid-cols-1 gap-3 sm:grid-cols-2">
                    <div className="rounded-xl border bg-card p-4">
                        <dt className="text-sm text-muted-foreground">Media</dt>
                        <dd className="mt-1 text-lg">
                            <Average score={score} />
                        </dd>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <dt className="text-sm text-muted-foreground">
                            Resi per difetto
                        </dt>
                        <dd className="mt-1 text-lg">
                            <Defects defects={defects} />
                        </dd>
                    </div>
                </dl>

                {criteriaFrom !== null ? (
                    <Votes
                        productId={product.id}
                        criteria={criteria}
                        criteriaFrom={criteriaFrom}
                    />
                ) : (
                    <EmptyState
                        icon={Star}
                        title="Questa categoria non ha criteri"
                        description="Aggiungi prima i criteri da valutare, per esempio suola e comfort. Poi torna qui per i voti."
                        action={
                            <Button size="lg" asChild>
                                <Link href={editCriteria(product.category_id)}>
                                    Aggiungi i criteri
                                </Link>
                            </Button>
                        }
                    />
                )}

                {others.length > 0 && <Others votes={others} />}
            </div>
        </>
    );
}

function Votes({
    productId,
    criteria,
    criteriaFrom,
}: {
    productId: number;
    criteria: CriterionVote[];
    criteriaFrom: string;
}) {
    // Solo i voti toccati: gli altri restano quelli del server, anche se intanto
    // li cambia qualcun altro.
    const { data, setData, processing, transform, submit } = useForm<{
        votes: Record<number, Edit>;
    }>({ votes: {} });
    const errors: Record<string, string | undefined> = usePage().props.errors;
    const { votes } = data;
    const changed = criteria.filter(({ id, rating }) => {
        const vote = votes[id];

        return (
            vote !== undefined &&
            (vote.score !== (rating?.score ?? null) ||
                vote.note.trim() !== (rating?.note ?? ''))
        );
    });

    const change = (id: number, vote: Edit) =>
        setData('votes', { ...votes, [id]: vote });

    const save = (event: FormEvent) => {
        event.preventDefault();
        transform(() => ({
            votes: Object.fromEntries(
                changed.map(({ id, rating }) => [
                    id,
                    {
                        score: votes[id]?.score ?? null,
                        note: votes[id]?.note ?? '',
                        seen_score: rating?.score ?? null,
                        seen_note: rating?.note ?? null,
                    },
                ]),
            ),
        }));
        submit(update(productId), {
            preserveScroll: true,
            onSuccess: () => setData('votes', {}),
        });
    };

    return (
        <form
            onSubmit={save}
            className="flex max-w-2xl flex-col gap-4"
            noValidate
        >
            <div className="space-y-1">
                <h2 className="text-lg font-semibold">Voti</h2>
                <p className="text-sm text-muted-foreground">
                    Da 1, scarso, a 5, ottimo. Puoi votarne solo alcuni e
                    completare dopo. Criteri di {criteriaFrom}.
                </p>
            </div>
            {criteria.map((criterion) => {
                const { id, rating } = criterion;
                const vote = votes[id] ?? {
                    score: rating?.score ?? null,
                    note: rating?.note ?? '',
                };

                return (
                    <Criterion
                        key={id}
                        criterion={criterion}
                        vote={vote}
                        error={
                            errors[`votes.${id}`] ??
                            errors[`votes.${id}.score`] ??
                            errors[`votes.${id}.note`]
                        }
                        onChange={(value) => change(id, value)}
                    />
                );
            })}
            <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                <Button
                    type="submit"
                    size="lg"
                    disabled={processing || changed.length === 0}
                >
                    {processing && <Spinner />}
                    Salva i voti
                </Button>
                <p
                    role="status"
                    className="text-center text-sm text-muted-foreground"
                >
                    {changed.length === 1 && '1 voto da salvare'}
                    {changed.length > 1 && `${changed.length} voti da salvare`}
                </p>
            </div>
        </form>
    );
}

function Criterion({
    criterion: { id, name, rating },
    vote,
    error,
    onChange,
}: {
    criterion: CriterionVote;
    vote: Edit;
    error?: string;
    onChange: (vote: Edit) => void;
}) {
    return (
        <section
            aria-label={name}
            className="flex min-w-0 flex-col gap-3 rounded-xl border bg-card p-4"
        >
            <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <h3 className="font-medium wrap-anywhere">{name}</h3>
                {rating && <WrittenBy vote={rating} />}
            </div>
            <div className="flex items-center gap-2">
                <ScoreField
                    label={name}
                    value={vote.score}
                    onChange={(score) => onChange({ ...vote, score })}
                />
                {vote.score !== null && (
                    <Button
                        type="button"
                        variant="ghost"
                        className="size-12 shrink-0"
                        aria-label={`Togli il voto di ${name}`}
                        title="Togli il voto"
                        onClick={() => onChange({ score: null, note: '' })}
                    >
                        <X />
                    </Button>
                )}
            </div>
            {vote.score !== null && (
                <Input
                    aria-label={`Nota su ${name}, facoltativa`}
                    id={`note-${id}`}
                    placeholder="Nota facoltativa"
                    className="h-11"
                    autoComplete="off"
                    maxLength={500}
                    value={vote.note}
                    onChange={(event) =>
                        onChange({ ...vote, note: event.target.value })
                    }
                />
            )}
            <InputError message={error} />
        </section>
    );
}

function WrittenBy({ vote }: { vote: SavedVote }) {
    return (
        <p className="text-xs text-muted-foreground">
            {vote.user}, {formatDateTime(vote.updated_at)}
        </p>
    );
}

function Others({ votes }: { votes: UnusedVote[] }) {
    return (
        <section className="flex max-w-2xl flex-col gap-3">
            <div className="space-y-1">
                <h2 className="text-lg font-semibold">
                    Voti che ora non contano
                </h2>
                <p className="text-sm text-muted-foreground">
                    Restano salvati. Tornano nella media se il criterio si
                    riattiva o se il prodotto torna a usare quei criteri.
                </p>
            </div>
            <ul className="divide-y rounded-xl border bg-card">
                {votes.map((vote) => (
                    <li
                        key={vote.id}
                        className="flex items-center justify-between gap-4 px-4 py-3"
                    >
                        <div className="min-w-0 space-y-1">
                            <p className="font-medium wrap-anywhere">
                                {vote.name}
                            </p>
                            <p className="text-xs wrap-anywhere text-muted-foreground">
                                Criterio di {vote.category}
                                {!vote.active && ', disattivato'}
                            </p>
                            {vote.note && (
                                <p className="text-sm wrap-anywhere">
                                    {vote.note}
                                </p>
                            )}
                            <WrittenBy vote={vote} />
                        </div>
                        <span className="text-lg font-semibold tabular-nums">
                            {vote.score}
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}

ProductRatings.layout = {
    breadcrumbs: [{ title: 'Rating', href: index() }],
};
