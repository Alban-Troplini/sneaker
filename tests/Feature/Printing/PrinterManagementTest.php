<?php

namespace Tests\Feature\Printing;

use App\Models\Printer;
use App\Models\User;
use App\Support\ShopSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesPrintFolder;
use Tests\TestCase;

class PrinterManagementTest extends TestCase
{
    use RefreshDatabase, UsesPrintFolder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function data(array $changes = []): array
    {
        return [
            'name' => 'Etichette grandi',
            'type' => 'etichette',
            'paper_width_mm' => '60',
            'paper_height_mm' => '40',
            'system_name' => '',
            'active' => true,
            ...$changes,
        ];
    }

    public function test_the_migration_creates_the_three_printers()
    {
        $this->get(route('printers.index'))->assertInertia(fn (Assert $page) => $page
            ->component('printers/index')
            ->has('printers', 3)
            ->where('printers.0.paper_width_mm', 50)
            ->where('printers.0.paper_height_mm', 30)
            ->where('printers.1.paper_width_mm', 80)
            ->where('printers.1.paper_height_mm', null)
            ->where('printers.2.paper_width_mm', 210)
            ->where('printers.2.paper_height_mm', 297));
    }

    public function test_a_printer_is_created_changed_and_disabled()
    {
        $this->post(route('printers.store'), $this->data())->assertSessionHasNoErrors()->assertRedirect(route('printers.index'));
        $printer = Printer::query()->latest('id')->firstOrFail();
        $this->get(route('printers.edit', $printer))->assertOk();

        // Il tipo non si cambia più, anche se arriva.
        $this->put(route('printers.update', $printer), $this->data(['type' => 'fatture', 'paper_width_mm' => 57, 'system_name' => 'Modello X', 'active' => false]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('printers', [
            'id' => $printer->id, 'type' => 'etichette', 'paper_width_mm' => 57, 'paper_height_mm' => 40,
            'system_name' => 'Modello X', 'active' => false,
        ]);
        $this->assertFalse(Route::has('printers.destroy'));
    }

    public function test_receipt_paper_has_no_height()
    {
        $this->post(route('printers.store'), $this->data(['name' => 'Cassa 2', 'type' => 'ricevute', 'paper_width_mm' => 58, 'paper_height_mm' => '']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('printers', ['name' => 'Cassa 2', 'paper_width_mm' => 58, 'paper_height_mm' => null]);
    }

    public function test_wrong_printers_are_refused()
    {
        foreach ([
            'name' => 'Etichette', 'type' => 'altro', 'paper_width_mm' => 20, 'paper_height_mm' => '',
        ] as $field => $value) {
            $this->post(route('printers.store'), $this->data([$field => $value]))->assertSessionHasErrors($field);
        }
        $this->post(route('printers.store'), $this->data(['type' => ['x']]))->assertSessionHasErrors('type');
        $this->post(route('printers.store'), $this->data(['paper_width_mm' => '50,8']))->assertSessionHasErrors('paper_width_mm');

        $this->assertDatabaseCount('printers', 3);
    }

    public function test_the_print_folder_is_tried_before_saving()
    {
        $other = $this->folder.DIRECTORY_SEPARATOR.'altra';
        $save = fn (string $folder) => $this->put(route('shop-settings.update'), ['print_folder' => $folder]);

        $save($other)->assertSessionHasErrors(['print_folder' => "La cartella di stampa {$other} non esiste o non si raggiunge."]);
        $save('scontrini')->assertSessionHasErrors('print_folder');
        $save('')->assertSessionHasErrors('print_folder');
        $this->assertSame($this->folder, app(ShopSettings::class)->printFolder());

        mkdir($other);
        $save($other)->assertSessionHasNoErrors()->assertRedirect(route('shop-settings.edit'));

        $this->assertSame($other, app(ShopSettings::class)->printFolder());
        $this->assertSame([], glob($other.DIRECTORY_SEPARATOR.'*'));
        $this->get(route('shop-settings.edit'))->assertInertia(fn (Assert $page) => $page
            ->component('shop-settings/edit')
            ->where('settings.print_folder', $other)
            ->where('folder_problem', null));
    }

    public function test_sellers_cannot_open_or_use_these_pages()
    {
        $printer = Printer::query()->firstOrFail();
        $this->actingAs(User::factory()->create());

        foreach ([
            route('labels.create'), route('prints.index'), route('printers.index'), route('printers.create'),
            route('printers.edit', $printer), route('shop-settings.edit'),
        ] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('labels.store'))->assertForbidden();
        $this->post(route('printers.store'), $this->data())->assertForbidden();
        $this->put(route('printers.update', $printer), $this->data())->assertForbidden();
        $this->put(route('shop-settings.update'), ['print_folder' => $this->folder])->assertForbidden();
    }
}
