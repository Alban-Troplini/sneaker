<?php

namespace App\Http\Controllers;

use App\Http\Requests\CompanyRequest;
use App\Http\Requests\Invoices\RecipientRequest;
use App\Http\Requests\MailboxRequest;
use App\Http\Requests\ShopSettingsRequest;
use App\Services\PrintService;
use App\Services\ShopMailService;
use App\Support\ShopSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Impostazioni del negozio: ogni riquadro si salva da solo.
 */
class ShopSettingsController extends Controller
{
    public function __construct(private ShopSettings $settings) {}

    public function edit(PrintService $prints, ShopMailService $mail): Response
    {
        $company = $this->settings->company();
        $mailbox = $this->settings->mailbox();

        return Inertia::render('shop-settings/edit', [
            'settings' => [
                'print_folder' => $this->settings->printFolder(),
                'return_days' => $this->settings->returnDays(),
            ],
            'max_return_days' => ShopSettings::MAX_RETURN_DAYS,
            'folder_problem' => $prints->folderProblem(),
            'company' => $company->toArray(),
            'missing' => $company->missing(),
            'mailbox' => [
                'host' => $mailbox->host,
                'port' => $mailbox->port,
                'encryption' => $mailbox->encryption,
                'username' => $mailbox->username,
                'from' => $mailbox->from,
                // La password non torna mai alla pagina: si dice solo se c'è.
                'has_password' => $mailbox->password !== null,
            ],
            'mail_ready' => $mail->isReady(),
        ]);
    }

    public function update(ShopSettingsRequest $request): RedirectResponse
    {
        $this->settings->setPrintFolder($request->validated('print_folder'));

        return $this->saved('Cartella salvata: l\'app riesce a scriverci.');
    }

    public function returns(Request $request): RedirectResponse
    {
        $data = $request->validate(
            ['return_days' => ['required', 'integer', 'between:1,'.ShopSettings::MAX_RETURN_DAYS]],
            ['return_days.*' => 'Scrivi un numero di giorni da 1 a '.ShopSettings::MAX_RETURN_DAYS.'.'],
        );
        $this->settings->setReturnDays((int) $data['return_days']);

        return $this->saved('Termine di reso salvato.');
    }

    public function company(CompanyRequest $request): RedirectResponse
    {
        $this->settings->setCompany($request->validated());

        return $this->saved('Dati dell\'azienda salvati. Le fatture già emesse non cambiano.');
    }

    public function mailbox(MailboxRequest $request): RedirectResponse
    {
        $this->settings->setMailbox($request->safe(['host', 'port', 'encryption', 'username', 'from']), $request->newPassword());

        return $this->saved('Casella salvata. Invia un\'email di prova per controllarla.');
    }

    /**
     * Qui si aspetta il server: chi imposta la casella deve sapere subito com'è andata.
     */
    public function testMailbox(RecipientRequest $request, ShopMailService $mail): RedirectResponse
    {
        if (! $mail->isReady()) {
            throw ValidationException::withMessages(['email' => 'Prima salva i dati della casella.']);
        }

        try {
            $mail->sendTest($request->recipient());
        } catch (TransportExceptionInterface $exception) {
            throw ValidationException::withMessages(['email' => $mail->explain($exception)]);
        }

        return $this->saved("Email di prova inviata a {$request->recipient()}.");
    }

    private function saved(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('shop-settings.edit');
    }
}
