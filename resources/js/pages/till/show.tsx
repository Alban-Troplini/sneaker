import { rich, t, tn } from '@/lib/i18n';
import { Head, router, usePage } from '@inertiajs/react';
import { Check, ChevronDown, ShoppingBag } from 'lucide-react';
import { useEffect, useEffectEvent, useRef, useState } from 'react';
import type { MouseEvent } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { Price } from '@/components/price';
import { ProductPicker } from '@/components/product-picker';
import { ScanField } from '@/components/scan-field';
import { SizeButtons } from '@/components/size-buttons';
import { TillCartLine } from '@/components/till-cart-line';
import type { TillPayment } from '@/components/till-payment-dialog';
import { TillPaymentDialog } from '@/components/till-payment-dialog';
import { TillSaleDialog } from '@/components/till-sale-dialog';
import {
    CloseRegisterDialog,
    OpenRegisterDialog,
} from '@/components/till-session-dialogs';
import { TillSuspendedDialog } from '@/components/till-suspended-dialog';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { useSidebar } from '@/components/ui/sidebar';
import { Warning } from '@/components/warning';
import { useScanner } from '@/hooks/use-scanner';
import { useTill } from '@/hooks/use-till';
import { formatCents, formatDateTime } from '@/lib/format';
import { createUuid } from '@/lib/payments';
import { scanCode } from '@/lib/scan';
import { cn } from '@/lib/utils';
import { choose, products } from '@/routes/till';
import type {
    Cart,
    Invoicing,
    RegisterOption,
    SaleResult,
    StockLocation,
    StockProduct,
    TillState,
} from '@/types';

type Props = {
    registers: RegisterOption[];
    /** Vuota finché su questo dispositivo non si sceglie una cassa. */
    register: RegisterOption | null;
    state: TillState | null;
    shop_id: StockLocation['id'];
    invoicing: Invoicing;
};

export default function TillShow({
    registers,
    register,
    state,
    shop_id: shopId,
    invoicing,
}: Props) {
    return (
        <>
            <Head title={t('Cassa')} />
            {register && state ? (
                // Un'altra cassa è un altro carrello: si riparte da capo.
                <Till
                    key={register.id}
                    registers={registers}
                    register={register}
                    initial={state}
                    shopId={shopId}
                    invoicing={invoicing}
                />
            ) : (
                <ChooseRegister registers={registers} />
            )}
        </>
    );
}

function openRegister(id: number) {
    router.post(choose(), { register_id: id });
}

function ChooseRegister({ registers }: { registers: RegisterOption[] }) {
    return (
        <div className="flex flex-col gap-6 p-4 md:p-6">
            <h1 className="text-2xl font-semibold tracking-tight">
                {t('Cassa')}
            </h1>
            {registers.length === 0 ? (
                <EmptyState
                    icon={ShoppingBag}
                    title={t('Nessuna cassa attiva')}
                    description={t(
                        'L’amministratore può attivarne una dalla pagina Casse.',
                    )}
                />
            ) : (
                <EmptyState
                    icon={ShoppingBag}
                    title={t('Quale cassa è questa?')}
                    description={t(
                        'Questo dispositivo la ricorda. Si può cambiare quando si vuole.',
                    )}
                    action={
                        <div className="flex flex-wrap justify-center gap-2">
                            {registers.map(({ id, name }) => (
                                <Button
                                    key={id}
                                    size="lg"
                                    onClick={() => openRegister(id)}
                                >
                                    {name}
                                </Button>
                            ))}
                        </div>
                    }
                />
            )}
        </div>
    );
}

type TillProps = {
    registers: RegisterOption[];
    register: RegisterOption;
    initial: TillState;
    shopId: number;
    invoicing: Invoicing;
};

function Till({ registers, register, initial, shopId, invoicing }: TillProps) {
    const { auth } = usePage().props;
    const field = useRef<HTMLInputElement>(null);
    const [search, setSearch] = useState('');
    const till = useTill(register.id, initial, setSearch);
    const { cart, added, errors } = till;

    const [panel, setPanel] = useState<'open' | 'close' | null>(null);
    /** Il carrello com'era quando si è premuto Incassa. */
    const [paying, setPaying] = useState<Cart | null>(null);
    const [notice, setNotice] = useState<string | null>(null);
    const [sold, setSold] = useState<
        (SaleResult & { wantedInvoice: boolean }) | null
    >(null);
    /** Un carrello si vende una volta sola: riprovando si manda lo stesso codice. */
    const request = useRef({ cart: 0, uuid: '' });

    useCompactSidebar();

    const read = (code: string) => {
        // Mentre si incassa il totale non deve cambiare; dopo, la cassa è pronta.
        if (paying) {
            setNotice(
                t(
                    'Articolo non aggiunto: annulla l’incasso e scansionalo di nuovo.',
                ),
            );

            return;
        }

        setSold(null);
        setSearch('');
        void till.scan(code);
    };

    const pay = async (payment: TillPayment) => {
        if (request.current.cart !== payment.cart_id) {
            request.current = { cart: payment.cart_id, uuid: createUuid() };
        }

        const answer = await till.sell({
            ...payment,
            client_uuid: request.current.uuid,
        });

        if (answer.ok && answer.data.sale) {
            setPaying(null);
            setSearch('');
            setSold({
                sale: answer.data.sale,
                receipt: answer.data.receipt ?? null,
                invoice: answer.data.invoice ?? null,
                wantedInvoice: payment.customer !== undefined,
            });
        }

        return answer;
    };

    const focusField = () => field.current?.focus({ preventScroll: true });

    useScanner(field, read);

    /** Dopo un tocco il campo torna pronto; chi usa la tastiera resta dov'è. */
    const refocus = (event: MouseEvent<HTMLElement>) => {
        const target = event.target as HTMLElement;

        if (
            event.detail > 0 &&
            event.currentTarget.contains(target) &&
            !target.closest('input, [aria-haspopup]')
        ) {
            field.current?.focus({ preventScroll: true });
        }
    };

    return (
        // Il gestore serve solo a rimettere il cursore nel campo.
        // oxlint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions
        <div
            className="flex flex-col gap-4 p-4 max-md:pb-44 md:p-6"
            onClick={refocus}
        >
            <header className="flex items-center gap-2">
                <h1 className="mr-auto text-2xl font-semibold tracking-tight">
                    {t('Cassa')}
                </h1>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button variant="outline" className="h-11 min-w-0">
                            <span
                                aria-hidden="true"
                                className={cn(
                                    'size-2 shrink-0 rounded-full',
                                    till.session
                                        ? 'bg-success-foreground'
                                        : 'bg-muted-foreground/50',
                                )}
                            />
                            <span className="max-w-24 truncate sm:max-w-48">
                                {register.name}
                            </span>
                            <span className="text-muted-foreground max-sm:sr-only">
                                {till.session ? t('aperta') : t('chiusa')}
                            </span>
                            <ChevronDown />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuRadioGroup
                            value={String(register.id)}
                            onValueChange={(id) => openRegister(Number(id))}
                        >
                            {registers.map(({ id, name }) => (
                                <DropdownMenuRadioItem
                                    key={id}
                                    value={String(id)}
                                    className="min-h-11"
                                >
                                    {name}
                                </DropdownMenuRadioItem>
                            ))}
                        </DropdownMenuRadioGroup>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            className="min-h-11"
                            onSelect={() => {
                                till.refresh();
                                setPanel(till.session ? 'close' : 'open');
                            }}
                        >
                            {till.session
                                ? t('Chiudi :register', {
                                      register: register.name,
                                  })
                                : t('Apri :register', {
                                      register: register.name,
                                  })}
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
                <TillSuspendedDialog
                    carts={till.suspended}
                    hasCart={cart !== null}
                    busy={till.busy}
                    onOpen={till.refresh}
                    onResume={till.resume}
                />
            </header>
            {till.session?.old && (
                <p className="rounded-lg bg-warning px-3 py-2 text-sm text-warning-foreground">
                    {t(
                        ':register è aperta dal :when: conviene contare i contanti e chiuderla, poi riaprirla. Puoi comunque vendere.',
                        {
                            register: register.name,
                            when: formatDateTime(till.session.opened_at),
                        },
                    )}
                </p>
            )}
            <div className="grid items-start gap-4 md:grid-cols-2 lg:grid-cols-[minmax(0,1fr)_26rem] lg:gap-6">
                <section
                    aria-label={t('Aggiungi articoli')}
                    className="flex min-w-0 flex-col gap-3 *:max-w-none [&_form_button]:size-11 [&_form_input]:h-11"
                >
                    <ScanField
                        inputRef={field}
                        quietKeyboard
                        continuousCamera
                        placeholder={t('Scansiona il QR o cerca')}
                        onSearch={(text) => {
                            const code = scanCode(text);

                            if (code !== null) {
                                read(code);
                            } else {
                                till.dismissAdded();
                                setSearch(text);
                            }

                            return code !== null;
                        }}
                    />
                    {errors.length > 0 && (
                        <div className="flex flex-col gap-2">
                            {errors.map(({ id, message }) => (
                                <Warning key={id} title={message} />
                            ))}
                            <Button
                                variant="outline"
                                className="h-11 self-start"
                                onClick={till.dismissErrors}
                            >
                                {t('Ho capito')}
                            </Button>
                        </div>
                    )}
                    <div role="status">
                        {added && (
                            <p className="flex items-start gap-2 rounded-lg bg-success px-3 py-2 text-sm text-success-foreground">
                                <Check
                                    className="mt-0.5 size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span className="wrap-anywhere">
                                    {rich(
                                        'Aggiunto :name, :color :size. Nel carrello: :qty.',
                                        {
                                            name: <strong>{added.name}</strong>,
                                            color: added.color,
                                            size: added.size,
                                            qty: added.qty,
                                        },
                                    )}
                                </span>
                            </p>
                        )}
                    </div>
                    {/* Su telefono l'elenco compare solo dopo una ricerca, altrimenti spinge giù il carrello. */}
                    <div
                        className={cn(
                            '**:max-w-none',
                            search === '' && 'max-md:hidden',
                        )}
                    >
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
                                    onSelect={({ id }) => void till.add(id)}
                                />
                            )}
                        />
                    </div>
                </section>
                <section
                    aria-label={t('Carrello')}
                    className="flex min-w-0 flex-col rounded-xl border bg-card md:sticky md:top-4 md:max-h-[calc(100svh-12rem)]"
                >
                    <div className="flex min-h-14 items-center gap-2 px-4 py-1">
                        <h2 className="text-lg font-semibold">
                            {t('Carrello')}
                        </h2>
                        <span className="mr-auto">
                            {till.busy && <Spinner />}
                        </span>
                        {cart && (
                            <ConfirmDialog
                                trigger={
                                    <Button
                                        variant="ghost"
                                        className="h-11 text-muted-foreground"
                                    >
                                        {t('Svuota')}
                                    </Button>
                                }
                                title={t('Svuotare il carrello?')}
                                description={tn(
                                    'Si toglie :count pezzo. Se il cliente torna, conviene sospenderlo.|Si tolgono :count pezzi. Se il cliente torna, conviene sospenderlo.',
                                    cart.pieces,
                                )}
                                confirmLabel={t('Svuota')}
                                destructive
                                onConfirm={() => void till.clear()}
                            />
                        )}
                    </div>
                    {cart ? (
                        <ul className="min-h-0 overflow-y-auto">
                            {cart.lines.map((line) => (
                                <TillCartLine
                                    key={line.variant_id}
                                    line={line}
                                    onChange={(change) =>
                                        void till.change(
                                            line.variant_id,
                                            change,
                                        )
                                    }
                                    onSetQty={(qty) =>
                                        void till.setQty(line.variant_id, qty)
                                    }
                                    onRemove={() =>
                                        void till.remove(line.variant_id)
                                    }
                                />
                            ))}
                        </ul>
                    ) : (
                        <p className="border-t px-4 py-10 text-center text-sm text-muted-foreground">
                            {t(
                                'Il carrello è vuoto. Scansiona un articolo per iniziare.',
                            )}
                        </p>
                    )}
                    <div className="flex flex-col gap-3 border-t bg-sidebar p-4 max-md:fixed max-md:inset-x-0 max-md:bottom-0 max-md:z-10 max-md:pb-[max(1rem,env(safe-area-inset-bottom))] md:rounded-b-xl">
                        <div className="flex items-end gap-2">
                            <p className="mr-auto">
                                <span className="font-semibold">
                                    {t('Totale')}
                                </span>{' '}
                                <span className="text-xs text-muted-foreground">
                                    {tn(
                                        ':count pezzo, IVA inclusa|:count pezzi, IVA inclusa',
                                        cart?.pieces ?? 0,
                                    )}
                                </span>
                            </p>
                            <p className="text-2xl leading-none font-semibold whitespace-nowrap tabular-nums">
                                {formatCents(cart?.total_cents ?? 0)}
                            </p>
                        </div>
                        {cart !== null && cart.saved_cents > 0 && (
                            <p className="flex justify-between gap-2 text-sm font-medium text-success-foreground">
                                <span>{t('Risparmio in promozione')}</span>
                                <span className="tabular-nums">
                                    {formatCents(cart.saved_cents)}
                                </span>
                            </p>
                        )}
                        <div className="grid grid-cols-2 gap-2">
                            <Button
                                variant="outline"
                                className="h-11"
                                disabled={!cart || till.busy}
                                onClick={() => void till.suspend()}
                            >
                                {t('Sospendi')}
                            </Button>
                            {till.session ? (
                                <Button
                                    className="h-11"
                                    disabled={!cart || till.busy}
                                    onClick={() => {
                                        setNotice(null);
                                        setPaying(cart);
                                    }}
                                >
                                    {t('Incassa')}
                                </Button>
                            ) : (
                                <Button
                                    className="h-11"
                                    disabled={till.busy}
                                    onClick={() => setPanel('open')}
                                >
                                    {t('Apri cassa')}
                                </Button>
                            )}
                        </div>
                        {!till.session && (
                            <p className="text-xs text-muted-foreground">
                                {t(
                                    'La cassa è chiusa: puoi preparare il carrello, ma per incassare va aperta.',
                                )}
                            </p>
                        )}
                    </div>
                </section>
            </div>
            {panel === 'open' && (
                <OpenRegisterDialog
                    register={register.name}
                    onOpen={till.open}
                    onClose={() => setPanel(null)}
                    onClosed={focusField}
                />
            )}
            {panel === 'close' && (
                <CloseRegisterDialog
                    register={register.name}
                    session={till.session}
                    onCloseSession={till.close}
                    onClose={() => setPanel(null)}
                    onClosed={focusField}
                />
            )}
            {paying && (
                <TillPaymentDialog
                    cart={paying}
                    notice={notice}
                    invoicing={
                        auth.user.permissions.includes('documents.issue')
                            ? invoicing
                            : null
                    }
                    onPay={pay}
                    onCheckCustomer={till.checkCustomer}
                    onClose={() => setPaying(null)}
                    onClosed={focusField}
                />
            )}
            {sold && (
                <TillSaleDialog
                    key={sold.sale.id}
                    result={sold}
                    wantedInvoice={sold.wantedInvoice}
                    mailReady={invoicing.mail_ready}
                    onReprint={till.reprint}
                    onReprintInvoice={till.reprintInvoice}
                    onSendInvoice={till.sendInvoice}
                    onClose={() => setSold(null)}
                    onClosed={focusField}
                />
            )}
        </div>
    );
}

/** Su tablet il menu lascia il posto al carrello; uscendo torna com'era. */
function useCompactSidebar() {
    const { open, setOpen } = useSidebar();
    const compact = useEffectEvent(() => {
        const tablet = window.matchMedia(
            '(min-width: 768px) and (max-width: 1023px)',
        ).matches;

        if (tablet && open) {
            setOpen(false);

            return true;
        }

        return false;
    });
    const restore = useEffectEvent(() => setOpen(true));

    useEffect(() => {
        const compacted = compact();

        return () => {
            if (compacted) {
                restore();
            }
        };
    }, []);
}

TillShow.layout = {
    breadcrumbs: [],
};
