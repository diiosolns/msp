<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Platform\{
    DashboardController,
    TenantController,
    TenantStatusController,
    OnboardingController,
    DomainController,
    PlanController,
    FeatureController,
    SubscriptionController,
    BillingController,
    InvoiceController,
    PaymentController,
    SubscriptionExpiryController,
    UsageController,
    UserController,
    MonitoringController,
    JobMonitoringController,
    FailedJobController,
    IntegrationMonitoringController,
    AuditController,
    SecurityController,
    ApiClientController,
    WebhookController,
    WebhookDeliveryController,
    PaymentWebhookEventController,
    CurrencyController,
    CountryController,
    FeatureFlagController,
    ReportController,
    SettingController,
    PlatformAccessController,
    TenantAccountingController,
    TenantAccountingOperationsController
};


/*
|--------------------------------------------------------------------------
| PLATFORM ADMINISTRATION ROUTES
|--------------------------------------------------------------------------
| Organized in the SAME order as the Platform sidebar:
|   01. Overview
|   02. SaaS & Billing
|   03. Monitoring & Governance
|
| Include ONCE from routes/web.php, outside other prefix/name groups:
|     require __DIR__ . '/platform.php';
|
| All routes are prefixed /platform and named platform.*.
| 'platform.admin' MUST verify platform-level authorization server-side.
|
| IMPORTANT: Your original code provides only seven controllers. Routes
| marked [TO IMPLEMENT] require the corresponding controller/action to be
| created. Declaring a route does NOT create a working page or feature.
|--------------------------------------------------------------------------
*/
Route::prefix('platform')
    ->name('platform.')
    ->middleware(['auth', 'platform.admin'])
    ->group(function () {

        // ==================================================================
        // 01. OVERVIEW
        // Sidebar: Platform Dashboard | Institution Management | Platform Users
        // ==================================================================

        // Platform Dashboard
        Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::prefix('dashboard')->name('dashboard.')->group(function () {
            Route::get('overview', [DashboardController::class, 'overview'])->name('overview');
            Route::get('tenant-growth', [DashboardController::class, 'tenantGrowth'])->name('tenant-growth');
            Route::get('subscriptions', [DashboardController::class, 'subscriptions'])->name('subscriptions');
            Route::get('billing', [DashboardController::class, 'billing'])->name('billing');
            Route::get('operations', [DashboardController::class, 'operations'])->name('operations');
            Route::get('recent-tenants', [DashboardController::class, 'recentTenants'])->name('recent-tenants');
            Route::get('expiring-subscriptions', [DashboardController::class, 'expiringSubscriptions'])->name('expiring-subscriptions');
            Route::get('recent-activity', [DashboardController::class, 'recentActivity'])->name('recent-activity');
            Route::get('alerts', [DashboardController::class, 'alerts'])->name('alerts');
            Route::get('system-health', [DashboardController::class, 'systemHealth'])->name('system-health');
            Route::get('export-summary', [DashboardController::class, 'exportSummary'])->name('export-summary');
        });

        // Institution Management
        Route::get('tenants/status', [TenantStatusController::class,'index'])->name('tenants.status');
        Route::get('onboarding', [OnboardingController::class,'index'])->name('onboarding.index');
        // Phase 9C: platform setup guide and each institution's setup guide, with progress.
        Route::get('setup', [\App\Http\Controllers\Platform\SetupGuideController::class,'index'])->name('setup.index');
        Route::get('tenants/{tenant}/setup', [\App\Http\Controllers\Platform\SetupGuideController::class,'tenant'])->whereNumber('tenant')->name('tenants.setup');
        Route::patch('tenants/{tenant}/status', [TenantController::class,'status'])->whereNumber('tenant')->name('tenants.change-status');
        Route::post('domains/{domain}/verify', [DomainController::class,'verify'])->whereNumber('domain')->name('domains.verify');
        Route::resource('domains', DomainController::class)->whereNumber('domain');
        Route::resource('tenants', TenantController::class)->whereNumber('tenant');

        // Platform Users
        Route::resource('users',UserController::class);
        Route::post('users/{user}/verify-email',[UserController::class,'verifyEmail'])->whereNumber('user')->name('users.verify-email');
        Route::post('users/{user}/memberships',[UserController::class,'addMembership'])->whereNumber('user')->name('users.memberships.store');
        Route::put('users/{user}/memberships/{membership}',[UserController::class,'updateMembership'])->whereNumber('user')->whereNumber('membership')->name('users.memberships.update');
        Route::post('users/{user}/branches',[UserController::class,'addBranch'])->whereNumber('user')->name('users.branches.store');
        Route::patch('users/{user}/branches/{assignment}/end',[UserController::class,'endBranch'])->whereNumber('user')->whereNumber('assignment')->name('users.branches.end');
        // Decision D-5: platform roles of a platform staff login.
        Route::post('users/{user}/platform-roles',[UserController::class,'assignPlatformRole'])->whereNumber('user')->name('users.platform-roles.store');
        Route::delete('users/{user}/platform-roles',[UserController::class,'revokePlatformRole'])->whereNumber('user')->name('users.platform-roles.destroy');


        // ==================================================================
        // 02. SAAS & BILLING
        // Sidebar: Plans & Pricing | Subscriptions | Billing & Collections
        // ==================================================================

        // Plans & Pricing: Subscription Plans | Create Plan
        Route::resource('plans', PlanController::class);

        // [TO IMPLEMENT] Feature Entitlements
        Route::resource('features', FeatureController::class);

        // Subscriptions: Renewals & Expiry (literal route before resource)
        Route::get('subscriptions/expiring', [SubscriptionExpiryController::class, 'index'])->name('subscriptions.expiring');
        Route::post('subscriptions/{subscription}/renew', [SubscriptionController::class, 'renew'])->whereNumber('subscription')->name('subscriptions.renew');
        Route::post('subscriptions/{subscription}/cancel', [SubscriptionController::class, 'cancel'])->whereNumber('subscription')->name('subscriptions.cancel');
        Route::resource('subscriptions', SubscriptionController::class);
        Route::get('usage', [UsageController::class, 'index'])->name('usage.index');
        
        //Billing | Invoices | Expiry
        Route::get('invoices/overdue', [InvoiceController::class, 'overdue'])->name('invoices.overdue');
        Route::get('invoices/create', [InvoiceController::class, 'create'])->name('invoices.create');
        Route::post('invoices', [InvoiceController::class, 'store'])->name('invoices.store');
        Route::post('invoices/{invoice}/void', [InvoiceController::class, 'void'])->whereNumber('invoice')->name('invoices.void');
        Route::resource('invoices', InvoiceController::class)->only(['index', 'show']);
        Route::post('payments', [PaymentController::class, 'store'])->name('payments.store');
        Route::post('payments/{payment}/reverse', [PaymentController::class, 'reverse'])->whereNumber('payment')->name('payments.reverse');
        Route::resource('payments', PaymentController::class)->only(['index', 'show']);
        Route::get('billing', [BillingController::class, 'index'])->name('billing.index');


        // ==================================================================
        // 03. MONITORING & GOVERNANCE
        // Sidebar: System Monitoring | Audit & Security | Reports | Settings
        // ==================================================================

        // System Monitoring: System Health (existing controller)
        Route::get('monitoring/system-health', [MonitoringController::class, 'index'])->name('monitoring.health');
        Route::get('monitoring/jobs', [JobMonitoringController::class, 'index'])->name('monitoring.jobs');
        Route::get('monitoring/failed-jobs', [FailedJobController::class, 'index'])->name('monitoring.failed-jobs');
        Route::get('monitoring/failed-jobs/{uuid}', [FailedJobController::class, 'show'])->whereUuid('uuid')->name('monitoring.failed-jobs.show');
        Route::post('monitoring/failed-jobs/{uuid}/retry', [FailedJobController::class, 'retry'])->whereUuid('uuid')->middleware('throttle:10,1,monitoring.failed-jobs.retry|')->name('monitoring.failed-jobs.retry');
        Route::delete('monitoring/failed-jobs/{uuid}', [FailedJobController::class, 'forget'])->whereUuid('uuid')->name('monitoring.failed-jobs.forget');
        Route::get('monitoring/integrations', [IntegrationMonitoringController::class, 'index'])->name('monitoring.integrations');
        Route::get('monitoring/integrations/{id}', [IntegrationMonitoringController::class, 'show'])->whereNumber('id')->name('monitoring.integrations.show');
        Route::patch('monitoring/integrations/{id}/status', [IntegrationMonitoringController::class, 'updateStatus'])->whereNumber('id')->name('monitoring.integrations.status');

        // Audit & Security
        Route::get('audit', [AuditController::class, 'index'])->name('audit.index');
        Route::get('audit/{id}', [AuditController::class, 'show'])->whereNumber('id')->name('audit.show');
        Route::get('security', [SecurityController::class, 'index'])->name('security.index');
        Route::get('security/{id}', [SecurityController::class, 'show'])->whereNumber('id')->name('security.show');
        Route::post('api-clients/{id}/revoke', [ApiClientController::class, 'revoke'])->whereNumber('id')->name('api-clients.revoke');
        Route::resource('api-clients', ApiClientController::class)->except(['destroy']);
        Route::resource('webhooks', WebhookController::class);
        Route::get('webhook-deliveries', [WebhookDeliveryController::class, 'index'])->name('webhook-deliveries.index');
        Route::get('webhook-deliveries/{id}', [WebhookDeliveryController::class, 'show'])->whereNumber('id')->name('webhook-deliveries.show');
        Route::get('payment-webhook-events', [PaymentWebhookEventController::class, 'index'])->name('payment-webhook-events.index');
        Route::get('payment-webhook-events/{id}', [PaymentWebhookEventController::class, 'show'])->whereNumber('id')->name('payment-webhook-events.show');


        // [TO IMPLEMENT] Platform Reports
        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/create', [ReportController::class, 'create'])->name('reports.create');
        Route::post('reports', [ReportController::class, 'store'])->name('reports.store');
        Route::get('reports/{report}', [ReportController::class, 'show'])->whereNumber('report')->name('reports.show');
        Route::get('reports/{report}/download', [ReportController::class, 'download'])->whereNumber('report')->name('reports.download');
        Route::post('reports/{report}/retry', [ReportController::class, 'retry'])->whereNumber('report')->name('reports.retry');
        Route::delete('reports/{report}', [ReportController::class, 'destroy'])->whereNumber('report')->name('reports.destroy');


        // Platform Settings: General Settings (existing controller)
        Route::get('settings', [SettingController::class, 'index'])->name('settings');
        Route::get('settings/create', [SettingController::class, 'create'])->name('settings.create');
        Route::post('settings', [SettingController::class, 'store'])->name('settings.store');
        Route::get('settings/{setting}', [SettingController::class, 'show'])->whereNumber('setting')->name('settings.show');
        Route::get('settings/{setting}/edit', [SettingController::class, 'edit'])->whereNumber('setting')->name('settings.edit');
        Route::put('settings/{setting}', [SettingController::class, 'update'])->whereNumber('setting')->name('settings.update');
        Route::delete('settings/{setting}', [SettingController::class, 'destroy'])->whereNumber('setting')->name('settings.destroy');
        
        Route::resource('currencies', CurrencyController::class);
        Route::resource('countries', CountryController::class);
        Route::resource('feature-flags', FeatureFlagController::class);
        
        // Access permissions
        Route::prefix('access')->name('access.')->controller(PlatformAccessController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/catalogue', 'catalogue')->name('catalogue');
            Route::get('/tenants/{tenant}', 'tenant')->whereNumber('tenant')->name('tenants.show');
            Route::get('/tenants/{tenant}/roles/create', 'createRole')->whereNumber('tenant')->name('roles.create');
            Route::post('/tenants/{tenant}/roles', 'storeRole')->whereNumber('tenant')->name('roles.store');
            Route::get('/tenants/{tenant}/roles/{role}/edit', 'editRole')->whereNumber('tenant')->whereNumber('role')->name('roles.edit');
            Route::put('/tenants/{tenant}/roles/{role}', 'updateRole')->whereNumber('tenant')->whereNumber('role')->name('roles.update');
            Route::put('/tenants/{tenant}/roles/{role}/permissions', 'syncPermissions')->whereNumber('tenant')->whereNumber('role')->name('roles.permissions');
            Route::delete('/tenants/{tenant}/roles/{role}', 'destroyRole')->whereNumber('tenant')->whereNumber('role')->name('roles.destroy');
            Route::get('/tenants/{tenant}/users/{user}', 'user')->whereNumber('tenant')->whereNumber('user')->name('users.show');
            Route::post('/tenants/{tenant}/users/{user}/roles', 'assignRole')->whereNumber('tenant')->whereNumber('user')->name('users.roles.store');
            Route::delete('/tenants/{tenant}/users/{user}/roles/{assignment}', 'revokeRole')->whereNumber('tenant')->whereNumber('user')->whereNumber('assignment')->name('users.roles.destroy');
            Route::put('/tenants/{tenant}/users/{user}/ownership', 'setOwner')->whereNumber('tenant')->whereNumber('user')->name('users.ownership');
            Route::post('/tenants/{tenant}/users/{user}/permissions', 'grantPermission')->whereNumber('tenant')->whereNumber('user')->name('users.permissions.store');
            Route::delete('/tenants/{tenant}/users/{user}/permissions/{grant}', 'revokePermission')->whereNumber('tenant')->whereNumber('user')->whereNumber('grant')->name('users.permissions.destroy');
            Route::post('/tenants/{tenant}/users/{user}/branches', 'assignBranch')->whereNumber('tenant')->whereNumber('user')->name('users.branches.store');
            Route::delete('/tenants/{tenant}/users/{user}/branches/{assignment}', 'endBranch')->whereNumber('tenant')->whereNumber('user')->whereNumber('assignment')->name('users.branches.destroy');
        });


        //Tenant accounting initialization
        Route::prefix('tenants/{tenant}/accounting')->name('tenants.accounting.')->group(function () {
            Route::get('/',[TenantAccountingController::class,'index'])->name('index');
            Route::post('/initialize',[TenantAccountingController::class,'initialize'])->name('initialize');
            Route::post('/accounts',[TenantAccountingController::class,'store'])->name('store');
            Route::put('/accounts/{account}',[TenantAccountingController::class,'update'])->name('update');
            Route::delete('/accounts/{account}',[TenantAccountingController::class,'destroy'])->name('destroy');
        });
        
        Route::prefix('tenants/{tenant}/accounting')->name('tenants.accounting.')->group(function () {
            Route::get('/operations',[TenantAccountingOperationsController::class,'index'])->name('operations');
            Route::post('/mappings',[TenantAccountingOperationsController::class,'mapping'])->name('mappings.store');
            Route::put('/mappings/{mapping}',[TenantAccountingOperationsController::class,'updateMapping'])->name('mappings.update');
            Route::delete('/mappings/{mapping}',[TenantAccountingOperationsController::class,'deleteMapping'])->name('mappings.destroy');
            Route::post('/years',[TenantAccountingOperationsController::class,'year'])->name('years.store');
            Route::patch('/periods/{period}',[TenantAccountingOperationsController::class,'period'])->name('periods.update');
            Route::post('/journals',[TenantAccountingOperationsController::class,'journal'])->name('journals.store');
            Route::post('/journals/{journal}/post',[TenantAccountingOperationsController::class,'post'])->name('journals.post');
            Route::post('/journals/{journal}/reverse',[TenantAccountingOperationsController::class,'reverse'])->name('journals.reverse');
        });




    });
