<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\DocumentActionController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\InvoicePdfController;
use App\Http\Controllers\KpoController;
use App\Http\Controllers\ManagementController;
use App\Http\Controllers\VueInvoiceController;
use App\Http\Controllers\Webhooks\SefEfakturaWebhookController;
use App\Http\Controllers\WorkspaceDashboardController;
use App\Http\Middleware\SetLocale;
use App\Services\WorkspaceNavigation;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect('/admin');
    }

    return redirect('/admin/login');
});

// KPO Book routes - requires authentication
Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::get('/kpo/download/{year}', [KpoController::class, 'download'])->name('kpo.download');

    Route::prefix('workspace/invoices')->middleware([WorkspaceNavigation::class, SetLocale::class])->group(function () {
        Route::get('/', [VueInvoiceController::class, 'index'])->name('vue.invoices');
        Route::get('/{id}', [VueInvoiceController::class, 'create'])->whereNumber('id')->name('vue.invoice.show');
        Route::put('/{id}', [VueInvoiceController::class, 'store'])->whereNumber('id');
        Route::delete('/{id}', [VueInvoiceController::class, 'destroy'])->whereNumber('id');
        Route::post('/{id}/payments', [VueInvoiceController::class, 'payment'])->whereNumber('id');
        Route::match(['put', 'delete'], '/{id}/payments/{payment}', [VueInvoiceController::class, 'payment'])->whereNumber(['id', 'payment']);
        Route::get('/new', [VueInvoiceController::class, 'create'])->name('vue.invoice');
        Route::post('/', [VueInvoiceController::class, 'store'])->name('vue.invoice.store');
        Route::post('/bulk', [VueInvoiceController::class, 'bulk']);
        Route::post('/clients', [VueInvoiceController::class, 'client']);
        Route::post('/lookup', [VueInvoiceController::class, 'lookup'])->middleware('throttle:20,1');
    });

    // Invoice PDF routes
    Route::post('/invoices/draft-preview', [InvoicePdfController::class, 'draftPreview'])->name('invoices.draft-preview');
    Route::get('/invoices/{invoice}/preview', [InvoicePdfController::class, 'preview'])->name('invoices.preview');
    Route::get('/invoices/{invoice}/download', [InvoicePdfController::class, 'download'])->name('invoices.download');
    Route::get('/invoices/{invoice}/print', [InvoicePdfController::class, 'print'])->name('invoices.print');
});

// SEF/EFaktura Webhook routes - no auth required but token-based verification
Route::post('/webhooks/sef-efaktura/{user_id}', [SefEfakturaWebhookController::class, 'handle'])->name('webhooks.sef-efaktura');

Route::prefix('admin')->middleware([WorkspaceNavigation::class, SetLocale::class])->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', [AccountController::class, 'page'])->name('login');
        Route::get('/register', [AccountController::class, 'page'])->name('register');
        Route::get('/password-reset/request', [AccountController::class, 'page'])->name('password.request');
        Route::get('/password-reset/reset', [AccountController::class, 'page'])->name('password.reset');
        Route::post('/login', [AccountController::class, 'login'])->middleware('throttle:6,1');
        Route::post('/register', [AccountController::class, 'register'])->middleware('throttle:5,1');
        Route::post('/password-reset/request', [AccountController::class, 'forgot'])->middleware('throttle:4,1');
        Route::post('/password-reset/reset', [AccountController::class, 'reset'])->middleware('throttle:5,1');
    });

    Route::middleware(['auth', 'auth.session'])->group(function () {
        Route::get('/', WorkspaceDashboardController::class)->name('dashboard');
        Route::get('/classic', fn () => redirect('/admin?guide=1'));
        Route::post('/logout', [AccountController::class, 'logout'])->name('logout');
        Route::get('/change-password', [AccountController::class, 'page']);
        Route::post('/change-password', [AccountController::class, 'change'])->middleware('throttle:6,1');
        Route::post('/preferences', [AccountController::class, 'preferences']);
        Route::get('/subscription-management', [BillingController::class, 'index'])->name('billing');
        Route::post('/subscription-management/{plan}', [BillingController::class, 'checkout'])->whereIn('plan', ['basic_monthly', 'basic_yearly', 'portal'])->middleware('throttle:6,1');

        Route::get('/tax-obligations', [FinanceController::class, 'taxes']);
        Route::post('/tax-obligations/{id}', [FinanceController::class, 'mark'])->whereNumber('id');
        Route::get('/tax-obligations/{id}/qr', [FinanceController::class, 'qr'])->whereNumber('id');
        Route::get('/analytics', [FinanceController::class, 'analytics']);
        Route::get('/rates', [FinanceController::class, 'rates'])->middleware('throttle:10,1');

        Route::get('/operations-overview', [ManagementController::class, 'operations']);
        Route::get('/subscriptions/{id?}/{edit?}', [ManagementController::class, 'subscriptions']);
        Route::post('/{area}/bulk-delete', [ManagementController::class, 'bulkDelete'])->whereIn('area', ['users', 'subscriptions']);
        Route::post('/subscriptions', [ManagementController::class, 'saveSubscription']);
        Route::delete('/subscriptions/{id}', [ManagementController::class, 'deleteSubscription'])->whereNumber('id');
        Route::delete('/users/{id}', [ManagementController::class, 'deleteUser'])->whereNumber('id');

        Route::get('/my-company', fn () => redirect('/admin/company-info'));
        Route::get('/user-companies/{id?}/{edit?}', fn () => redirect('/admin/company-info'));
        Route::get('/company-owners/{id?}/{edit?}', fn () => redirect('/admin/owner-info'));
        Route::get('/users/{id?}/{edit?}', [ManagementController::class, 'users']);
        Route::post('/users', [ManagementController::class, 'save']);

        Route::get('/{area}', [FileController::class, 'index'])->whereIn('area', ['documents', 'kpo-books']);
        Route::post('/files/{area}', [FileController::class, 'upload'])->whereIn('area', ['documents', 'kpo-books', 'tax-obligations']);
        Route::get('/files/{area}/{id}', [FileController::class, 'download'])->whereNumber('id');
        Route::delete('/documents/{id}', [FileController::class, 'destroy'])->whereNumber('id');

        Route::post('/{area}/remove-selected', [DirectoryController::class, 'bulkDelete'])->whereIn('area', ['clients', 'incomes', 'obligations', 'kpo-entries']);
        Route::get('/{area}/{id?}/{edit?}', [DirectoryController::class, 'index'])->whereIn('area', DirectoryController::AREAS);
        Route::post('/{area}', [DirectoryController::class, 'save'])->whereIn('area', DirectoryController::AREAS);
        Route::delete('/{area}/{id}', [DirectoryController::class, 'destroy'])->whereIn('area', DirectoryController::AREAS)->whereNumber('id');
        Route::post('/clients/{id}/verify', [DirectoryController::class, 'verify'])->whereNumber('id')->middleware('throttle:15,1');
        Route::post('/sef-efaktura-settings/connect', [DirectoryController::class, 'connect'])->middleware('throttle:6,1');

        Route::get('/create-invoice-page', [VueInvoiceController::class, 'create']);
        Route::get('/{kind}', [VueInvoiceController::class, 'index'])->whereIn('kind', ['invoices', 'profakturas', 'avansna-fakturas', 'credits', 'invoices-overview']);
        Route::get('/{kind}/{mode}', fn (string $kind) => redirect()->route('vue.invoice', ['kind' => $kind, ...request()->only(['client', 'copy_from_invoice', 'copy_from_profaktura'])]))->whereIn('kind', ['invoices', 'profakturas', 'avansna-fakturas'])->whereIn('mode', ['create', 'custom-create']);
        Route::get('/{kind}/{id}/edit', fn (string $kind, int $id) => redirect()->route('vue.invoice.show', $id))->whereIn('kind', ['invoices', 'profakturas', 'avansna-fakturas'])->whereNumber('id');
    });
});

Route::post('/workspace/invoices/{id}/actions/{action}', DocumentActionController::class)
    ->whereNumber('id')->middleware(['auth', 'auth.session', WorkspaceNavigation::class, 'throttle:30,1']);
