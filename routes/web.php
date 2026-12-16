<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\NextGenWebController;
use App\Http\Controllers\Web\ProActionsController;
use App\Http\Controllers\Web\ProWorkspaceController;
use App\Http\Controllers\Web\SimpleModeController;
use Illuminate\Support\Facades\Route;

// Public Authentication Routes
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
Route::post('/register', [AuthController::class, 'register'])->name('register');
Route::post('/demo-login', [AuthController::class, 'demoLogin'])->name('demo.login');

// Authenticated User Routes (Preferences & Company Switch)
Route::middleware(['auth'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/preferences', [AuthController::class, 'updatePreferences'])->name('preferences.update');
    Route::post('/companies/switch', [AuthController::class, 'switchCompany'])->name('companies.switch');
    Route::post('/branches/switch', [AuthController::class, 'switchBranch'])->name('branches.switch');
    Route::post('/financial-years/switch', [AuthController::class, 'switchFinancialYear'])->name('financial_years.switch');
});

// Tenant-Scoped & RBAC-Protected Application Routes
Route::middleware(['auth', 'company.scope'])->group(function (): void {
    // Entry point automatically routes Simple Mode vs Pro Mode based on user preference
    Route::get('/', [SimpleModeController::class, 'entry'])->name('dashboard');

    // Simple Mode ("Common-User-First") Fast Routes
    Route::prefix('/simple')->middleware('rbac:reports.view')->group(function (): void {
        Route::get('/', [SimpleModeController::class, 'home'])->name('simple.home');
        Route::get('/bill', [SimpleModeController::class, 'billPage'])->name('simple.bill');
        Route::get('/money-in', [SimpleModeController::class, 'moneyInPage'])->name('simple.money_in');
        Route::get('/money-out', [SimpleModeController::class, 'moneyOutPage'])->name('simple.money_out');
        Route::get('/stock', [SimpleModeController::class, 'stockPage'])->name('simple.stock');
    });

    Route::post('/simple/bill', [SimpleModeController::class, 'storeQuickBill'])->middleware('rbac:documents.create')->name('simple.bill.store');
    Route::post('/simple/money-in', [SimpleModeController::class, 'storeMoneyIn'])->middleware('rbac:documents.create')->name('simple.money_in.store');
    Route::post('/simple/money-out', [SimpleModeController::class, 'storeMoneyOut'])->middleware('rbac:vouchers.create')->name('simple.money_out.store');
    Route::post('/simple/stock', [SimpleModeController::class, 'storeQuickStock'])->middleware('rbac:inventory.manage')->name('simple.stock.store');
    Route::post('/simple/parties', [SimpleModeController::class, 'storeQuickParty'])->middleware('rbac:parties.manage')->name('simple.parties.store');
    Route::post('/simple/copilot', [SimpleModeController::class, 'askCopilot'])->middleware('rbac:reports.view')->name('simple.copilot');
    Route::post('/simple/ocr-bill', [SimpleModeController::class, 'scanBillOcr'])->middleware('rbac:documents.create')->name('simple.ocr_bill');

    // Modular Pro ERP Routes (Code-Split Lazy Sections)
    Route::get('/pro/{section?}', [ProWorkspaceController::class, 'show'])
        ->middleware('rbac:reports.view')
        ->name('pro.section');

    // Phase 10–11 Next-Gen Pro ERP Web Actions
    Route::post('/pro/ims/decide', [NextGenWebController::class, 'decideIms'])->middleware('rbac:tax.manage')->name('pro.ims.decide');
    Route::post('/pro/intelligence/scan-anomalies', [NextGenWebController::class, 'scanAnomalies'])->middleware('rbac:reports.view')->name('pro.intelligence.scan_anomalies');
    Route::post('/pro/erp/indas115', [NextGenWebController::class, 'createRevenueSchedule'])->middleware('rbac:vouchers.create')->name('pro.erp.indas115.store');
    Route::post('/pro/erp/indas115/{scheduleId}/recognize', [NextGenWebController::class, 'recognizeRevenue'])->middleware('rbac:vouchers.create')->name('pro.erp.indas115.recognize');
    Route::post('/pro/erp/mrp', [NextGenWebController::class, 'runMrp'])->middleware('rbac:inventory.manage')->name('pro.erp.mrp');
    Route::post('/pro/distribution/bins', [NextGenWebController::class, 'createBin'])->middleware('rbac:inventory.manage')->name('pro.distribution.bins.store');
    Route::post('/pro/distribution/schemes', [NextGenWebController::class, 'createScheme'])->middleware('rbac:inventory.manage')->name('pro.distribution.schemes.store');
    Route::post('/pro/distribution/routes', [NextGenWebController::class, 'createRoute'])->middleware('rbac:parties.manage')->name('pro.distribution.routes.store');
    Route::post('/pro/consolidation/groups', [NextGenWebController::class, 'createConsolidationGroup'])->middleware('rbac:accounts.manage')->name('pro.consolidation.groups.store');
    Route::post('/pro/consolidation/intercompany', [NextGenWebController::class, 'postIntercompany'])->middleware('rbac:vouchers.create')->name('pro.consolidation.intercompany');

    // Dedicated Offline-First POS PWA Counter
    Route::get('/pos', [ProWorkspaceController::class, 'pos'])->middleware('rbac:pos.operate')->name('pos');
    Route::post('/pos/sessions/open', [DashboardController::class, 'openPosSession'])->middleware('rbac:pos.operate')->name('pos.sessions.open');
    Route::post('/pos/sync-offline', [DashboardController::class, 'syncOfflinePos'])->middleware('rbac:pos.operate')->name('pos.sync_offline');

    // Web Domain Mutation Endpoints
    Route::post('/vouchers', [DashboardController::class, 'storeVoucher'])->middleware('rbac:vouchers.create')->name('vouchers.store');
    Route::post('/vouchers/{voucherId}/reverse', [DashboardController::class, 'reverseVoucher'])->middleware('rbac:vouchers.reverse')->name('vouchers.reverse');
    Route::post('/accounts', [DashboardController::class, 'storeAccount'])->middleware('rbac:accounts.manage')->name('accounts.store');
    Route::post('/parties', [DashboardController::class, 'storeParty'])->middleware('rbac:parties.manage')->name('parties.store');
    Route::post('/documents', [DashboardController::class, 'storeDocument'])->middleware('rbac:documents.create')->name('documents.store');
    Route::post('/documents/{documentId}/convert', [DashboardController::class, 'convertDocument'])->middleware('rbac:documents.create')->name('documents.convert');
    Route::post('/settlements', [DashboardController::class, 'storeSettlement'])->middleware('rbac:documents.create')->name('settlements.store');
    Route::post('/items', [DashboardController::class, 'storeItem'])->middleware('rbac:inventory.manage')->name('items.store');
    Route::post('/stock/transfer', [DashboardController::class, 'transferStock'])->middleware('rbac:inventory.manage')->name('stock.transfer');
    Route::post('/pos/bills', [DashboardController::class, 'storePosBill'])->middleware('rbac:pos.operate')->name('pos.bills.store');
    Route::post('/documents/{documentId}/einvoice', [DashboardController::class, 'generateEInvoice'])->middleware('rbac:tax.manage')->name('documents.einvoice');
    Route::post('/bank/auto-brs', [DashboardController::class, 'runAutoBrs'])->middleware('rbac:banking.manage')->name('bank.auto_brs');
    Route::post('/cheques', [DashboardController::class, 'storeCheque'])->middleware('rbac:banking.manage')->name('cheques.store');
    Route::post('/cheques/{chequeId}/clear', [DashboardController::class, 'clearCheque'])->middleware('rbac:banking.manage')->name('cheques.clear');
    Route::post('/upi/qr', [DashboardController::class, 'storeUpiQr'])->middleware('rbac:upi.collect')->name('upi.qr.store');
    Route::post('/fx/rates', [DashboardController::class, 'upsertFxRate'])->middleware('rbac:banking.manage')->name('fx.rates.store');
    Route::post('/fx/revalue', [DashboardController::class, 'runFxRevaluation'])->middleware('rbac:banking.manage')->name('fx.revalue');
    Route::post('/fixed-assets', [DashboardController::class, 'storeFixedAsset'])->middleware('rbac:assets.manage')->name('fixed_assets.store');
    Route::post('/fixed-assets/depreciate', [DashboardController::class, 'runBooksDepreciation'])->middleware('rbac:assets.manage')->name('fixed_assets.depreciate');
    Route::post('/fixed-assets/{assetId}/dispose', [DashboardController::class, 'disposeFixedAsset'])->middleware('rbac:assets.manage')->name('fixed_assets.dispose');
    Route::post('/payroll/employees', [DashboardController::class, 'storeEmployee'])->middleware('rbac:payroll.prepare')->name('payroll.employees.store');
    Route::post('/payroll/runs', [DashboardController::class, 'runPayroll'])->middleware('rbac:payroll.prepare')->name('payroll.runs.store');
    Route::post('/payroll/runs/{runId}/pay', [DashboardController::class, 'payPayrollRun'])->middleware('rbac:payroll.pay')->name('payroll.runs.pay');
    Route::post('/enterprise/backups', [DashboardController::class, 'createBackup'])->middleware('rbac:backups.manage')->name('enterprise.backups.store');
    Route::post('/enterprise/backup-destinations', [DashboardController::class, 'storeBackupDestination'])->middleware('rbac:backups.manage')->name('enterprise.backup_destinations.store');
    Route::post('/enterprise/backups/multi', [DashboardController::class, 'createMultiBackup'])->middleware('rbac:backups.manage')->name('enterprise.backups.multi');
    Route::post('/enterprise/approvals/{requestId}/review', [DashboardController::class, 'reviewApproval'])->middleware('rbac:approvals.review')->name('enterprise.approvals.review');
    Route::post('/enterprise/udfs', [DashboardController::class, 'storeUdf'])->middleware('rbac:udfs.manage')->name('enterprise.udfs.store');
    Route::post('/enterprise/imports/tally-xml', [DashboardController::class, 'importTallyXml'])->middleware('rbac:imports.manage')->name('enterprise.imports.tally_xml');
    Route::post('/enterprise/dpdp/pseudonymize', [DashboardController::class, 'pseudonymizeDpdp'])->middleware('rbac:dpdp.manage')->name('enterprise.dpdp.pseudonymize');

    Route::post('/pro/consolidation/members', [NextGenWebController::class, 'addGroupMember'])->middleware('rbac:accounts.manage')->name('pro.consolidation.members.store');
    Route::post('/pro/distribution/assign-lot', [NextGenWebController::class, 'assignLotBin'])->middleware('rbac:inventory.manage')->name('pro.distribution.assign_lot');
    Route::post('/pro/distribution/fefo-pick', [NextGenWebController::class, 'fefoPick'])->middleware('rbac:inventory.view')->name('pro.distribution.fefo_pick');
    Route::post('/pro/distribution/visits', [NextGenWebController::class, 'recordVisit'])->middleware('rbac:parties.manage')->name('pro.distribution.visits.store');
    Route::post('/pro/intelligence/three-way-match', [NextGenWebController::class, 'threeWayMatch'])->middleware('rbac:documents.create')->name('pro.intelligence.three_way_match');
    Route::post('/pro/intelligence/aa-consent', [NextGenWebController::class, 'createAaConsent'])->middleware('rbac:banking.manage')->name('pro.intelligence.aa_consent.store');
    Route::post('/pro/intelligence/aa-consent/{consentId}/activate', [NextGenWebController::class, 'activateAaConsent'])->middleware('rbac:banking.manage')->name('pro.intelligence.aa_consent.activate');
    Route::post('/pro/intelligence/send-message', [NextGenWebController::class, 'sendOutboundMessage'])->middleware('rbac:documents.create')->name('pro.intelligence.send_message');
    Route::post('/pro/erp/landed-cost', [NextGenWebController::class, 'applyLandedCost'])->middleware('rbac:inventory.manage')->name('pro.erp.landed_cost.store');

    Route::get('/pro/reports/ledger/{accountId}', [ProActionsController::class, 'ledgerStatement'])->middleware('rbac:reports.view')->name('pro.reports.ledger');
    Route::post('/parties/{partyId}/portal-token', [ProActionsController::class, 'issuePartyPortalToken'])->middleware('rbac:parties.manage')->name('parties.portal_token');
    Route::post('/documents/{documentId}/post', [ProActionsController::class, 'postDocument'])->middleware('rbac:documents.create')->name('documents.post');
    Route::get('/documents/{documentId}/print', [ProActionsController::class, 'printDocument'])->middleware('rbac:documents.view')->name('documents.print');
    Route::post('/documents/{documentId}/ewaybill', [ProActionsController::class, 'generateEwayBill'])->middleware('rbac:tax.manage')->name('documents.ewaybill');
    Route::get('/tax/export/{type}', [ProActionsController::class, 'exportTaxReturn'])->middleware('rbac:tax.view')->name('tax.export');
    Route::post('/tax/gstr2b/import', [ProActionsController::class, 'importGstr2b'])->middleware('rbac:tax.manage')->name('tax.gstr2b.import');
    Route::post('/tax/gstr2b/reconcile', [ProActionsController::class, 'reconcileGstr2b'])->middleware('rbac:tax.manage')->name('tax.gstr2b.reconcile');
    Route::post('/tax/tds/deduct', [ProActionsController::class, 'deductTds'])->middleware('rbac:tax.manage')->name('tax.tds.deduct');
    Route::post('/tax/tds/challan', [ProActionsController::class, 'payTdsChallan'])->middleware('rbac:tax.manage')->name('tax.tds.challan');
    Route::post('/bank/accounts', [ProActionsController::class, 'registerBankAccount'])->middleware('rbac:banking.manage')->name('bank.accounts.store');
    Route::post('/bank/statements/import', [ProActionsController::class, 'importBankStatement'])->middleware('rbac:banking.manage')->name('bank.statements.import');
    Route::post('/bank/lines/{lineId}/match', [ProActionsController::class, 'manualMatchBankLine'])->middleware('rbac:banking.manage')->name('bank.lines.match');
    Route::post('/bank/lines/{lineId}/unmatch', [ProActionsController::class, 'unmatchBankLine'])->middleware('rbac:banking.manage')->name('bank.lines.unmatch');
    Route::post('/cheques/{chequeId}/bounce', [ProActionsController::class, 'bounceCheque'])->middleware('rbac:banking.manage')->name('cheques.bounce');
    Route::post('/fixed-assets/seed-categories', [ProActionsController::class, 'seedAssetCategories'])->middleware('rbac:assets.manage')->name('fixed_assets.seed_categories');
    Route::post('/fixed-assets/{assetId}/transfer', [ProActionsController::class, 'transferAsset'])->middleware('rbac:assets.manage')->name('fixed_assets.transfer');
    Route::post('/payroll/seed-payheads', [ProActionsController::class, 'seedPayHeads'])->middleware('rbac:payroll.prepare')->name('payroll.seed_payheads');
    Route::post('/payroll/attendance', [ProActionsController::class, 'recordAttendance'])->middleware('rbac:payroll.prepare')->name('payroll.attendance');
    Route::post('/payroll/remit', [ProActionsController::class, 'remitPayrollStatutory'])->middleware('rbac:payroll.pay')->name('payroll.remit');
    Route::post('/enterprise/roles/seed', [ProActionsController::class, 'seedRoles'])->middleware('rbac:rbac.manage')->name('enterprise.roles.seed');
    Route::post('/enterprise/roles/assign', [ProActionsController::class, 'assignRole'])->middleware('rbac:rbac.manage')->name('enterprise.roles.assign');
    Route::post('/enterprise/approval-rules', [ProActionsController::class, 'addApprovalRule'])->middleware('rbac:rbac.manage')->name('enterprise.approval_rules.store');
    Route::post('/enterprise/webhooks', [ProActionsController::class, 'registerWebhook'])->middleware('rbac:rbac.manage')->name('enterprise.webhooks.store');
    Route::post('/enterprise/print-templates', [ProActionsController::class, 'savePrintTemplate'])->middleware('rbac:udfs.manage')->name('enterprise.print_templates.store');
    Route::post('/enterprise/imports/parties-csv', [ProActionsController::class, 'importPartiesCsv'])->middleware('rbac:imports.manage')->name('enterprise.imports.parties_csv');
    Route::post('/enterprise/backups/{backupId}/verify', [ProActionsController::class, 'verifyBackup'])->middleware('rbac:backups.manage')->name('enterprise.backups.verify');
    Route::get('/enterprise/backups/{backupId}/download', [ProActionsController::class, 'downloadBackup'])->middleware('rbac:backups.view')->name('enterprise.backups.download');
});
