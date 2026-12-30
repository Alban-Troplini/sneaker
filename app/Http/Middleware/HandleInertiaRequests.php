<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Models\User;
use App\Support\Languages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * La lingua fa parte della versione: quando cambia, anche con il PIN o da
     * un'altra cassa, la pagina successiva si ricarica tutta e la prende.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return App::getLocale().'-'.parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $this->user($request->user()),
            ],
            'languages' => Languages::options(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Solo i dati che servono all'interfaccia.
     *
     * @return array<string, mixed>|null
     */
    private function user(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->name,
            'has_password' => $user->password !== null,
            'permissions' => array_values(array_map(
                fn (Permission $permission) => $permission->value,
                array_filter(Permission::cases(), $user->hasPermission(...)),
            )),
        ];
    }
}
