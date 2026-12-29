<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Http\JsonResponse;

/**
 * Un incasso, un'apertura o una chiusura che non si può fare: non è stato
 * salvato niente e il messaggio dice perché.
 */
class TillRefused extends DomainException
{
    /**
     * @param  bool  $changed  vero se gli importi mostrati non valgono più: vanno riletti e confermati
     */
    public function __construct(string $message, public readonly bool $changed = false)
    {
        parent::__construct($message);
    }

    public function report(): bool
    {
        // Non è un guasto: non va nei log.
        return true;
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'changed' => $this->changed], 422);
    }
}
