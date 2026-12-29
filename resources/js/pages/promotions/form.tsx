import { Head, Link, router, useForm } from '@inertiajs/react';
import { Copy, X } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { FormActions } from '@/components/form-actions';
import { FormField } from '@/components/form-field';
import InputError from '@/components/input-error';
import { OptionRow } from '@/components/option-row';
import { PageHeader } from '@/components/page-header';
import { ProductPicker } from '@/components/product-picker';
import { PromotionPreview } from '@/components/promotion-preview';
import { PromotionStatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { Warning } from '@/components/warning';
import { centsToInput, formatCents, formatDateTime } from '@/lib/format';
import { requestJson } from '@/lib/http';
import {
    create,
    destroy,
    end,
    index,
    preview as previewRoute,
    products as productsRoute,
    stop,
    store,
    update,
} from '@/routes/promotions';
import type {
    CategoryOption,
    EditedPromotion,
    PromotionFields,
    PromotionPreview as Preview,
    PromotionProduct,
    PromotionType,
} from '@/types';

type Props = {
    promotion: EditedPromotion | null;
    /** Una promozione da cui partire: le date si riscrivono. */
    copy: PromotionFields | null;
    categories: CategoryOption[];
};

export default function PromotionForm({ promotion, copy, categories }: Props) {
    const used =
        promotion?.status === 'in_corso' || promotion?.status === 'finita';
    const title = promotion?.name ?? 'Nuova promozione';

    return (
        <>
            <Head title={title} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description={
                        promotion ? `Creata da ${promotion.user}.` : undefined
                    }
                    actions={
                        promotion && (
                            <Button asChild variant="outline" className="h-11">
                                <Link
                                    href={create({
                                        query: { copia: promotion.id },
                                    })}
                                >
                                    <Copy />
                                    Copia in una nuova
                                </Link>
                            </Button>
                        )
                    }
                />
                {promotion && used ? (
                    <UsedPromotion
                        // Dopo aver spostato la fine il campo riparte dal valore salvato.
                        key={promotion.ends_at}
                        promotion={promotion}
                        categories={categories}
                    />
                ) : (
                    <Fields
                        promotion={promotion}
                        start={promotion ?? copy}
                        categories={categories}
                    />
                )}
            </div>
        </>
    );
}

const choice =
    'h-11 data-[state=on]:bg-primary data-[state=on]:text-primary-foreground';

function Fields({
    promotion,
    start,
    categories,
}: {
    promotion: EditedPromotion | null;
    start: PromotionFields | null;
    categories: CategoryOption[];
}) {
    const [products, setProducts] = useState<PromotionProduct[]>(
        start?.products ?? [],
    );
    const [categoryIds, setCategoryIds] = useState<number[]>(
        start?.category_ids ?? [],
    );
    const { data, setData, processing, submit, transform } = useForm({
        name: promotion?.name ?? '',
        type: start?.type ?? ('percentuale' as PromotionType),
        percent: start?.type === 'percentuale' ? String(start.value) : '',
        price: start?.type === 'prezzo_fisso' ? centsToInput(start.value) : '',
        starts_at: promotion?.starts_at ?? '',
        ends_at: promotion?.ends_at ?? '',
        active: promotion?.active ?? true,
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [problem, setProblem] = useState<string | null>(null);
    const [checking, setChecking] = useState(false);
    const [preview, setPreview] = useState<{
        of: string;
        result: Preview;
    } | null>(null);

    const payload = {
        name: data.name,
        type: data.type,
        value: data.type === 'percentuale' ? data.percent : data.price,
        starts_at: data.starts_at,
        ends_at: data.ends_at,
        active: data.active,
        product_ids: products.map(({ id }) => id),
        category_ids: categoryIds,
    };
    const key = JSON.stringify(payload);
    /** Vale solo per ciò che è scritto adesso: cambiando qualcosa si rifà. */
    const current = preview?.of === key ? preview.result : null;

    const check = async () => {
        setChecking(true);
        setProblem(null);
        const answer = await requestJson<Preview>(
            previewRoute(),
            { ...payload, promotion_id: promotion?.id ?? null },
            'Anteprima non riuscita: controlla la connessione e riprova.',
        );
        setChecking(false);

        if (answer.ok) {
            setErrors({});
            setPreview({ of: key, result: answer.data });

            return;
        }

        if ([401, 419].includes(answer.status)) {
            window.location.reload();
        }

        setErrors(answer.errors);
        setProblem(
            Object.keys(answer.errors).length > 0
                ? 'Controlla i campi segnati.'
                : answer.message,
        );
    };

    const save = (event: FormEvent) => {
        event.preventDefault();

        // Prima di salvare si vede sempre cosa cambia.
        if (!current) {
            void check();

            return;
        }

        transform(() => payload);
        submit(promotion ? update(promotion.id) : store(), {
            onError: (wrong) => {
                setErrors(wrong);
                setPreview(null);
                setProblem('Controlla i campi segnati.');
            },
        });
    };

    const itemsError =
        errors.items ??
        Object.entries(errors).find(([name]) =>
            /^(product|category)_ids/.test(name),
        )?.[1];
    const left = categories.filter(({ id }) => !categoryIds.includes(id));

    return (
        <form
            onSubmit={save}
            className="flex flex-col gap-6 [&_input]:h-11"
            noValidate
        >
            <div className="grid max-w-xl gap-6">
                <FormField
                    id="name"
                    label="Nome"
                    hint="Lo leggono i venditori in cassa e i clienti sulla ricevuta, per esempio Saldi invernali."
                    error={errors.name}
                >
                    <Input
                        id="name"
                        autoComplete="off"
                        maxLength={60}
                        value={data.name}
                        onChange={(event) =>
                            setData('name', event.target.value)
                        }
                    />
                </FormField>
                <div className="grid gap-2">
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        aria-label="Tipo di sconto"
                        className="grid grid-cols-2"
                        value={data.type}
                        onValueChange={(value) => {
                            if (value !== '') {
                                setData('type', value as PromotionType);
                            }
                        }}
                    >
                        <ToggleGroupItem value="percentuale" className={choice}>
                            Percentuale
                        </ToggleGroupItem>
                        <ToggleGroupItem
                            value="prezzo_fisso"
                            className={choice}
                        >
                            Prezzo fisso
                        </ToggleGroupItem>
                    </ToggleGroup>
                    <InputError message={errors.type} />
                </div>
                {data.type === 'percentuale' ? (
                    <FormField
                        id="percent"
                        label="Sconto in percentuale"
                        hint="Un numero intero da 1 a 99."
                        error={errors.value}
                    >
                        <Input
                            id="percent"
                            inputMode="numeric"
                            autoComplete="off"
                            className="max-w-32"
                            value={data.percent}
                            onChange={(event) =>
                                setData('percent', event.target.value)
                            }
                        />
                    </FormField>
                ) : (
                    <FormField
                        id="price"
                        label="Prezzo in promozione, in euro"
                        hint="IVA inclusa. Chi costa già meno resta al suo prezzo."
                        error={errors.value}
                    >
                        <Input
                            id="price"
                            inputMode="decimal"
                            autoComplete="off"
                            className="max-w-40"
                            value={data.price}
                            onChange={(event) =>
                                setData('price', event.target.value)
                            }
                        />
                    </FormField>
                )}
                <div className="grid items-start gap-6 sm:grid-cols-2">
                    <FormField
                        id="starts_at"
                        label="Comincia"
                        hint="Se l’ora è già passata, comincia subito."
                        error={errors.starts_at}
                    >
                        <Input
                            id="starts_at"
                            type="datetime-local"
                            value={data.starts_at}
                            onChange={(event) =>
                                setData('starts_at', event.target.value)
                            }
                        />
                    </FormField>
                    <EndField
                        value={data.ends_at}
                        error={errors.ends_at}
                        onChange={(value) => setData('ends_at', value)}
                    />
                </div>
                <OptionRow
                    label="Attiva"
                    detail="Senza la spunta resta salvata, ma non comincia."
                    checked={data.active}
                    onChange={(active) => setData('active', active)}
                />
            </div>

            <section className="grid max-w-xl gap-4">
                <h2 className="text-lg font-semibold">Articoli</h2>
                <InputError message={itemsError} />
                {categories.length > 0 && (
                    <FormField
                        id="category"
                        label="Aggiungi una categoria"
                        hint="Comprende le sue sottocategorie e i prodotti che ci metterai."
                    >
                        <Select
                            // Dopo ogni scelta il menu torna vuoto.
                            key={categoryIds.length}
                            onValueChange={(value) =>
                                setCategoryIds([...categoryIds, Number(value)])
                            }
                        >
                            <SelectTrigger
                                id="category"
                                className="h-11! w-full"
                                disabled={left.length === 0}
                            >
                                <SelectValue placeholder="Scegli una categoria" />
                            </SelectTrigger>
                            <SelectContent>
                                {left.map(({ id, path }) => (
                                    <SelectItem
                                        key={id}
                                        value={String(id)}
                                        className="min-h-11"
                                    >
                                        {path}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>
                )}
                {categoryIds.length > 0 && (
                    <Chosen label="Categorie scelte">
                        {categoryIds.map((id) => (
                            <ChosenRow
                                key={id}
                                name={pathOf(categories, id)}
                                onRemove={() =>
                                    setCategoryIds(
                                        categoryIds.filter(
                                            (other) => other !== id,
                                        ),
                                    )
                                }
                            />
                        ))}
                    </Chosen>
                )}
                {products.length > 0 && (
                    <Chosen label="Prodotti scelti">
                        {products.map((product) => (
                            <ChosenRow
                                key={product.id}
                                name={product.name}
                                detail={`${product.brand} · ${formatCents(product.base_price_cents)}`}
                                onRemove={() =>
                                    setProducts(
                                        products.filter(
                                            ({ id }) => id !== product.id,
                                        ),
                                    )
                                }
                            />
                        ))}
                    </Chosen>
                )}
                <div className="[&_button]:min-h-11 [&_button]:min-w-11">
                    <ProductPicker<PromotionProduct>
                        url={productsRoute.url}
                        onSelect={(product) =>
                            setProducts((chosen) =>
                                chosen.some(({ id }) => id === product.id)
                                    ? chosen
                                    : [...chosen, product],
                            )
                        }
                        selectedIds={products.map(({ id }) => id)}
                        emptyText="Nessun prodotto attivo."
                        aside={(product) =>
                            formatCents(product.base_price_cents)
                        }
                    />
                </div>
            </section>

            <section
                aria-live="polite"
                className="flex flex-col gap-4 border-t pt-6"
            >
                <h2 className="text-lg font-semibold">Anteprima</h2>
                {problem && <Warning title={problem} />}
                {current ? (
                    <PromotionPreview key={key} preview={current} />
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Prima di salvare controlla i prezzi articolo per
                        articolo.
                    </p>
                )}
                {!current && (
                    <Button
                        type="button"
                        className="h-11 self-start"
                        disabled={checking}
                        onClick={() => void check()}
                    >
                        {checking && <Spinner />}
                        Vedi l’anteprima
                    </Button>
                )}
            </section>
            <div className="[&_a]:h-11 [&_button]:h-11">
                {current ? (
                    <FormActions
                        submitLabel={
                            promotion ? 'Salva promozione' : 'Crea promozione'
                        }
                        processing={processing}
                        cancelHref={index()}
                        deletion={deletionOf(promotion)}
                    />
                ) : (
                    <div className="flex flex-col gap-2 sm:flex-row">
                        <Button variant="secondary" asChild>
                            <Link href={index()}>Annulla</Link>
                        </Button>
                        {promotion && <DeleteButton promotion={promotion} />}
                    </div>
                )}
            </div>
        </form>
    );
}

function deletionOf(promotion: EditedPromotion | null) {
    return promotion
        ? {
              url: destroy.url(promotion.id),
              title: `Eliminare ${promotion.name}?`,
          }
        : undefined;
}

function DeleteButton({ promotion }: { promotion: EditedPromotion }) {
    return (
        <ConfirmDialog
            trigger={
                <Button type="button" variant="outline" className="sm:ml-auto">
                    Elimina
                </Button>
            }
            title={`Eliminare ${promotion.name}?`}
            description="Non è ancora cominciata: non ha cambiato nessun prezzo."
            confirmLabel="Elimina"
            destructive
            onConfirm={() => router.delete(destroy.url(promotion.id))}
        />
    );
}

function EndField({
    value,
    error,
    onChange,
}: {
    value: string;
    error?: string;
    onChange: (value: string) => void;
}) {
    return (
        <FormField
            id="ends_at"
            label="Finisce"
            hint="Da quest’ora vale di nuovo il prezzo pieno. Per tutto il giorno 31 scrivi il giorno dopo alle 00:00."
            error={error}
        >
            <Input
                id="ends_at"
                type="datetime-local"
                value={value}
                onChange={(event) => onChange(event.target.value)}
            />
        </FormField>
    );
}

function Chosen({ label, children }: { label: string; children: ReactNode }) {
    return (
        <ul aria-label={label} className="divide-y rounded-xl border bg-card">
            {children}
        </ul>
    );
}

function ChosenRow({
    name,
    detail,
    onRemove,
}: {
    name: string;
    detail?: string;
    onRemove?: () => void;
}) {
    return (
        <li className="flex min-h-11 items-center gap-3 py-1 pr-1 pl-4 text-sm">
            <span className="min-w-0 flex-1 py-1 wrap-anywhere">
                <span className="font-medium">{name}</span>
                {detail && (
                    <span className="block text-xs text-muted-foreground">
                        {detail}
                    </span>
                )}
            </span>
            {onRemove && (
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-11 shrink-0"
                    aria-label={`Togli ${name}`}
                    onClick={onRemove}
                >
                    <X />
                </Button>
            )}
        </li>
    );
}

function pathOf(categories: CategoryOption[], id: number): string {
    return categories.find((category) => category.id === id)?.path ?? '';
}

/** Cominciata o finita: si legge, e se è in corso si può fermare o cambiare la fine. */
function UsedPromotion({
    promotion,
    categories,
}: {
    promotion: EditedPromotion;
    categories: CategoryOption[];
}) {
    const running = promotion.status === 'in_corso';
    const { data, setData, errors, processing, submit } = useForm({
        ends_at: promotion.ends_at,
    });

    return (
        <div className="grid max-w-xl gap-6">
            <dl className="grid gap-3 rounded-xl border bg-card p-4 text-sm">
                <Detail label="Stato">
                    <PromotionStatusBadge status={promotion.status} />
                </Detail>
                <Detail label="Sconto">{promotion.discount}</Detail>
                <Detail label="Cominciata">
                    {formatDateTime(promotion.starts_at)}
                </Detail>
                <Detail label={running ? 'Finisce' : 'Finita'}>
                    {formatDateTime(promotion.ends_at)}
                    {promotion.stopped && ', fermata a mano'}
                </Detail>
            </dl>
            <Chosen label="Articoli">
                {promotion.category_ids.map((id) => (
                    <ChosenRow
                        key={`c${id}`}
                        name={pathOf(categories, id)}
                        detail="Categoria, con le sue sottocategorie"
                    />
                ))}
                {promotion.products.map((product) => (
                    <ChosenRow
                        key={product.id}
                        name={product.name}
                        detail={product.brand}
                    />
                ))}
            </Chosen>
            {running ? (
                <>
                    <form
                        className="grid gap-4 [&_button]:h-11 [&_input]:h-11"
                        noValidate
                        onSubmit={(event) => {
                            event.preventDefault();
                            submit(end(promotion.id), { preserveScroll: true });
                        }}
                    >
                        <EndField
                            value={data.ends_at}
                            error={errors.ends_at}
                            onChange={(value) => setData('ends_at', value)}
                        />
                        <div className="flex flex-col gap-2 sm:flex-row">
                            <Button
                                type="submit"
                                disabled={
                                    processing ||
                                    data.ends_at === promotion.ends_at
                                }
                            >
                                {processing && <Spinner />}
                                Salva la nuova fine
                            </Button>
                            <ConfirmDialog
                                trigger={
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="sm:ml-auto"
                                    >
                                        Ferma adesso
                                    </Button>
                                }
                                title={`Fermare ${promotion.name}?`}
                                description="I prezzi tornano subito quelli di prima. Non si può far ripartire: se serve, copiala in una nuova."
                                confirmLabel="Ferma"
                                destructive
                                onConfirm={() =>
                                    router.post(stop(promotion.id))
                                }
                            />
                        </div>
                    </form>
                    <p className="text-sm text-muted-foreground">
                        È già cominciata e compare in vendite e ricevute: nome,
                        sconto e articoli non si cambiano più. Per uno sconto
                        diverso fermala e copiala in una nuova.
                    </p>
                </>
            ) : (
                <p className="text-sm text-muted-foreground">
                    È finita: resta così, perché vendite, ricevute e storico dei
                    prezzi la nominano.
                </p>
            )}
        </div>
    );
}

function Detail({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex items-baseline justify-between gap-4">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="text-right font-medium">{children}</dd>
        </div>
    );
}

PromotionForm.layout = {
    breadcrumbs: [{ title: 'Promozioni', href: index() }],
};
