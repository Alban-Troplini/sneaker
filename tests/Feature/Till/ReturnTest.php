<?php

namespace Tests\Feature\Till;

use App\Enums\LocationType;
use App\Enums\MovementReason;
use App\Models\Location;
use App\Models\Payment;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\Register;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Variant;
use App\Services\PricingService;
use App\Support\ShopSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\ChecksStock;
use Tests\Concerns\MakesReturns;
use Tests\Concerns\UsesPrintFolder;
use Tests\Concerns\UsesTill;
use Tests\TestCase;

class ReturnTest extends TestCase
{
    use ChecksStock, MakesReturns, RefreshDatabase, UsesPrintFolder, UsesTill;

    private User $giulia;

    private User $marco;

    private Register $one;

    private Register $two;

    private Variant $shoe;

    private Variant $sock;

    private Variant $boot;

    private Location $shop;

    private Location $defective;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-12 10:00:00');
        $this->giulia = User::factory()->create(['name' => 'Giulia']);
        $this->marco = User::factory()->create(['name' => 'Marco']);
        [$this->one, $this->two] = Register::query()->orderBy('id')->get()->all();
        $this->shop = Location::ofType(LocationType::Shop);
        $this->defective = Location::ofType(LocationType::Defective);
        $this->shoe = $this->article('Runner', 8990);
        $this->sock = $this->article('Calza', 750, 10);
        $this->boot = $this->article('Stivale', 12900);
        $this->openTill($this->one, $this->giulia);
        $this->openTill($this->two, $this->marco);
        $this->actingAs($this->giulia);
    }

    private function article(string $name, int $cents, int $vat = 22): Variant
    {
        $variant = Variant::factory()->for(Product::factory()->create(['name' => $name, 'base_price_cents' => $cents, 'vat_rate' => $vat]))->create();
        $this->addStock($variant, $this->shop, 10);

        return $variant;
    }

    /**
     * @param  array<int, int>  $quantities
     * @param  array<string, mixed>  $changes
     */
    private function sold(array $quantities, array $changes = []): Sale
    {
        foreach ($quantities as $id => $qty) {
            $this->fill($this->one, Variant::query()->findOrFail($id), $qty);
        }

        return $this->sellCart($this->one, $changes);
    }

    /** @return list<array{string, int, bool}> */
    private function payments(Sale|SaleReturn $document): array
    {
        return array_values($document->payments()->orderBy('id')->get()->map(fn (Payment $row) => [$row->method->value, $row->amount_cents, $row->exchanged])->all());
    }

    private function assertNothingReturned(): void
    {
        foreach (['returns', 'return_lines'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }

        $this->assertSame(0, Payment::query()->whereNotNull('return_id')->count());
        $this->assertSame(0, StockMovement::query()->where('reason', MovementReason::Return)->count());
        $this->assertStockMatchesMovements();
    }

    public function test_a_refund_saves_everything_at_the_price_that_was_paid()
    {
        $sale = $this->sold([$this->shoe->id => 2, $this->sock->id => 1]);
        app(PricingService::class)->setBasePrice($this->shoe->product, 5000, $this->giulia);
        $this->actingAs($this->marco);

        $return = $this->giveBack($this->two, $sale, [
            $this->piece($sale, $this->shoe),
            $this->piece($sale, $this->sock, reason: 'difetto', condition: 'difettoso'),
        ]);

        $this->assertSame('R'.str_pad((string) $return->id, 8, '0', STR_PAD_LEFT), $return->code);
        $this->assertSame([9740, 'rimborso', null], [$return->total_cents, $return->outcome->value, $return->exchange_sale_id]);
        // Lo registra Marco, ma il report lo toglierà a Giulia.
        $this->assertSame([$this->marco->id, $this->giulia->id], [$return->user_id, $return->seller_id]);
        $this->assertDatabaseHas('return_lines', ['return_id' => $return->id, 'qty' => 1, 'reason' => 'taglia', 'condition' => 'vendibile', 'unit_price_cents' => 8990, 'vat_rate' => 22]);
        $this->assertSame([['contanti', -9740, false]], $this->payments($return));
        // Esce dalla cassa aperta adesso, non da quella della vendita.
        $this->assertSame([10000 + 18730, 10000 - 9740], [$this->expectedCash($this->one), $this->expectedCash($this->two)]);
        $this->assertSame([9, 9, 1], [$this->stock($this->shoe, $this->shop), $this->stock($this->sock, $this->shop), $this->stock($this->sock, $this->defective)]);
        $movement = StockMovement::query()->where('reason', MovementReason::Return)->where('variant_id', $this->shoe->id)->sole();
        $this->assertTrue($movement->source?->is($return));
        $this->assertSame($this->marco->id, $movement->user_id);
        $this->assertStockMatchesMovements();
        $this->assertPaymentsMatch();
    }

    public function test_the_deadline_can_be_changed_and_does_not_stop_defects()
    {
        $sale = $this->sold([$this->shoe->id => 5]);

        // Ultimo giorno utile, fino a sera.
        $this->travelTo('2027-01-27 23:59:00');
        $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe)]);

        $this->travelTo('2027-01-28 00:01:00');
        foreach (['taglia', 'ripensamento'] as $reason) {
            $message = $this->send($this->one, $this->draft($sale, [$this->piece($sale, $this->shoe, reason: $reason)]))->assertUnprocessable()->json('message');
            $this->assertStringContainsString('finito il 27/01/2027', $message);
        }
        $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe, reason: 'difetto', condition: 'difettoso')]);

        app(ShopSettings::class)->setReturnDays(30);
        $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe)]);

        $this->travelTo('2029-01-12 18:00:00');
        $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe, reason: 'difetto', condition: 'difettoso')]);
        $this->travelTo('2029-01-13 09:00:00');
        $this->assertStringContainsString('garanzia di 2 anni', $this->send($this->one, $this->draft($sale, [$this->piece($sale, $this->shoe, reason: 'difetto')]))->assertUnprocessable()->json('message'));
    }

    public function test_no_more_pieces_come_back_than_were_sold()
    {
        $sale = $this->sold([$this->shoe->id => 3]);
        $other = $this->sold([$this->sock->id => 1]);

        // Anche divisi su due righe dello stesso articolo.
        $lines = [$this->piece($sale, $this->shoe, 2), $this->piece($sale, $this->shoe, 2, 'difetto', 'difettoso')];
        $this->send($this->one, $this->draft($sale, $lines))->assertUnprocessable()->assertJsonPath('changed', true);
        $this->assertNothingReturned();

        $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe, 1), $this->piece($sale, $this->shoe, 1, 'difetto', 'difettoso')]);
        $this->send($this->one, $this->draft($sale, [$this->piece($sale, $this->shoe, 2)]))->assertUnprocessable();
        $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe)]);
        $this->assertStringContainsString('già stato reso tutto', $this->send($this->one, $this->draft($sale, [$this->piece($sale, $this->shoe)]))->assertUnprocessable()->json('message'));

        // La riga di un'altra vendita non passa.
        $this->send($this->one, [...$this->draft($other, [$this->piece($other, $this->sock)]), 'sale_id' => $sale->id])->assertUnprocessable();
        $this->assertDatabaseCount('returns', 2);
        $this->assertSame([9, 1], [$this->stock($this->shoe, $this->shop), $this->stock($this->shoe, $this->defective)]);
    }

    public function test_reason_and_condition_are_required_for_every_line()
    {
        $sale = $this->sold([$this->shoe->id => 1]);
        $draft = $this->draft($sale, [$this->piece($sale, $this->shoe)]);

        foreach (['reason', 'condition', 'qty'] as $field) {
            $wrong = $draft;
            unset($wrong['lines'][0][$field]);
            $this->send($this->one, $wrong)->assertJsonValidationErrors("lines.0.{$field}");
        }
        $wrong = $draft;
        $wrong['lines'][0]['reason'] = 'altro';
        $this->send($this->one, $wrong)->assertJsonValidationErrors('lines.0.reason');
        $this->send($this->one, [...$draft, 'lines' => []])->assertJsonValidationErrors('lines');
        // L'autore non si sceglie.
        $id = $this->send($this->one, [...$draft, 'user_id' => $this->marco->id])->assertOk()->json('id');
        $this->assertSame($this->giulia->id, SaleReturn::query()->findOrFail($id)->user_id);
    }

    public function test_the_refund_follows_the_payment_of_the_sale()
    {
        $card = $this->sold([$this->shoe->id => 1], ['card_cents' => 8990]);
        $message = $this->send($this->one, $this->draft($card, [$this->piece($card, $this->shoe)]))->assertUnprocessable()->json('message');
        $this->assertStringContainsString('in contanti si possono rendere al massimo 0,00 €', $message);
        $before = $this->expectedCash($this->one);
        $this->giveBack($this->one, $card, [$this->piece($card, $this->shoe)], changes: ['card_cents' => 8990]);
        $this->assertSame($before, $this->expectedCash($this->one));

        // Misto: 100 su carta e 79,80 in contanti per due paia.
        $mixed = $this->sold([$this->shoe->id => 2], ['card_cents' => 10000]);
        $this->giveBack($this->one, $mixed, [$this->piece($mixed, $this->shoe)], changes: ['card_cents' => 8990]);
        // Sulla carta restano 10,10 €.
        $this->send($this->one, $this->draft($mixed, [$this->piece($mixed, $this->shoe)], changes: ['card_cents' => 1011]))->assertUnprocessable();
        $this->giveBack($this->one, $mixed, [$this->piece($mixed, $this->shoe)], changes: ['card_cents' => 1010]);
        $this->send($this->one, $this->draft($card, [], [], []))->assertUnprocessable();
        $this->assertPaymentsMatch();
        $this->assertSame(0, (int) Payment::query()->where('method', 'carta')->sum('amount_cents'));
    }

    public function test_amounts_that_do_not_match_are_refused()
    {
        $sale = $this->sold([$this->shoe->id => 1]);
        $draft = $this->draft($sale, [$this->piece($sale, $this->shoe)]);

        $this->send($this->one, [...$draft, 'cash_cents' => 8000])->assertUnprocessable()->assertJsonPath('changed', false);
        $this->send($this->one, [...$draft, 'total_cents' => 9990, 'cash_cents' => 9990])->assertUnprocessable()->assertJsonPath('changed', true);
        $this->send($this->one, [...$draft, 'cash_cents' => -1])->assertUnprocessable();
        $this->assertNothingReturned();
    }

    /** @return array<string, array{string, int, int, int, int}> */
    public static function exchanges(): array
    {
        return [
            // nuovo articolo, carta della vendita, denaro in contanti che si muove, su carta, carta della nuova vendita
            'il cliente paga in contanti' => ['boot', 0, 3910, 0, 0],
            'il cliente paga con carta' => ['boot', 0, 0, 3910, 3910],
            'il cliente riceve in contanti' => ['sock', 0, -8240, 0, 0],
            'il cliente riceve su carta' => ['sock', 8990, 0, -8240, 750],
            'alla pari, pagata in contanti' => ['shoe', 0, 0, 0, 0],
            'alla pari, pagata con carta' => ['shoe', 8990, 0, 0, 8990],
        ];
    }

    #[DataProvider('exchanges')]
    public function test_an_exchange_moves_only_the_difference(string $name, int $paidByCard, int $cash, int $card, int $newCard)
    {
        $new = $this->{$name};
        $sale = $this->sold([$this->shoe->id => 1], ['card_cents' => $paidByCard]);
        $before = $this->expectedCash($this->one);
        $stock = [$this->stock($this->shoe, $this->shop), $this->stock($new, $this->shop)];

        $return = $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe)], [$new->id => 1], ['card_cents' => abs($card)]);

        $exchange = $return->exchangeSale;
        $this->assertNotNull($exchange);
        $this->assertSame('cambio', $return->outcome->value);
        $this->assertSame($new->product->base_price_cents, $exchange->total_cents);
        $this->assertStringStartsWith('S', $exchange->code);
        // Nel cassetto e sul POS passa solo la differenza.
        $this->assertSame($before + $cash, $this->expectedCash($this->one));
        $this->assertSame($card, (int) Payment::query()->where('exchanged', false)->where('method', 'carta')->sum('amount_cents') - $paidByCard);
        $this->assertSame($newCard, (int) $exchange->payments()->where('method', 'carta')->sum('amount_cents'));
        $this->assertPaymentsMatch();
        $this->assertSame($new->is($this->shoe) ? $stock : [$stock[0] + 1, $stock[1] - 1], [$this->stock($this->shoe, $this->shop), $this->stock($new, $this->shop)]);
        $this->assertStockMatchesMovements();
        // Due ricevute: quella del reso e quella nuova, con il suo codice.
        $this->assertSame(['ricevuta', 'reso', 'ricevuta'], PrintJob::query()->orderBy('id')->get()->map(fn (PrintJob $job) => $job->document_type->value)->all());

        // La nuova vendita si rende a sua volta, con il metodo di chi aveva pagato all'inizio.
        $last = $this->expectedCash($this->one);
        $this->giveBack($this->one, $exchange, [$this->piece($exchange, $new)], changes: ['card_cents' => $newCard]);
        $this->assertSame($last - ($exchange->total_cents - $newCard), $this->expectedCash($this->one));
        $this->assertPaymentsMatch();
        // Tornato tutto: in cassa resta il fondo.
        $this->assertSame(10000, $this->expectedCash($this->one));
        $this->assertSame(0, (int) Payment::query()->where('method', 'carta')->sum('amount_cents'));
        $this->assertSame([10, 10], [$this->stock($this->shoe, $this->shop), $this->stock($new, $this->shop)]);
    }

    public function test_an_exchange_uses_the_price_of_now_and_asks_again_if_it_changes()
    {
        $sale = $this->sold([$this->shoe->id => 1]);
        $draft = $this->draft($sale, [$this->piece($sale, $this->shoe)], [$this->boot->id => 1]);
        app(PricingService::class)->setBasePrice($this->boot->product, 9900, $this->giulia);

        $this->send($this->one, $draft)->assertUnprocessable()->assertJsonPath('changed', true);
        $this->assertNothingReturned();
        $this->assertDatabaseCount('sales', 1);

        $return = $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe)], [$this->boot->id => 1], ['cash_received_cents' => 1000]);
        $this->assertSame(90, $return->exchangeSale->changeCents());
        $this->assertSame([['contanti', 8990, true], ['contanti', 910, false]], $this->payments($return->exchangeSale));

        $this->boot->update(['active' => false]);
        $other = $this->sold([$this->shoe->id => 1]);
        $this->assertStringContainsString('disattivato', $this->send($this->one, $this->draft($other, [$this->piece($other, $this->shoe)], [$this->boot->id => 1]))->assertUnprocessable()->json('message'));
        $this->send($this->one, [...$this->draft($other, [$this->piece($other, $this->shoe)], [$this->sock->id => 1]), 'items_total_cents' => 1])->assertUnprocessable();
        $short = $this->draft($other, [$this->piece($other, $this->shoe)], [$this->shoe->id => 2], ['cash_received_cents' => 100]);
        $this->assertStringContainsString('non bastano', $this->send($this->one, $short)->assertUnprocessable()->json('message'));
    }

    public function test_an_error_half_way_through_an_exchange_leaves_neither_document()
    {
        $sale = $this->sold([$this->shoe->id => 1]);
        $tables = ['sales', 'sale_lines', 'payments', 'stock_movements', 'returns', 'return_lines', 'print_jobs'];
        $before = array_map(fn (string $table) => DB::table($table)->count(), $tables);
        $draft = $this->draft($sale, [$this->piece($sale, $this->shoe)], [$this->boot->id => 1]);

        // L'ultimo pagamento della nuova vendita: reso, movimenti e vendita sono già scritti.
        Payment::created(function (Payment $payment): void {
            throw_if($payment->sale_id !== null && ! $payment->exchanged, new RuntimeException('Guasto di prova'));
        });
        $this->send($this->one, $draft)->assertServerError();
        Payment::flushEventListeners();

        $this->assertSame($before, array_map(fn (string $table) => DB::table($table)->count(), $tables));
        $this->assertSame([9, 10], [$this->stock($this->shoe, $this->shop), $this->stock($this->boot, $this->shop)]);
        $this->assertStockMatchesMovements();
        $this->send($this->one, $draft)->assertOk();
    }

    public function test_the_same_request_returns_and_prints_only_once()
    {
        $sale = $this->sold([$this->shoe->id => 2]);
        $draft = $this->draft($sale, [$this->piece($sale, $this->shoe)], [$this->sock->id => 1]);

        $first = $this->send($this->one, $draft)->assertOk()->json('id');
        $this->assertSame($first, $this->send($this->one, $draft)->assertOk()->json('id'));
        // Anche se intanto la cassa è cambiata.
        $this->assertSame($first, $this->send($this->two, $draft)->assertOk()->json('id'));

        $this->assertDatabaseCount('returns', 1);
        $this->assertDatabaseCount('sales', 2);
        $this->assertDatabaseCount('print_jobs', 3);
        $this->assertPaymentsMatch();
    }

    public function test_an_open_register_is_needed()
    {
        $sale = $this->sold([$this->shoe->id => 1]);
        $closed = Register::query()->create(['name' => 'Cassa 3', 'active' => true]);
        $draft = $this->draft($sale, [$this->piece($sale, $this->shoe)]);

        $this->assertStringContainsString('Cassa 3 è chiusa', $this->send($closed, $draft)->assertUnprocessable()->json('message'));
        $this->assertNothingReturned();
    }

    public function test_a_return_never_changes_and_is_never_deleted()
    {
        $sale = $this->sold([$this->shoe->id => 1]);
        $return = $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe)]);

        foreach ([$return, $return->lines()->sole(), $return->payments()->sole()] as $row) {
            foreach ([fn () => $row->forceFill(['created_at' => now()->addDay()])->save(), fn () => $row->delete()] as $change) {
                try {
                    $change();
                    $this->fail('Doveva rifiutare.');
                } catch (LogicException) {
                    $this->assertTrue($row->exists);
                }
            }
        }
    }

    public function test_the_average_cost_keeps_margins_right()
    {
        $this->shoe->forceFill(['avg_cost' => '40.0000'])->save();
        $sale = $this->sold([$this->shoe->id => 2]);
        // Otto pezzi: nel frattempo il costo medio è salito a 50.
        $this->shoe->forceFill(['avg_cost' => '50.0000'])->save();

        $return = $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe, 1), $this->piece($sale, $this->shoe, 1, 'difetto', 'difettoso')]);

        // Il reso toglie il costo che la vendita aveva messo; il pezzo rientra a 40.
        $this->assertSame(['40.0000', '40.0000'], $return->lines->pluck('unit_cost')->all());
        // (8 × 50 + 2 × 40) ÷ 10
        $this->assertSame('48.0000', $this->shoe->refresh()->avg_cost);

        // Costo non conosciuto alla vendita: non abbassa la media degli altri.
        $unknown = $this->sold([$this->sock->id => 1]);
        $this->sock->forceFill(['avg_cost' => '3.0000'])->save();
        $this->giveBack($this->one, $unknown, [$this->piece($unknown, $this->sock)]);
        $this->assertSame('3.0000', $this->sock->refresh()->avg_cost);
    }

    public function test_the_receipt_says_everything_and_a_failed_print_is_repeated()
    {
        $sale = $this->sold([$this->shoe->id => 1]);
        File::deleteDirectory($this->folder);

        $return = $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe)], [$this->boot->id => 1], ['card_cents' => 3910]);
        $job = PrintJob::query()->where('document_type', 'reso')->sole();
        $this->assertSame('errore', $job->status->value);
        $this->assertStringContainsString('non stampata', session('inertia.flash_data.toast.message') ?? (string) json_encode(session()->all()));

        File::makeDirectory($this->folder);
        $this->post(route('returns.reprint', $return))->assertRedirect(route('returns.show', $return));
        $this->assertDatabaseCount('returns', 1);
        // Riparte la stessa stampa: la carta non ne trova due.
        $job = PrintJob::query()->where('document_type', 'reso')->sole();
        $page = $this->pages((string) file_get_contents($this->printPath($job)))[0]['content'];
        foreach (['RICEVUTA DI RESO', 'Documento non fiscale', "Reso {$return->code}", "Vendita {$sale->code} del 12/01/2027", 'Motivo: taglia', '89,90 €', "Nuova vendita {$return->exchangeSale->code}", '129,00 €', 'Differenza pagata con carta', '39,10 €'] as $text) {
            $this->assertPageSees($text, $page);
        }

        $this->post(route('sales.reprint', $return->exchangeSale));
        $receipt = PrintJob::query()->where('document_type', 'ricevuta')->where('document_id', $return->exchange_sale_id)->sole();
        $page = $this->pages((string) file_get_contents($this->printPath($receipt)))[0]['content'];
        foreach (["Coperto dal reso {$return->code}", '89,90 €', 'Pagato con carta', '39,10 €', $return->exchangeSale->code] as $text) {
            $this->assertPageSees($text, $page);
        }
    }

    public function test_returns_need_their_permission()
    {
        $sale = $this->sold([$this->shoe->id => 1]);
        $draft = $this->draft($sale, [$this->piece($sale, $this->shoe)]);
        $exchange = $this->draft($sale, [$this->piece($sale, $this->shoe)], [$this->sock->id => 1]);
        $role = fn (array $permissions) => User::factory()->for(Role::query()->forceCreate(['name' => 'prova-'.count($permissions), 'permissions' => $permissions]))->create();

        $this->actingAs($role(['sales.create']));
        $this->send($this->one, $draft)->assertForbidden();
        $this->get(route('returns.create'))->assertForbidden();
        $this->assertStringContainsString('permesso', $this->postJson(route('till.cart.scan', $this->one), ['code' => $sale->code])->assertUnprocessable()->json('message'));

        // Un cambio è anche una vendita.
        $this->actingAs($role(['returns.create', 'stock.view']));
        $this->send($this->one, $exchange)->assertForbidden();
        $this->send($this->one, $draft)->assertOk();
    }
}
