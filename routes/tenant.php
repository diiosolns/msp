<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Tenants\TenantSettingsController;
use App\Http\Controllers\Clients\{
    ClientController,
    ClientGroupController,
    ClientKycController,
    ClientDocumentController,
    GuarantorController,
    CollateralController,
    NextOfKinController
};
use App\Http\Controllers\Loans\{
    LoanDisbursementController,
    LoanRepaymentEntryController,
    LoanOverdueController,
    LoanCollectionController,
    LoanWriteOffController,
    LoanRescheduleController
};
use App\Http\Controllers\Savings\{
    SavingsDepositController,
    SavingsWithdrawalController,
    SavingsTransactionController,
    SavingsHoldController,
    SavingsDashboardController
};
use App\Http\Controllers\Payments\{
        PaymentDashboardController,
        PaymentRefundController,
        PaymentReconciliationController,
        MobileMoneyController,
        BankPaymentController
};
use App\Http\Controllers\Accounting\{
        ChartOfAccountController,
        JournalController,
        AccountBalanceController,
        GlMappingController,
        FiscalPeriodController,
        ExpenseController,
        ExpenseCategoryController,
        VendorController,
        BankAccountController,
        CashboxController,
        CashMovementController,
        BankReconciliationController
};
use App\Http\Controllers\Notifications\{
        NotificationTemplateController,
        NotificationDeliveryController,
        NotificationController,
        EmailController,
        SmsController
};
use App\Http\Controllers\Approvals\ApprovalQueueController;
use App\Http\Controllers\Compliance\ComplianceController;
use App\Http\Controllers\Audit\AuditController;
use App\Http\Controllers\Audit\SecurityEventController;
use App\Http\Controllers\Tenants\IntegrationController;
use App\Http\Controllers\Tenants\NumberSequenceController;
use App\Http\Controllers\Tenants\KycRequirementController;
use App\Http\Controllers\Tenants\SubscriptionController;

/*
|--------------------------------------------------------------------------
| Institution / tenant routes
|--------------------------------------------------------------------------
| Organized to match resources/views/partials/sidebar.blade.php.
|
| The existing sidebar uses UNPREFIXED names (clients.index, loans.*,
| reports.*, etc.), except for tenant.dashboard and tenant.settings.*.
| Do not add ->name('tenant.') to this entire group without also updating
| the sidebar, controllers, and Blade links.
|
| Include this file ONCE from routes/web.php, outside any route prefix:
|     require __DIR__.'/tenant.php';
|
| The 'tenant' middleware resolves an active institution, verifies user
| membership, and establishes TenantContext. 'auth' runs before it.
| Controller actions and policies must enforce operation-level permissions.
*/
Route::middleware(['auth', 'tenant', 'tenant.records'])->group(function () {

    // =====================================================================
    // 01. OVERVIEW
    // Sidebar: Dashboard | Branch Overview | Tasks & Approvals
    // =====================================================================

    // Dashboard (canonical route name: tenant.dashboard).
    Route::get('dashboard', [DashboardController::class, 'index'])->name('tenant.dashboard');
    Route::get('dashboard/export', [DashboardController::class, 'export'])->name('tenant.dashboard.export');

    // Legacy /tenant/dashboard URL redirects to the canonical /dashboard.
    // Remove only after confirming no external links use the old URL.
    // GET only (Route::redirect answered POST/PUT/PATCH/DELETE too).
    Route::get('/tenant/dashboard', \Illuminate\Routing\RedirectController::class)
        ->defaults('destination', '/dashboard')->defaults('status', 302)->name('dashboard');

    // Branch Overview uses branches.index, registered in section 06.
    // Approval and Tasks (V1-D03/D04: one registration each; /{application} is numeric so
    // /approvals/mine, /history and /export are reachable).
    Route::prefix('approvals')->name('approvals.')->group(function () {
        Route::get('/', [ApprovalQueueController::class, 'index'])->name('index');
        Route::get('/mine', [ApprovalQueueController::class, 'myQueue'])->name('mine');
        Route::get('/history', [ApprovalQueueController::class, 'history'])->name('history');
        Route::get('/export', [ApprovalQueueController::class, 'export'])->name('export');
        Route::get('/{application}', [ApprovalQueueController::class, 'show'])
            ->whereNumber('application')
            ->name('show');
        Route::post('/{application}/decide', [ApprovalQueueController::class, 'decide'])
            ->whereNumber('application')
            ->name('decide');
    });

    // =====================================================================
    // 02. CUSTOMER MANAGEMENT
    // Sidebar: All Clients | Register Client | Groups | KYC | Documents |
    //          Guarantors | Collateral Register
    // =====================================================================

    // Register literal /clients/... paths BEFORE /clients/{client}.
    // Group membership: dated periods, never deleted (Phase 4).
    Route::get('clients/groups/{group}/members', [\App\Http\Controllers\Clients\ClientGroupMemberController::class, 'index'])
        ->whereNumber('group')->name('clients.groups.members');
    Route::post('clients/groups/{group}/members', [\App\Http\Controllers\Clients\ClientGroupMemberController::class, 'store'])
        ->whereNumber('group')->name('clients.groups.members.store');
    Route::put('clients/groups/{group}/members/{member}', [\App\Http\Controllers\Clients\ClientGroupMemberController::class, 'update'])
        ->whereNumber('group')->whereNumber('member')->name('clients.groups.members.update');
    Route::resource('clients/groups', ClientGroupController::class)->only(['index', 'show', 'create', 'store', 'edit', 'update'])->names('clients.groups');
    Route::resource('clients/kyc', ClientKycController::class)->only(['index', 'show'])->names('clients.kyc');
    Route::resource('clients/documents', ClientDocumentController::class)->only(['index', 'show', 'create', 'store', 'edit', 'update'])->names('clients.documents');
    Route::resource('clients/guarantors', GuarantorController::class)->only(['index', 'show', 'create', 'store', 'edit', 'update'])->names('clients.guarantors');
    Route::resource('clients/collaterals', CollateralController::class)->only(['index', 'show', 'create', 'store', 'edit', 'update'])->names('clients.collaterals');
    Route::post('clients/{client}/kyc/submit', [ClientKycController::class, 'submit'])->name('clients.kyc.submit');
    Route::post('clients/{client}/kyc/reassign', [ClientKycController::class, 'reassign'])->name('clients.kyc.reassign');
    Route::post('clients/{client}/kyc/decision', [ClientKycController::class, 'decide'])->name('clients.kyc.decision');
    Route::post('clients/{client}/documents/{document}/verify', [ClientKycController::class, 'verifyDocument'])->name('clients.documents.verify');
    Route::post('clients/{client}/contacts', [NextOfKinController::class, 'store'])->name('clients.contacts.store');
    Route::put('clients/{client}/contacts/{contact}', [NextOfKinController::class, 'update'])->name('clients.contacts.update');
    Route::resource('clients', ClientController::class)->only(['index', 'show', 'create', 'store', 'edit', 'update'])->names('clients');

    // =====================================================================
    // 03. LENDING OPERATIONS
    // Sidebar: Products | Applications | Appraisals | Approvals | Accounts |
    //          Disbursements | Schedules | Reschedules | Repayments |
    //          Allocations | Overdue | Collections | Penalties | Write-offs |
    //          Recoveries
    // =====================================================================

    // Loan Products
    Route::resource('loans/products', \App\Http\Controllers\Loans\LoanProductController::class)
        ->only(['index', 'show', 'create', 'store', 'edit', 'update'])->names('loans.products');

    // Loan Applications & Appraisals
    Route::resource('loans/applications', \App\Http\Controllers\Loans\LoanApplicationController::class)
        ->only(['index', 'show', 'create', 'store', 'edit', 'update'])->names('loans.applications');
    Route::resource('loans/appraisals', \App\Http\Controllers\Loans\LoanAppraisalController::class)
        ->only(['index', 'show', 'create', 'store', 'edit', 'update'])->names('loans.appraisals');
    Route::get('loans/approvals/history', [\App\Http\Controllers\Loans\LoanApprovalRegisterController::class, 'history']
    )->name('loans.approvals.history');
    Route::resource('loans/approvals', \App\Http\Controllers\Loans\LoanApprovalRegisterController::class)
        ->only(['index', 'show'])->names('loans.approvals')->where(['approval' => '[0-9]+']);
    Route::post('loans/applications/{application}/approval',[\App\Http\Controllers\Loans\LoanApprovalRegisterController::class, 'decide']
    )->name('loans.approvals.decide');

    // Loan Accounts
    // Authorised resumption for applications approved before account opening was tied to the final decision.
    Route::post('loans/applications/{application}/open-account', [\App\Http\Controllers\Loans\LoanAccountController::class, 'openFromApplication'])
        ->whereNumber('application')->middleware('throttle:20,1,loans.accounts.open|')->name('loans.accounts.open');
    Route::resource('loans/accounts', \App\Http\Controllers\Loans\LoanAccountController::class)
        ->only(['index', 'show'])->names('loans.accounts');
    // Disbursement instructions only: approval never transfers funds; settlement is confirmed by the provider workflow.
    Route::get('loans/disbursements/create', [\App\Http\Controllers\Loans\LoanDisbursementRegisterController::class, 'create'])
        ->name('loans.disbursements.create');
    Route::post('loans/disbursements', [\App\Http\Controllers\Loans\LoanDisbursementRegisterController::class, 'store'])
        ->middleware('throttle:20,1,loans.disbursements.store|')->name('loans.disbursements.store');
    Route::post('loans/disbursements/{id}/approve', [\App\Http\Controllers\Loans\LoanDisbursementRegisterController::class, 'approve'])
        ->whereNumber('id')->middleware('throttle:20,1,loans.disbursements.approve|')->name('loans.disbursements.approve');
    Route::resource('loans/disbursements', \App\Http\Controllers\Loans\LoanDisbursementRegisterController::class)
        ->only(['index', 'show'])->names('loans.disbursements')->where(['disbursement' => '[0-9]+']);
    Route::resource('loans/schedules', \App\Http\Controllers\Loans\LoanScheduleController::class)
        ->only(['index', 'show'])->names('loans.schedules');
    Route::resource('loans/reschedules', \App\Http\Controllers\Loans\LoanRescheduleController::class)
        ->only(['index', 'show'])->names('loans.reschedules')->where(['reschedule' => '[0-9]+']);
    Route::get('loans/reschedules/create',[LoanRescheduleController::class, 'create'])->name('loans.reschedules.create');
    Route::post('loans/reschedules',[LoanRescheduleController::class, 'store'])->name('loans.reschedules.store');
    Route::post('loans/reschedules/{id}/apply',[LoanRescheduleController::class, 'apply'])->whereNumber('id')->middleware('throttle:20,1,loans.reschedules.apply|')->name('loans.reschedules.apply');
    Route::post('loans/reschedules/{id}/decide',[LoanRescheduleController::class, 'decide'])->whereNumber('id')->name('loans.reschedules.decide');

    // Repayments: /create MUST precede the resource /{repayment} route.
    Route::get('loans/repayments/create', [LoanRepaymentEntryController::class, 'create'])
        ->name('loans.repayments.create');
    Route::post('loans/repayments', [LoanRepaymentEntryController::class, 'store'])->name('loans.repayments.store');
    Route::resource('loans/repayments', \App\Http\Controllers\Loans\LoanRepaymentController::class)
        ->only(['index', 'show'])->names('loans.repayments');
    Route::resource('loans/allocations', \App\Http\Controllers\Loans\LoanAllocationController::class)
        ->only(['index', 'show'])->names('loans.allocations');

    // Collections & Recovery
    Route::get('loans/overdue', [LoanOverdueController::class, 'index'])
        ->name('loans.overdue.index');
    Route::post('loans/overdue/refresh', [LoanOverdueController::class, 'refreshAll'])
        ->middleware('throttle:10,1,loans.overdue.refresh|')->name('loans.overdue.refresh');
    Route::post('loans/overdue/{id}/refresh', [LoanOverdueController::class, 'refresh'])
        ->whereNumber('id')->middleware('throttle:30,1,loans.overdue.refresh-one|')->name('loans.overdue.refresh-one');
    Route::get('loans/overdue/{id}', [LoanOverdueController::class, 'show'])
        ->name('loans.overdue.show');
    Route::get('loans/collections/create', [LoanCollectionController::class, 'create'])
        ->name('loans.collections.create');
    Route::post('loans/collections', [LoanCollectionController::class, 'store'])
        ->name('loans.collections.store');
    Route::post('loans/collections/{collection}/actions', [LoanCollectionController::class, 'addAction'])
        ->whereNumber('collection')->name('loans.collections.actions.store');
    Route::post('loans/collections/{collection}/close', [LoanCollectionController::class, 'close'])
        ->whereNumber('collection')->name('loans.collections.close');
    Route::resource('loans/collections', \App\Http\Controllers\Loans\LoanCollectionController::class)
        ->only(['index', 'show'])->names('loans.collections');
    Route::post('loans/accounts/{loan}/penalties/assess', [\App\Http\Controllers\Loans\LoanPenaltyController::class, 'assess'])
        ->whereNumber('loan')->middleware('throttle:30,1,loans.penalties.assess|')->name('loans.penalties.assess');
    Route::post('loans/penalties/{penalty}/waivers', [\App\Http\Controllers\Loans\LoanPenaltyController::class, 'requestWaiver'])
        ->whereNumber('penalty')->middleware('throttle:20,1,loans.penalties.waivers.store|')->name('loans.penalties.waivers.store');
    Route::post('loans/penalties/waivers/{waiver}/decide', [\App\Http\Controllers\Loans\LoanPenaltyController::class, 'decideWaiver'])
        ->whereNumber('waiver')->middleware('throttle:20,1,loans.penalties.waivers.decide|')->name('loans.penalties.waivers.decide');
    Route::resource('loans/penalties', \App\Http\Controllers\Loans\LoanPenaltyController::class)
        ->only(['index', 'show'])->names('loans.penalties');
    Route::get('loans/write-offs/create', [LoanWriteOffController::class, 'create'])
    ->name('loans.write-offs.create');
    Route::post('loans/write-offs', [LoanWriteOffController::class, 'store'])
        ->name('loans.write-offs.store');
    Route::post('loans/write-offs/{write_off}/decide', [LoanWriteOffController::class, 'decide'])
        ->whereNumber('write_off')->name('loans.write-offs.decide');
    Route::post('loans/write-offs/{write_off}/journal', [LoanWriteOffController::class, 'journal'])
        ->whereNumber('write_off')->middleware('throttle:20,1,loans.write-offs.journal|')->name('loans.write-offs.journal');
    Route::post('loans/write-offs/{write_off}/finalize', [LoanWriteOffController::class, 'finalize'])
        ->whereNumber('write_off')->middleware('throttle:20,1,loans.write-offs.finalize|')->name('loans.write-offs.finalize');
    Route::resource('loans/write-offs', \App\Http\Controllers\Loans\LoanWriteOffController::class)
        ->only(['index', 'show'])->names('loans.write-offs');
    Route::get('loans/recoveries/create', [\App\Http\Controllers\Loans\LoanRecoveryController::class, 'create'])->name('loans.recoveries.create');
    Route::post('loans/recoveries', [\App\Http\Controllers\Loans\LoanRecoveryController::class, 'store'])
        ->middleware('throttle:20,1,loans.recoveries.store|')->name('loans.recoveries.store');
    Route::resource('loans/recoveries', \App\Http\Controllers\Loans\LoanRecoveryController::class)
        ->only(['index', 'show'])->names('loans.recoveries');

    // State-changing operations: POST only, never GET.
    Route::post('loans/applications/{application}/submit',
        [\App\Http\Controllers\Loans\LoanApplicationController::class, 'submit'])
        ->name('loans.applications.submit');
    Route::post('loans/applications/{application}/disburse',
        [LoanDisbursementController::class, 'store'])
        ->name('loans.applications.disburse');
    Route::post('loans/repayments/{repayment}/reverse',
        [LoanRepaymentEntryController::class, 'reverse'])
        ->whereNumber('repayment')->middleware('throttle:10,1,loans.repayments.reverse|')->name('loans.repayments.reverse');

    // =====================================================================
    // 04. SAVINGS & PAYMENTS
    // Sidebar: Savings Products | Accounts | Transactions | Interest |
    //          Holds | Payment Transactions | Methods | Refunds |
    //          Reconciliation | Webhook Events
    // =====================================================================

    // Savings
    Route::get('savings/dashboard', [SavingsDashboardController::class,'index'])->name('savings.dashboard.index');
    Route::get('savings/deposits/create', [SavingsDepositController::class,'create'])->name('savings.deposits.create');
    Route::post('savings/deposits', [SavingsDepositController::class,'store'])->name('savings.deposits.store');
    Route::get('savings/withdrawals/create', [SavingsWithdrawalController::class,'create'])->name('savings.withdrawals.create');
    Route::post('savings/withdrawals', [SavingsWithdrawalController::class,'store'])->name('savings.withdrawals.store');
    Route::post('savings/transactions/{transaction}/approve', [SavingsTransactionController::class,'approve'])->whereNumber('transaction')->name('savings.transactions.approve');
    Route::post('savings/transactions/{transaction}/cancel', [SavingsTransactionController::class,'cancel'])->whereNumber('transaction')->name('savings.transactions.cancel');
    Route::get('savings/holds/create', [SavingsHoldController::class,'create'])->name('savings.holds.create');
    Route::post('savings/holds', [SavingsHoldController::class,'store'])->name('savings.holds.store');
    Route::post('savings/holds/{hold}/release', [SavingsHoldController::class,'release'])->whereNumber('hold')->name('savings.holds.release');
    Route::post('savings/accounts/{account}/decide', [\App\Http\Controllers\Savings\SavingsAccountController::class,'decide'])->whereNumber('account')->middleware('throttle:20,1,savings.accounts.decide|')->name('savings.accounts.decide');
    Route::post('savings/accounts/{account}/close', [\App\Http\Controllers\Savings\SavingsAccountController::class,'close'])->whereNumber('account')->middleware('throttle:20,1,savings.accounts.close|')->name('savings.accounts.close');
    Route::post('savings/accounts/{account}/interest/capitalise', [\App\Http\Controllers\Savings\SavingsAccountController::class,'capitalise'])->whereNumber('account')->middleware('throttle:20,1,savings.interest.capitalise|')->name('savings.interest.capitalise');
    Route::post('savings/interest/accrue', [\App\Http\Controllers\Savings\SavingsInterestController::class,'accrue'])->middleware('throttle:10,1,savings.interest.accrue|')->name('savings.interest.accrue');
    Route::post('savings/transactions/{transaction}/reverse', [SavingsTransactionController::class,'reverse'])->whereNumber('transaction')->middleware('throttle:10,1,savings.transactions.reverse|')->name('savings.transactions.reverse');
    Route::resource('savings/products', \App\Http\Controllers\Savings\SavingsProductController::class)
        ->only(['index', 'show', 'create', 'store', 'edit', 'update'])->names('savings.products');
    Route::resource('savings/accounts', \App\Http\Controllers\Savings\SavingsAccountController::class)
        ->only(['index', 'show', 'create', 'store'])->names('savings.accounts');
    Route::resource('savings/transactions', \App\Http\Controllers\Savings\SavingsTransactionController::class)
        ->only(['index', 'show'])->names('savings.transactions');
    Route::resource('savings/interest', \App\Http\Controllers\Savings\SavingsInterestController::class)
        ->only(['index', 'show'])->names('savings.interest');
    Route::resource('savings/holds', \App\Http\Controllers\Savings\SavingsHoldController::class)
        ->only(['index', 'show'])->names('savings.holds');

    // Payments: literal paths before /payments/{payment}.
    Route::get('payments/dashboard',[PaymentDashboardController::class,'index'])->name('payments.dashboard');
    Route::get('payments/mobile-money',[MobileMoneyController::class,'index'])->name('payments.mobile-money.index');
    Route::get('payments/mobile-money/{payment}',[MobileMoneyController::class,'show'])->whereNumber('payment')->name('payments.mobile-money.show');
    Route::get('payments/bank',[BankPaymentController::class,'index'])->name('payments.bank.index');
    Route::get('payments/bank/{payment}',[BankPaymentController::class,'show'])->whereNumber('payment')->name('payments.bank.show');
    
    Route::get('payments/refunds/create',[PaymentRefundController::class,'create'])->name('payments.refunds.create');
    Route::post('payments/refunds',[PaymentRefundController::class,'store'])->name('payments.refunds.store');
    Route::post('payments/refunds/{refund}/decide',[PaymentRefundController::class,'decide'])->whereNumber('refund')->name('payments.refunds.decide');
    Route::get('payments/reconciliations/create',[PaymentReconciliationController::class,'create'])->name('payments.reconciliations.create');
    Route::post('payments/reconciliations',[PaymentReconciliationController::class,'store'])->name('payments.reconciliations.store');
    Route::post('payments/reconciliations/{reconciliation}/approve',[PaymentReconciliationController::class,'approve'])->whereNumber('reconciliation')->name('payments.reconciliations.approve');
    // Phase 5: provider reconciliation workflow (all branch/tenant scoped in PaymentReconciliationService).
    Route::prefix('payments/reconciliations/{reconciliation}')->whereNumber('reconciliation')->name('payments.reconciliations.')->group(function () {
        Route::post('recompute',[PaymentReconciliationController::class,'recompute'])->name('recompute');
        Route::post('assign',[PaymentReconciliationController::class,'assign'])->name('assign');
        Route::post('lines/{line}/investigate',[PaymentReconciliationController::class,'investigate'])->whereNumber('line')->name('lines.investigate');
        Route::post('lines/{line}/rematch',[PaymentReconciliationController::class,'rematch'])->whereNumber('line')->name('lines.rematch');
        Route::post('lines/{line}/timing',[PaymentReconciliationController::class,'timing'])->whereNumber('line')->name('lines.timing');
        Route::post('fee-journal',[PaymentReconciliationController::class,'feeJournal'])->name('fee-journal');
        Route::post('submit',[PaymentReconciliationController::class,'submit'])->name('submit');
        Route::post('return',[PaymentReconciliationController::class,'returnForCorrection'])->name('return');
        Route::post('supersede',[PaymentReconciliationController::class,'supersede'])->name('supersede');
        Route::get('export',[PaymentReconciliationController::class,'export'])->name('export');
    });
    // Phase 5: settlement handoff (pending / reconciliation state between external settlement and the ledger).
    Route::get('payments/settlements',[\App\Http\Controllers\Payments\SettlementController::class,'index'])->name('payments.settlements.index');
    Route::get('payments/settlements/create',[\App\Http\Controllers\Payments\SettlementController::class,'create'])->name('payments.settlements.create');
    Route::post('payments/settlements',[\App\Http\Controllers\Payments\SettlementController::class,'store'])->name('payments.settlements.store');
    Route::prefix('payments/settlements/{settlement}')->whereNumber('settlement')->name('payments.settlements.')->group(function () {
        Route::get('/',[\App\Http\Controllers\Payments\SettlementController::class,'show'])->name('show');
        Route::post('evidence',[\App\Http\Controllers\Payments\SettlementController::class,'evidence'])->name('evidence');
        Route::post('confirm',[\App\Http\Controllers\Payments\SettlementController::class,'confirm'])->name('confirm');
        Route::post('journal',[\App\Http\Controllers\Payments\SettlementController::class,'journal'])->name('journal');
        Route::post('complete',[\App\Http\Controllers\Payments\SettlementController::class,'complete'])->name('complete');
        Route::post('resolve',[\App\Http\Controllers\Payments\SettlementController::class,'resolve'])->name('resolve');
    });

    Route::resource('payments/methods', \App\Http\Controllers\Payments\PaymentMethodController::class)
        ->only(['index', 'show', 'create', 'store', 'edit', 'update'])->names('payments.methods');
    Route::resource('payments/refunds', \App\Http\Controllers\Payments\PaymentRefundController::class)
        ->only(['index', 'show'])->names('payments.refunds');
    Route::resource('payments/reconciliations', \App\Http\Controllers\Payments\PaymentReconciliationController::class)
        ->only(['index', 'show'])->names('payments.reconciliations');
    Route::resource('payments/webhooks', \App\Http\Controllers\Payments\PaymentWebhookController::class)
        ->only(['index', 'show'])->names('payments.webhooks');
    Route::resource('payments', \App\Http\Controllers\Payments\PaymentTransactionController::class)
        ->only(['index', 'show'])->names('payments');

    // =====================================================================
    // 05. FINANCE & ACCOUNTING
    // Sidebar: General Ledger | Expenses & Vendors | Cash & Banking
    // =====================================================================

    // General Ledger
    Route::resource('accounting/chart-of-accounts', \App\Http\Controllers\Accounting\ChartOfAccountController::class)
        ->only(['index', 'show', 'create', 'store', 'edit', 'update'])->names('accounting.chart-of-accounts');
    Route::resource('accounting/journals', \App\Http\Controllers\Accounting\JournalController::class)
        ->only(['index', 'show', 'create', 'store', 'edit', 'update'])->names('accounting.journals');
    Route::resource('accounting/balances', \App\Http\Controllers\Accounting\AccountBalanceController::class)
        ->only(['index', 'show'])->names('accounting.balances');
    Route::resource('accounting/mappings', \App\Http\Controllers\Accounting\GlMappingController::class)
        ->only(['index', 'show', 'create', 'store', 'edit', 'update'])->names('accounting.mappings');
    Route::resource('accounting/periods', \App\Http\Controllers\Accounting\FiscalPeriodController::class)
        ->only(['index', 'show'])->names('accounting.periods');

    // Expenses & Vendors
    Route::post('accounting/expenses/{expense}/approve', [\App\Http\Controllers\Accounting\ExpenseController::class, 'approve'])
        ->whereNumber('expense')->name('accounting.expenses.approve');
    // Phase 5: bank reconciliation workflow; literal paths before the resource's {bank_reconciliation}.
    Route::get('accounting/bank-reconciliations/create', [\App\Http\Controllers\Accounting\BankReconciliationController::class, 'create'])->name('accounting.bank-reconciliations.create');
    Route::post('accounting/bank-reconciliations', [\App\Http\Controllers\Accounting\BankReconciliationController::class, 'store'])->name('accounting.bank-reconciliations.store');
    Route::prefix('accounting/bank-reconciliations/{bank_reconciliation}')->whereNumber('bank_reconciliation')->name('accounting.bank-reconciliations.')->group(function () {
        $c = \App\Http\Controllers\Accounting\BankReconciliationController::class;
        Route::post('recompute', [$c, 'recompute'])->name('recompute');
        Route::post('assign', [$c, 'assign'])->name('assign');
        Route::post('investigate', [$c, 'investigate'])->name('investigate');
        Route::post('lines/{line}/match', [$c, 'match'])->whereNumber('line')->name('lines.match');
        Route::post('lines/{line}/adjustment', [$c, 'adjustment'])->whereNumber('line')->name('lines.adjustment');
        Route::post('submit', [$c, 'submit'])->name('submit');
        Route::post('return', [$c, 'returnForCorrection'])->name('return');
        Route::post('approve', [$c, 'approve'])->name('approve');
        Route::post('supersede', [$c, 'supersede'])->name('supersede');
        Route::get('export', [$c, 'export'])->name('export');
    });
    Route::resource('accounting/expenses', \App\Http\Controllers\Accounting\ExpenseController::class)
        ->only(['index', 'show', 'create', 'store', 'edit', 'update'])->names('accounting.expenses');
    Route::resource('accounting/expense-categories', \App\Http\Controllers\Accounting\ExpenseCategoryController::class)
        ->only(['index', 'show', 'create', 'store', 'edit', 'update'])->names('accounting.expense-categories');
    Route::resource('accounting/vendors', \App\Http\Controllers\Accounting\VendorController::class)
        ->only(['index', 'show', 'create', 'store', 'edit', 'update'])->names('accounting.vendors');

    // Cash & Banking
    Route::resource('accounting/bank-accounts', \App\Http\Controllers\Accounting\BankAccountController::class)
        ->only(['index', 'show', 'create', 'store', 'edit', 'update'])->names('accounting.bank-accounts');
    Route::resource('accounting/cashboxes', \App\Http\Controllers\Accounting\CashboxController::class)
        ->only(['index', 'show', 'create', 'store', 'edit', 'update'])->names('accounting.cashboxes');
    Route::resource('accounting/cash-movements', \App\Http\Controllers\Accounting\CashMovementController::class)
        ->only(['index', 'show'])->names('accounting.cash-movements');
    Route::resource('accounting/bank-reconciliations', \App\Http\Controllers\Accounting\BankReconciliationController::class)
        ->only(['index', 'show'])->names('accounting.bank-reconciliations');

    // Accounting state transition
    Route::post('accounting/journals/{journal}/reverse',
        [\App\Http\Controllers\Accounting\JournalController::class, 'reverse'])
        ->whereNumber('journal')->name('accounting.journals.reverse');
        
    // Place the settings route BEFORE any catch-all /accounting/journals/{journal} route.
    Route::post('accounting/journals/workflow-settings', [\App\Http\Controllers\Accounting\JournalController::class,'settings'])
        ->name('accounting.journals.workflow-settings');
    Route::post('accounting/journals/{journal}/adopt', [\App\Http\Controllers\Accounting\JournalController::class,'adoptLegacy'])
        ->whereNumber('journal')->name('accounting.journals.adopt');
    Route::post('accounting/journals/{journal}/submit', [\App\Http\Controllers\Accounting\JournalController::class,'submit'])
        ->whereNumber('journal')->name('accounting.journals.submit');
    Route::post('accounting/journals/{journal}/reassign', [\App\Http\Controllers\Accounting\JournalController::class,'reassign'])
        ->whereNumber('journal')->name('accounting.journals.reassign');
    Route::post('accounting/journals/{journal}/reject', [\App\Http\Controllers\Accounting\JournalController::class,'reject'])
        ->whereNumber('journal')->name('accounting.journals.reject');
    Route::post('accounting/journals/{journal}/approve', [\App\Http\Controllers\Accounting\JournalController::class,'approve'])
        ->whereNumber('journal')->name('accounting.journals.approve');
    Route::post('accounting/journals/{journal}/post', [\App\Http\Controllers\Accounting\JournalController::class,'post'])
        ->whereNumber('journal')->name('accounting.journals.post');

   
   
    // =====================================================================
    // 06. REPORTING & ADMINISTRATION
    // Sidebar: Reports | Branch Administration | Users & Access |
    //          Communications | Audit & Compliance | Institution Settings
    // =====================================================================

    // Reports & Analytics
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/portfolio', [ReportController::class, 'portfolio'])->name('reports.portfolio.index');
    Route::get('/reports/arrears', [ReportController::class, 'arrears'])->name('reports.arrears.index');
    Route::get('/reports/savings', [ReportController::class, 'savings'])->name('reports.savings.index');
    Route::get('/reports/accounting', [ReportController::class, 'accounting'])->name('reports.accounting.index');
    Route::get('/reports/regulatory', [ReportController::class, 'regulatory'])->name('reports.regulatory.index');
    Route::get('/reports/exports', [ReportController::class, 'exports'])->name('reports.exports.index');
    Route::get('/reports/clients', [ReportController::class, 'clients'])->name('reports.clients.index');
    Route::get('/reports/branches', [ReportController::class, 'branches'])->name('reports.branches.index');
    Route::get('/reports/download/{type}/{format}', [ReportController::class, 'download'])
        ->whereIn('type', ['portfolio','arrears','savings','accounting','regulatory','clients','branches'])
        ->whereIn('format', ['csv','xlsx','pdf'])
        ->name('reports.download');
    Route::get('/reports/exports/{export}/download', [ReportController::class, 'downloadExisting'])
        ->whereNumber('export')->name('reports.exports.download');
    

    // Branch Administration: assignments must precede /branches/{branch}.
    Route::resource('branches/assignments', \App\Http\Controllers\Branches\BranchAssignmentController::class)
        ->only(['index','show','create','store','edit','update','destroy'])->names('branches.assignments');
    Route::resource('branches', \App\Http\Controllers\Branches\BranchController::class)
        ->only(['index', 'show', 'create', 'store', 'edit', 'update'])->names('branches');

    // Users & Access
    Route::resource('users', \App\Http\Controllers\Users\UserController::class)
        ->only(['index', 'show', 'create', 'store', 'edit', 'update'])->names('users')->where(['user' => '[0-9]+']);
    Route::resource('roles', \App\Http\Controllers\Users\RoleController::class)
        ->only(['index','show','create','store','edit','update'])->names('roles');
    Route::resource('permissions', \App\Http\Controllers\Users\PermissionController::class)
        ->only(['index','show'])->names('permissions');
    Route::get('users/role-assignments', [\App\Http\Controllers\Users\UserRoleAssignmentController::class,'index'])->name('users.role-assignments.index');
    Route::post('users/role-assignments', [\App\Http\Controllers\Users\UserRoleAssignmentController::class,'store'])->name('users.role-assignments.store');
    Route::delete('users/role-assignments/{assignment}', [\App\Http\Controllers\Users\UserRoleAssignmentController::class,'destroy'])->name('users.role-assignments.destroy');
    Route::get('users/direct-permissions', [\App\Http\Controllers\Users\UserPermissionController::class,'index'])->name('users.direct-permissions.index');
    Route::post('users/direct-permissions', [\App\Http\Controllers\Users\UserPermissionController::class,'store'])->name('users.direct-permissions.store');
    Route::delete('users/direct-permissions/{grant}', [\App\Http\Controllers\Users\UserPermissionController::class,'destroy'])->name('users.direct-permissions.destroy');
    Route::resource('settings/approval-limits', \App\Http\Controllers\Settings\ApprovalLimitController::class)
        ->only(['index','show','create','store','edit','update','destroy'])->names('settings.approval-limits');



    // Communications: templates/delivery must precede /notifications/{notification}.
    //Aditional Routes
    Route::resource('notifications/templates',NotificationTemplateController::class)
        ->only(['index','show','create','store','edit','update'])->names('notifications.templates');
    Route::resource('notifications/delivery',NotificationDeliveryController::class)
        ->only(['index','show'])->names('notifications.delivery');
    Route::get('notifications/email',[EmailController::class,'index'])->name('notifications.email.index');
    Route::get('notifications/email/create',[EmailController::class,'create'])->name('notifications.email.create');
    Route::post('notifications/email',[EmailController::class,'store'])->name('notifications.email.store');
    Route::get('notifications/sms',[SmsController::class,'index'])->name('notifications.sms.index');
    Route::get('notifications/sms/create',[SmsController::class,'create'])->name('notifications.sms.create');
    Route::post('notifications/sms',[SmsController::class,'store'])->name('notifications.sms.store');
    Route::post('notifications/{notification}/cancel',[NotificationController::class,'cancel'])->whereNumber('notification')->name('notifications.cancel');
    Route::post('notifications/{notification}/retry',[NotificationController::class,'retry'])->whereNumber('notification')->name('notifications.retry');
    Route::resource('notifications',NotificationController::class)
        ->only(['index','show','create','store'])->names('notifications');

    // Audit & Compliance: /audit/security before /audit/{audit}.
    Route::get('audit/security/export', [SecurityEventController::class, 'export'])->name('audit.security.export');
    Route::resource('audit/security', SecurityEventController::class)->only(['index','show'])->names('audit.security');
    Route::get('audit/export', [AuditController::class, 'export'])->name('audit.export');
    Route::resource('audit', AuditController::class)->only(['index','show'])->names('audit');
    Route::get('compliance', [ComplianceController::class, 'index'])->name('compliance.index');
    Route::get('compliance/{id}', [ComplianceController::class, 'show'])->name('compliance.show')->where('id','[a-z][a-z0-9-]*');


    // Institution Settings
    // Phase 9C: setup guide with progress (tenant.settings.view).
    Route::get('/setup', [\App\Http\Controllers\Tenants\SetupGuideController::class, 'index'])->name('tenant.setup.index');
    Route::get('/tenant/settings/profile', [TenantSettingsController::class, 'profile'])->name('tenant.settings.profile');
    Route::put('/tenant/settings/profile', [TenantSettingsController::class, 'updateProfile'])->name('tenant.settings.profile.update');
    Route::get('/tenant/settings', [TenantSettingsController::class, 'index'])->name('tenant.settings.index');
    Route::put('/tenant/settings', [TenantSettingsController::class, 'updateSettings'])->name('tenant.settings.update');
    Route::put('/tenant/settings/branding', [TenantSettingsController::class, 'updateBranding'])->name('tenant.settings.branding.update'); // D-39
    
    Route::resource('tenant/integrations', IntegrationController::class)
        ->only(['index','show','create','store','edit','update'])->names('tenant.integrations');
    Route::resource('tenant/number-sequences', NumberSequenceController::class)
        ->only(['index','show','create','store','edit','update'])->names('tenant.number-sequences');
    Route::resource('tenant/kyc-requirements', KycRequirementController::class)
        ->only(['index','show','create','store','edit','update'])->names('tenant.kyc-requirements');
    Route::resource('tenant/subscription', SubscriptionController::class)
        ->only(['index','show'])->names('tenant.subscription');

});
