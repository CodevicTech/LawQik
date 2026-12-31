<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\AiAssistantController;
use App\Http\Controllers\Api\V1\AiCreditController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\AvailabilityController;
use App\Http\Controllers\Api\V1\BroadcastingController;
use App\Http\Controllers\Api\V1\CallController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\CommunityController;
use App\Http\Controllers\Api\V1\ConsultationController;
use App\Http\Controllers\Api\V1\CouponController;
use App\Http\Controllers\Api\V1\CustomerProfileController;
use App\Http\Controllers\Api\V1\DiscoveryController;
use App\Http\Controllers\Api\V1\DocumentAnalysisController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\DraftingController;
use App\Http\Controllers\Api\V1\LawyerPriceRequestController;
use App\Http\Controllers\Api\V1\LawyerProfileController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OtpController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PayoutController;
use App\Http\Controllers\Api\V1\PricingController;
use App\Http\Controllers\Api\V1\ProfileIdentityController;
use App\Http\Controllers\Api\V1\ServiceOrderController;
use App\Http\Controllers\Api\V1\SupportController;
use App\Http\Controllers\Api\V1\VerificationController;
use App\Http\Controllers\Api\V1\WebhookController;
use App\Http\Controllers\Api\V1\WrittenAdviceOrderController;
use App\Http\Controllers\WebsiteController;
use App\Support\ApiResponse;
use App\Support\PracticeCourts;
use Illuminate\Support\Facades\Route;

$apiVersion = config('api.version', 'v1');
$apiIndex = fn () => ApiResponse::success([
    'service' => 'LawQik API',
    'version' => $apiVersion,
    'base_path' => '/api/'.$apiVersion,
    'health_path' => '/api/'.$apiVersion.'/health',
]);

Route::get('/', $apiIndex);

Route::prefix($apiVersion)->group(function () use ($apiIndex): void {
    Route::get('/', $apiIndex);
    Route::get('/home-visuals', [WebsiteController::class, 'visuals']);
    Route::get('/health', fn () => ApiResponse::success([
        'status' => 'ok',
        'version' => config('api.version'),
        'reverb_key' => config('broadcasting.connections.reverb.key'),
    ]));
});

Route::prefix(config('api.version', 'v1'))
    ->middleware(['api.json', 'throttle:api'])
    ->group(function (): void {
        Route::get('/profile-photo/{attachment}', [ProfileIdentityController::class, 'photo'])
            ->withoutMiddleware('api.json')->middleware('signed')->name('profile.photo');
        Route::get('/auth/username-availability', [AuthController::class, 'usernameAvailability'])
            ->middleware('throttle:30,1,username-availability');
        Route::middleware('throttle:auth')->group(function (): void {
            Route::post('/auth/register/customer', [AuthController::class, 'registerCustomer']);
            Route::post('/auth/register/lawyer', [AuthController::class, 'registerLawyer']);
            Route::post('/auth/login', [AuthController::class, 'login']);
            Route::post('/auth/password/forgot', [AuthController::class, 'forgotPassword']);
            Route::post('/auth/password/verify', [AuthController::class, 'verifyPasswordCodes']);
            Route::post('/auth/password/reset', [AuthController::class, 'resetPassword']);
            Route::post('/auth/otp/send', [OtpController::class, 'send'])->middleware('throttle:otp');
            Route::post('/auth/otp/verify', [OtpController::class, 'verify'])->middleware('throttle:otp');
        });

        Route::middleware(['auth:sanctum', 'role:customer|lawyer'])->prefix('community')->controller(CommunityController::class)->group(function (): void {
            Route::get('/posts', 'index');
            Route::post('/posts/{post}/report', 'report')->whereNumber('post')->middleware('throttle:12,1');
            Route::get('/counts', 'counts')->middleware('role:lawyer');
            Route::post('/posts/{post}/view', 'viewPost')->whereNumber('post');
            Route::post('/posts/{post}/bookmark', 'bookmark')->whereNumber('post');
            Route::post('/questions', 'question')->middleware(['role:customer', 'throttle:10,1']);
            Route::get('/posts/{post}/responses', 'responses')->whereNumber('post');
            Route::post('/posts/{post}/responses', 'respond')->whereNumber('post')->middleware('throttle:20,1');
            Route::put('/posts/{post}/answer', 'publishAnswer')->whereNumber('post')->middleware(['role:lawyer', 'throttle:20,1']);
        });

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::post('/auth/logout', [AuthController::class, 'logout']);
            Route::post('/auth/token/renew', [AuthController::class, 'renew']);
            Route::get('/auth/me', [AuthController::class, 'me']);
            Route::middleware('role:customer')->group(function (): void {
                Route::get('/customer/saved-lawyers', [DiscoveryController::class, 'saved']);
                Route::put('/customer/saved-lawyers/{lawyer}', [DiscoveryController::class, 'save'])->whereNumber('lawyer');
                Route::post('/auth/avatar', [ProfileIdentityController::class, 'upload'])->middleware('throttle:10,1');
                Route::post('/auth/email/send', [ProfileIdentityController::class, 'send'])->middleware('throttle:otp');
                Route::post('/auth/email/verify', [ProfileIdentityController::class, 'verify'])->middleware('throttle:8,1');
            });
            Route::patch('/auth/me', [AuthController::class, 'updateMe']);
            Route::get('/auth/push-config', [AuthController::class, 'pushConfig']);
            Route::post('/auth/devices', [AuthController::class, 'storeDevice']);
            Route::delete('/auth/devices/{deviceToken}', [AuthController::class, 'deleteDevice']);
            Route::post('/broadcasting/authorize', [BroadcastingController::class, 'authorize']);

            Route::get('/notifications', [NotificationController::class, 'index']);
            Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);
            Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
            Route::get('/notification-preferences', [NotificationController::class, 'preferences']);
            Route::put('/notification-preferences', [NotificationController::class, 'updatePreferences']);

            Route::post('/tickets', [SupportController::class, 'storeTicket'])->middleware('idempotent');
            Route::get('/tickets', [SupportController::class, 'tickets']);
            Route::get('/tickets/{ticket}', [SupportController::class, 'ticket']);
            Route::post('/tickets/{ticket}/messages', [SupportController::class, 'reply']);
            Route::post('/disputes', [SupportController::class, 'openDispute'])->middleware('idempotent');
            Route::get('/disputes/{dispute}', [SupportController::class, 'dispute']);
        });

        Route::get('/categories', [CatalogController::class, 'categories']);
        Route::get('/catalog/directory', [CatalogController::class, 'directory']);
        Route::get('/categories/{category}/subcategories', [CatalogController::class, 'subcategories']);
        Route::get('/subcategories/{subcategory}', [CatalogController::class, 'subcategory']);
        Route::get('/locations/countries', [CatalogController::class, 'countries']);
        Route::get('/courts/high', fn () => ApiResponse::success(PracticeCourts::HIGH_COURTS));
        Route::get('/locations/states', [CatalogController::class, 'states']);
        Route::get('/locations/states/{state}/districts', [CatalogController::class, 'districts']);
        Route::get('/locations/districts/{district}/cities', [CatalogController::class, 'cities']);
        Route::get('/languages', [CatalogController::class, 'languages']);
        Route::get('/consultation-types', [CatalogController::class, 'consultationTypes']);
        Route::get('/consultation-packages', [CatalogController::class, 'consultationPackages']);
        Route::get('/instant-consultation-activity', [CatalogController::class, 'instantConsultationActivity']);
        Route::get('/apps/{app}/contacts', [CatalogController::class, 'appContacts'])->whereIn('app', ['client', 'lawyer']);
        Route::get('/banners', [CatalogController::class, 'banners']);
        Route::get('/policies/{slug}', [CatalogController::class, 'policy'])
            ->whereIn('slug', ['terms-and-conditions', 'privacy-policy', 'refund-and-cancellation-policy']);

        // Public fixed-fee catalogues: visitors can see service fees and GST
        // before creating an account. Orders, coupons and balances stay behind
        // authentication.
        Route::get('/written-advice/fees', [WrittenAdviceOrderController::class, 'fees']);
        Route::get('/document-analysis/fees', [DocumentAnalysisController::class, 'fees']);
        Route::get('/drafting/types', [DraftingController::class, 'types']);
        Route::get('/ai/credits/packages', [AiCreditController::class, 'packages']);

        // Public read-only community questions and answers (same visibility
        // rules as the public website: no hidden posts, no preview content and
        // only answers from approved, active advocates).
        Route::prefix('community')->controller(CommunityController::class)->group(function (): void {
            Route::get('/code-index', 'codeIndex');
            Route::get('/codes/{act}/{number}', 'codeSection')->whereIn('act', ['bns', 'bnss'])->where('number', '[1-9][0-9]{0,3}[a-z]?');
            Route::get('/codes', 'publicCodes')->middleware('throttle:60,1');
            Route::get('/question-guide', 'questionGuide');
            Route::get('/public-posts', 'publicPosts');
            Route::get('/public-posts/{post}', 'publicPost')->whereNumber('post');
        });

        Route::get('/lawyers/search', [DiscoveryController::class, 'search']);
        Route::get('/lawyers/{lawyer}', [DiscoveryController::class, 'show']);
        Route::get('/lawyers/{lawyer}/availability', [DiscoveryController::class, 'availability']);
        Route::get('/lawyers/{lawyer}/reviews', [DiscoveryController::class, 'reviews']);

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::post('/lawyers/{lawyer}/block', [DiscoveryController::class, 'block']);
            Route::delete('/lawyers/{lawyer}/block', [DiscoveryController::class, 'unblock']);
            Route::post('/pricing/quote', [PricingController::class, 'quote']);
            Route::get('/coupons/assigned', [CouponController::class, 'assigned'])->middleware('throttle:20,1');
            Route::post('/coupons/validate', [CouponController::class, 'validateCoupon'])->middleware('throttle:20,1');

            // AI Lawyer is a distinct product with its own namespace. It
            // never creates consultations or exposes advocate channels.
            Route::prefix('ai')->group(function (): void {
                Route::get('/sources', [AiAssistantController::class, 'sources']);
                Route::get('/conversations', [AiAssistantController::class, 'conversations']);
                Route::get('/conversations/{conversation}', [AiAssistantController::class, 'show']);
                Route::post('/conversations', [AiAssistantController::class, 'start'])
                    ->middleware(['role:customer', 'ai.credits', 'idempotent', 'throttle:10,1']);
                Route::post('/conversations/{conversation}/messages', [AiAssistantController::class, 'reply'])
                    ->middleware(['role:customer', 'ai.credits', 'idempotent', 'throttle:20,1']);
                Route::post('/conversations/{conversation}/close', [AiAssistantController::class, 'close'])
                    ->middleware('role:customer');

                Route::get('/credits/balance', [AiCreditController::class, 'balance']);
                Route::get('/credits/history', [AiCreditController::class, 'history']);
                Route::post('/credits/purchases', [AiCreditController::class, 'purchase'])
                    ->middleware(['role:customer', 'idempotent', 'throttle:10,1']);
            });

            Route::prefix('customer')->group(function (): void {
                Route::get('/profile', [CustomerProfileController::class, 'show']);
                Route::put('/profile', [CustomerProfileController::class, 'update']);
                Route::get('/language', [CustomerProfileController::class, 'language'])->middleware('role:customer');
                Route::put('/language', [CustomerProfileController::class, 'updateLanguage'])->middleware('role:customer');
            });

            Route::prefix('lawyer')->middleware('role:lawyer')->group(function (): void {
                Route::get('/profile', [LawyerProfileController::class, 'show']);
                Route::put('/profile', [LawyerProfileController::class, 'update']);
                Route::get('/offered-services', [LawyerProfileController::class, 'offeredServices']);
                Route::put('/offered-services', [LawyerProfileController::class, 'saveOfferedServices']);
                Route::post('/offered-services/requests', [LawyerProfileController::class, 'requestService'])->middleware('throttle:10,1');
                Route::put('/expertise', [LawyerProfileController::class, 'updateExpertise']);
                Route::put('/languages', [LawyerProfileController::class, 'updateLanguages']);
                Route::put('/service-areas', [LawyerProfileController::class, 'updateServiceAreas']);
                Route::get('/dashboard', [LawyerProfileController::class, 'dashboard']);

                Route::get('/pricing', [LawyerPriceRequestController::class, 'index']);
                Route::post('/pricing/requests', [LawyerPriceRequestController::class, 'store'])->middleware('throttle:10,1');
                Route::put('/pricing', [LawyerPriceRequestController::class, 'storeBatch'])->middleware('throttle:10,1');

                Route::post('/documents', [DocumentController::class, 'store'])->middleware('idempotent');
                Route::get('/documents', [DocumentController::class, 'index']);
                Route::get('/documents/{document}', [DocumentController::class, 'show']);
                Route::delete('/documents/{document}', [DocumentController::class, 'destroy']);

                Route::post('/verification/submit', [VerificationController::class, 'submit'])->middleware('idempotent');
                Route::get('/verification/status', [VerificationController::class, 'status']);

                Route::get('/availability', [AvailabilityController::class, 'index']);
                Route::put('/availability', [AvailabilityController::class, 'replace']);
                Route::post('/availability/overrides', [AvailabilityController::class, 'storeOverride'])->middleware('idempotent');
                Route::delete('/availability/overrides/{override}', [AvailabilityController::class, 'destroyOverride']);
                Route::get('/presence', [AvailabilityController::class, 'presence']);
                Route::put('/presence', [AvailabilityController::class, 'updatePresence']);
            });

            Route::prefix('consultations')->group(function (): void {
                Route::get('/incoming-call', [CallController::class, 'incoming']);
                Route::post('/{consultation}/follow-up', [CallController::class, 'followUp']);
                Route::post('/appointments', [ConsultationController::class, 'createAppointment'])
                    ->middleware(['role:customer', 'idempotent', 'throttle:10,1']);
                Route::post('/instant', [ConsultationController::class, 'createInstant'])
                    ->middleware(['role:customer', 'idempotent', 'throttle:10,1']);
                Route::post('/private-chat', [ConsultationController::class, 'createInstant'])
                    ->middleware(['role:customer', 'idempotent', 'throttle:10,1']);
                Route::get('/', [ConsultationController::class, 'index']);
                Route::get('/{consultation}', [ConsultationController::class, 'show']);
                Route::get('/{consultation}/events', [ConsultationController::class, 'events']);
                Route::post('/{consultation}/cancel', [ConsultationController::class, 'cancel']);
                Route::post('/{consultation}/offers/{offer}/accept', [ConsultationController::class, 'acceptOffer'])
                    ->middleware(['role:lawyer', 'throttle:30,1']);
                Route::post('/{consultation}/offers/{offer}/reject', [ConsultationController::class, 'rejectOffer'])
                    ->middleware(['role:lawyer', 'throttle:30,1']);
                Route::post('/{consultation}/offers/{offer}/request-wait', [ConsultationController::class, 'requestWait'])
                    ->middleware(['role:lawyer', 'throttle:30,1']);
                Route::post('/{consultation}/wait-decision', [ConsultationController::class, 'waitDecision'])
                    ->middleware('role:customer');
                Route::post('/{consultation}/start', [ConsultationController::class, 'start'])->middleware('role:lawyer|admin');
                Route::post('/{consultation}/end', [ConsultationController::class, 'end']);
                Route::get('/{consultation}/messages', [ConsultationController::class, 'messages']);
                Route::post('/{consultation}/messages', [ConsultationController::class, 'sendMessage'])->middleware('throttle:60,1');
                Route::post('/{consultation}/messages/{message}/read', [ConsultationController::class, 'markMessageRead']);
                Route::post('/{consultation}/attachments', [ConsultationController::class, 'storeAttachment'])->middleware('idempotent');
                Route::get('/{consultation}/attachments/{attachment}', [ConsultationController::class, 'showAttachment'])->whereNumber('attachment');
                Route::get('/{consultation}/order-files', [ConsultationController::class, 'orderFiles']);
                Route::post('/{consultation}/order-actions', [ConsultationController::class, 'orderAction'])->middleware(['role:lawyer', 'throttle:15,1']);
                Route::get('/{consultation}/notes', [ConsultationController::class, 'notes']);
                Route::post('/{consultation}/notes', [ConsultationController::class, 'addNote'])->middleware('role:lawyer|admin|staff');
                Route::post('/{consultation}/review', [ConsultationController::class, 'review'])->middleware(['role:customer', 'idempotent']);
                Route::get('/{consultation}/invoice', [ConsultationController::class, 'invoice']);

                Route::prefix('{consultation}/call')->group(function (): void {
                    Route::post('/audio-only', [CallController::class, 'audioOnly']);
                    Route::get('/credentials', [CallController::class, 'credentials']);
                    Route::get('/session', [CallController::class, 'session']);
                    Route::post('/invite', [CallController::class, 'invite'])->middleware('idempotent');
                    Route::post('/answer', [CallController::class, 'answer']);
                    Route::post('/decline', [CallController::class, 'decline']);
                    Route::post('/ice-candidates', [CallController::class, 'iceCandidate']);
                    Route::post('/end', [CallController::class, 'end']);
                    Route::post('/consent', [CallController::class, 'consent']);
                });
            });

            Route::get('/lawyer/offers', [ConsultationController::class, 'offers'])->middleware('role:lawyer');
            Route::get('/customer/assignment-status/{consultation}', [ConsultationController::class, 'assignmentStatus'])
                ->middleware('role:customer');
            Route::post('/customer/assignment-status/{consultation}', [ConsultationController::class, 'changeAssignment'])
                ->middleware(['role:customer', 'throttle:15,1']);

            Route::prefix('written-advice')->group(function (): void {
                Route::post('/orders', [WrittenAdviceOrderController::class, 'store'])
                    ->middleware(['role:customer', 'idempotent', 'throttle:10,1']);
                Route::get('/orders', [WrittenAdviceOrderController::class, 'index']);
                Route::get('/orders/{order}', [WrittenAdviceOrderController::class, 'show']);

                Route::post('/orders/{order}/accept', [WrittenAdviceOrderController::class, 'accept'])
                    ->middleware(['role:lawyer', 'throttle:30,1']);
                Route::post('/orders/{order}/reject', [WrittenAdviceOrderController::class, 'reject'])
                    ->middleware(['role:lawyer', 'throttle:30,1']);

                Route::get('/orders/{order}/messages', [WrittenAdviceOrderController::class, 'messages']);
                Route::post('/orders/{order}/messages', [WrittenAdviceOrderController::class, 'sendMessage'])
                    ->middleware('throttle:60,1');

                Route::post('/orders/{order}/deliverables', [WrittenAdviceOrderController::class, 'uploadDeliverable'])
                    ->middleware(['role:lawyer', 'idempotent']);
                Route::get('/orders/{order}/attachments', [WrittenAdviceOrderController::class, 'attachments']);

                Route::post('/orders/{order}/complete', [WrittenAdviceOrderController::class, 'complete']);
                Route::post('/orders/{order}/cancel', [WrittenAdviceOrderController::class, 'cancel'])
                    ->middleware('idempotent');
                Route::post('/orders/{order}/dispute', [WrittenAdviceOrderController::class, 'dispute'])
                    ->middleware('idempotent');
            });

            Route::prefix('document-analysis')->group(function (): void {
                Route::post('/documents', [DocumentAnalysisController::class, 'storeDocument'])
                    ->middleware(['role:customer', 'idempotent', 'throttle:10,1']);
                Route::post('/orders', [DocumentAnalysisController::class, 'store'])
                    ->middleware(['role:customer', 'idempotent', 'throttle:10,1']);
                Route::get('/orders', [DocumentAnalysisController::class, 'index']);
                Route::get('/lawyer/queue', [DocumentAnalysisController::class, 'lawyerQueue'])
                    ->middleware('role:lawyer|admin|staff');
                Route::get('/orders/{order}', [DocumentAnalysisController::class, 'show']);
                Route::get('/orders/{order}/report', [DocumentAnalysisController::class, 'report']);
                Route::get('/orders/{order}/signed-report', [DocumentAnalysisController::class, 'signedReport']);
                Route::delete('/orders/{order}/report', [DocumentAnalysisController::class, 'destroyReport'])
                    ->middleware('idempotent');
                Route::post('/orders/{order}/review', [DocumentAnalysisController::class, 'review'])
                    ->middleware('role:lawyer|admin');
                Route::post('/orders/{order}/cancel', [DocumentAnalysisController::class, 'cancel'])
                    ->middleware(['role:customer|admin|staff', 'idempotent']);
            });

            Route::prefix('drafting')->group(function (): void {
                Route::post('/orders', [DraftingController::class, 'store'])
                    ->middleware(['role:customer', 'idempotent', 'throttle:10,1']);
                Route::get('/orders', [DraftingController::class, 'customerOrders']);
                Route::get('/lawyer/queue', [DraftingController::class, 'lawyerQueue'])
                    ->middleware('role:lawyer|admin|staff');
                Route::get('/orders/{order}', [DraftingController::class, 'show']);
                Route::get('/orders/{order}/versions', [DraftingController::class, 'versions']);
                Route::post('/orders/{order}/versions', [DraftingController::class, 'submitVersion'])
                    ->middleware(['role:lawyer', 'idempotent']);
                Route::post('/orders/{order}/versions/{version}/approve', [DraftingController::class, 'approve'])
                    ->middleware(['role:lawyer', 'idempotent']);
                Route::post('/orders/{order}/deliver', [DraftingController::class, 'deliver'])
                    ->middleware('idempotent');
                Route::get('/orders/{order}/deliverable', [DraftingController::class, 'deliverable']);
                Route::get('/orders/{order}/signed-deliverable', [DraftingController::class, 'signedDeliverable']);
                Route::post('/orders/{order}/cancel', [DraftingController::class, 'cancel'])
                    ->middleware(['role:customer|admin|staff', 'idempotent']);
            });

            Route::prefix('service-orders')->group(function (): void {
                Route::get('/{serviceOrder}', [ServiceOrderController::class, 'show']);
                Route::post('/{serviceOrder}/payment-orders', [PaymentController::class, 'storeForServiceOrder'])
                    ->middleware('idempotent');
            });

            Route::post('/payments/orders', [PaymentController::class, 'store'])->middleware('idempotent');
            Route::get('/payments', [PaymentController::class, 'index']);
            Route::get('/payments/{payment}', [PaymentController::class, 'show']);
            Route::post('/payments/{payment}/verify', [PaymentController::class, 'verify']);
            Route::post('/refunds', [PaymentController::class, 'refund'])->middleware('idempotent');
            Route::get('/refunds', [PaymentController::class, 'refunds']);

            Route::get('/wallet', [PayoutController::class, 'wallet'])->middleware('role:lawyer');
            Route::get('/wallet/transactions', [PayoutController::class, 'transactions'])->middleware('role:lawyer');
            Route::get('/payout-accounts', [PayoutController::class, 'accounts'])->middleware('role:lawyer');
            Route::post('/payout-accounts', [PayoutController::class, 'storeAccount'])->middleware(['role:lawyer', 'idempotent']);
            Route::put('/payout-accounts/{account}', [PayoutController::class, 'updateAccount'])->middleware('role:lawyer');
            Route::delete('/payout-accounts/{account}', [PayoutController::class, 'destroyAccount'])->middleware('role:lawyer');
            Route::post('/withdrawals', [PayoutController::class, 'requestWithdrawal'])->middleware('idempotent');
            Route::get('/withdrawals', [PayoutController::class, 'withdrawals']);
            Route::get('/withdrawals/{withdrawal}', [PayoutController::class, 'withdrawal']);
            Route::post('/withdrawals/{withdrawal}/cancel', [PayoutController::class, 'cancelWithdrawal']);

            Route::prefix('admin')->middleware(['role:admin|staff|finance', 'throttle:300,1'])->group(function (): void {
                Route::get('/dashboard', [AdminController::class, 'dashboard']);
                Route::get('/verifications', [AdminController::class, 'verifications']);
                Route::post('/verifications/{lawyer}/review', [AdminController::class, 'reviewVerification']);
                Route::get('/users', [AdminController::class, 'users']);
                Route::get('/users/{target}', [AdminController::class, 'user']);
                Route::post('/users/{target}/status', [AdminController::class, 'setUserStatus']);
                Route::put('/users/{target}/roles', [AdminController::class, 'syncRoles']);
                Route::get('/reviews', [AdminController::class, 'reviews']);
                Route::post('/reviews/{review}/moderate', [AdminController::class, 'moderateReview']);
                Route::get('/consultations', [AdminController::class, 'consultations']);
                Route::get('/consultations/{consultation}', [AdminController::class, 'consultation']);
                Route::post('/consultations/{consultation}/force-cancel', [AdminController::class, 'forceCancel']);
                Route::post('/consultations/{consultation}/reassign', [AdminController::class, 'reassign']);
                Route::post('/consultations/{consultation}/extend', [AdminController::class, 'extend']);
                Route::get('/payments', [AdminController::class, 'payments']);
                Route::get('/payments/{payment}', [AdminController::class, 'payment']);
                Route::post('/payments/{payment}/capture', [AdminController::class, 'capturePayment']);
                Route::post('/payments/{payment}/refund', [AdminController::class, 'refundPayment'])->middleware('idempotent');
                Route::get('/withdrawals', [AdminController::class, 'withdrawals']);
                Route::post('/withdrawals/{withdrawal}/review', [AdminController::class, 'reviewWithdrawal']);
                Route::post('/withdrawals/{withdrawal}/mark-paid', [AdminController::class, 'markWithdrawalPaid']);
                Route::post('/withdrawals/{withdrawal}/fail', [PayoutController::class, 'failWithdrawal'])
                    ->middleware('role:admin|finance');
                Route::get('/audit-logs', [AdminController::class, 'auditLogs']);
                Route::get('/webhook-events', [AdminController::class, 'webhookEvents']);
                Route::get('/settings', [AdminController::class, 'settings']);
                Route::put('/settings', [AdminController::class, 'updateSetting']);
                Route::put('/settings/{setting}', [AdminController::class, 'updateSetting']);
            });

            Route::post('/tickets/{ticket}/assign', [SupportController::class, 'assign'])
                ->middleware('role:admin|staff');
            Route::post('/tickets/{ticket}/close', [SupportController::class, 'close'])
                ->middleware('role:admin|staff');
            Route::post('/disputes/{dispute}/resolve', [SupportController::class, 'resolveDispute'])
                ->middleware('role:admin|staff');
        });

        Route::post('/webhooks/payments/{provider}', [WebhookController::class, 'handle'])
            ->middleware('throttle:600,1');
    });

Route::prefix(config('api.version', 'v1'))
    ->middleware('throttle:api')
    ->group(function (): void {
        Route::get('/documents/{document}/download', [DocumentController::class, 'download'])
            ->name('api.v1.documents.download');
        Route::get('/document-analysis/orders/{order}/report-download', [DocumentAnalysisController::class, 'reportDownload'])
            ->middleware('signed')
            ->name('api.v1.document-analysis.report-download');
        Route::get('/drafting/orders/{order}/deliverable-download', [DraftingController::class, 'deliverableDownload'])
            ->middleware('signed')
            ->name('api.v1.drafting.deliverable-download');
    });
