import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, X } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { index } from '@/routes/categories';
import { edit, update } from '@/routes/categories/criteria';
import { index as ratingsIndex } from '@/routes/ratings';
import type { EditedCriterion } from '@/types';

type Place = { id: number; path: string };

type Props = {
    category: Place;
    criteria: EditedCriterion[];
    /** I criteri della categoria che la contiene, se ce ne sono. */
    inherited: (Place & { criteria: string[]; voted_products: number }) | null;
    /** Le sottocategorie che usano gli stessi criteri di questa. */
    followers: string[];
    top: Place | null;
    proposals: { name: string; criteria: string[] }[];
};

type Row = {
    /** Serve solo a React, per non scambiare i campi quando si spostano le righe. */
    key: string;
    id: number | null;
    name: string;
    active: boolean;
    votes: number;
};

export default function CategoryCriteria(props: Props) {
    const { category, criteria } = props;

    return (
        <>
            <Head title={`Criteri di ${category.path}`} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Criteri di rating"
                    description={category.path}
                    actions={
                        <Button size="lg" variant="outline" asChild>
                            <Link href={ratingsIndex()}>Vai al rating</Link>
                        </Button>
                    }
                />
                {/* La chiave fa ripartire i campi dai dati appena salvati. */}
                <Fields key={JSON.stringify(criteria)} {...props} />
            </div>
        </>
    );
}

function Fields({
    category,
    criteria,
    inherited,
    followers,
    top,
    proposals,
}: Props) {
    const { data, setData, errors, processing, isDirty, submit } = useForm<{
        criteria: Row[];
        known: number[];
    }>({
        criteria: criteria.map((criterion) => ({
            key: `saved-${criterion.id}`,
            ...criterion,
        })),
        known: criteria.map(({ id }) => id),
    });
    // Gli errori arrivano con la posizione della riga: "criteria.0.name".
    const messages: Record<string, string | undefined> = errors;
    const rows = data.criteria;
    const hasActive = rows.some(({ active }) => active);

    const setRows = (value: Row[]) => setData('criteria', value);

    const change = (position: number, changes: Partial<Row>) =>
        setRows(
            rows.map((row, at) =>
                at === position ? { ...row, ...changes } : row,
            ),
        );

    const move = (position: number, by: number) => {
        const moved = [...rows];
        const [row] = moved.splice(position, 1);

        if (row) {
            moved.splice(position + by, 0, row);
            setRows(moved);
        }
    };

    const add = (names: string[]) => {
        const next = Math.max(
            0,
            ...rows.map(({ id, key }) =>
                id === null ? Number(key.replace('new-', '')) : 0,
            ),
        );
        setRows([
            ...rows,
            ...names.map((name, at) => ({
                key: `new-${next + at + 1}`,
                id: null,
                name,
                active: true,
                votes: 0,
            })),
        ]);
    };

    const save = (event: FormEvent) => {
        event.preventDefault();
        submit(update(category.id), { preserveScroll: true });
    };

    return (
        <form
            onSubmit={save}
            className="flex max-w-2xl flex-col gap-4"
            noValidate
        >
            {!hasActive && (
                <div className="space-y-2 rounded-xl border bg-muted/50 p-4 text-sm">
                    {inherited ? (
                        <>
                            <p className="font-medium wrap-anywhere">
                                Valgono i criteri di {inherited.path}:{' '}
                                {inherited.criteria.join(', ')}.
                            </p>
                            <p className="text-muted-foreground">
                                Con almeno un criterio attivo qui sotto, questa
                                categoria usa solo i suoi: i due elenchi non si
                                sommano.
                            </p>
                            <LinkTo place={inherited}>
                                Modifica quelli di {inherited.path}
                            </LinkTo>
                        </>
                    ) : (
                        <>
                            <p className="font-medium">
                                Questa categoria non ha ancora criteri.
                            </p>
                            {top && (
                                <>
                                    <p className="text-muted-foreground">
                                        Aggiungendoli in {top.path} valgono per
                                        tutte le sue sottocategorie. Qui servono
                                        solo se questa va valutata in modo
                                        diverso.
                                    </p>
                                    <LinkTo place={top}>
                                        Vai ai criteri di {top.path}
                                    </LinkTo>
                                </>
                            )}
                        </>
                    )}
                </div>
            )}

            {hasActive && inherited && inherited.voted_products > 0 && (
                <p
                    role="status"
                    className="rounded-xl bg-warning p-4 text-sm text-warning-foreground"
                >
                    {inherited.voted_products === 1
                        ? '1 prodotto ha già dei voti'
                        : `${inherited.voted_products} prodotti hanno già dei voti`}{' '}
                    con i criteri di {inherited.path}. Se salvi, quei voti
                    restano ma non contano più: vanno ridati con i criteri
                    nuovi.
                </p>
            )}

            {rows.length === 0 && (
                <div className="flex flex-col gap-2">
                    <p className="text-sm text-muted-foreground">
                        Parti da un elenco pronto, poi cambialo come vuoi:
                    </p>
                    {proposals.map((proposal) => (
                        <Button
                            key={proposal.name}
                            type="button"
                            variant="outline"
                            className="h-auto min-h-14 flex-col items-start gap-0.5 px-4 py-2 text-left whitespace-normal"
                            onClick={() => add(proposal.criteria)}
                        >
                            <span>{proposal.name}</span>
                            <span className="text-xs font-normal text-muted-foreground">
                                {proposal.criteria.join(', ')}
                            </span>
                        </Button>
                    ))}
                </div>
            )}

            {rows.length > 0 && (
                <ol className="flex flex-col gap-3">
                    {rows.map((row, position) => (
                        <li
                            key={row.key}
                            className="flex flex-col gap-2 rounded-xl border bg-card p-3"
                        >
                            <Input
                                aria-label={`Nome del criterio ${position + 1}`}
                                aria-invalid={
                                    messages[`criteria.${position}.name`] !==
                                    undefined
                                }
                                className="h-11"
                                autoComplete="off"
                                maxLength={60}
                                value={row.name}
                                onChange={(event) =>
                                    change(position, {
                                        name: event.target.value,
                                    })
                                }
                            />
                            <InputError
                                message={messages[`criteria.${position}.name`]}
                            />
                            <div className="flex flex-wrap items-center gap-1">
                                <label className="mr-auto flex min-h-11 cursor-pointer items-center gap-2 pr-2 text-sm">
                                    <Checkbox
                                        className="size-5"
                                        checked={row.active}
                                        onCheckedChange={(value) =>
                                            change(position, {
                                                active: value === true,
                                            })
                                        }
                                    />
                                    Attivo
                                    {row.votes > 0 && (
                                        <span className="text-muted-foreground">
                                            ·{' '}
                                            {row.votes === 1
                                                ? '1 voto'
                                                : `${row.votes} voti`}
                                        </span>
                                    )}
                                </label>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    className="size-11"
                                    aria-label={`Sposta su ${row.name}`}
                                    disabled={position === 0}
                                    onClick={() => move(position, -1)}
                                >
                                    <ArrowUp />
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    className="size-11"
                                    aria-label={`Sposta giù ${row.name}`}
                                    disabled={position === rows.length - 1}
                                    onClick={() => move(position, 1)}
                                >
                                    <ArrowDown />
                                </Button>
                                {row.votes === 0 && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        className="size-11"
                                        aria-label={`Elimina ${row.name || 'il criterio'}`}
                                        onClick={() =>
                                            setRows(
                                                rows.filter(
                                                    (_, at) => at !== position,
                                                ),
                                            )
                                        }
                                    >
                                        <X />
                                    </Button>
                                )}
                            </div>
                        </li>
                    ))}
                </ol>
            )}

            <InputError message={messages.criteria} />
            <Button
                type="button"
                variant="outline"
                size="lg"
                className="sm:self-start"
                onClick={() => add([''])}
            >
                <Plus />
                Aggiungi criterio
            </Button>

            {rows.some(({ votes }) => votes > 0) && (
                <p className="text-sm text-muted-foreground">
                    Un criterio con dei voti non si elimina: disattivandolo esce
                    dalla media e i voti restano salvati. Cambiando il nome, i
                    voti già dati restano sotto il nome nuovo.
                </p>
            )}
            {hasActive && followers.length > 0 && (
                <p className="text-sm wrap-anywhere text-muted-foreground">
                    Valgono anche per: {followers.join(', ')}.
                </p>
            )}

            <div className="flex flex-col gap-2 sm:flex-row">
                <Button
                    type="submit"
                    size="lg"
                    disabled={processing || !isDirty}
                >
                    {processing && <Spinner />}
                    Salva i criteri
                </Button>
                <Button size="lg" variant="secondary" asChild>
                    <Link href={index()}>Torna alle categorie</Link>
                </Button>
            </div>
        </form>
    );
}

function LinkTo({
    place,
    children,
}: {
    place: Place;
    children: React.ReactNode;
}) {
    return (
        <Button
            variant="outline"
            className="h-auto min-h-11 text-left whitespace-normal"
            asChild
        >
            <Link href={edit(place.id)}>{children}</Link>
        </Button>
    );
}

CategoryCriteria.layout = {
    breadcrumbs: [{ title: 'Categorie', href: index() }],
};
