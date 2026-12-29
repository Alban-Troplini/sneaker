<?php

namespace App\Services;

use App\Enums\PrintedDocument;
use App\Enums\PrintStatus;
use App\Exceptions\PrintRefused;
use App\Models\GoodsReceipt;
use App\Models\Invoice;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\Register;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\User;
use App\Models\Variant;
use App\Support\InvoicePdf;
use App\Support\LabelPdf;
use App\Support\PriceQuote;
use App\Support\ReceiptPdf;
use App\Support\ReturnReceiptPdf;
use App\Support\ShopSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Unico punto che crea i PDF, li scrive nella cartella di stampa e ne segue lo
 * stato. L'app non parla mai con le stampanti: un servizio esterno legge la
 * cartella, stampa e sposta il file in `stampati` o in `errori`.
 *
 * Va chiamato dopo aver salvato il documento, mai dentro la sua transazione:
 * un errore di stampa resta scritto nella stampa e non annulla niente.
 */
class PrintService
{
    public const PRINTED = 'stampati';

    public const FAILED = 'errori';

    /** Dopo questi giorni i file stampati si eliminano. */
    public const KEEP_DAYS = 30;

    /** Etichette in un solo PDF: di più, il server ci metterebbe troppo. */
    public const MAX_LABELS = 3000;

    /** I nomi creati da `fileName`: la pulizia non tocca altri file. */
    private const FILE_NAME = '/^\d+_\d{14}_[a-z0-9]{6}\.pdf$/';

    public function __construct(private ShopSettings $settings, private PricingService $pricing) {}

    /**
     * Un solo PDF con tutte le etichette. Se la cartella non va, la stampa
     * torna in stato di errore e si può ripetere.
     *
     * @param  array<int, int>  $quantities  etichette per id della variante
     * @param  bool  $promotionPrices  falso per il prezzo pieno anche durante una promozione
     */
    public function printLabels(Printer $printer, array $quantities, User $user, ?GoodsReceipt $receipt = null, bool $promotionPrices = false): PrintJob
    {
        return $this->send((new PrintJob)->forceFill([
            'printer_id' => $printer->id,
            'document_type' => PrintedDocument::Labels,
            'document_id' => $receipt?->id,
            'labels' => array_map(
                fn (int $id, int $qty) => ['variant_id' => $id, 'qty' => $qty],
                array_keys($quantities),
                $quantities,
            ),
            'promotion_prices' => $promotionPrices,
            'user_id' => $user->id,
        ]));
    }

    /**
     * La ricevuta di una vendita, sulla stampante della cassa indicata. Serve
     * anche per ristampare.
     */
    public function printReceipt(Sale $sale, Register $register, User $user): PrintJob
    {
        $printer = $this->usable($register->receiptPrinter, $register, 'le ricevute');

        return $this->printOnce(PrintedDocument::Receipt, $sale, $printer, $user, 'La ricevuta');
    }

    /**
     * La ricevuta di un reso, sulla stessa stampante di quelle di vendita.
     */
    public function printReturn(SaleReturn $return, Register $register, User $user): PrintJob
    {
        $printer = $this->usable($register->receiptPrinter, $register, 'le ricevute');

        return $this->printOnce(PrintedDocument::Return, $return, $printer, $user, 'La ricevuta di reso');
    }

    /**
     * La fattura o la nota di credito in A4, sulla stampante delle fatture della
     * cassa indicata.
     */
    public function printInvoice(Invoice $invoice, Register $register, User $user): PrintJob
    {
        $printer = $this->usable($register->invoicePrinter, $register, 'le fatture');

        return $this->printOnce(PrintedDocument::Invoice, $invoice, $printer, $user, 'La '.mb_strtolower($invoice->type->title()));
    }

    /**
     * Il PDF di una fattura, uguale per la stampa e per l'email: contiene solo
     * i dati salvati all'emissione.
     */
    public function invoicePdf(Invoice $invoice): string
    {
        return (new InvoicePdf($invoice))->output();
    }

    /**
     * L'ultima stampa della ricevuta, se c'è.
     */
    public function lastReceipt(Sale $sale): ?PrintJob
    {
        return $this->printsOf(PrintedDocument::Receipt, $sale->id)->first();
    }

    /**
     * L'ultima stampa della ricevuta di reso, se c'è.
     */
    public function lastReturn(SaleReturn $return): ?PrintJob
    {
        return $this->printsOf(PrintedDocument::Return, $return->id)->first();
    }

    /**
     * L'ultima stampa della fattura, se c'è.
     */
    public function lastInvoice(Invoice $invoice): ?PrintJob
    {
        return $this->printsOf(PrintedDocument::Invoice, $invoice->id)->first();
    }

    /**
     * L'ultima stampa di ogni fattura, per id della fattura.
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, PrintJob>
     */
    public function lastInvoices(array $ids): Collection
    {
        return PrintJob::query()
            ->whereIn('id', PrintJob::query()
                ->selectRaw('max(id)')
                ->where('document_type', PrintedDocument::Invoice)
                ->whereIn('document_id', $ids)
                ->groupBy('document_id'))
            ->get()
            ->keyBy('document_id');
    }

    /**
     * Se l'ultima stampa non è uscita riparte quella, così la carta non ne trova
     * due; se è già uscita, o è stata annullata, ne nasce un'altra.
     */
    private function printOnce(PrintedDocument $type, Sale|SaleReturn|Invoice $document, Printer $printer, User $user, string $name): PrintJob
    {
        $last = $this->printsOf($type, $document->id)->first();
        $this->sync($last === null ? [] : [$last]);

        $job = DB::transaction(function () use ($type, $document, $printer, $user, $name): PrintJob {
            // Con il documento bloccato, due ristampe insieme non creano due file.
            $document->newQuery()->lockForUpdate()->findOrFail($document->id);
            $job = $this->printsOf($type, $document->id)->lockForUpdate()->first();

            if ($job?->status === PrintStatus::Pending && ! $job->isLate()) {
                throw new PrintRefused("{$name} è già in attesa di stampa: aspetta qualche secondo.");
            }

            if ($job === null || in_array($job->status, [PrintStatus::Printed, PrintStatus::Cancelled], true)) {
                $job = (new PrintJob)->forceFill(['document_type' => $type, 'document_id' => $document->id]);
            } else {
                $this->withdraw($job);
            }

            $this->start($job->forceFill(['printer_id' => $printer->id, 'user_id' => $user->id]));

            return $job;
        });

        return $this->write($job);
    }

    private function usable(?Printer $printer, Register $register, string $documents): Printer
    {
        if ($printer === null || ! $printer->active) {
            throw new PrintRefused($printer === null
                ? "{$register->name} non ha una stampante per {$documents}."
                : "La stampante {$printer->name} di {$register->name} è disattivata.");
        }

        return $printer;
    }

    /**
     * Rifà il PDF con i dati e i prezzi di adesso. Una stampa non riuscita
     * riparte; una già riuscita o annullata resta nell'elenco e ne nasce un'altra.
     */
    public function repeat(PrintJob $job, User $user): PrintJob
    {
        if (! $job->printer->active) {
            throw new PrintRefused("La stampante {$job->printer->name} è disattivata: riattivala o stampa di nuovo scegliendone un'altra.");
        }

        if (in_array($job->status, [PrintStatus::Printed, PrintStatus::Cancelled], true)) {
            return $this->send($job->replicate()->forceFill(['user_id' => $user->id]));
        }

        $this->sync([$job]);

        if ($job->refresh()->status === PrintStatus::Printed) {
            throw new PrintRefused('Nel frattempo è stata stampata: non serve ripeterla.');
        }

        // Con la riga bloccata, due richieste insieme non stampano due volte.
        $job = DB::transaction(function () use ($job): PrintJob {
            $current = PrintJob::query()->lockForUpdate()->findOrFail($job->id);

            if ($current->status === PrintStatus::Pending && ! $current->isLate()) {
                throw new PrintRefused('Questa stampa è già in attesa: aspetta qualche secondo.');
            }

            if ($current->status === PrintStatus::Cancelled) {
                throw new PrintRefused('Nel frattempo è stata annullata: se serve ancora, ripetila di nuovo.');
            }

            $this->withdraw($current);
            $this->start($current);

            return $current;
        });

        return $this->write($job);
    }

    /**
     * Rinuncia a una stampa in attesa o non riuscita e toglie il suo file dalla
     * cartella. Il documento resta com'è e si può stampare di nuovo.
     */
    public function cancel(PrintJob $job): void
    {
        $this->sync([$job]);

        // Con la riga bloccata, nessuno la ripete mentre si annulla.
        DB::transaction(function () use ($job): void {
            $current = PrintJob::query()->lockForUpdate()->findOrFail($job->id);

            if ($current->status === PrintStatus::Cancelled) {
                return;
            }

            if ($current->status === PrintStatus::Printed) {
                throw new PrintRefused('È già stata stampata: non si può più annullare.');
            }

            // Senza la cartella il file resterebbe lì, e uscirebbe quando torna.
            if ($current->status === PrintStatus::Pending && ! is_dir($this->settings->printFolder())) {
                throw new PrintRefused($this->missingFolder($this->settings->printFolder()).' Senza, la stampa non si può annullare.');
            }

            $this->withdraw($current);
            $current->forceFill(['status' => PrintStatus::Cancelled, 'error' => null])->save();
        });
    }

    /**
     * Legge dalla cartella lo stato delle stampe. Se un file non c'è da nessuna
     * parte, o la cartella non si raggiunge, lo stato resta quello di prima.
     *
     * @param  iterable<PrintJob>  $jobs
     */
    public function sync(iterable $jobs): void
    {
        $folder = $this->settings->printFolder();
        $reachable = null;
        clearstatcache();

        foreach ($jobs as $job) {
            // Una stampa riuscita è definitiva: il suo file dopo un po' si elimina.
            if ($job->status === PrintStatus::Printed) {
                continue;
            }

            // Si controlla una volta sola: una cartella di rete spenta risponde lentamente.
            if (! ($reachable ??= is_dir($folder))) {
                return;
            }

            $status = match (true) {
                is_file($this->path($folder, self::PRINTED, $job->file_name)) => PrintStatus::Printed,
                is_file($this->path($folder, self::FAILED, $job->file_name)) => PrintStatus::Failed,
                is_file($this->path($folder, $job->file_name)) => PrintStatus::Pending,
                default => $job->status,
            };

            // Annullata quando il servizio aveva già preso il file: cambia solo se è uscita davvero.
            if ($job->status === PrintStatus::Cancelled && $status !== PrintStatus::Printed) {
                continue;
            }

            if ($status === $job->status) {
                continue;
            }

            // Se intanto è stata ripetuta, il nome del file è un altro e la riga non si tocca.
            PrintJob::query()->whereKey($job->id)->where('file_name', $job->file_name)->update(['status' => $status, 'error' => null]);
            $job->forceFill(['status' => $status, 'error' => null])->syncOriginal();
        }
    }

    /**
     * Aggiorna tutte le stampe ancora in attesa.
     */
    public function syncPending(): void
    {
        $this->sync(PrintJob::query()->where('status', PrintStatus::Pending)->get());
    }

    /**
     * Perché ora non si può stampare, in parole semplici. Null se va tutto bene.
     */
    public function folderProblem(): ?string
    {
        $folder = $this->settings->printFolder();

        return match (true) {
            ! is_dir($folder) => $this->missingFolder($folder),
            ! is_writable($folder) => $this->lockedFolder($folder),
            default => null,
        };
    }

    /**
     * Come `folderProblem`, ma scrive davvero un file di prova: su Windows è
     * l'unico modo sicuro per sapere se si può.
     */
    public function testFolder(string $folder): ?string
    {
        if (! is_dir($folder)) {
            return $this->missingFolder($folder);
        }

        $file = $this->path($folder, 'prova_'.Str::lower(Str::random(6)).'.tmp');

        if (@file_put_contents($file, 'prova') === false) {
            return $this->lockedFolder($folder);
        }

        @unlink($file);

        return null;
    }

    /**
     * Elimina i file stampati da più di trenta giorni.
     *
     * @return int file eliminati
     */
    public function clean(): int
    {
        $folder = $this->settings->printFolder();

        if (! is_dir($folder)) {
            throw new RuntimeException($this->missingFolder($folder));
        }

        // Prima lo stato: senza il file non si saprebbe più se è stata stampata.
        $this->sync(PrintJob::query()->whereNot('status', PrintStatus::Printed)->lazyById());

        $printed = $this->path($folder, self::PRINTED);
        $limit = now()->subDays(self::KEEP_DAYS)->getTimestamp();
        $deleted = 0;

        foreach (is_dir($printed) ? (scandir($printed) ?: []) : [] as $name) {
            $file = $this->path($printed, $name);

            if (preg_match(self::FILE_NAME, $name) === 1 && filemtime($file) < $limit && @unlink($file)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    private function send(PrintJob $job): PrintJob
    {
        $this->start($job);

        return $this->write($job);
    }

    /**
     * La riga nasce prima del file: così nessun file resta senza la sua stampa.
     */
    private function start(PrintJob $job): void
    {
        $job->forceFill([
            'file_name' => $this->fileName($job->printer_id),
            'status' => PrintStatus::Pending,
            'error' => null,
            'sent_at' => now(),
        ])->save();
    }

    private function write(PrintJob $job): PrintJob
    {
        try {
            $this->put($job->file_name, $this->pdf($job));

            // Annullata mentre si creava il PDF: il file appena scritto non deve uscire.
            if (PrintJob::query()->whereKey($job->id)->where('status', PrintStatus::Cancelled)->exists()) {
                $this->withdraw($job);
                $job->refresh();
            }
        } catch (PrintRefused $refused) {
            $this->fail($job, $refused->getMessage());
        } catch (Throwable $exception) {
            report($exception);
            $this->fail($job, 'Il PDF non è stato creato per un errore dell\'app. Riprova; se succede ancora, il dettaglio è in storage/logs.');
        }

        return $job;
    }

    private function fail(PrintJob $job, string $reason): void
    {
        $job->forceFill(['status' => PrintStatus::Failed, 'error' => $reason])->save();
    }

    private function pdf(PrintJob $job): string
    {
        return match ($job->document_type) {
            PrintedDocument::Labels => $this->labels($job),
            PrintedDocument::Receipt => $this->receipt($job),
            PrintedDocument::Return => $this->returnReceipt($job),
            PrintedDocument::Invoice => $this->invoicePdf(Invoice::query()->findOrFail($job->document_id)),
        };
    }

    private function receipt(PrintJob $job): string
    {
        $sale = Sale::query()
            ->with(['session.register', 'user', 'payments', 'exchangedFrom', 'lines.variant.size', 'lines.variant.product.brand', 'lines.promotion'])
            ->findOrFail($job->document_id);

        return (new ReceiptPdf($job->printer()->firstOrFail(), $sale, $this->settings->company()))->output();
    }

    private function returnReceipt(PrintJob $job): string
    {
        $return = SaleReturn::query()
            ->with([
                'session.register', 'user', 'sale', 'payments', 'exchangeSale.payments', 'creditNote',
                'lines.saleLine.variant.size', 'lines.saleLine.variant.product.brand',
            ])
            ->findOrFail($job->document_id);

        return (new ReturnReceiptPdf($job->printer()->firstOrFail(), $return, $this->settings->company()))->output();
    }

    /**
     * @return Builder<PrintJob> dalla più recente
     */
    private function printsOf(PrintedDocument $type, int $id): Builder
    {
        return PrintJob::query()
            ->where('document_type', $type)
            ->where('document_id', $id)
            ->orderByDesc('id');
    }

    /**
     * Le etichette dello stesso articolo stanno vicine, in ordine di taglia.
     */
    private function labels(PrintJob $job): string
    {
        $copies = array_column($job->labels ?? [], 'qty', 'variant_id');
        $pdf = new LabelPdf($job->printer);

        $variants = Variant::query()
            ->with(['size', 'product.brand'])
            ->whereKey(array_keys($copies))
            ->get()
            ->sortBy([['product.name', 'asc'], ['product_id', 'asc'], ['color', 'asc'], ['size.sort_order', 'asc']]);

        $quotes = $this->pricing->quotes($variants);
        $lowest = $job->promotion_prices ? $this->pricing->lowest($variants) : [];

        foreach ($variants as $variant) {
            $quote = $quotes[$variant->id];
            $pdf->add(
                $variant->label(),
                $job->promotion_prices ? $quote : new PriceQuote($quote->listCents, $quote->listCents),
                $variant->qr_code,
                $copies[$variant->id],
                $lowest[$variant->id] ?? null,
            );
        }

        return $pdf->output();
    }

    /**
     * Il file nasce .tmp e diventa .pdf solo quando è completo: il servizio di
     * stampa non legge mai un file a metà.
     */
    private function put(string $name, string $content): void
    {
        $folder = $this->settings->printFolder();

        if (! is_dir($folder)) {
            throw new PrintRefused($this->missingFolder($folder));
        }

        foreach ([self::PRINTED, self::FAILED] as $child) {
            $path = $this->path($folder, $child);

            if (! is_dir($path)) {
                @mkdir($path);
            }
        }

        $file = $this->path($folder, $name);
        $draft = Str::replaceEnd('.pdf', '.tmp', $file);

        if (@file_put_contents($draft, $content) !== strlen($content) || ! @rename($draft, $file)) {
            @unlink($draft);

            throw new PrintRefused($this->lockedFolder($folder));
        }
    }

    /**
     * Toglie il file ancora in attesa, altrimenti con la ripetizione le stampe
     * sarebbero due. Se il servizio lo sta leggendo, Windows non lo lascia
     * eliminare.
     */
    private function withdraw(PrintJob $job): void
    {
        $file = $this->path($this->settings->printFolder(), $job->file_name);

        if (is_file($file) && ! @unlink($file)) {
            throw new PrintRefused('Il servizio di stampa sta usando questo file: riprova tra poco.');
        }
    }

    /**
     * Per esempio 3_20270115103045_a7k2q9.pdf: il servizio riconosce la
     * stampante dal numero prima del primo trattino basso.
     */
    private function fileName(int $printerId): string
    {
        return implode('_', [$printerId, now()->format('YmdHis'), Str::lower(Str::random(6))]).'.pdf';
    }

    private function path(string $folder, string ...$parts): string
    {
        return implode(DIRECTORY_SEPARATOR, [rtrim($folder, '/\\'), ...$parts]);
    }

    private function missingFolder(string $folder): string
    {
        return "La cartella di stampa {$folder} non esiste o non si raggiunge.";
    }

    private function lockedFolder(string $folder): string
    {
        return "L'app non riesce a scrivere nella cartella di stampa {$folder}: controlla permessi e spazio libero.";
    }
}
