<?php

namespace App\Http\Controllers\Till;

use App\Http\Controllers\Controller;
use App\Models\RegisterSession;
use App\Support\PageLinks;
use App\Support\SessionTotals;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Le chiusure di cassa, solo da leggere.
 */
class ClosingController extends Controller
{
    private const PER_PAGE = 25;

    public function __invoke(): Response
    {
        $closings = RegisterSession::query()
            ->whereNotNull('closed_at')
            ->with(['register', 'opener', 'closer'])
            ->orderByDesc('closed_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        $totals = SessionTotals::of(array_column($closings->items(), 'id'));

        return Inertia::render('closings/index', [
            'closings' => array_map(fn (RegisterSession $session) => [
                ...$session->only(['id', 'opening_cents', 'expected_cents', 'counted_cents']),
                ...$totals[$session->id],
                'register' => $session->register->name,
                'opened_at' => $session->opened_at->toIso8601String(),
                'opened_by' => $session->opener->name,
                'closed_at' => $session->closed_at?->toIso8601String(),
                'closed_by' => $session->closer?->name,
            ], $closings->items()),
            'pagination' => PageLinks::from($closings),
        ]);
    }
}
