<?php

use App\Http\Controllers\Backoffice\CalendarController;
use App\Http\Controllers\Backoffice\CategoryController;
use App\Http\Controllers\Backoffice\DashboardController;
use App\Http\Controllers\Backoffice\EditorMediaController;
use App\Http\Controllers\Backoffice\InvoiceController;
use App\Http\Controllers\Backoffice\LoginController;
use App\Http\Controllers\Backoffice\OrderController;
use App\Http\Controllers\Backoffice\OrderInvoiceController;
use App\Http\Controllers\Backoffice\PartnerConsentController;
use App\Http\Controllers\Backoffice\PartnerController;
use App\Http\Controllers\Backoffice\PartnerReportController;
use App\Http\Controllers\Backoffice\PartnerUserController;
use App\Http\Controllers\Backoffice\ProductAvailabilityController;
use App\Http\Controllers\Backoffice\ProductClosedPeriodController;
use App\Http\Controllers\Backoffice\ProductController;
use App\Http\Controllers\Backoffice\ProductCustomerFieldController;
use App\Http\Controllers\Backoffice\ProductFaqController;
use App\Http\Controllers\Backoffice\ProductLinkController;
use App\Http\Controllers\Backoffice\ProductMediaController;
use App\Http\Controllers\Backoffice\ProductPriceVariationController;
use App\Http\Controllers\Backoffice\ProductRelatedController;
use App\Http\Controllers\Backoffice\ProductSpecialScheduleController;
use App\Http\Controllers\Backoffice\SettingsController;
use App\Http\Controllers\Backoffice\StatisticsController;
use App\Http\Controllers\Backoffice\TicketScannerController;
use App\Http\Controllers\Backoffice\TwoFactorController;
use App\Http\Controllers\Backoffice\UserController;
use App\Http\Controllers\Frontend\BookingController;
use App\Http\Controllers\Frontend\PaymentController;
use App\Http\Controllers\Frontend\SitemapController;
use App\Http\Controllers\Frontend\StripeWebhookController;
use App\Models\Partner;
use App\Models\Product;
use Illuminate\Support\Facades\Route;

$adminDomain = config('app.admin_domain');

// Root del dominio backoffice: senza questa override, la route "/" del gruppo
// token qui sotto matcha prima e restituisce un 401 JSON perché il dominio
// backoffice non ha un Partner associato.
Route::domain($adminDomain)->get('/', function () {
    return Auth::check() ? redirect()->route('dashboard') : redirect()->route('login');
});

Route::group(['prefix' => '/', 'middleware' => ['token', 'attribution']], function () {
    Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('partner.sitemap.index');
    Route::get('/sitemap-products.xml', [SitemapController::class, 'products'])->name('partner.sitemap.products');
    Route::get('/sitemap-pages.xml', [SitemapController::class, 'pages'])->name('partner.sitemap.pages');

    Route::get('/', [BookingController::class, 'index'])->name('booking.index');
    Route::get('/filter-products', [BookingController::class, 'filterProducts']);
    Route::get('/product/{productId}/available-times', [BookingController::class, 'getAvailableTimes']);
    Route::get('/product/{productId}/available-days', [BookingController::class, 'getAvailableDays']);
    Route::post('/cart/add', [BookingController::class, 'addToCart'])->name('booking.cart.add');
    Route::delete('/cart/remove', [BookingController::class, 'removeCart'])->name('booking.cart.remove');
    Route::post('/cart/customer', [BookingController::class, 'saveCustomer'])->name('booking.cart.customer');
    Route::get('/cart', [BookingController::class, 'cart'])->name('booking.cart');
    Route::get('/{slugProduct}_{productCode}.html', [BookingController::class, 'product'])->name('booking.product');

    // Payment routes
    Route::post('/payment/create-intent', [PaymentController::class, 'createIntent'])->name('payment.create-intent');
    Route::post('/payment/confirm', [PaymentController::class, 'confirm'])->name('payment.confirm');
    Route::post('/order/complete-free', [PaymentController::class, 'completeFree'])->name('order.complete-free');
    Route::get('/order/success/{orderNumber}', [PaymentController::class, 'success_payment'])->name('order.success');
});

// Stripe Webhook (fuori dal middleware CSRF)
Route::post('/stripe/webhook', [StripeWebhookController::class, 'handle'])->name('stripe.webhook');

// Pagine statiche partner (contatti, privacy-policy, cookie-policy, termini-condizioni).
// Risolte da dominio (whitelabel_domain) oppure da slug nel path (whitelabel_no_domain).
$partnerPages = array_keys(Partner::PAGES);
Route::get('/{page}', [BookingController::class, 'page'])
    ->whereIn('page', $partnerPages)
    ->name('partner.page');
Route::get('/{slug}/{page}', [BookingController::class, 'page'])
    ->whereIn('page', $partnerPages)
    ->name('partner.page.slug');

Route::domain($adminDomain)
    ->group(function () {

        Route::get('/', function () {
            if (Auth::check()) {
                return redirect()->route('dashboard');
            } else {
                return redirect()->route('login');
            }
        });
        Route::get('/login', [LoginController::class, 'index'])->name('login');
        Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:5,1');

        // Challenge 2FA: raggiungibile senza auth (user non ancora loggato),
        // mantiene l'id in sessione fino a verifica codice.
        Route::get('/two-factor-challenge', [TwoFactorController::class, 'challengeView'])->name('two-factor.challenge');
        Route::post('/two-factor-challenge', [TwoFactorController::class, 'challenge'])->middleware('throttle:10,1');

        // Pagina di test del widget stand-alone (debug). In produzione il widget è iniettato
        // dal plugin WordPress via <script src="widget.js"> + <div data-miticko-widget>.
        Route::get('/widget/booking/{productCode}', function (string $productCode) {
            $product = Product::where('id', (int) preg_replace('/\D/', '', $productCode))->first();
            abort_if(! $product, 404);

            return view('widget.booking', ['product' => $product]);
        })->name('widget.booking');

        Route::group(['middleware' => ['auth', 'force.password_change', 'require.2fa']], function () {
            Route::impersonate();
            Route::get('/index', [DashboardController::class, 'index'])->name('dashboard');
            Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
            Route::get('/change-password', [LoginController::class, 'change_password'])->name('change-password');
            Route::post('/reset-password', [LoginController::class, 'reset_password'])->name('reset-password');

            // Enrollment e gestione 2FA dell'utente corrente
            Route::get('/two-factor/setup', [TwoFactorController::class, 'setup'])->name('two-factor.setup');
            Route::post('/two-factor/enable', [TwoFactorController::class, 'enable'])->name('two-factor.enable');
            Route::get('/two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->name('two-factor.recovery-codes');
            Route::post('/two-factor/disable', [TwoFactorController::class, 'disable'])->name('two-factor.disable');

            // Reset 2FA di un altro utente (solo miticko-admin)
            Route::post('/users/{user}/two-factor/reset', [TwoFactorController::class, 'adminReset'])->name('users.two-factor.reset');

            // Impostazioni partner (utente con ruolo "partner"): rende la show del proprio partner.
            Route::get('/settings', [PartnerController::class, 'settings'])->name('settings');

            // Impostazioni Miticko (god): tab Generali (dati fiscali) + Gestione Aliquote IVA.
            Route::get('/admin-settings', [SettingsController::class, 'index'])->name('admin.settings');
            Route::post('/vat-rates', [SettingsController::class, 'storeVatRate'])->name('vat-rates.store');
            Route::put('/vat-rates/{vatRate}', [SettingsController::class, 'updateVatRate'])->name('vat-rates.update');
            Route::delete('/vat-rates/{vatRate}', [SettingsController::class, 'destroyVatRate'])->name('vat-rates.destroy');
            Route::post('/vat-rates/reorder', [SettingsController::class, 'reorderVatRates'])->name('vat-rates.reorder');
            Route::put('/admin-settings/role-permissions', [SettingsController::class, 'updateRolePermissions'])->name('admin.settings.role-permissions.update');

            // Ticket scanner (FAB)
            Route::get('tickets/scan/{code}', [TicketScannerController::class, 'scan'])->name('tickets.scan')->where('code', '[A-Za-z0-9]+');
            Route::put('tickets/batch-status', [TicketScannerController::class, 'batchStatus'])->name('tickets.batchStatus');
            Route::patch('tickets/{participant}/status', [TicketScannerController::class, 'updateStatus'])->name('tickets.updateStatus');

            // Calendario prenotazioni (settimana → giorno → slot → ordini).
            Route::get('calendar', [CalendarController::class, 'index'])->name('calendar.index');
            Route::get('calendar/week', [CalendarController::class, 'week'])->name('calendar.week');
            Route::get('calendar/day', [CalendarController::class, 'day'])->name('calendar.day');
            Route::get('calendar/slot/orders', [CalendarController::class, 'slotOrders'])->name('calendar.slot.orders');
            Route::get('calendar/orders/{order}', [CalendarController::class, 'orderDetail'])->name('calendar.order.detail');
            Route::put('calendar/participants/batch-status', [CalendarController::class, 'batchStatus'])->name('calendar.participants.batchStatus');

            // Endpoint AJAX per il form "Registra ordine".
            // IMPORTANTE: devono precedere le route parametriche orders/{order}/*
            // per non venire intercettate dal binding {order}.
            Route::get('orders/export', [OrderController::class, 'export'])->name('orders.export');
            Route::get('orders/create/partners', [OrderController::class, 'createPartners'])->name('orders.create.partners');
            Route::get('orders/create/products', [OrderController::class, 'createProducts'])->name('orders.create.products');
            Route::get('orders/create/availability/days', [OrderController::class, 'createAvailabilityDays'])->name('orders.create.availabilityDays');
            Route::get('orders/create/availability/slots', [OrderController::class, 'createAvailabilitySlots'])->name('orders.create.availabilitySlots');
            Route::get('orders/create/variants', [OrderController::class, 'createVariants'])->name('orders.create.variants');
            Route::get('orders/create/customers', [OrderController::class, 'createCustomers'])->name('orders.create.customers');

            Route::post('orders/{order}/payment-link', [OrderController::class, 'paymentLink'])->name('orders.paymentLink');
            Route::get('orders/{order}/invoice/preview', [OrderInvoiceController::class, 'preview'])->name('orders.invoice.preview');
            Route::post('orders/{order}/invoice', [OrderInvoiceController::class, 'store'])->name('orders.invoice.store');
            Route::post('orders/{order}/invoices/{invoice}/resend', [OrderInvoiceController::class, 'resend'])->name('orders.invoices.resend');
            Route::get('orders/{order}/invoices/logs', [OrderInvoiceController::class, 'logs'])->name('orders.invoices.logs');
            Route::get('orders/{order}/invoices/{invoice}/fatturapa.xml', [OrderInvoiceController::class, 'downloadXml'])->name('orders.invoices.xml');

            // Sezione Fatturazione (solo god + admin, controllato nel controller).
            // Vista order-centric: elenca gli ordini con stato fattura derivato (to_emit/not_required/sent/refunded).
            Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
            Route::any('invoices/data', [InvoiceController::class, 'data'])->name('invoices.data');
            Route::get('orders/{order}/preview', [OrderController::class, 'preview'])->name('orders.preview');
            Route::get('orders/{order}/receipt', [OrderController::class, 'downloadReceipt'])->name('orders.receipt');
            Route::post('orders/{order}/send-email', [OrderController::class, 'sendEmail'])->name('orders.sendEmail');
            Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
            Route::put('orders/{order}/customer-status', [OrderController::class, 'updateCustomerStatus'])->name('orders.updateCustomerStatus');
            Route::put('orders/{order}/notes', [OrderController::class, 'updateNotes'])->name('orders.updateNotes');
            Route::put('orders/{order}/customer', [OrderController::class, 'updateCustomer'])->name('orders.updateCustomer');
            Route::put('orders/{order}/booking', [OrderController::class, 'updateBooking'])->name('orders.updateBooking');
            Route::get('orders/{order}/availability/days', [OrderController::class, 'availabilityDays'])->name('orders.availabilityDays');
            Route::get('orders/{order}/availability/slots', [OrderController::class, 'availabilitySlots'])->name('orders.availabilitySlots');
            Route::resource('orders', OrderController::class)->except(['create']);
            Route::resource('products', ProductController::class);
            Route::get('products/{product}/price-variations', [ProductPriceVariationController::class, 'index'])->name('products.price-variations.index');
            Route::post('products/{product}/price-variations', [ProductPriceVariationController::class, 'store'])->name('products.price-variations.store');
            Route::put('products/{product}/price-variations/{variation}', [ProductPriceVariationController::class, 'update'])->name('products.price-variations.update');
            Route::delete('products/{product}/price-variations/{variation}', [ProductPriceVariationController::class, 'destroy'])->name('products.price-variations.destroy');
            Route::get('products/{product}/visit-info/translations', [ProductController::class, 'getVisitInfoTranslations'])->name('products.visit-info.translations.get');
            Route::put('products/{product}/visit-info/translations', [ProductController::class, 'saveVisitInfoTranslations'])->name('products.visit-info.translations.save');
            Route::get('products/{product}/public-meta/translations', [ProductController::class, 'getPublicMetaTranslations'])->name('products.public-meta.translations.get');
            Route::put('products/{product}/public-meta/translations', [ProductController::class, 'savePublicMetaTranslations'])->name('products.public-meta.translations.save');
            Route::post('products/{product}/variants/reorder', [ProductController::class, 'reorderVariants'])->name('products.variants.reorder');
            Route::post('products/{product}/variants', [ProductController::class, 'storeVariant'])->name('products.variants.store');
            Route::put('products/{product}/variants/{variant}', [ProductController::class, 'updateVariant'])->name('products.variants.update');
            Route::delete('products/{product}/variants/{variant}', [ProductController::class, 'destroyVariant'])->name('products.variants.destroy');
            Route::get('products/{product}/variants/{variant}/translations', [ProductController::class, 'getVariantTranslations'])->name('products.variants.translations.get');
            Route::put('products/{product}/variants/{variant}/translations', [ProductController::class, 'saveVariantTranslations'])->name('products.variants.translations.save');
            Route::get('products/{product}/links', [ProductLinkController::class, 'index'])->name('products.links.index');
            Route::post('products/{product}/links', [ProductLinkController::class, 'store'])->name('products.links.store');
            Route::put('products/{product}/links/{link}', [ProductLinkController::class, 'update'])->name('products.links.update');
            Route::delete('products/{product}/links/{link}', [ProductLinkController::class, 'destroy'])->name('products.links.destroy');
            Route::get('products/{product}/links/{link}/translations', [ProductLinkController::class, 'getTranslations'])->name('products.links.translations.get');
            Route::put('products/{product}/links/{link}/translations', [ProductLinkController::class, 'saveTranslations'])->name('products.links.translations.save');
            Route::get('products/{product}/faqs', [ProductFaqController::class, 'index'])->name('products.faqs.index');
            Route::post('products/{product}/faqs', [ProductFaqController::class, 'store'])->name('products.faqs.store');
            Route::put('products/{product}/faqs/{faq}', [ProductFaqController::class, 'update'])->name('products.faqs.update');
            Route::delete('products/{product}/faqs/{faq}', [ProductFaqController::class, 'destroy'])->name('products.faqs.destroy');
            Route::get('products/{product}/faqs/{faq}/translations', [ProductFaqController::class, 'getTranslations'])->name('products.faqs.translations.get');
            Route::put('products/{product}/faqs/{faq}/translations', [ProductFaqController::class, 'saveTranslations'])->name('products.faqs.translations.save');
            Route::get('products/{product}/related/search', [ProductRelatedController::class, 'find'])->name('products.related.search');
            Route::get('products/{product}/related', [ProductRelatedController::class, 'index'])->name('products.related.index');
            Route::post('products/{product}/related', [ProductRelatedController::class, 'store'])->name('products.related.store');
            Route::put('products/{product}/related', [ProductRelatedController::class, 'sync'])->name('products.related.sync');
            Route::delete('products/{product}/related/{related}', [ProductRelatedController::class, 'destroy'])->name('products.related.destroy');
            Route::post('products/{product}/customer-fields/sync', [ProductCustomerFieldController::class, 'sync'])->name('products.customer-fields.sync');
            Route::get('products/{product}/schedule/{dayIndex}', [ProductAvailabilityController::class, 'index'])->name('products.schedule.index');
            Route::post('products/{product}/schedule', [ProductAvailabilityController::class, 'store'])->name('products.schedule.store');
            Route::put('products/{product}/schedule/{slot}', [ProductAvailabilityController::class, 'update'])->name('products.schedule.update');
            Route::delete('products/{product}/schedule/{slot}', [ProductAvailabilityController::class, 'destroy'])->name('products.schedule.destroy');

            // Special schedule
            Route::get('products/{product}/special-schedule/dates', [ProductSpecialScheduleController::class, 'dates'])->name('products.special-schedule.dates');
            Route::get('products/{product}/special-schedule/preview/{availability}/variants', [ProductSpecialScheduleController::class, 'previewVariants'])->name('products.special-schedule.preview-variants');
            Route::post('products/{product}/special-schedule/{date}/materialize', [ProductSpecialScheduleController::class, 'materialize'])->name('products.special-schedule.materialize')->where('date', '\d{4}-\d{2}-\d{2}');
            Route::get('products/{product}/special-schedule/{date}', [ProductSpecialScheduleController::class, 'index'])->name('products.special-schedule.index')->where('date', '\d{4}-\d{2}-\d{2}');
            Route::post('products/{product}/special-schedule', [ProductSpecialScheduleController::class, 'store'])->name('products.special-schedule.store');
            Route::post('products/{product}/special-schedule/toggle-disable', [ProductSpecialScheduleController::class, 'toggleDisable'])->name('products.special-schedule.toggle-disable');
            Route::delete('products/{product}/special-schedule/{date}/reset', [ProductSpecialScheduleController::class, 'reset'])->name('products.special-schedule.reset')->where('date', '\d{4}-\d{2}-\d{2}');
            Route::put('products/{product}/special-schedule/{slot}/availability', [ProductSpecialScheduleController::class, 'updateAvailability'])->name('products.special-schedule.availability');
            Route::delete('products/{product}/special-schedule/{slot}', [ProductSpecialScheduleController::class, 'destroy'])->name('products.special-schedule.destroy');
            Route::get('products/{product}/special-schedule/{slot}/variants', [ProductSpecialScheduleController::class, 'getVariants'])->name('products.special-schedule.variants.index');
            Route::post('products/{product}/special-schedule/{slot}/variants', [ProductSpecialScheduleController::class, 'storeVariant'])->name('products.special-schedule.variants.store');
            Route::post('products/{product}/special-schedule/{slot}/variants/reorder', [ProductSpecialScheduleController::class, 'reorderVariants'])->name('products.special-schedule.variants.reorder');
            Route::put('products/{product}/special-schedule/{slot}/variants/{variant}', [ProductSpecialScheduleController::class, 'updateVariant'])->name('products.special-schedule.variants.update');
            Route::delete('products/{product}/special-schedule/{slot}/variants/{variant}', [ProductSpecialScheduleController::class, 'destroyVariant'])->name('products.special-schedule.variants.destroy');

            // Closed periods
            Route::post('products/{product}/closed-periods', [ProductClosedPeriodController::class, 'store'])->name('products.closed-periods.store');
            Route::delete('products/{product}/closed-periods/{period}', [ProductClosedPeriodController::class, 'destroy'])->name('products.closed-periods.destroy');

            // Upload immagini per editor WYSIWYG (CKEditor)
            Route::post('editor/upload-image', [EditorMediaController::class, 'uploadImage'])->name('editor.upload-image');

            // Media gallery
            Route::post('products/{product}/media', [ProductMediaController::class, 'store'])->name('products.media.store');
            Route::post('products/{product}/media/reorder', [ProductMediaController::class, 'reorder'])->name('products.media.reorder');
            Route::delete('products/{product}/media/{media}', [ProductMediaController::class, 'destroy'])->name('products.media.destroy');
            Route::get('products/{product}/long-description', [ProductMediaController::class, 'getLongDescription'])->name('products.long-description.get');
            Route::resource('categories', CategoryController::class);
            Route::resource('partners', PartnerController::class);
            Route::post('partners/{partner}/generate-token', [PartnerController::class, 'generateToken'])->name('partners.generate-token');
            Route::post('partners/{partner}/generate-webhook-secret', [PartnerController::class, 'generateWebhookSecret'])->name('partners.generate-webhook-secret');
            Route::get('partners/{partner}/plugin', [PartnerController::class, 'downloadPlugin'])->name('partners.plugin-download');
            Route::get('partners/{partner}/report', [PartnerReportController::class, 'show'])->name('partners.report');
            Route::get('partners/{partner}/report/pdf', [PartnerReportController::class, 'pdf'])->name('partners.report.pdf');
            Route::put('partners/{partner}/report/settings', [PartnerReportController::class, 'updateSettings'])->name('partners.report.settings.update');
            Route::put('partners/{partner}/report/subscriptions', [PartnerReportController::class, 'updateSubscriptions'])->name('partners.report.subscriptions.update');
            Route::get('partners/{partner}/report/archived/{partnerReport}', [PartnerReportController::class, 'downloadArchived'])->name('partners.report.download-archived');
            Route::match(['get', 'post'], 'partners/{partner}/report/data/logs', [PartnerReportController::class, 'logsData'])->name('partners.report.data.logs');
            Route::match(['get', 'post'], 'partners/{partner}/report/data/subscribers-miticko', [PartnerReportController::class, 'subscribersMitickoData'])->name('partners.report.data.subscribers-miticko');
            Route::match(['get', 'post'], 'partners/{partner}/report/data/subscribers-partner', [PartnerReportController::class, 'subscribersPartnerData'])->name('partners.report.data.subscribers-partner');
            Route::post('partners/{partner}/logo', [PartnerController::class, 'uploadLogo'])->name('partners.logo.store');
            Route::delete('partners/{partner}/logo', [PartnerController::class, 'deleteLogo'])->name('partners.logo.destroy');
            Route::get('partners/{partner}/translations/{field}', [PartnerController::class, 'getFieldTranslations'])
                ->whereIn('field', ['description_short', 'hero_title', 'hero_subtitle', 'contacts_content', 'privacy_policy', 'cookie_policy', 'terms_conditions'])
                ->name('partners.translations.get');
            Route::put('partners/{partner}/translations/{field}', [PartnerController::class, 'saveFieldTranslations'])
                ->whereIn('field', ['description_short', 'hero_title', 'hero_subtitle', 'contacts_content', 'privacy_policy', 'cookie_policy', 'terms_conditions'])
                ->name('partners.translations.save');
            Route::post('partners/{partner}/users', [PartnerUserController::class, 'store'])->name('partners.users.store');
            Route::put('partners/{partner}/users/{user}', [PartnerUserController::class, 'update'])->name('partners.users.update');
            Route::delete('partners/{partner}/users/{user}', [PartnerUserController::class, 'destroy'])->name('partners.users.destroy');
            Route::post('partners/{partner}/consents/enable', [PartnerConsentController::class, 'enable'])->name('partners.consents.enable');
            Route::post('partners/{partner}/consents/reorder', [PartnerConsentController::class, 'reorder'])->name('partners.consents.reorder');
            Route::put('partners/{partner}/consents/{consent}/toggle-active', [PartnerConsentController::class, 'toggleActive'])->name('partners.consents.toggleActive');
            Route::get('partners/{partner}/consents', [PartnerConsentController::class, 'index'])->name('partners.consents.index');
            Route::post('partners/{partner}/consents', [PartnerConsentController::class, 'store'])->name('partners.consents.store');
            Route::put('partners/{partner}/consents/{consent}', [PartnerConsentController::class, 'update'])->name('partners.consents.update');
            Route::delete('partners/{partner}/consents/{consent}', [PartnerConsentController::class, 'destroy'])->name('partners.consents.destroy');
            Route::get('partners/{partner}/consents/{consent}/translations', [PartnerConsentController::class, 'getTranslations'])->name('partners.consents.translations.get');
            Route::put('partners/{partner}/consents/{consent}/translations', [PartnerConsentController::class, 'saveTranslations'])->name('partners.consents.translations.save');
            Route::resource('users', UserController::class);
            Route::prefix('statistics')->name('statistics.')->group(function () {
                Route::get('/', [StatisticsController::class, 'revenue'])->name('index');
                Route::get('fatturato', [StatisticsController::class, 'revenue'])->name('revenue');
                Route::post('fatturato/data', [StatisticsController::class, 'revenueData'])->name('revenue.data');
                Route::get('fatturato/export.csv', [StatisticsController::class, 'revenueExport'])->name('revenue.export');
                Route::get('ordini', [StatisticsController::class, 'orders'])->name('orders');
                Route::get('prodotto', [StatisticsController::class, 'product'])->name('product');
                Route::get('categoria', [StatisticsController::class, 'category'])->name('category');
                Route::get('partner', [StatisticsController::class, 'partner'])->name('partner');
                Route::get('clienti', [StatisticsController::class, 'customers'])->name('customers');
            });
        });
    });
Route::fallback(function () {
    if (request()->getHost() !== config('app.admin_domain')) {
        return redirect('/');
    }
    abort(404);
});
