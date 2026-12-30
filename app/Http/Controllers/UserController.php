<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\PinLoginRequest;
use App\Http\Requests\Users\UserRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Non c'è l'eliminazione: gli utenti si disattivano, così vendite e movimenti
 * conservano il loro autore.
 */
class UserController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('users/index', [
            'users' => User::query()
                ->with('role')
                ->orderByDesc('active')
                ->orderBy('name')
                ->get()
                ->map($this->present(...)),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('users/create', $this->formOptions());
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $user = User::create($request->attributesToSave());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Utente {$user->name} creato."]);

        return to_route('users.index');
    }

    public function edit(User $user): Response
    {
        return Inertia::render('users/edit', [
            'user' => $this->present($user),
            ...$this->formOptions(),
        ]);
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        $user->update($request->attributesToSave());

        // Un PIN nuovo toglie anche il blocco per troppi errori.
        if ($request->filled('pin')) {
            PinLoginRequest::unlock($user->id);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Utente {$user->name} aggiornato."]);

        return to_route('users.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function present(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role_id' => $user->role_id,
            'role' => $user->role->name,
            'active' => $user->active,
            'has_password' => $user->password !== null,
            'has_pin' => $user->pin_hash !== null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'roles' => Role::query()->orderByDesc('id')->get(['id', 'name']),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ];
    }
}
