<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AiAssistantController;
use App\Http\Controllers\Api\V1\AiCreditController;
use App\Http\Controllers\Api\V1\ConsultationController;
use App\Http\Controllers\Api\V1\DiscoveryController;
use App\Http\Controllers\Api\V1\DocumentAnalysisController;
use App\Http\Controllers\Api\V1\DraftingController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PricingController;
use App\Http\Controllers\Api\V1\WrittenAdviceOrderController;
use App\Http\Controllers\WebsiteController;
use App\Http\Middleware\WebsiteServiceAccess;
use Illuminate\Support\Facades\Route;

Route::prefix('customer/data')->name('website.data.')
    ->middleware(['auth:customer-web', 'api.json', WebsiteServiceAccess::class, 'throttle:api'])
    ->group(function (): void {
        Route::get('/chat', [ConsultationController::class, 'index'])->name('chat.index');
        Route::post('/chat/quote', [PricingController::class, 'quote'])->name('chat.quote')->middleware('throttle:20,1');
        Route::post('/chat', [ConsultationController::class, 'createInstant'])
            ->middleware(['idempotent', 'throttle:10,1'])->name('chat.create');
        Route::post('/chat/appointment', [ConsultationController::class, 'createAppointment'])
            ->middleware(['idempotent', 'throttle:10,1'])->name('chat.appointment');
        Route::get('/chat/{consultation}', [ConsultationController::class, 'show'])->whereUlid('consultation');
        Route::get('/chat/{consultation}/invoice', [ConsultationController::class, 'invoice'])
            ->whereUlid('consultation')->name('chat.invoice');
        Route::get('/chat/{consultation}/messages', [ConsultationController::class, 'messages'])->whereUlid('consultation');
        Route::get('/chat/{consultation}/order-files', [ConsultationController::class, 'orderFiles'])->whereUlid('consultation');
        Route::post('/chat/{consultation}/messages', [ConsultationController::class, 'sendMessage'])->whereUlid('consultation')->middleware('throttle:60,1');
        Route::post('/chat/{consultation}/attachments', [ConsultationController::class, 'storeAttachment'])->whereUlid('consultation')->middleware('idempotent');
        Route::get('/chat/{consultation}/attachments/{attachment}', [ConsultationController::class, 'showAttachment'])
            ->whereUlid('consultation')->whereNumber('attachment');
        Route::post('/chat/{consultation}/end', [ConsultationController::class, 'end'])->whereUlid('consultation');
        Route::post('/chat/{consultation}/cancel', [ConsultationController::class, 'cancel'])->whereUlid('consultation');
        Route::post('/chat/{consultation}/wait-decision', [ConsultationController::class, 'waitDecision'])
            ->whereUlid('consultation')->middleware('throttle:10,1');
        Route::get('/lawyers/{lawyer}/availability', [DiscoveryController::class, 'availability'])->whereNumber('lawyer');
        Route::get('/saved-lawyers', [DiscoveryController::class, 'saved']);
        Route::put('/saved-lawyers/{lawyer}', [DiscoveryController::class, 'save'])->whereNumber('lawyer');

        Route::controller(WrittenAdviceOrderController::class)->prefix('written-advice')->group(function (): void {
            Route::get('/fees', 'fees');
            Route::get('/orders', 'index');
            Route::post('/orders', 'store')->middleware(['idempotent', 'throttle:10,1']);
            Route::get('/orders/{order}/messages', 'messages')->whereUlid('order');
            Route::post('/orders/{order}/messages', 'sendMessage')->whereUlid('order')->middleware('throttle:60,1');
            Route::get('/orders/{order}/attachments', 'attachments')->whereUlid('order');
        });

        Route::controller(DocumentAnalysisController::class)->prefix('document-analysis')->group(function (): void {
            Route::get('/fees', 'fees');
            Route::get('/orders', 'index');
            Route::post('/documents', 'storeDocument')->middleware(['idempotent', 'throttle:10,1']);
            Route::post('/orders', 'store')->middleware(['idempotent', 'throttle:10,1']);
            Route::get('/orders/{order}/signed-report', 'signedReport')->whereUlid('order');
        });

        Route::controller(DraftingController::class)->prefix('drafting')->group(function (): void {
            Route::get('/types', 'types');
            Route::get('/orders', 'customerOrders');
            Route::post('/orders', 'store')->middleware(['idempotent', 'throttle:10,1']);
            Route::get('/orders/{order}/deliverable', 'deliverable')->whereUlid('order');
            Route::get('/orders/{order}/signed-deliverable', 'signedDeliverable')->whereUlid('order');
        });

        Route::controller(AiAssistantController::class)->prefix('ai')->group(function (): void {
            Route::get('/conversations', 'conversations');
            Route::get('/conversations/{conversation}', 'show')->whereUlid('conversation');
            Route::post('/conversations', 'start')->middleware(['ai.credits', 'idempotent', 'throttle:10,1']);
            Route::post('/conversations/{conversation}/messages', 'reply')->whereUlid('conversation')
                ->middleware(['ai.credits', 'idempotent', 'throttle:20,1']);
        });

        Route::controller(AiCreditController::class)->prefix('ai/credits')->group(function (): void {
            Route::get('/packages', 'packages');
            Route::get('/balance', 'balance');
            Route::post('/purchases', 'purchase')->middleware(['idempotent', 'throttle:10,1']);
        });

        Route::controller(PaymentController::class)->group(function (): void {
            Route::post('/chat/payment', 'store')->middleware('idempotent')->name('chat.payment');
            Route::post('/service-orders/{serviceOrder}/payment', 'storeForServiceOrder')->whereUlid('serviceOrder')->middleware('idempotent');
            Route::post('/payments/{payment}/verify', 'verify')->whereUlid('payment')->middleware('throttle:20,1');
        });
        Route::get('/service-orders', [WebsiteController::class, 'serviceOrders']);
        Route::get('/payments', [WebsiteController::class, 'payments']);
    });
