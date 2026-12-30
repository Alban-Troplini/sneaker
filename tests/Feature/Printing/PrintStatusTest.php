<?php

namespace Tests\Feature\Printing;

use App\Enums\PrintStatus;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\User;
use App\Models\Variant;
use App\Services\PrintService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesPrintFolder;
use Tests\TestCase;

class PrintStatusTest extends TestCase
{
    use RefreshDatabase, UsesPrintFolder;

    private User $admin;

    private PrintService $prints;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
        $this->prints = app(PrintService::class);
    }

    private function job(): PrintJob
    {
        return $this->prints->printLabels(
            Printer::query()->where('type', 'etichette')->sole(),
            [Variant::factory()->create()->id => 2],
            $this->admin,
        );
    }

    public function test_the_status_follows_the_folder_of_the_file()
    {
        [$waiting, $printed, $failed] = [$this->job(), $this->job(), $this->job()];
        $this->moveTo(PrintService::PRINTED, $printed);
        $this->moveTo(PrintService::FAILED, $failed);

        $this->get(route('prints.index'))->assertInertia(fn (Assert $page) => $page
            ->component('prints/index')
            ->where('jobs.0.status', 'errore')
            ->where('jobs.1.status', 'stampata')
            ->where('jobs.2.status', 'in_attesa')
            ->where('jobs.2.pages', 2)
            ->where('jobs.2.late', false)
            ->where('pending', true)
            ->where('late', 0)
            ->where('folder_problem', null));

        $this->assertSame(PrintStatus::Pending, $waiting->refresh()->status);
        $this->assertSame(PrintStatus::Printed, $printed->refresh()->status);
        $this->assertSame(PrintStatus::Failed, $failed->refresh()->status);
    }

    public function test_a_failed_file_put_back_by_hand_is_followed_again()
    {
        $job = $this->job();
        $this->moveTo(PrintService::FAILED, $job);
        $this->prints->sync([$job]);
        $this->assertSame(PrintStatus::Failed, $job->refresh()->status);

        File::move($this->printPath($job, PrintService::FAILED), $this->printPath($job));
        $this->get(route('prints.index'))->assertInertia(fn (Assert $page) => $page->where('jobs.0.status', 'in_attesa'));

        $this->moveTo(PrintService::PRINTED, $job);
        $this->get(route('prints.index'))->assertInertia(fn (Assert $page) => $page->where('jobs.0.status', 'stampata'));
    }

    public function test_after_two_minutes_a_waiting_print_is_reported()
    {
        $this->travelTo(now()->startOfSecond());
        $this->job();

        $this->travel(119)->seconds();
        $this->get(route('prints.index'))->assertInertia(fn (Assert $page) => $page->where('late', 0)->where('jobs.0.late', false));

        $this->travel(2)->seconds();
        $this->get(route('prints.index'))->assertInertia(fn (Assert $page) => $page->where('late', 1)->where('jobs.0.late', true));
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->missing('prints')
            ->loadDeferredProps(fn (Assert $reload) => $reload->where('prints', ['failed' => 0, 'late' => 1, 'pending' => 1])));
    }

    public function test_an_unreachable_folder_is_explained_and_changes_no_status()
    {
        $job = $this->job();
        File::deleteDirectory($this->folder);

        $this->get(route('prints.index'))->assertInertia(fn (Assert $page) => $page
            ->where('jobs.0.status', 'in_attesa')
            ->where('folder_problem', "La cartella di stampa {$this->folder} non esiste o non si raggiunge."));

        $this->assertSame(PrintStatus::Pending, $job->refresh()->status);
    }

    public function test_a_file_that_cannot_be_written_leaves_nothing_behind()
    {
        $this->travelTo(now()->startOfSecond());
        // Al posto del file definitivo c'è già una cartella piena: rinominare non riesce.
        PrintJob::creating(function (PrintJob $job): void {
            File::makeDirectory($this->printPath($job));
            File::put($this->printPath($job).DIRECTORY_SEPARATOR.'x', 'x');
        });

        $job = $this->job();

        $this->assertSame(PrintStatus::Failed, $job->status);
        $this->assertStringContainsString("non riesce a scrivere nella cartella di stampa {$this->folder}", (string) $job->error);
        $this->assertSame([], File::glob($this->folder.DIRECTORY_SEPARATOR.'*.tmp'));
    }

    public function test_repeating_a_waiting_print_replaces_its_file()
    {
        $job = $this->job();
        $first = $job->file_name;

        $this->post(route('prints.repeat', $job))->assertInertiaFlash('toast.type', 'error');
        $this->assertSame([$first], $this->waitingFiles());

        $this->travel(3)->minutes();
        $this->post(route('prints.repeat', $job))->assertInertiaFlash('toast.type', 'success');

        $this->assertNotSame($first, $job->refresh()->file_name);
        $this->assertSame([$job->file_name], $this->waitingFiles());
        $this->assertFalse($job->isLate());
        $this->assertDatabaseCount('print_jobs', 1);
    }

    public function test_a_print_finished_in_the_meantime_is_not_repeated()
    {
        $job = $this->job();
        $this->travel(3)->minutes();
        $this->moveTo(PrintService::PRINTED, $job);

        $this->post(route('prints.repeat', $job))->assertInertiaFlash('toast.type', 'error');

        $this->assertSame(PrintStatus::Printed, $job->refresh()->status);
        $this->assertSame([], $this->waitingFiles());
    }

    public function test_repeating_a_failed_or_a_finished_print()
    {
        $failed = $this->job();
        $this->moveTo(PrintService::FAILED, $failed);
        $this->post(route('prints.repeat', $failed))->assertInertiaFlash('toast.type', 'success');
        $this->assertSame(PrintStatus::Pending, $failed->refresh()->status);
        $this->assertDatabaseCount('print_jobs', 1);

        $this->moveTo(PrintService::PRINTED, $failed);
        $this->get(route('prints.index'));
        $this->post(route('prints.repeat', $failed))->assertInertiaFlash('toast.type', 'success');

        $this->assertDatabaseCount('print_jobs', 2);
        $this->assertSame(PrintStatus::Printed, $failed->refresh()->status);
        $this->assertCount(1, $this->waitingFiles());
    }

    public function test_a_waiting_print_is_cancelled_and_its_file_disappears()
    {
        $job = $this->job();
        $this->assertCount(1, $this->waitingFiles());

        $this->post(route('prints.cancel', $job))->assertRedirect(route('prints.index'))->assertInertiaFlash('toast.type', 'success');
        $this->assertSame(PrintStatus::Cancelled, $job->refresh()->status);
        $this->assertSame([], $this->waitingFiles());

        // Non è più un problema da segnalare, e annullarla due volte non cambia niente.
        $this->travel(5)->minutes();
        $this->post(route('prints.cancel', $job))->assertInertiaFlash('toast.type', 'success');
        $this->get(route('prints.index'))->assertInertia(fn (Assert $page) => $page
            ->where('late', 0)->where('pending', false)->where('jobs.0.status', 'annullata'));

        // Se serve ancora ne nasce un'altra.
        $this->post(route('prints.repeat', $job));
        $this->assertSame(PrintStatus::Cancelled, $job->refresh()->status);
        $this->assertCount(1, $this->waitingFiles());
        $this->assertDatabaseCount('print_jobs', 2);
    }

    public function test_a_failed_print_is_cancelled_too_but_a_finished_one_is_not()
    {
        $failed = $this->job();
        $this->moveTo(PrintService::FAILED, $failed);
        $this->post(route('prints.cancel', $failed))->assertInertiaFlash('toast.type', 'success');
        $this->assertSame(PrintStatus::Cancelled, $failed->refresh()->status);

        // Uscita un attimo prima di premere Annulla.
        $printed = $this->job();
        $this->moveTo(PrintService::PRINTED, $printed);
        $this->post(route('prints.cancel', $printed))->assertInertiaFlash('toast.type', 'error');
        $this->assertSame(PrintStatus::Printed, $printed->refresh()->status);
    }

    public function test_a_print_cancelled_while_the_service_was_printing_it_says_the_truth()
    {
        $job = $this->job();
        $file = File::get($this->printPath($job));
        File::delete($this->printPath($job));
        $this->post(route('prints.cancel', $job));
        File::put($this->printPath($job, PrintService::PRINTED), $file);

        $this->get(route('prints.index'))->assertInertia(fn (Assert $page) => $page->where('jobs.0.status', 'stampata'));
    }

    public function test_without_the_folder_a_waiting_print_is_not_cancelled()
    {
        $job = $this->job();
        File::moveDirectory($this->folder, $this->folder.'-spenta');
        $this->post(route('prints.cancel', $job))->assertInertiaFlash('toast.type', 'error');
        File::moveDirectory($this->folder.'-spenta', $this->folder);

        $this->assertSame(PrintStatus::Pending, $job->refresh()->status);
    }

    public function test_sellers_cannot_cancel_prints()
    {
        $job = $this->job();
        $this->actingAs(User::factory()->create())->post(route('prints.cancel', $job))->assertForbidden();
        $this->assertSame(PrintStatus::Pending, $job->refresh()->status);
    }

    public function test_a_disabled_printer_does_not_repeat()
    {
        $job = $this->job();
        $this->moveTo(PrintService::FAILED, $job);
        $job->printer->update(['active' => false]);

        $this->post(route('prints.repeat', $job))->assertInertiaFlash('toast.type', 'error');

        $this->assertSame([], $this->waitingFiles());
    }

    public function test_printed_files_are_deleted_after_thirty_days()
    {
        [$old, $recent, $failed] = [$this->job(), $this->job(), $this->job()];
        $this->moveTo(PrintService::PRINTED, $old);
        $this->moveTo(PrintService::PRINTED, $recent);
        $this->moveTo(PrintService::FAILED, $failed);
        $other = $this->folder.DIRECTORY_SEPARATOR.PrintService::PRINTED.DIRECTORY_SEPARATOR.'appunti.pdf';
        touch($other, now()->subDays(90)->getTimestamp());
        touch($this->printPath($old, PrintService::PRINTED), now()->subDays(31)->getTimestamp());
        touch($this->printPath($recent, PrintService::PRINTED), now()->subDays(29)->getTimestamp());
        touch($this->printPath($failed, PrintService::FAILED), now()->subDays(31)->getTimestamp());

        $this->artisan('app:clean-prints')->expectsOutputToContain('File eliminati: 1.')->assertSuccessful();

        $this->assertFileDoesNotExist($this->printPath($old, PrintService::PRINTED));
        $this->assertFileExists($this->printPath($recent, PrintService::PRINTED));
        $this->assertFileExists($this->printPath($failed, PrintService::FAILED));
        $this->assertFileExists($other);
        // Nessuno aveva aperto l'elenco: lo stato si legge prima di eliminare.
        $this->assertSame(PrintStatus::Printed, $old->refresh()->status);

        File::deleteDirectory($this->folder);
        $this->artisan('app:clean-prints')->assertFailed();
    }
}
