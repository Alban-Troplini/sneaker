import { t, tn } from '@/lib/i18n';
import { Head, Link, router } from '@inertiajs/react';
import { Undo2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Price } from '@/components/price';
import { ProductPicker } from '@/components/product-picker';
import type { ReturnSettlement } from '@/components/return-confirm-dialog';
import { ReturnConfirmDialog } from '@/components/return-confirm-dialog';
import type { ReturnRow } from '@/components/return-line-editor';
import { ReturnLineEditor } from '@/components/return-line-editor';
import { ScanField } from '@/components/scan-field';
import { SizeButtons } from '@/components/size-buttons';
import { TillCartLine } from '@/components/till-cart-line';
import { AmountRow, BigAmount } from '@/components/till-dialog';
import { Button } from '@/components/ui/button';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { Warning } from '@/components/warning';
import { useScanner } from '@/hooks/use-scanner';
import { formatCents, formatDate, formatDateTime } from '@/lib/format';
import { requestJson } from '@/lib/http';
import { createUuid } from '@/lib/payments';
import { scanCode } from '@/lib/scan';
import { cn } from '@/lib/utils';
import { create, index, item as findItem, store } from '@/routes/returns';
import { products, show as showTill } from '@/routes/till';
import type {
    ExchangeItem,
    RegisterOption,
    ReturnableSale,
    ReturnOutcome,
    ReturnRequest,
    StockProduct,
} from '@/types';

type Props = {
    search: string;
    /** Perché la vendita cercata non si trova. */
    problem: string | null;
    sale: ReturnableSale | null;
    /** Vuota se su questo dispositivo non è stata scelta una cassa. */
    register: RegisterOption | null;
    /** I contanti nel cassetto; vuoto se la cassa è chiusa. */
    drawer_cents: number | null;
    shop_id: number;
    mail_ready: boolean;
};

function openSale(text: string) {
    router.get(create.url({ query: { vendita: text } }));
}

export default function CreateReturn({
    search,
    problem,
    sale,
    register,
    drawer_cents: drawerCents,
    shop_id: shopId,
    mail_ready: mailReady,
}: Props) {
    return (
        <>
            <Head title={t('Nuovo reso')} />
            <div className="flex flex-col gap-6 p-4 max-md:pb-52 md:p-6">
                <PageHeader
                    title={
                        sale
                            ? t('Reso di :code', { code: sale.code })
                            : t('Nuovo reso')
                    }
                    description={
                        sale
                            ? t('Vendita del :when, :total.', {
                                  when: formatDateTime(sale.sold_at),
                                  total: formatCents(sale.total_cents),
                              })
                            : t(
                                  'Leggi il QR della ricevuta o della fattura, oppure scrivi il numero della vendita.',
                              )
                    }
                    actions={
                        sale && (
                            <Button asChild size="lg" variant="outline">
                                <Link href={create()}>
                                    {t('Cambia vendita')}
                                </Link>
                            </Button>
                        )
                    }
                />
                {(register === null || drawerCents === null) && (
                    <Warning
                        title={
                            register === null
                                ? t(
                                      'Su questo dispositivo non è stata scelta una cassa',
                                  )
                                : t(':register è chiusa', {
                                      register: register.name,
                                  })
                        }
                    >
                        <p>
                            {t(
                                'Per registrare un reso serve una cassa aperta.',
                            )}{' '}
                            <Link
                                href={showTill()}
                                className="inline-flex min-h-11 items-center underline underline-offset-4"
                            >
                                {t('Vai alla cassa')}
                            </Link>
                        </p>
                    </Warning>
                )}
                {sale ? (
                    <ReturnForm
                        // Un'altra vendita è un altro reso: si riparte da capo.
                        key={sale.id}
                        sale={sale}
                        register={register}
                        drawerCents={drawerCents}
                        shopId={shopId}
                        mailReady={mailReady}
                    />
                ) : (
                    <FindSale search={search} problem={problem} />
                )}
            </div>
        </>
    );
}

function FindSale({ search, problem }: Pick<Props, 'search' | 'problem'>) {
    const field = useRef<HTMLInputElement>(null);

    useScanner(field, openSale);

    return (
        <div className="grid max-w-xl gap-4 [&_form_button]:size-11 [&_form_input]:h-11">
            <ScanField
                key={search}
                inputRef={field}
                search={search}
                label={t('Numero della vendita')}
                placeholder={t('QR o numero, per esempio S00000451')}
                quietKeyboard
                onSearch={(text) => {
                    if (text !== '') {
                        openSale(text);
                    }

                    return false;
                }}
            />
            {problem && <Warning title={problem} />}
        </div>
    );
}

type FormProps = {
    sale: ReturnableSale;
    register: RegisterOption | null;
    drawerCents: number | null;
    shopId: number;
    mailReady: boolean;
};

type ChosenItem = ExchangeItem & { qty: number };

function ReturnForm({
    sale,
    register,
    drawerCents,
    shopId,
    mailReady,
}: FormProps) {
    const field = useRef<HTMLInputElement>(null);
    const nextKey = useRef(0);
    /** Riconosce la richiesta: ripeterla non rende due volte. */
    const [uuid] = useState(createUuid);
    const [rows, setRows] = useState<ReturnRow[]>([]);
    const [outcome, setOutcome] = useState<ReturnOutcome>('rimborso');
    const [items, setItems] = useState<ChosenItem[]>([]);
    const [search, setSearch] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [confirming, setConfirming] = useState(false);

    const exchange = outcome === 'cambio';
    const prices = new Map(
        sale.lines.map((line) => [line.id, line.unit_price_cents]),
    );
    const returnCents = rows.reduce(
        (sum, row) => sum + row.qty * (prices.get(row.line_id) ?? 0),
        0,
    );
    const newCents = items.reduce(
        (sum, item) => sum + item.qty * item.price_cents,
        0,
    );
    const pieces = rows.reduce((sum, { qty }) => sum + qty, 0);
    const difference = (exchange ? newCents : 0) - returnCents;
    /** Cosa manca prima di confermare; null se è tutto pronto. */
    const missing =
        rows.length === 0
            ? t('Scegli i pezzi da rendere.')
            : rows.some(({ reason }) => reason === null)
              ? t('Scegli il motivo di ogni articolo.')
              : rows.some(({ condition }) => condition === null)
                ? t('Scegli la condizione di ogni articolo.')
                : exchange && items.length === 0
                  ? t('Aggiungi i nuovi articoli.')
                  : null;

    const lookUp = (code: string) =>
        requestJson<{ item?: ExchangeItem; search?: string }>(
            findItem({ query: { codice: code } }),
            undefined,
            t('Articolo non aggiunto: controlla la connessione e riprova.'),
        );

    const add = async (code: string) => {
        setError(null);
        const answer = await lookUp(code);

        if (!answer.ok) {
            setError(answer.message);

            return;
        }

        const { item: found, search: name } = answer.data;

        if (name !== undefined) {
            setSearch(name);
        }

        if (found) {
            setSearch('');
            setItems((current) =>
                current.some(
                    ({ variant_id }) => variant_id === found.variant_id,
                )
                    ? current.map((item) =>
                          item.variant_id === found.variant_id
                              ? { ...found, qty: item.qty + 1 }
                              : item,
                      )
                    : [{ ...found, qty: 1 }, ...current],
            );
        }
    };

    const read = (code: string) => {
        if (confirming) {
            return;
        }

        if (/^s/i.test(code)) {
            // Un'altra ricevuta non deve cancellare un reso già cominciato.
            if (rows.length === 0) {
                openSale(code);
            } else {
                setError(
                    t(
                        'Hai letto una ricevuta, ma stai già preparando un reso: finiscilo o premi Cambia vendita.',
                    ),
                );
            }
        } else if (exchange) {
            void add(code);
        } else {
            setError(t('Per dare un articolo nuovo scegli prima Cambio.'));
        }
    };

    useScanner(field, read);

    /** Prezzi e pezzi di adesso, dopo un rifiuto. */
    const refresh = async () => {
        router.reload({ only: ['sale', 'drawer_cents'] });
        const answers = await Promise.all(
            items.map(({ code }) => lookUp(code)),
        );

        setItems((current) =>
            current.map((item) => {
                const now = answers
                    .flatMap((answer) =>
                        answer.ok && answer.data.item ? [answer.data.item] : [],
                    )
                    .find(({ variant_id }) => variant_id === item.variant_id);

                return now ? { ...now, qty: item.qty } : item;
            }),
        );
    };

    const confirm = async (
        settlement: ReturnSettlement,
    ): Promise<string | null> => {
        if (register === null) {
            return t('Prima scegli una cassa.');
        }

        const lines = rows.flatMap(({ line_id, qty, reason, condition }) =>
            reason !== null && condition !== null
                ? [{ sale_line_id: line_id, qty, reason, condition }]
                : [],
        );
        const request: ReturnRequest = {
            client_uuid: uuid,
            sale_id: sale.id,
            lines,
            total_cents: returnCents,
            items: exchange
                ? items.map(({ variant_id, qty }) => ({ variant_id, qty }))
                : [],
            items_total_cents: exchange ? newCents : 0,
            ...settlement,
        };
        const answer = await requestJson<{ url: string }>(
            store(register.id),
            request,
            t(
                'La connessione è caduta e non si sa se il reso è registrato. Premi di nuovo: se c’è già, non viene registrato due volte.',
            ),
        );

        if (answer.ok) {
            // Indietro non deve riaprire un reso già fatto.
            router.visit(answer.data.url, { replace: true });

            return null;
        }

        if ([401, 419].includes(answer.status)) {
            window.location.reload();
        }

        if (answer.changed) {
            await refresh();
            setConfirming(false);
            setError(answer.message);
        }

        return answer.message;
    };

    const change = (key: number, values: Partial<ReturnRow>) =>
        setRows((current) =>
            current.map((row) =>
                row.key === key ? { ...row, ...values } : row,
            ),
        );
    const setQty = (variantId: number, qty: number) =>
        setItems((current) =>
            current.map((item) =>
                item.variant_id === variantId
                    ? { ...item, qty: Math.min(999, Math.max(1, qty)) }
                    : item,
            ),
        );

    if (sale.lines.every(({ remaining }) => remaining === 0)) {
        return (
            <EmptyState
                icon={Undo2}
                title={t('È già stato reso tutto')}
                description={t(
                    'Di questa vendita non restano pezzi da rendere.',
                )}
            />
        );
    }

    return (
        <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_22rem] lg:gap-6">
            <div className="grid min-w-0 gap-4">
                <Terms sale={sale} />
                <section
                    aria-labelledby="returned"
                    className="rounded-xl border bg-card"
                >
                    <h2
                        id="returned"
                        className="border-b px-4 py-3 text-lg font-semibold"
                    >
                        {t('Cosa rende')}
                    </h2>
                    <ul>
                        {sale.lines.map((line) => (
                            <ReturnLineEditor
                                key={line.id}
                                line={line}
                                rows={rows.filter(
                                    ({ line_id }) => line_id === line.id,
                                )}
                                terms={sale.terms}
                                onAdd={() => {
                                    const key = nextKey.current++;
                                    setRows((current) => [
                                        ...current,
                                        {
                                            key,
                                            line_id: line.id,
                                            qty: 1,
                                            reason: null,
                                            condition: null,
                                        },
                                    ]);
                                }}
                                onChange={change}
                                onRemove={(key) =>
                                    setRows((current) =>
                                        current.filter(
                                            (row) => row.key !== key,
                                        ),
                                    )
                                }
                            />
                        ))}
                    </ul>
                </section>
                <section
                    aria-labelledby="outcome"
                    className="grid gap-4 rounded-xl border bg-card p-4"
                >
                    <h2 id="outcome" className="text-lg font-semibold">
                        {t('Cosa vuole il cliente')}
                    </h2>
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        aria-labelledby="outcome"
                        className="grid grid-cols-2"
                        value={outcome}
                        onValueChange={(value) => {
                            if (value !== '') {
                                setOutcome(value as ReturnOutcome);
                                setError(null);
                            }
                        }}
                    >
                        {(
                            [
                                ['rimborso', t('Rimborso')],
                                ['cambio', t('Cambio')],
                            ] as const
                        ).map(([value, name]) => (
                            <ToggleGroupItem
                                key={value}
                                value={value}
                                className="h-12 text-base data-[state=on]:bg-primary data-[state=on]:text-primary-foreground"
                            >
                                {name}
                            </ToggleGroupItem>
                        ))}
                    </ToggleGroup>
                    {exchange && (
                        <div className="grid gap-3 *:max-w-none **:max-w-none [&_form_button]:size-11 [&_form_input]:h-11">
                            <ScanField
                                inputRef={field}
                                quietKeyboard
                                label={t(
                                    'Nuovo articolo: codice, nome o marca',
                                )}
                                placeholder={t(
                                    'Scansiona il nuovo articolo o cerca',
                                )}
                                onSearch={(text) => {
                                    const code = scanCode(text);

                                    if (code !== null) {
                                        read(code);
                                    } else {
                                        setSearch(text);
                                    }

                                    return code !== null;
                                }}
                            />
                            {items.length > 0 && (
                                <ul
                                    aria-label={t('Nuovi articoli')}
                                    className="rounded-lg border [&>li:first-child]:border-t-0"
                                >
                                    {items.map((item) => (
                                        <TillCartLine
                                            key={item.variant_id}
                                            line={{
                                                ...item,
                                                total_cents:
                                                    item.qty * item.price_cents,
                                                old_price_cents: null,
                                                active: true,
                                            }}
                                            onChange={(step) =>
                                                setQty(
                                                    item.variant_id,
                                                    item.qty + step,
                                                )
                                            }
                                            onSetQty={(text) => {
                                                if (/^\d+$/.test(text)) {
                                                    setQty(
                                                        item.variant_id,
                                                        Number(text),
                                                    );
                                                }
                                            }}
                                            onRemove={() =>
                                                setItems((current) =>
                                                    current.filter(
                                                        ({ variant_id }) =>
                                                            variant_id !==
                                                            item.variant_id,
                                                    ),
                                                )
                                            }
                                        />
                                    ))}
                                </ul>
                            )}
                            <ProductPicker<StockProduct>
                                url={products.url}
                                search={search}
                                emptyText={t(
                                    'Nessun articolo in vendita: servono prodotti attivi con colori e taglie.',
                                )}
                                aside={(product) => (
                                    <Price price={product} stacked />
                                )}
                                details={(product) => (
                                    <SizeButtons
                                        product={product}
                                        shopId={shopId}
                                        onSelect={({ code }) => void add(code)}
                                    />
                                )}
                            />
                        </div>
                    )}
                </section>
            </div>
            <section
                aria-label={t('Riepilogo')}
                className="grid gap-3 border bg-sidebar p-4 max-md:fixed max-md:inset-x-0 max-md:bottom-0 max-md:z-10 max-md:border-x-0 max-md:border-b-0 max-md:pb-[max(1rem,env(safe-area-inset-bottom))] md:rounded-xl lg:sticky lg:top-4"
            >
                {error && <Warning title={error} />}
                <div className="grid gap-1.5">
                    <AmountRow
                        label={tn(
                            'Reso, :count pezzo|Reso, :count pezzi',
                            pieces,
                        )}
                        amount={formatCents(returnCents)}
                    />
                    {exchange && (
                        <AmountRow
                            label={t('Nuovo totale')}
                            amount={formatCents(newCents)}
                        />
                    )}
                </div>
                <div className={cn(!exchange && 'max-md:hidden')}>
                    <BigAmount
                        label={
                            difference > 0
                                ? t('Il cliente paga')
                                : difference < 0
                                  ? t('Il cliente riceve')
                                  : exchange && rows.length > 0
                                    ? t('Alla pari')
                                    : t('Differenza')
                        }
                        amount={formatCents(Math.abs(difference))}
                        tone={
                            difference < 0
                                ? 'warning'
                                : difference > 0
                                  ? 'success'
                                  : 'neutral'
                        }
                    />
                </div>
                <Button
                    className="h-12 text-base"
                    disabled={
                        missing !== null ||
                        register === null ||
                        drawerCents === null
                    }
                    onClick={() => {
                        setError(null);
                        setConfirming(true);
                    }}
                >
                    {t('Continua')}
                </Button>
                {missing && (
                    <p className="text-sm text-muted-foreground" role="status">
                        {missing}
                    </p>
                )}
            </section>
            {confirming && drawerCents !== null && (
                <ReturnConfirmDialog
                    sale={sale}
                    returnCents={returnCents}
                    newCents={exchange ? newCents : null}
                    drawerCents={drawerCents}
                    mailReady={mailReady}
                    onConfirm={confirm}
                    onClose={() => setConfirming(false)}
                    onClosed={() =>
                        field.current?.focus({ preventScroll: true })
                    }
                />
            )}
        </div>
    );
}

/** Fino a quando si può rendere, e perché. */
function Terms({ sale: { terms, invoice } }: { sale: ReturnableSale }) {
    return (
        <div
            className={cn(
                'grid gap-1 rounded-xl px-4 py-3 text-sm',
                terms.open
                    ? 'bg-success text-success-foreground'
                    : 'bg-warning text-warning-foreground',
            )}
        >
            <p className="font-semibold">
                {terms.open
                    ? t('Si può rendere fino al :day', {
                          day: formatDate(terms.last_day),
                      })
                    : t('Il termine per rendere è finito il :day', {
                          day: formatDate(terms.last_day),
                      })}
            </p>
            <p>
                {!terms.warranty_open
                    ? t(
                          'Anche la garanzia di 2 anni sui difetti è finita, il :day.',
                          { day: formatDate(terms.warranty_day) },
                      )
                    : terms.open
                      ? tn(
                            ':count giorno per taglia o ripensamento. Per un difetto fino al :day.|:count giorni per taglia o ripensamento. Per un difetto fino al :day.',
                            terms.days,
                            { day: formatDate(terms.warranty_day) },
                        )
                      : t('Si accetta solo un difetto, fino al :day.', {
                            day: formatDate(terms.warranty_day),
                        })}
            </p>
            {invoice && (
                <p>
                    {t(
                        'C’è la fattura :number: il reso crea una nota di credito.',
                        { number: invoice.label },
                    )}
                </p>
            )}
        </div>
    );
}

CreateReturn.layout = {
    breadcrumbs: [
        { title: t('Resi'), href: index() },
        { title: t('Nuovo reso'), href: create() },
    ],
};
