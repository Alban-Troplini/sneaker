<?php

namespace App\Http\Controllers;

use App\Http\Requests\ShopSettingsRequest;
use App\Services\PrintService;
use App\Support\ShopSettings;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Impostazioni del negozio. Giorni di reso e dati dell'azienda si aggiungono
 * qui con le tappe che li usano.
 */
class ShopSettingsController extends Controller
{
    public function edit(ShopSettings $settings, PrintService $prints): Response
    {
        return Inertia::render('shop-settings/edit', [
            'settings' => ['print_folder' => $settings->printFolder()],
            'folder_problem' => $prints->folderProblem(),
        ]);
    }

    public function update(ShopSettingsRequest $request, ShopSettings $settings): RedirectResponse
    {
        $settings->setPrintFolder($request->validated('print_folder'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Impostazioni salvate: l\'app riesce a scrivere nella cartella.']);

        return to_route('shop-settings.edit');
    }
}
