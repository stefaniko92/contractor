<?php

use App\Http\Controllers\InvoicePdfController;
use App\Http\Controllers\KpoController;
use App\Http\Controllers\VueInvoiceController;
use App\Http\Controllers\Webhooks\SefEfakturaWebhookController;
use Illuminate\Support\Facades\Route;
use Inertia\Middleware;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect('/admin');
    }

    return redirect('/admin/login');
});

// KPO Book routes - requires authentication
Route::middleware(['auth'])->group(function () {
    Route::get('/kpo/download/{year}', [KpoController::class, 'download'])->name('kpo.download');

    Route::prefix('workspace/invoices')->middleware(Middleware::class)->group(function () {
        Route::get('/', [VueInvoiceController::class, 'index'])->name('vue.invoices');
        Route::get('/{id}', [VueInvoiceController::class, 'create'])->whereNumber('id')->name('vue.invoice.show');
        Route::put('/{id}', [VueInvoiceController::class, 'store'])->whereNumber('id');
        Route::delete('/{id}', [VueInvoiceController::class, 'destroy'])->whereNumber('id');
        Route::post('/{id}/payments', [VueInvoiceController::class, 'payment'])->whereNumber('id');
        Route::get('/new', [VueInvoiceController::class, 'create'])->name('vue.invoice');
        Route::post('/', [VueInvoiceController::class, 'store'])->name('vue.invoice.store');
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
