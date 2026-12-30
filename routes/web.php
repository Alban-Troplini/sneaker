<?php

use App\Enums\Permission;
use App\Http\Controllers\ArticleController;
use App\Http\Controllers\Auth\PinLoginController;
use App\Http\Controllers\Catalog\BrandController;
use App\Http\Controllers\Catalog\CategoryController;
use App\Http\Controllers\Catalog\PriceController;
use App\Http\Controllers\Catalog\ProductController;
use App\Http\Controllers\Catalog\ProductPhotoController;
use App\Http\Controllers\Catalog\PromotionController;
use App\Http\Controllers\Catalog\SizeSystemController;
use App\Http\Controllers\Catalog\VariantGridController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Invoices\InvoiceController;
use App\Http\Controllers\Invoices\SaleInvoiceController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\Printing\LabelController;
use App\Http\Controllers\Printing\PrinterController;
use App\Http\Controllers\Printing\PrintJobController;
use App\Http\Controllers\Ratings\CriteriaController;
use App\Http\Controllers\Ratings\ProductRatingController;
use App\Http\Controllers\Ratings\RatingController;
use App\Http\Controllers\Reports\AnomalyController;
use App\Http\Controllers\Reports\MarginController;
use App\Http\Controllers\Reports\ReturnController as ReturnReportController;
use App\Http\Controllers\Reports\SellerController as SellerReportController;
use App\Http\Controllers\Reports\SummaryController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\ShopSettingsController;
use App\Http\Controllers\Stock\AdjustmentController;
use App\Http\Controllers\Stock\GoodsReceiptController;
use App\Http\Controllers\Stock\LowStockController;
use App\Http\Controllers\Stock\ProductCostController;
use App\Http\Controllers\Stock\StockCountController;
use App\Http\Controllers\Stock\TransferController;
use App\Http\Controllers\Suppliers\ProductSupplierController;
use App\Http\Controllers\Suppliers\SupplierController;
use App\Http\Controllers\Till\CartController;
use App\Http\Controllers\Till\CheckoutController;
use App\Http\Controllers\Till\ClosingController;
use App\Http\Controllers\Till\RegisterController;
use App\Http\Controllers\Till\ReturnController;
use App\Http\Controllers\Till\TillController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\RequirePasswordAfterPin;
use Illuminate\Support\Facades\Route;

// Anche prima dell'accesso: si sceglie nella pagina del PIN e in quella con la password.
Route::put('lingua', LanguageController::class)->name('language.update');

Route::middleware('guest')->group(function () {
    Route::get('pin', [PinLoginController::class, 'show'])->name('pin.show');
    Route::post('pin', [PinLoginController::class, 'store'])->name('pin.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/', HomeController::class)->name('home');
    // La pagina provvisoria di prima: chi l'ha tra i preferiti arriva alla cassa.
    Route::redirect('inizio', '/cassa');
    Route::post('pin/cambia', [PinLoginController::class, 'change'])->name('pin.change');

    // Senza permesso: le foto servono anche al venditore, in cassa e nelle giacenze.
    Route::get('prodotti/{product}/foto', ProductPhotoController::class)->name('products.photo');

    Route::middleware('can:'.Permission::Sell->value)->group(function () {
        Route::get('cassa', [TillController::class, 'show'])->name('till.show');
        Route::post('cassa/scelta', [TillController::class, 'choose'])->name('till.choose');
        Route::get('cassa/articoli', [TillController::class, 'products'])->name('till.products');

        // La cassa sta nell'indirizzo: una scheda rimasta aperta non scrive nel carrello di un'altra.
        Route::get('cassa/{register}/carrello', [CartController::class, 'show'])->name('till.cart.show');
        Route::delete('cassa/{register}/carrello', [CartController::class, 'clear'])->name('till.cart.clear');
        Route::post('cassa/{register}/letture', [CartController::class, 'scan'])->name('till.cart.scan');
        Route::post('cassa/{register}/righe/{variant}', [CartController::class, 'add'])->name('till.cart.add');
        Route::put('cassa/{register}/righe/{variant}', [CartController::class, 'update'])->name('till.cart.update');
        Route::delete('cassa/{register}/righe/{variant}', [CartController::class, 'remove'])->name('till.cart.remove');
        Route::post('cassa/{register}/sospesi', [CartController::class, 'suspend'])->name('till.cart.suspend');
        Route::post('cassa/{register}/sospesi/{cart}', [CartController::class, 'resume'])->name('till.cart.resume');

        Route::post('cassa/{register}/apertura', [CheckoutController::class, 'open'])->name('till.open');
        Route::post('aperture/{session}/chiusura', [CheckoutController::class, 'close'])->name('till.close');
        Route::post('cassa/{register}/vendite', [CheckoutController::class, 'sell'])->name('till.sell');
        Route::middleware('can:'.Permission::IssueDocuments->value)->group(function () {
            Route::post('cassa/cliente', [CheckoutController::class, 'customer'])->name('till.customer');
            Route::post('cassa/{register}/vendite/{sale}/ricevuta', [CheckoutController::class, 'reprint'])->name('till.reprint');
            Route::post('cassa/{register}/vendite/{sale}/fattura/stampa', [CheckoutController::class, 'reprintInvoice'])->name('till.invoice.print');
            Route::post('cassa/{register}/vendite/{sale}/fattura/email', [CheckoutController::class, 'sendInvoice'])->name('till.invoice.email');
        });

        // Ognuno le proprie; l'amministratore quelle di tutti.
        Route::get('vendite', [SaleController::class, 'index'])->name('sales.index');
        Route::get('vendite/{sale}', [SaleController::class, 'show'])->whereNumber('sale')->name('sales.show');
        // Come le vendite: ognuno i propri numeri, l'amministratore quelli di tutti.
        Route::get('report', [SummaryController::class, 'index'])->name('reports.index');

        Route::middleware('can:'.Permission::IssueDocuments->value)->group(function () {
            Route::post('vendite/{sale}/ricevuta', [SaleController::class, 'reprint'])->name('sales.reprint');

            // Chi vede la vendita può anche fatturarla, ristampare la fattura e inviarla.
            Route::get('vendite/{sale}/fattura', [SaleInvoiceController::class, 'create'])->name('sales.invoice.create');
            Route::post('vendite/{sale}/fattura', [SaleInvoiceController::class, 'store'])->name('sales.invoice.store');
            Route::post('fatture/{invoice}/stampa', [InvoiceController::class, 'reprint'])->name('invoices.print');
            Route::post('fatture/{invoice}/email', [InvoiceController::class, 'send'])->name('invoices.email');
        });
    });

    // Un reso si apre anche da una vendita di altri; dopo, ognuno vede i propri.
    Route::middleware('can:'.Permission::HandleReturns->value)->group(function () {
        Route::get('resi', [ReturnController::class, 'index'])->name('returns.index');
        Route::get('resi/nuovo', [ReturnController::class, 'create'])->name('returns.create');
        Route::get('resi/articolo', [ReturnController::class, 'item'])->name('returns.item');
        Route::post('cassa/{register}/resi', [ReturnController::class, 'store'])->name('returns.store');
        Route::get('resi/{return}', [ReturnController::class, 'show'])->whereNumber('return')->name('returns.show');
        Route::post('resi/{return}/ricevuta', [ReturnController::class, 'reprint'])->name('returns.reprint');
    });

    Route::middleware('can:'.Permission::ViewStock->value)->group(function () {
        Route::get('articoli', [ArticleController::class, 'index'])->name('articles.index');
        // Prima di `articoli/{variant}`, che altrimenti prenderebbe "elenco" per un codice.
        Route::get('articoli/elenco', [ArticleController::class, 'list'])->name('articles.list');
        Route::get('articoli/{variant:qr_code}', [ArticleController::class, 'show'])->name('articles.show');
        Route::get('articoli/{variant:qr_code}/qr', [ArticleController::class, 'qr'])->name('articles.qr');
    });

    Route::middleware('can:'.Permission::TransferStock->value)->group(function () {
        Route::get('trasferimenti', [TransferController::class, 'index'])->name('transfers.index');
        Route::get('trasferimenti/nuovo', [TransferController::class, 'create'])->name('transfers.create');
        Route::post('trasferimenti', [TransferController::class, 'store'])->name('transfers.store');
        Route::get('trasferimenti/{transfer}', [TransferController::class, 'show'])->name('transfers.show');
    });
});

// Pagine dell'amministratore: ognuna dichiara il permesso che serve.
Route::middleware(['auth', RequirePasswordAfterPin::class])->group(function () {
    Route::get('dashboard', DashboardController::class)
        ->can(Permission::ViewAllReports)
        ->name('dashboard');

    Route::middleware('can:'.Permission::ViewAllReports->value)->group(function () {
        Route::get('fatture', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('fatture/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::get('chiusure', ClosingController::class)->name('closings.index');
        Route::get('vendite/tutte', [SaleController::class, 'unlock'])->name('sales.unlock');
        Route::get('resi/tutti', [ReturnController::class, 'unlock'])->name('returns.unlock');

        // Il CSV è la stessa pagina con `formato=csv`: stessi permessi e stessi numeri.
        Route::get('report/tutti', [SummaryController::class, 'unlock'])->name('reports.unlock');
        Route::get('report/venditori', SellerReportController::class)->name('reports.sellers');
        Route::get('report/resi', ReturnReportController::class)->name('reports.returns');
        Route::get('report/anomalie', AnomalyController::class)->name('reports.anomalies');
        Route::get('report/margini', MarginController::class)->can(Permission::ViewCosts)->name('reports.margins');

        Route::get('sotto-scorta', LowStockController::class)->name('low-stock.index');
    });

    Route::middleware('can:'.Permission::ManageCatalog->value)->group(function () {
        Route::get('prodotti', [ProductController::class, 'index'])->name('products.index');
        Route::get('prodotti/nuovo', [ProductController::class, 'create'])->name('products.create');
        Route::post('prodotti', [ProductController::class, 'store'])->name('products.store');
        Route::get('prodotti/{product}', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('prodotti/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::get('prodotti/{product}/varianti', [VariantGridController::class, 'edit'])->name('products.variants.edit');
        Route::put('prodotti/{product}/varianti', [VariantGridController::class, 'update'])->name('products.variants.update');
        Route::get('prodotti/{product}/prezzi', [PriceController::class, 'edit'])->name('products.prices.edit');
        Route::put('prodotti/{product}/prezzi', [PriceController::class, 'update'])->name('products.prices.update');

        Route::get('promozioni', [PromotionController::class, 'index'])->name('promotions.index');
        Route::get('promozioni/nuova', [PromotionController::class, 'create'])->name('promotions.create');
        Route::get('promozioni/articoli', [PromotionController::class, 'products'])->name('promotions.products');
        Route::post('promozioni', [PromotionController::class, 'store'])->name('promotions.store');
        Route::post('promozioni/anteprima', [PromotionController::class, 'preview'])->name('promotions.preview');
        Route::get('promozioni/{promotion}', [PromotionController::class, 'edit'])->whereNumber('promotion')->name('promotions.edit');
        Route::put('promozioni/{promotion}', [PromotionController::class, 'update'])->name('promotions.update');
        Route::delete('promozioni/{promotion}', [PromotionController::class, 'destroy'])->name('promotions.destroy');
        Route::put('promozioni/{promotion}/fine', [PromotionController::class, 'moveEnd'])->name('promotions.end');
        Route::post('promozioni/{promotion}/ferma', [PromotionController::class, 'stop'])->name('promotions.stop');

        Route::get('categorie', [CategoryController::class, 'index'])->name('categories.index');
        Route::get('categorie/nuova', [CategoryController::class, 'create'])->name('categories.create');
        Route::post('categorie', [CategoryController::class, 'store'])->name('categories.store');
        Route::get('categorie/{category}', [CategoryController::class, 'edit'])->name('categories.edit');
        Route::put('categorie/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::delete('categorie/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

        Route::get('marche', [BrandController::class, 'index'])->name('brands.index');
        Route::get('marche/nuova', [BrandController::class, 'create'])->name('brands.create');
        Route::post('marche', [BrandController::class, 'store'])->name('brands.store');
        Route::get('marche/{brand}', [BrandController::class, 'edit'])->name('brands.edit');
        Route::put('marche/{brand}', [BrandController::class, 'update'])->name('brands.update');
        Route::delete('marche/{brand}', [BrandController::class, 'destroy'])->name('brands.destroy');

        Route::get('taglie', [SizeSystemController::class, 'index'])->name('size-systems.index');
        Route::get('taglie/nuove', [SizeSystemController::class, 'create'])->name('size-systems.create');
        Route::post('taglie', [SizeSystemController::class, 'store'])->name('size-systems.store');
        Route::get('taglie/{sizeSystem}', [SizeSystemController::class, 'edit'])->name('size-systems.edit');
        Route::put('taglie/{sizeSystem}', [SizeSystemController::class, 'update'])->name('size-systems.update');
        Route::delete('taglie/{sizeSystem}', [SizeSystemController::class, 'destroy'])->name('size-systems.destroy');
    });

    Route::middleware('can:'.Permission::ManageRatings->value)->group(function () {
        Route::get('rating', [RatingController::class, 'index'])->name('ratings.index');
        Route::get('rating/confronto', [RatingController::class, 'compare'])->name('ratings.compare');
        Route::get('prodotti/{product}/rating', [ProductRatingController::class, 'edit'])->name('products.ratings.edit');
        Route::put('prodotti/{product}/rating', [ProductRatingController::class, 'update'])->name('products.ratings.update');
        Route::get('categorie/{category}/criteri', [CriteriaController::class, 'edit'])->name('categories.criteria.edit');
        Route::put('categorie/{category}/criteri', [CriteriaController::class, 'update'])->name('categories.criteria.update');
    });

    Route::middleware('can:'.Permission::ViewCosts->value)->group(function () {
        Route::get('fornitori', [SupplierController::class, 'index'])->name('suppliers.index');
        Route::get('fornitori/nuovo', [SupplierController::class, 'create'])->name('suppliers.create');
        Route::post('fornitori', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::get('fornitori/{supplier}', [SupplierController::class, 'edit'])->name('suppliers.edit');
        Route::put('fornitori/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');

        Route::get('prodotti/{product}/fornitori', [ProductSupplierController::class, 'edit'])->name('products.suppliers.edit');
        Route::put('prodotti/{product}/fornitori', [ProductSupplierController::class, 'update'])->name('products.suppliers.update');

        Route::get('prodotti/{product}/costi', [ProductCostController::class, 'show'])->name('products.costs.show');

        // Un carico mostra i costi: servono tutti e due i permessi.
        Route::middleware('can:'.Permission::ReceiveGoods->value)->group(function () {
            Route::get('carichi', [GoodsReceiptController::class, 'index'])->name('receipts.index');
            Route::get('carichi/nuovo', [GoodsReceiptController::class, 'create'])->name('receipts.create');
            Route::get('carichi/articoli', [GoodsReceiptController::class, 'products'])->name('receipts.products');
            Route::post('carichi', [GoodsReceiptController::class, 'store'])->name('receipts.store');
            Route::get('carichi/{receipt}', [GoodsReceiptController::class, 'show'])->name('receipts.show');
            Route::get('carichi/{receipt}/modifica', [GoodsReceiptController::class, 'edit'])->name('receipts.edit');
            Route::put('carichi/{receipt}', [GoodsReceiptController::class, 'update'])->name('receipts.update');
            Route::delete('carichi/{receipt}', [GoodsReceiptController::class, 'destroy'])->name('receipts.destroy');
            Route::post('carichi/{receipt}/conferma', [GoodsReceiptController::class, 'confirm'])->name('receipts.confirm');
        });
    });

    Route::middleware('can:'.Permission::AdjustStock->value)->group(function () {
        Route::get('rettifiche', [AdjustmentController::class, 'index'])->name('adjustments.index');
        Route::get('rettifiche/nuova', [AdjustmentController::class, 'create'])->name('adjustments.create');
        Route::post('rettifiche', [AdjustmentController::class, 'store'])->name('adjustments.store');

        Route::get('inventari', [StockCountController::class, 'index'])->name('stock-counts.index');
        Route::post('inventari', [StockCountController::class, 'store'])->name('stock-counts.store');
        Route::get('inventari/{count}', [StockCountController::class, 'show'])->name('stock-counts.show');
        Route::put('inventari/{count}', [StockCountController::class, 'update'])->name('stock-counts.update');
        Route::delete('inventari/{count}', [StockCountController::class, 'destroy'])->name('stock-counts.destroy');
        Route::post('inventari/{count}/zero', [StockCountController::class, 'zero'])->name('stock-counts.zero');
        Route::post('inventari/{count}/conferma', [StockCountController::class, 'confirm'])->name('stock-counts.confirm');
    });

    Route::middleware('can:'.Permission::PrintLabels->value)->group(function () {
        Route::get('etichette', [LabelController::class, 'create'])->name('labels.create');
        Route::post('etichette', [LabelController::class, 'store'])->name('labels.store');
        Route::get('stampe', [PrintJobController::class, 'index'])->name('prints.index');
        Route::post('stampe/{job}/ripeti', [PrintJobController::class, 'repeat'])->name('prints.repeat');
        Route::post('stampe/{job}/annulla', [PrintJobController::class, 'cancel'])->name('prints.cancel');
    });

    Route::middleware('can:'.Permission::ManageSettings->value)->group(function () {
        Route::get('stampanti', [PrinterController::class, 'index'])->name('printers.index');
        Route::get('stampanti/nuova', [PrinterController::class, 'create'])->name('printers.create');
        Route::post('stampanti', [PrinterController::class, 'store'])->name('printers.store');
        Route::get('stampanti/{printer}', [PrinterController::class, 'edit'])->name('printers.edit');
        Route::put('stampanti/{printer}', [PrinterController::class, 'update'])->name('printers.update');

        Route::get('casse', [RegisterController::class, 'index'])->name('registers.index');
        Route::get('casse/nuova', [RegisterController::class, 'create'])->name('registers.create');
        Route::post('casse', [RegisterController::class, 'store'])->name('registers.store');
        Route::get('casse/{register}', [RegisterController::class, 'edit'])->name('registers.edit');
        Route::put('casse/{register}', [RegisterController::class, 'update'])->name('registers.update');

        Route::get('impostazioni', [ShopSettingsController::class, 'edit'])->name('shop-settings.edit');
        Route::put('impostazioni', [ShopSettingsController::class, 'update'])->name('shop-settings.update');
        Route::put('impostazioni/resi', [ShopSettingsController::class, 'returns'])->name('shop-settings.returns');
        Route::put('impostazioni/azienda', [ShopSettingsController::class, 'company'])->name('shop-settings.company');
        Route::put('impostazioni/email', [ShopSettingsController::class, 'mailbox'])->name('shop-settings.mailbox');
        Route::post('impostazioni/email/prova', [ShopSettingsController::class, 'testMailbox'])->name('shop-settings.mailbox.test');

        Route::get('utenti', [UserController::class, 'index'])->name('users.index');
        Route::get('utenti/nuovo', [UserController::class, 'create'])->name('users.create');
        Route::post('utenti', [UserController::class, 'store'])->name('users.store');
        Route::get('utenti/{user}', [UserController::class, 'edit'])->name('users.edit');
        Route::put('utenti/{user}', [UserController::class, 'update'])->name('users.update');
    });
});

// Galleria dei componenti comuni: solo in sviluppo e nei test.
if (app()->environment('local', 'testing')) {
    Route::inertia('componenti', 'componenti')->name('components');
}

require __DIR__.'/settings.php';
