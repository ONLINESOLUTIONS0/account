<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\BankingFxController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\EnterpriseGovernanceController;
use App\Http\Controllers\Api\V1\FixedAssetsController;
use App\Http\Controllers\Api\V1\InventoryPosController;
use App\Http\Controllers\Api\V1\NextGenErpController;
use App\Http\Controllers\Api\V1\PartyPipelineController;
use App\Http\Controllers\Api\V1\PayrollController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\TaxComplianceController;
use App\Http\Controllers\Api\V1\VoucherController;
use App\Http\Controllers\Auth\AuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Public auth, health, OpenAPI spec & capability-token portal/UPI/webhook endpoints
    Route::get('/health', [NextGenErpController::class, 'health']);
    Route::post('/auth/login', [AuthController::class, 'apiLogin'])->middleware('throttle:10,1');
    Route::get('/openapi.json', [EnterpriseGovernanceController::class, 'openApiSpec']);
    Route::get('/portal/{token}', [PartyPipelineController::class, 'portalOverview']);
    Route::post('/portal/{token}/quotes/{quoteId}/respond', [PartyPipelineController::class, 'portalRespondQuote']);
    Route::get('/upi/links/{token}', [BankingFxController::class, 'showPaymentLink']);
    Route::post('/companies/{companyId}/dpi/upi-webhook', [NextGenErpController::class, 'upiWebhook']);

    Route::middleware(['auth:sanctum'])->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'apiMe']);
        Route::post('/user/preferences', [AuthController::class, 'updatePreferences']);
        Route::get('/companies', [CompanyController::class, 'index']);
        Route::post('/companies', [CompanyController::class, 'store']);

        // Phase 11: Multi-Company Consolidation Groups
        Route::post('/consolidation/groups', [NextGenErpController::class, 'createGroup']);
        Route::post('/consolidation/groups/{groupId}/members', [NextGenErpController::class, 'addGroupMember']);
        Route::post('/consolidation/groups/{groupId}/intercompany', [NextGenErpController::class, 'postIntercompany']);
        Route::get('/consolidation/groups/{groupId}/statements', [NextGenErpController::class, 'consolidatedReport']);

        Route::prefix('/companies/{companyId}')->middleware(['company.scope'])->group(function (): void {
            // Phase 1: COA, Vouchers & Reports
            Route::get('/accounts', [CompanyController::class, 'accounts'])->middleware('rbac:reports.view');
            Route::post('/accounts', [CompanyController::class, 'createAccount'])->middleware('rbac:accounts.manage');

            Route::post('/vouchers', [VoucherController::class, 'store'])->middleware('rbac:vouchers.create');
            Route::get('/vouchers/{voucherId}', [VoucherController::class, 'show'])->middleware('rbac:vouchers.view');
            Route::post('/vouchers/{voucherId}/approve', [VoucherController::class, 'approve'])->middleware('rbac:vouchers.approve');
            Route::post('/vouchers/{voucherId}/reverse', [VoucherController::class, 'reverse'])->middleware('rbac:vouchers.reverse');

            Route::get('/reports/trial-balance', [ReportController::class, 'trialBalance'])->middleware('rbac:reports.view');
            Route::get('/reports/profit-and-loss', [ReportController::class, 'profitAndLoss'])->middleware('rbac:reports.view');
            Route::get('/reports/balance-sheet', [ReportController::class, 'balanceSheet'])->middleware('rbac:reports.view');
            Route::get('/reports/cash-flow', [ReportController::class, 'cashFlow'])->middleware('rbac:reports.view');
            Route::get('/reports/day-book', [ReportController::class, 'dayBook'])->middleware('rbac:reports.view');
            Route::get('/reports/ledger/{accountId}', [ReportController::class, 'ledgerStatement'])->middleware('rbac:reports.view');
            Route::get('/audit-verify', [ReportController::class, 'auditVerify'])->middleware('rbac:audit.verify');

            // Phase 2: Parties, Commercial Pipelines, Settlements & MSME
            Route::get('/parties', [PartyPipelineController::class, 'listParties'])->middleware('rbac:reports.view');
            Route::post('/parties', [PartyPipelineController::class, 'createParty'])->middleware('rbac:parties.manage');
            Route::post('/parties/{partyId}/portal-token', [PartyPipelineController::class, 'issuePortalToken'])->middleware('rbac:parties.manage');
            Route::post('/parties/{partyId}/interest', [PartyPipelineController::class, 'calculateInterest'])->middleware('rbac:documents.create');

            Route::get('/documents', [PartyPipelineController::class, 'listDocuments'])->middleware('rbac:documents.view');
            Route::post('/documents', [PartyPipelineController::class, 'createDocument'])->middleware('rbac:documents.create');
            Route::post('/documents/{documentId}/convert', [PartyPipelineController::class, 'convertDocument'])->middleware('rbac:documents.create');
            Route::post('/documents/{documentId}/post', [PartyPipelineController::class, 'postDocument'])->middleware('rbac:documents.create');

            Route::post('/settlements', [PartyPipelineController::class, 'settleBills'])->middleware('rbac:documents.create');
            Route::get('/reports/aging', [PartyPipelineController::class, 'aging'])->middleware('rbac:reports.view');
            Route::get('/reports/msme-compliance', [PartyPipelineController::class, 'msmeCompliance'])->middleware('rbac:reports.view');

            // Phase 3 & 9.5: Inventory, BOM, POS & Offline POS Sync
            Route::get('/units', [InventoryPosController::class, 'listUnits'])->middleware('rbac:inventory.view');
            Route::post('/units', [InventoryPosController::class, 'createUnit'])->middleware('rbac:inventory.manage');
            Route::get('/godowns', [InventoryPosController::class, 'listGodowns'])->middleware('rbac:inventory.view');
            Route::post('/godowns', [InventoryPosController::class, 'createGodown'])->middleware('rbac:inventory.manage');
            Route::get('/items', [InventoryPosController::class, 'listItems'])->middleware('rbac:inventory.view');
            Route::post('/items', [InventoryPosController::class, 'createItem'])->middleware('rbac:inventory.manage');
            Route::post('/stock/inward', [InventoryPosController::class, 'stockInward'])->middleware('rbac:inventory.manage');
            Route::post('/stock/transfer', [InventoryPosController::class, 'stockTransfer'])->middleware('rbac:inventory.manage');
            Route::get('/reports/stock-summary', [InventoryPosController::class, 'stockSummary'])->middleware('rbac:inventory.view');
            Route::get('/reports/stock-ageing', [InventoryPosController::class, 'stockAgeing'])->middleware('rbac:inventory.view');
            Route::get('/reports/batch-expiry', [InventoryPosController::class, 'batchExpiryAlerts'])->middleware('rbac:inventory.view');
            Route::get('/reports/reorder-alerts', [InventoryPosController::class, 'reorderAlerts'])->middleware('rbac:inventory.view');

            Route::post('/boms', [InventoryPosController::class, 'createBom'])->middleware('rbac:inventory.manage');
            Route::post('/boms/{bomId}/produce', [InventoryPosController::class, 'runProduction'])->middleware('rbac:inventory.manage');
            Route::post('/pos/sessions', [InventoryPosController::class, 'openPosSession'])->middleware('rbac:pos.operate');
            Route::post('/pos/sessions/{sessionId}/bills', [InventoryPosController::class, 'createPosBill'])->middleware('rbac:pos.operate');
            Route::post('/pos/sessions/{sessionId}/close', [InventoryPosController::class, 'closePosSession'])->middleware('rbac:pos.operate');
            Route::post('/pos/sync-offline', [InventoryPosController::class, 'syncOfflinePosBills'])->middleware('rbac:pos.operate');

            // Phase 4: Statutory & Tax Compliance
            Route::get('/tax/gstr1', [TaxComplianceController::class, 'gstr1'])->middleware('rbac:tax.view');
            Route::get('/tax/gstr3b', [TaxComplianceController::class, 'gstr3b'])->middleware('rbac:tax.view');
            Route::post('/tax/gstr2b/import', [TaxComplianceController::class, 'importGstr2b'])->middleware('rbac:tax.manage');
            Route::post('/tax/gstr2b/reconcile', [TaxComplianceController::class, 'reconcileGstr2b'])->middleware('rbac:tax.manage');
            Route::post('/documents/{documentId}/einvoice', [TaxComplianceController::class, 'generateEInvoice'])->middleware('rbac:tax.manage');
            Route::post('/documents/{documentId}/eway-bill', [TaxComplianceController::class, 'generateEWayBill'])->middleware('rbac:tax.manage');
            Route::post('/tds/deduct', [TaxComplianceController::class, 'deductTds'])->middleware('rbac:tax.manage');
            Route::post('/tds/challan', [TaxComplianceController::class, 'payTdsChallan'])->middleware('rbac:tax.manage');
            Route::get('/tds/form-26q', [TaxComplianceController::class, 'form26q'])->middleware('rbac:tax.view');
            Route::get('/tax/clause-44', [TaxComplianceController::class, 'clause44'])->middleware('rbac:tax.view');

            // Phase 5: Banking, Auto-BRS, Cheques/PDC, UPI QR & FX
            Route::get('/bank-accounts', [BankingFxController::class, 'listBankAccounts'])->middleware('rbac:reports.view');
            Route::post('/bank-accounts', [BankingFxController::class, 'createBankAccount'])->middleware('rbac:banking.manage');
            Route::get('/bank-mappers', [BankingFxController::class, 'listMappers'])->middleware('rbac:reports.view');
            Route::post('/bank-mappers', [BankingFxController::class, 'createMapper'])->middleware('rbac:banking.manage');
            Route::post('/bank-accounts/{bankAccountId}/import', [BankingFxController::class, 'importStatement'])->middleware('rbac:banking.manage');
            Route::get('/bank-accounts/{bankAccountId}/statement-lines', [BankingFxController::class, 'listStatementLines'])->middleware('rbac:reports.view');
            Route::post('/bank-accounts/{bankAccountId}/brs/auto-match', [BankingFxController::class, 'autoMatchBrs'])->middleware('rbac:banking.manage');
            Route::post('/brs/lines/{bankLineId}/manual-match', [BankingFxController::class, 'manualMatchBrs'])->middleware('rbac:banking.manage');
            Route::post('/brs/lines/{bankLineId}/unmatch', [BankingFxController::class, 'unmatchBrs'])->middleware('rbac:banking.manage');
            Route::post('/bank-accounts/{bankAccountId}/brs/lines/{bankLineId}/voucher', [BankingFxController::class, 'createVoucherFromBankLine'])->middleware('rbac:banking.manage');
            Route::get('/bank-accounts/{bankAccountId}/brs', [BankingFxController::class, 'brsReport'])->middleware('rbac:reports.view');

            Route::post('/cheque-books', [BankingFxController::class, 'createChequeBook'])->middleware('rbac:banking.manage');
            Route::get('/cheques', [BankingFxController::class, 'listCheques'])->middleware('rbac:reports.view');
            Route::post('/cheques', [BankingFxController::class, 'recordCheque'])->middleware('rbac:banking.manage');
            Route::get('/cheques/{chequeId}/print', [BankingFxController::class, 'printCheque'])->middleware('rbac:reports.view');
            Route::post('/cheques/{chequeId}/clear', [BankingFxController::class, 'clearCheque'])->middleware('rbac:banking.manage');
            Route::post('/cheques/{chequeId}/bounce', [BankingFxController::class, 'bounceCheque'])->middleware('rbac:banking.manage');

            Route::get('/upi/qr', [BankingFxController::class, 'listUpiRequests'])->middleware('rbac:reports.view');
            Route::post('/upi/qr', [BankingFxController::class, 'createUpiQr'])->middleware('rbac:upi.collect');
            Route::post('/upi/{upiRequestId}/collect', [BankingFxController::class, 'collectUpi'])->middleware('rbac:upi.collect');

            Route::post('/currencies/seed-indian', [BankingFxController::class, 'seedIndianCurrencies'])->middleware('rbac:banking.manage');
            Route::post('/fx-rates', [BankingFxController::class, 'upsertFxRate'])->middleware('rbac:banking.manage');
            Route::get('/fx-rates/effective', [BankingFxController::class, 'getEffectiveFxRate'])->middleware('rbac:reports.view');
            Route::post('/documents/{documentId}/fx-settle', [BankingFxController::class, 'settleForeignDocument'])->middleware('rbac:banking.manage');
            Route::post('/fx/revalue', [BankingFxController::class, 'revalueFxBalances'])->middleware('rbac:banking.manage');
            Route::get('/fx/summary', [BankingFxController::class, 'fxSummary'])->middleware('rbac:reports.view');

            // Phase 6: Fixed Assets & Depreciation
            Route::post('/fixed-assets/seed-categories', [FixedAssetsController::class, 'seedCategories'])->middleware('rbac:assets.manage');
            Route::post('/fixed-asset-categories', [FixedAssetsController::class, 'createCategory'])->middleware('rbac:assets.manage');
            Route::get('/fixed-assets', [FixedAssetsController::class, 'registerReport'])->middleware('rbac:reports.view');
            Route::post('/fixed-assets', [FixedAssetsController::class, 'registerAsset'])->middleware('rbac:assets.manage');
            Route::post('/documents/{documentId}/capitalize-asset', [FixedAssetsController::class, 'capitalizePurchaseBill'])->middleware('rbac:assets.manage');
            Route::post('/fixed-assets/{assetId}/transfer', [FixedAssetsController::class, 'transfer'])->middleware('rbac:assets.manage');
            Route::post('/fixed-assets/{assetId}/impair', [FixedAssetsController::class, 'impair'])->middleware('rbac:assets.manage');
            Route::post('/fixed-assets/{assetId}/dispose', [FixedAssetsController::class, 'dispose'])->middleware('rbac:assets.manage');
            Route::post('/fixed-assets/depreciation/books', [FixedAssetsController::class, 'runBooksDepreciation'])->middleware('rbac:assets.manage');
            Route::post('/fixed-assets/depreciation/income-tax', [FixedAssetsController::class, 'runIncomeTaxDepreciation'])->middleware('rbac:assets.manage');

            // Phase 7: Payroll & Workforce Statutory Accounting
            Route::get('/payroll', [PayrollController::class, 'summary'])->middleware('rbac:reports.view');
            Route::post('/payroll/seed-heads', [PayrollController::class, 'seedPayHeads'])->middleware('rbac:payroll.prepare');
            Route::post('/employees', [PayrollController::class, 'createEmployee'])->middleware('rbac:payroll.prepare');
            Route::post('/employees/{employeeId}/structure', [PayrollController::class, 'assignStructure'])->middleware('rbac:payroll.prepare');
            Route::post('/payroll/attendance', [PayrollController::class, 'recordAttendance'])->middleware('rbac:payroll.prepare');
            Route::post('/payroll/runs', [PayrollController::class, 'runPayroll'])->middleware('rbac:payroll.prepare');
            Route::post('/payroll/runs/{runId}/pay', [PayrollController::class, 'paySalaries'])->middleware('rbac:payroll.pay');
            Route::post('/payroll/remit', [PayrollController::class, 'remitStatutory'])->middleware('rbac:payroll.pay');

            // Phase 8 & 9.3: Enterprise RBAC, Approvals, UDFs, Backups, DPDP & Reports
            Route::post('/rbac/seed-roles', [EnterpriseGovernanceController::class, 'seedRoles'])->middleware('rbac:rbac.manage');
            Route::post('/rbac/assign', [EnterpriseGovernanceController::class, 'assignRole'])->middleware('rbac:rbac.manage');
            Route::post('/rbac/check', [EnterpriseGovernanceController::class, 'checkPermission'])->middleware('rbac:reports.view');
            Route::post('/approvals/rules', [EnterpriseGovernanceController::class, 'addApprovalRule'])->middleware('rbac:rbac.manage');
            Route::post('/approvals/requests', [EnterpriseGovernanceController::class, 'submitApproval'])->middleware('rbac:vouchers.create');
            Route::post('/approvals/requests/{requestId}/review', [EnterpriseGovernanceController::class, 'reviewApproval'])->middleware('rbac:approvals.review');
            Route::get('/audit-diffs', [EnterpriseGovernanceController::class, 'auditDiffs'])->middleware('rbac:audit.verify');

            Route::post('/udfs/definitions', [EnterpriseGovernanceController::class, 'defineUdf'])->middleware('rbac:udfs.manage');
            Route::post('/udfs/{entityType}/{entityId}/values', [EnterpriseGovernanceController::class, 'setUdfValues'])->middleware('rbac:udfs.manage');
            Route::post('/attachments', [EnterpriseGovernanceController::class, 'storeAttachment'])->middleware('rbac:udfs.manage');
            Route::post('/print-templates', [EnterpriseGovernanceController::class, 'savePrintTemplate'])->middleware('rbac:udfs.manage');
            Route::get('/documents/{documentId}/print', [EnterpriseGovernanceController::class, 'renderDocumentPrint'])->middleware('rbac:documents.view');

            Route::post('/webhooks', [EnterpriseGovernanceController::class, 'registerWebhook'])->middleware('rbac:rbac.manage');
            Route::post('/webhooks/dispatch', [EnterpriseGovernanceController::class, 'dispatchWebhook'])->middleware('rbac:rbac.manage');
            Route::get('/backup-providers', [EnterpriseGovernanceController::class, 'backupProviders'])->middleware('rbac:backups.view');
            Route::get('/backup-destinations', [EnterpriseGovernanceController::class, 'listBackupDestinations'])->middleware('rbac:backups.view');
            Route::post('/backup-destinations', [EnterpriseGovernanceController::class, 'registerBackupDestination'])->middleware('rbac:backups.manage');
            Route::post('/backups', [EnterpriseGovernanceController::class, 'createBackup'])->middleware('rbac:backups.manage');
            Route::post('/backups/multi', [EnterpriseGovernanceController::class, 'createMultiCloudBackup'])->middleware('rbac:backups.manage');
            Route::post('/backups/{backupId}/verify', [EnterpriseGovernanceController::class, 'verifyBackup'])->middleware('rbac:backups.view');
            Route::get('/backups/{backupId}/download', [EnterpriseGovernanceController::class, 'downloadBackup'])->middleware('rbac:backups.view');
            Route::post('/imports/tally-xml', [EnterpriseGovernanceController::class, 'importTallyXml'])->middleware('rbac:imports.manage');
            Route::post('/imports/parties-csv', [EnterpriseGovernanceController::class, 'importPartiesCsv'])->middleware('rbac:imports.manage');

            Route::get('/dpdp/requests', [EnterpriseGovernanceController::class, 'listDpdpRequests'])->middleware('rbac:dpdp.manage');
            Route::post('/dpdp/pseudonymize', [EnterpriseGovernanceController::class, 'pseudonymizeDpdp'])->middleware('rbac:dpdp.manage');

            Route::get('/reports/cash-flow-direct', [EnterpriseGovernanceController::class, 'cashFlowDirect'])->middleware('rbac:reports.view');
            Route::get('/reports/funds-flow', [EnterpriseGovernanceController::class, 'fundsFlow'])->middleware('rbac:reports.view');

            // Phase 10: Live India DPI, Account Aggregator, WhatsApp Messaging & Distribution
            Route::post('/dpi/documents/{documentId}/einvoice', [NextGenErpController::class, 'dispatchEInvoice'])->middleware('rbac:tax.manage');
            Route::post('/dpi/ims/sync', [NextGenErpController::class, 'syncIms'])->middleware('rbac:tax.manage');
            Route::post('/dpi/ims/{imsActionId}/decide', [NextGenErpController::class, 'decideIms'])->middleware('rbac:tax.manage');
            Route::get('/dpi/ims/alerts', [NextGenErpController::class, 'imsAlerts'])->middleware('rbac:tax.view');
            Route::post('/dpi/aa/consents', [NextGenErpController::class, 'createAaConsent'])->middleware('rbac:banking.manage');
            Route::post('/dpi/aa/consents/{consentId}/activate', [NextGenErpController::class, 'activateAaConsent'])->middleware('rbac:banking.manage');
            Route::post('/dpi/aa/consents/{consentId}/fetch', [NextGenErpController::class, 'fetchAaFeed'])->middleware('rbac:banking.manage');
            Route::post('/messaging/send', [NextGenErpController::class, 'sendMessage'])->middleware('rbac:documents.create');

            Route::post('/distribution/bins', [NextGenErpController::class, 'createBin'])->middleware('rbac:inventory.manage');
            Route::post('/distribution/lots/assign-bin', [NextGenErpController::class, 'assignLotBin'])->middleware('rbac:inventory.manage');
            Route::get('/distribution/fefo-pick', [NextGenErpController::class, 'fefoPick'])->middleware('rbac:inventory.view');
            Route::post('/distribution/schemes', [NextGenErpController::class, 'createScheme'])->middleware('rbac:inventory.manage');
            Route::post('/distribution/schemes/evaluate', [NextGenErpController::class, 'evaluateSchemes'])->middleware('rbac:inventory.view');
            Route::post('/distribution/routes', [NextGenErpController::class, 'createRoute'])->middleware('rbac:parties.manage');
            Route::post('/distribution/visits', [NextGenErpController::class, 'recordVisit'])->middleware('rbac:parties.manage');

            // Phase 11: Ind AS 115, Landed Cost, MRP & AI Intelligence
            Route::post('/accounting/revenue-schedules', [NextGenErpController::class, 'createRevenueSchedule'])->middleware('rbac:vouchers.create');
            Route::post('/accounting/revenue-schedules/{scheduleId}/recognize', [NextGenErpController::class, 'recognizeRevenueDue'])->middleware('rbac:vouchers.create');
            Route::post('/erp/landed-costs', [NextGenErpController::class, 'applyLandedCost'])->middleware('rbac:inventory.manage');
            Route::post('/erp/mrp/run', [NextGenErpController::class, 'runMrp'])->middleware('rbac:inventory.manage');

            Route::post('/intelligence/ocr-bill', [NextGenErpController::class, 'ocrExtract'])->middleware('rbac:documents.create');
            Route::get('/intelligence/documents/{documentId}/three-way-match', [NextGenErpController::class, 'threeWayMatch'])->middleware('rbac:documents.view');
            Route::post('/intelligence/anomalies/scan', [NextGenErpController::class, 'scanAnomalies'])->middleware('rbac:reports.view');
            Route::get('/intelligence/cash-forecast', [NextGenErpController::class, 'cashForecast'])->middleware('rbac:reports.view');
            Route::post('/intelligence/copilot', [NextGenErpController::class, 'copilotAsk'])->middleware('rbac:reports.view');
        });
    });
});
