<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\GoodsReceipt;
use App\Models\Invoice;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\StockCount;
use App\Models\Transfer;
use App\Models\User;
use App\Support\Languages;
use App\Support\ShopTranslator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // L'italiano è la chiave delle traduzioni e la lingua di riserva.
        $this->app->extend('translator', function (Translator $translator): ShopTranslator {
            $shop = new ShopTranslator($translator->getLoader(), $translator->getLocale());
            $shop->setFallback(Languages::DEFAULT);

            return $shop;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configurePermissions();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // I documenti da cui nascono i movimenti: nel database va il nome breve, non la classe.
        Relation::enforceMorphMap([
            'goods_receipt' => GoodsReceipt::class,
            'transfer' => Transfer::class,
            'stock_count' => StockCount::class,
            'sale' => Sale::class,
            'return' => SaleReturn::class,
            'invoice' => Invoice::class,
        ]);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Senza `uncompromised`: chiederebbe a un sito esterno, che dal server non si raggiunge.
        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
            : null,
        );
    }

    /**
     * Ogni permesso è un gate: `can:settings.manage` nelle rotte, `Gate::allows()` nel codice.
     */
    protected function configurePermissions(): void
    {
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user) => $user->hasPermission($permission));
        }
    }
}
