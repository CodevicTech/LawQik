<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AdministrationController;
use App\Http\Controllers\Admin\AiCreditController;
use App\Http\Controllers\Admin\AiManagementController;
use App\Http\Controllers\Admin\ApiServiceSettingsController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\CatalogController;
use App\Http\Controllers\Admin\CommunityPublicationController;
use App\Http\Controllers\Admin\ConsultationController;
use App\Http\Controllers\Admin\ContentController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DocumentAnalysisController;
use App\Http\Controllers\Admin\DraftingController;
use App\Http\Controllers\Admin\FinanceController;
use App\Http\Controllers\Admin\LawyerController;
use App\Http\Controllers\Admin\LawyerPriceRequestController;
use App\Http\Controllers\Admin\LawyerServiceRequestController;
use App\Http\Controllers\Admin\OperationsController;
use App\Http\Controllers\Admin\PaidOrderController;
use App\Http\Controllers\Admin\PricingController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ServiceFeeController;
use App\Http\Controllers\Admin\SupportController;
use App\Http\Controllers\Admin\VerificationController;
use App\Http\Controllers\Admin\WrittenAdviceController;
use App\Http\Controllers\LawyerPhotoController;
use App\Http\Controllers\WebsiteController;
use App\Http\Controllers\WebsiteGoogleAuthController;
use App\Http\Middleware\ConsoleAccess;
use App\Http\Middleware\WebsiteServiceAccess;
use Illuminate\Support\Facades\Route;

Route::get('/', [WebsiteController::class, 'home'])->name('website.root');
Route::get('/storage/object/lawyer-photos/{filename}', LawyerPhotoController::class)
    ->where('filename', '[A-Za-z0-9-]+\.(?:jpg|jpeg|png|webp)');
Route::get('/en', [WebsiteController::class, 'home'])->name('website.home');
Route::get('/legal-services', [WebsiteController::class, 'services'])->name('website.services');
Route::prefix('customer/google')->name('website.google.')->controller(WebsiteGoogleAuthController::class)
    ->middleware('throttle:20,1')->group(function (): void {
        Route::get('/start/{intent}', 'start')->whereIn('intent', ['login', 'signup'])->block(20, 5)->name('start');
        Route::get('/callback', 'callback')->block(30, 5)->name('callback');
        Route::get('/confirm', 'confirm')->name('confirm');
        Route::post('/confirm', 'link')->middleware('throttle:auth')->block(20, 5)->name('link');
        Route::get('/session', 'session')->block(15, 5)->name('session');
    });
Route::name('website.')->controller(WebsiteController::class)->group(function (): void {
    Route::get('/lawyers', 'lawyers')->name('lawyers');
    Route::get('/search', 'search')->middleware('throttle:60,1')->name('search');
    Route::get('/home/advocates', 'advocateCarousel')->middleware('throttle:30,1')->name('home.advocates');
    Route::view('/register-lawyer', 'website-register-lawyer')->name('lawyer.register');
    Route::post('/register-lawyer', 'registerLawyer')->middleware('throttle:auth')->name('lawyer.register.store');
    Route::view('/sign-in', 'website-auth', ['screen' => 'login'])->name('customer.login');
    Route::view('/sign-up', 'website-auth', ['screen' => 'register'])->name('customer.register');
    Route::post('/sign-up', 'registerCustomer')->middleware('throttle:auth')->name('customer.register.store');
    Route::get('/password-recovery', 'passwordRecovery')->name('customer.recovery');
    Route::post('/password-recovery', 'submitPasswordRecovery')->middleware('throttle:auth')->name('customer.recovery.store');
    Route::get('/lawyers/{lawyer}', 'lawyer')->whereNumber('lawyer')->name('lawyer');
    Route::get('/legal-resources', 'resources')->name('resources');
    Route::get('/legal-resources/{article}', 'article')->whereNumber('article')->name('article');
    Route::get('/questions', 'questions')->name('questions');
    Route::get('/questions/{question}', 'question')->whereNumber('question')->name('question');
    Route::get('/legal-services/{service}', 'service')->name('service');
    Route::get('/ask-a-lawyer', 'ask')->name('ask');
    Route::post('/ask-a-lawyer', 'postQuestion')->middleware('throttle:10,1')->name('ask.store');
    Route::post('/customer/sign-in', 'signIn')->middleware('throttle:auth')->name('sign-in');
    Route::post('/customer/sign-out', 'signOut')->name('sign-out');
    Route::get('/account', 'account')->name('account');
    Route::put('/account', 'updateAccount')->middleware(WebsiteServiceAccess::class)->name('account.update');
    Route::post('/account/notifications/read-all', 'readNotifications')->middleware(WebsiteServiceAccess::class)->name('account.notifications.read');
    Route::get('/app', 'app')->name('app');
});

require __DIR__.'/website-services.php';

Route::get('/admin/login', [AuthController::class, 'showLoginForm'])
    ->name('admin.login')
    ->middleware('guest');

Route::post('/admin/login', [AuthController::class, 'login'])
    ->name('admin.login.store')
    ->middleware(['guest', 'throttle:6,1']);

Route::middleware(['auth', 'role:admin|staff|finance', ConsoleAccess::class])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::post('/free-questions/{post}/moderate', [CommunityPublicationController::class, 'moderate'])->whereNumber('post')->name('free-questions.moderate');
        Route::get('/free-questions', [CommunityPublicationController::class, 'questions'])->name('free-questions.index');
        Route::get('/free-questions/{post}', [CommunityPublicationController::class, 'question'])->whereNumber('post')->name('free-questions.show');
        Route::middleware('role:admin')->group(function (): void {
            Route::get('/operations/{panel}', [OperationsController::class, 'panel'])
                ->whereIn('panel', ['search', 'overdue', 'finance', 'risk', 'growth', 'communications', 'website'])->name('operations');
            Route::post('/operations/expenses', [OperationsController::class, 'expense'])->name('operations.expense');
            Route::post('/operations/website', [OperationsController::class, 'save'])->name('operations.save');
            Route::get('/paid-orders', [PaidOrderController::class, 'index'])->name('paid-orders.index');
            Route::get('/orders', [PaidOrderController::class, 'all'])->name('orders.index');
            Route::get('/orders/service/{serviceOrder}', [PaidOrderController::class, 'service'])->name('orders.service');
            Route::post('/orders/service/{serviceOrder}/cancel', [PaidOrderController::class, 'cancelService'])->name('orders.service.cancel');
            Route::get('/paid-orders/{payment}', [PaidOrderController::class, 'show'])->name('paid-orders.show');
            Route::post('/paid-orders/{payment}/assign', [PaidOrderController::class, 'assign'])->name('paid-orders.assign');
            Route::post('/paid-orders/{payment}/complete-callback', [PaidOrderController::class, 'completeCallback'])->name('paid-orders.complete-callback');
            Route::post('/paid-orders/{payment}/close', [PaidOrderController::class, 'close'])->name('paid-orders.close');
            Route::get('/consultation-base-prices', [PricingController::class, 'basePrices'])->name('pricing.base');
            Route::put('/consultation-base-prices', [PricingController::class, 'updateBasePrices'])->name('pricing.base.update');
        });
        Route::middleware('role:admin')->controller(CommunityPublicationController::class)->group(function (): void {
            Route::get('/publications', 'index')->name('publications.index');
            Route::post('/publications/import', 'importPdf')->middleware('throttle:5,1')->name('publications.import');
            Route::post('/publications/demo', 'demo')->name('publications.demo');
            Route::put('/publications/{post}', 'update')->whereNumber('post')->name('publications.update');
            Route::post('/publications/{post}/visibility', 'visibility')->whereNumber('post')->name('publications.visibility');
            Route::post('/publications', 'store')->name('publications.store');
        });
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');

        Route::get('/', DashboardController::class)->name('dashboard');

        Route::prefix('customers')->name('customers.')->group(function (): void {
            Route::get('/', [CustomerController::class, 'index'])->name('index');
            Route::get('/create', [CustomerController::class, 'create'])->name('create');
            Route::post('/', [CustomerController::class, 'store'])->name('store');
            Route::get('/{customer}', [CustomerController::class, 'show'])->name('show');
            Route::get('/{customer}/edit', [CustomerController::class, 'edit'])->name('edit');
            Route::put('/{customer}', [CustomerController::class, 'update'])->name('update');
            Route::post('/{customer}/status', [CustomerController::class, 'updateStatus'])->name('status');
            Route::delete('/{customer}', [CustomerController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('lawyers')->name('lawyers.')->group(function (): void {
            Route::get('/', [LawyerController::class, 'index'])->name('index');
            Route::middleware('role:admin')->group(function (): void {
                Route::get('/create', [LawyerController::class, 'create'])->name('create');
                Route::post('/', [LawyerController::class, 'store'])->name('store');
                Route::post('/demo', [LawyerController::class, 'demo'])->name('demo');
                Route::get('/payout-reviews', [LawyerController::class, 'payoutQueue'])->name('payouts');
                Route::post('/{lawyer}/service', [LawyerController::class, 'service'])->name('service');
                Route::post('/{lawyer}/payout/{account}', [LawyerController::class, 'payout'])->name('payout');
                Route::post('/{lawyer}/details/{id}', [LawyerController::class, 'reveal'])->name('reveal');
                Route::patch('/{lawyer}/account-status', [LawyerController::class, 'accountStatus'])->name('account-status');
                Route::delete('/{lawyer}', [LawyerController::class, 'destroy'])->name('destroy');
            });
            Route::get('/{lawyer}', [LawyerController::class, 'show'])->name('show');
            Route::get('/{lawyer}/edit', [LawyerController::class, 'edit'])->name('edit');
            Route::put('/{lawyer}', [LawyerController::class, 'update'])->name('update');
            Route::post('/{lawyer}/review', [LawyerController::class, 'review'])->name('review');
            Route::post('/{lawyer}/instant', [LawyerController::class, 'toggleInstant'])->name('instant');
        });

        Route::prefix('verifications')->name('verifications.')->group(function (): void {
            Route::get('/', [VerificationController::class, 'index'])->name('index');
            Route::get('/{lawyer}', [VerificationController::class, 'show'])->name('show');
            Route::post('/{lawyer}/review', [VerificationController::class, 'review'])->name('review');
            Route::post('/documents/{document}', [VerificationController::class, 'reviewDocument'])->name('document');
        });

        foreach (['categories', 'subcategories', 'states', 'districts', 'cities'] as $resource) {
            Route::get('/'.$resource, [CatalogController::class, 'index'])
                ->defaults('resource', $resource)
                ->name($resource.'.index');
            Route::get('/'.$resource.'/create', [CatalogController::class, 'create'])
                ->defaults('resource', $resource)
                ->name($resource.'.create');
            Route::post('/'.$resource, [CatalogController::class, 'store'])
                ->defaults('resource', $resource)
                ->name($resource.'.store');
            Route::get('/'.$resource.'/{record}/edit', [CatalogController::class, 'edit'])
                ->defaults('resource', $resource)
                ->name($resource.'.edit');
            Route::put('/'.$resource.'/{record}', [CatalogController::class, 'update'])
                ->defaults('resource', $resource)
                ->name($resource.'.update');
            Route::delete('/'.$resource.'/{record}', [CatalogController::class, 'destroy'])
                ->defaults('resource', $resource)
                ->name($resource.'.destroy');
        }

        Route::redirect('/locations', '/admin/states')->name('locations.index');

        foreach ([
            'appointment' => ['path' => 'appointments', 'name' => 'appointments'],
            'instant' => ['path' => 'instant', 'name' => 'instant'],
            'all' => ['path' => 'consultations', 'name' => 'consultations'],
        ] as $mode => $route) {
            Route::get('/'.$route['path'], [ConsultationController::class, 'index'])
                ->defaults('mode', $mode)
                ->name($route['name'].'.index');
        }
        Route::get('/consultations/{consultation}', [ConsultationController::class, 'show'])->name('consultations.show');
        Route::post('/consultations/{consultation}/cancel', [ConsultationController::class, 'cancel'])->name('consultations.cancel');
        Route::post('/consultations/{consultation}/reassign', [ConsultationController::class, 'reassign'])->name('consultations.reassign');
        Route::post('/consultations/{consultation}/extend', [ConsultationController::class, 'extend'])->name('consultations.extend');

        Route::prefix('written-advice')->name('written-advice.')->group(function (): void {
            Route::get('/', [WrittenAdviceController::class, 'index'])->name('index');
            Route::get('/{order}', [WrittenAdviceController::class, 'show'])->name('show');
        });

        Route::prefix('document-analysis')->name('document-analysis.')->group(function (): void {
            Route::get('/', [DocumentAnalysisController::class, 'index'])->name('index');
            Route::get('/{documentAnalysis}', [DocumentAnalysisController::class, 'show'])->name('show');
        });

        Route::prefix('drafting')->name('drafting.')->group(function (): void {
            Route::get('/', [DraftingController::class, 'index'])->name('index');
            Route::get('/{drafting}', [DraftingController::class, 'show'])->name('show');
        });

        Route::prefix('ai-credits')->name('ai-credits.')->group(function (): void {
            Route::get('/', [AiCreditController::class, 'index'])->name('index');
            Route::get('/usage', [AiCreditController::class, 'usage'])->name('usage');
            Route::get('/create', [AiCreditController::class, 'create'])->name('create');
            Route::post('/', [AiCreditController::class, 'store'])->name('store');
            Route::get('/{aiCredit}/edit', [AiCreditController::class, 'edit'])->name('edit');
            Route::put('/{aiCredit}', [AiCreditController::class, 'update'])->name('update');
            Route::delete('/{aiCredit}', [AiCreditController::class, 'destroy'])->name('destroy');
        });

        Route::get('/service-fees', [ServiceFeeController::class, 'index'])->name('service-fees.index');
        Route::get('/service-fees/create', [ServiceFeeController::class, 'create'])->name('service-fees.create');
        Route::post('/service-fees', [ServiceFeeController::class, 'store'])->name('service-fees.store');
        Route::get('/service-fees/{serviceFee}/edit', [ServiceFeeController::class, 'edit'])->name('service-fees.edit');
        Route::put('/service-fees/{serviceFee}', [ServiceFeeController::class, 'update'])->name('service-fees.update');
        Route::delete('/service-fees/{serviceFee}', [ServiceFeeController::class, 'destroy'])->name('service-fees.destroy');

        Route::get('/complaints', [SupportController::class, 'complaints'])->name('complaints.index');
        Route::get('/complaints/{dispute}', [SupportController::class, 'complaint'])->name('complaints.show');
        Route::post('/complaints/{dispute}/resolve', [SupportController::class, 'resolveComplaint'])->name('complaints.resolve');

        Route::get('/tickets', [SupportController::class, 'tickets'])->name('tickets.index');
        Route::get('/tickets/{ticket}', [SupportController::class, 'ticket'])->name('tickets.show');
        Route::post('/tickets/{ticket}/assign', [SupportController::class, 'assignTicket'])->name('tickets.assign');
        Route::post('/tickets/{ticket}/reply', [SupportController::class, 'replyTicket'])->name('tickets.reply');
        Route::post('/tickets/{ticket}/close', [SupportController::class, 'closeTicket'])->name('tickets.close');

        Route::get('/payments', [FinanceController::class, 'payments'])->name('payments.index');
        Route::get('/payments/{payment}', [FinanceController::class, 'payment'])->name('payments.show');
        Route::post('/payments/{payment}/capture', [FinanceController::class, 'capture'])->name('payments.capture');
        Route::post('/payments/{payment}/refund', [FinanceController::class, 'refund'])->name('payments.refund');
        Route::get('/refunds', [FinanceController::class, 'refunds'])->name('refunds.index');
        Route::get('/earnings', [FinanceController::class, 'earnings'])->name('earnings.index');
        Route::get('/reconciliations', [FinanceController::class, 'reconciliations'])->name('reconciliations.index');
        Route::get('/withdrawals', [FinanceController::class, 'withdrawals'])->name('withdrawals.index');
        Route::get('/withdrawals/{withdrawal}', [FinanceController::class, 'withdrawal'])->name('withdrawals.show');
        Route::post('/withdrawals/{withdrawal}/review', [FinanceController::class, 'reviewWithdrawal'])->name('withdrawals.review');
        Route::post('/withdrawals/{withdrawal}/paid', [FinanceController::class, 'markWithdrawalPaid'])->name('withdrawals.paid');
        Route::post('/withdrawals/{withdrawal}/fail', [FinanceController::class, 'failWithdrawal'])->name('withdrawals.fail');

        foreach ([
            'prices' => ['path' => 'pricing', 'name' => 'pricing'],
            'commission' => ['path' => 'commission', 'name' => 'commission'],
            'taxes' => ['path' => 'taxes', 'name' => 'taxes'],
            'policies' => ['path' => 'cancellation-policies', 'name' => 'policies'],
            'types' => ['path' => 'consultation-types', 'name' => 'consultation-types'],
            'packages' => ['path' => 'consultation-packages', 'name' => 'consultation-packages'],
        ] as $resource => $route) {
            Route::get('/'.$route['path'], [PricingController::class, 'index'])
                ->defaults('resource', $resource)
                ->name($route['name'].'.index');
            Route::get('/'.$route['path'].'/create', [PricingController::class, 'create'])
                ->defaults('resource', $resource)
                ->name($route['name'].'.create');
            Route::post('/'.$route['path'], [PricingController::class, 'store'])
                ->defaults('resource', $resource)
                ->name($route['name'].'.store');
            Route::get('/'.$route['path'].'/{record}/edit', [PricingController::class, 'edit'])
                ->defaults('resource', $resource)
                ->name($route['name'].'.edit');
            Route::put('/'.$route['path'].'/{record}', [PricingController::class, 'update'])
                ->defaults('resource', $resource)
                ->name($route['name'].'.update');
            Route::delete('/'.$route['path'].'/{record}', [PricingController::class, 'destroy'])
                ->defaults('resource', $resource)
                ->name($route['name'].'.destroy');
        }

        foreach (['offers', 'banners', 'sources', 'faqs', 'pages'] as $resource) {
            if ($resource === 'offers') {
                Route::get('/offers/{record}/redemptions', [ContentController::class, 'redemptions'])
                    ->defaults('resource', 'offers')
                    ->name('offers.redemptions');
            }

            Route::get('/'.$resource, [ContentController::class, 'index'])
                ->defaults('resource', $resource)
                ->name($resource.'.index');
            Route::get('/'.$resource.'/create', [ContentController::class, 'create'])
                ->defaults('resource', $resource)
                ->name($resource.'.create');
            Route::post('/'.$resource, [ContentController::class, 'store'])
                ->defaults('resource', $resource)
                ->name($resource.'.store');
            Route::get('/'.$resource.'/{record}/edit', [ContentController::class, 'edit'])
                ->defaults('resource', $resource)
                ->name($resource.'.edit');
            Route::put('/'.$resource.'/{record}', [ContentController::class, 'update'])
                ->defaults('resource', $resource)
                ->name($resource.'.update');
            Route::delete('/'.$resource.'/{record}', [ContentController::class, 'destroy'])
                ->defaults('resource', $resource)
                ->name($resource.'.destroy');
        }

        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export/{dataset}', [ReportController::class, 'export'])->name('reports.export');

        Route::get('/reviews', [AdministrationController::class, 'reviews'])->name('reviews.index');
        Route::post('/reviews/{review}/moderate', [AdministrationController::class, 'moderateReview'])->name('reviews.moderate');

        Route::get('/notifications', [AdministrationController::class, 'notifications'])->name('notifications.index');
        Route::post('/notifications/send', [AdministrationController::class, 'sendNotification'])->name('notifications.send');

        Route::get('/audit-logs', [AdministrationController::class, 'auditLogs'])->name('audit-logs.index');

        Route::middleware('role:admin')->group(function (): void {
            Route::get('/settings/assignment', [AdministrationController::class, 'assignmentSettings'])
                ->name('settings.assignment');
            Route::put('/settings/assignment', [AdministrationController::class, 'updateAssignmentSettings'])
                ->name('settings.assignment.update');

            Route::put('/apps/client/service-cards', [AdministrationController::class, 'saveServiceCards'])->name('apps.service-cards');
            Route::put('/apps/client/document-types', [AdministrationController::class, 'saveDocumentTypes'])->name('apps.document-types');
            Route::put('/apps/client/document-pricing', [AdministrationController::class, 'saveDocumentPricing'])->name('apps.document-pricing');
            Route::get('/apps/{app}/customisation', [AdministrationController::class, 'appCustomisation'])
                ->whereIn('app', ['client', 'lawyer'])->name('apps.customisation');
            Route::put('/apps/{app}/customisation', [AdministrationController::class, 'saveAppCustomisation'])
                ->whereIn('app', ['client', 'lawyer'])->name('apps.save');
            Route::prefix('ai-management')->name('agent.')->controller(AiManagementController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::put('/', 'update')->name('update');
                Route::post('/test', 'test')->middleware('throttle:10,1')->name('test');
                Route::post('/refresh', 'refresh')->name('refresh');
                Route::post('/library', 'upload')->name('upload');
                Route::delete('/library/{file}', 'remove')->name('remove');
                Route::get('/history/{conversation}', 'history')->name('history');
            });
            Route::get('/api-settings', [ApiServiceSettingsController::class, 'index'])->name('api-settings.index');
            Route::put('/api-settings', [ApiServiceSettingsController::class, 'update'])->name('api-settings.update');

            Route::get('/lawyer-price-requests', [LawyerPriceRequestController::class, 'index'])->name('lawyer-price-requests.index');
            Route::get('/lawyer-service-requests', [LawyerServiceRequestController::class, 'index'])->name('lawyer-service-requests.index');
            Route::get('/active-sessions', [ConsultationController::class, 'activeSessions'])->name('active-sessions.index');
            Route::post('/lawyer-service-requests/{serviceRequest}/review', [LawyerServiceRequestController::class, 'review'])->name('lawyer-service-requests.review');
            Route::post('/lawyer-price-requests/{priceRequest}/review', [LawyerPriceRequestController::class, 'review'])
                ->name('lawyer-price-requests.review');

            Route::get('/pricing/minimum', [PricingController::class, 'minimum'])->name('pricing.minimum');
            Route::put('/pricing/minimum', [PricingController::class, 'updateMinimum'])->name('pricing.minimum.update');
        });

        Route::get('/settings', [AdministrationController::class, 'settings'])->name('settings.index');
        Route::put('/settings/{setting}', [AdministrationController::class, 'updateSetting'])->name('settings.update');

        Route::get('/admin-users', [AdministrationController::class, 'adminUsers'])->name('admin-users.index');
        Route::get('/admin-users/{user}', [AdministrationController::class, 'adminUser'])->name('admin-users.show');
        Route::post('/admin-users/{user}/roles', [AdministrationController::class, 'syncRoles'])->name('admin-users.roles');

        Route::get('/roles', [AdministrationController::class, 'roles'])->name('roles.index');
        Route::put('/roles/{role}/permissions', [AdministrationController::class, 'updateRolePermissions'])->name('roles.permissions');
    });
