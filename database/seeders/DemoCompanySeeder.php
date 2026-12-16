<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Assets\Services\DepreciationService;
use App\Domains\Assets\Services\FixedAssetService;
use App\Domains\Banking\Services\BankAccountAndStatementService;
use App\Domains\Banking\Services\BankReconciliationService;
use App\Domains\Banking\Services\ChequeAndUpiService;
use App\Domains\Banking\Services\MultiCurrencyService;
use App\Domains\Governance\Services\IntegrationBackupMigrationService;
use App\Domains\Governance\Services\RbacAndApprovalService;
use App\Domains\Governance\Services\UdfAttachmentPrintService;
use App\Domains\Inventory\Services\InventoryService;
use App\Domains\Inventory\Services\PricingAndPosService;
use App\Domains\Organization\Models\Company;
use App\Domains\Organization\Services\OrganizationService;
use App\Domains\Parties\Services\BillSettlementService;
use App\Domains\Parties\Services\CommercialPipelineService;
use App\Domains\Parties\Services\PartyService;
use App\Domains\Payroll\Services\PayrollRunService;
use App\Domains\Taxation\Services\EInvoiceAndEwayService;
use App\Domains\Taxation\Services\GstReturnService;
use App\Domains\Taxation\Services\TdsTcsService;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoCompanySeeder extends Seeder
{
    public function run(): void
    {
        if (Company::query()->exists()) {
            return;
        }

        $org = app(OrganizationService::class);
        $ledger = app(LedgerService::class);
        $partyService = app(PartyService::class);
        $pipeline = app(CommercialPipelineService::class);
        $settlement = app(BillSettlementService::class);
        $inventory = app(InventoryService::class);
        $pos = app(PricingAndPosService::class);

        $boot = $org->createCompany(
            code: 'APEX',
            name: 'Apex Enterprises Pvt Ltd',
            legalName: 'Apex Enterprises Private Limited',
            hoGstin: '27AABCA1234C1Z5',
            stateCode: '27',
            pan: 'AABCA1234C',
            actor: 'founder',
        );

        $companyId = $boot['company']->id;
        $branchId = $boot['branch']->id;
        $fyId = $boot['financial_year']->id;
        $accs = $boot['accounts'];

        // Phase 3 Inventory Setup: Units, Godowns, Items, Price List, POS Session
        $pcs = $inventory->createUnit($companyId, 'PCS', 'Pieces', 0);
        $box = $inventory->createUnit($companyId, 'BOX', 'Box (12 Pcs)', 2);
        $inventory->addUnitConversion($companyId, $box->id, $pcs->id, '12');

        $mainGodown = $inventory->createGodown($companyId, $branchId, 'MAIN', 'Mumbai Central Warehouse', isDefault: true, actor: 'founder');
        $retailGodown = $inventory->createGodown($companyId, $branchId, 'RETAIL', 'Showroom POS Counter', actor: 'founder');

        $laptop = $inventory->createItem(
            companyId: $companyId,
            sku: 'LAP-PRO-14',
            name: 'ProBook 14 Business Laptop',
            baseUnitId: $pcs->id,
            barcode: '8901234500011',
            hsnSac: '8471',
            gstRateBps: 1800,
            valuationMethod: 'FIFO',
            standardCostMinor: Money::toMinor('42000'),
            sellingPriceMinor: Money::toMinor('55000'),
            mrpMinor: Money::toMinor('59990'),
            reorderLevelQty: '5',
            attributes: ['ram' => '16GB', 'storage' => '512GB NVMe'],
            actor: 'founder',
        );

        $router = $inventory->createItem(
            companyId: $companyId,
            sku: 'RTR-AX3000',
            name: 'Wi-Fi 6 Dual-Band Router',
            baseUnitId: $pcs->id,
            secondaryUnitId: $box->id,
            barcode: '8901234500028',
            hsnSac: '8517',
            gstRateBps: 1800,
            valuationMethod: 'AVCO',
            standardCostMinor: Money::toMinor('2800'),
            sellingPriceMinor: Money::toMinor('4200'),
            mrpMinor: Money::toMinor('4500'),
            reorderLevelQty: '10',
            actor: 'founder',
        );

        $pos->createPriceList($companyId, 'WHOLESALE', 'Wholesale Partner Tier', 'WHOLESALE', entries: [
            ['item_id' => $router->id, 'min_qty' => 5, 'unit_price_minor' => Money::toMinor('3600'), 'discount_bps' => 500],
        ]);

        // Parties
        $customer = $partyService->createParty(
            companyId: $companyId,
            partyType: 'CUSTOMER',
            code: 'REL-001',
            name: 'Reliance Retail Mart',
            gstin: '27AAACR5055K1Z8',
            creditLimitMinor: Money::toMinor('500000'),
            creditDays: 30,
            creditControlMode: 'WARN',
            interestRateBps: 1800,
            interestMethod: 'SIMPLE',
            graceDays: 5,
            salesmanCode: 'SM-WEST1',
            routeName: 'Mumbai Metro',
            actor: 'founder',
        );

        $msmeVendor = $partyService->createParty(
            companyId: $companyId,
            partyType: 'VENDOR',
            code: 'BHA-001',
            name: 'Bharat Micro Distributors',
            gstin: '27AABCB1234D1Z2',
            creditDays: 30,
            isMsme: true,
            msmeType: 'MICRO',
            udyamNumber: 'UDYAM-MH-19-0012345',
            actor: 'founder',
        );

        // Capital & Bank Contra
        $ledger->createVoucher($companyId, $branchId, $fyId, 'RECEIPT', '2026-04-01', [
            new VoucherLineData($accs['1001'], 'DR', Money::toMinor('500000')),
            new VoucherLineData($accs['3001'], 'CR', Money::toMinor('500000')),
        ], 'Capital introduced by promoter', actor: 'founder');

        $ledger->createVoucher($companyId, $branchId, $fyId, 'CONTRA', '2026-04-02', [
            new VoucherLineData($accs['1002'], 'DR', Money::toMinor('400000')),
            new VoucherLineData($accs['1001'], 'CR', Money::toMinor('400000')),
        ], 'Cash deposited to primary bank', actor: 'founder');

        // Inventory-linked Purchase Bill from MSME Micro Vendor (10 Laptops @ ₹42,000 + 18% GST)
        $pipeline->createDocument(
            companyId: $companyId,
            branchId: $branchId,
            financialYearId: $fyId,
            partyId: $msmeVendor->id,
            docType: 'PURCHASE_BILL',
            docDate: '2026-04-05',
            lines: [
                [
                    'item_id' => $laptop->id,
                    'godown_id' => $mainGodown->id,
                    'description' => 'ProBook 14 Business Laptop',
                    'hsn_sac' => '8471',
                    'quantity' => 10,
                    'unit_price_minor' => Money::toMinor('42000'),
                    'gst_rate_bps' => 1800,
                ],
                [
                    'item_id' => $router->id,
                    'godown_id' => $retailGodown->id,
                    'description' => 'Wi-Fi 6 Dual-Band Router',
                    'hsn_sac' => '8517',
                    'quantity' => 20,
                    'unit_price_minor' => Money::toMinor('2800'),
                    'gst_rate_bps' => 1800,
                ],
            ],
            referenceNo: 'BD/26-27/089',
            postImmediately: true,
            actor: 'founder',
        );

        // Sales Quote -> Invoice pipeline (3 Laptops @ ₹55,000 + 18% GST)
        $quote = $pipeline->createDocument(
            companyId: $companyId,
            branchId: $branchId,
            financialYearId: $fyId,
            partyId: $customer->id,
            docType: 'QUOTE',
            docDate: '2026-04-08',
            lines: [[
                'item_id' => $laptop->id,
                'godown_id' => $mainGodown->id,
                'description' => 'ProBook 14 Business Laptop',
                'hsn_sac' => '8471',
                'quantity' => 3,
                'unit_price_minor' => Money::toMinor('55000'),
                'gst_rate_bps' => 1800,
            ]],
            actor: 'founder',
        );

        $inv = $pipeline->convertDocument(
            companyId: $companyId,
            sourceDocumentId: $quote->id,
            targetDocType: 'TAX_INVOICE',
            docDate: '2026-04-10',
            postImmediately: true,
            actor: 'founder',
        );

        // Phase 4: Generate e-Invoice IRN, import matching GSTR-2B entry, seed TDS & deduct sample 194J
        app(EInvoiceAndEwayService::class)->generateEInvoice($companyId, $inv->id, 'founder');
        $gst = app(GstReturnService::class);
        $gst->importGstr2b($companyId, $branchId, '042026', [[
            'supplier_gstin' => '27AABCB1234D1Z2',
            'supplier_name' => 'Bharat Micro Distributors',
            'invoice_no' => 'BD/26-27/089',
            'invoice_date' => '2026-04-05',
            'invoice_value_minor' => Money::toMinor('561680'),
            'taxable_minor' => Money::toMinor('476000'),
            'cgst_minor' => Money::toMinor('42840'),
            'sgst_minor' => Money::toMinor('42840'),
        ]]);
        $gst->reconcileGstr2b($companyId, $branchId, '042026', '2026-04-01', '2026-04-30');
        $tds = app(TdsTcsService::class);
        $tds->seedStandardSections($companyId);
        $tds->deductTdsOrCollectTcs($companyId, $branchId, $fyId, $msmeVendor->id, '194C', Money::toMinor('50000'), '2026-04-12', enforceThresholds: false, actor: 'founder');

        // Office Rent Expense
        $ledger->createVoucher($companyId, $branchId, $fyId, 'PAYMENT', '2026-04-15', [
            new VoucherLineData($accs['5201'], 'DR', Money::toMinor('20000')),
            new VoucherLineData($accs['1002'], 'CR', Money::toMinor('20000')),
        ], 'April office rent paid via bank', actor: 'founder');

        // Partial FIFO Bill Settlement ₹1,00,000 from Customer
        $settlement->recordPartyReceiptOrPayment(
            companyId: $companyId,
            branchId: $branchId,
            financialYearId: $fyId,
            partyId: $customer->id,
            cashOrBankAccountId: $accs['1002'],
            amountMinor: Money::toMinor('100000'),
            settlementDate: '2026-04-20',
            direction: 'RECEIPT',
            autoAllocateFifo: true,
            narration: 'Partial bill settlement from Reliance Retail Mart',
            actor: 'founder',
        );

        // Open Retail POS Session & 1 Split Tender Sale
        $session = $pos->openSession($companyId, $branchId, $fyId, $retailGodown->id, 'POS-01', 'Aarav', Money::toMinor('5000'));
        $pos->createPosBill(
            companyId: $companyId,
            sessionId: $session->id,
            billDate: '2026-04-21',
            items: [['item_id' => $router->id, 'quantity' => 2, 'unit_price_minor' => Money::toMinor('4200'), 'tax_inclusive' => true]],
            payments: [
                ['method' => 'CASH', 'amount_minor' => Money::toMinor('4400')],
                ['method' => 'UPI', 'amount_minor' => Money::toMinor('4000')],
            ],
            actor: 'Aarav',
        );

        // Phase 5: Banking, Auto-BRS, Cheques/PDC, Dynamic UPI QR & India Multi-Currency FX
        $bankSvc = app(BankAccountAndStatementService::class);
        $brsSvc = app(BankReconciliationService::class);
        $chequeUpi = app(ChequeAndUpiService::class);
        $fxSvc = app(MultiCurrencyService::class);

        $fxSvc->seedIndianCurrencyDefaults($companyId);
        $fxSvc->upsertFxRate($companyId, 'USD', 'INR', '2026-04-01', '83.500000', 'RBI_REF', 'RBI Reference USD/INR');
        $fxSvc->upsertFxRate($companyId, 'EUR', 'INR', '2026-04-01', '90.250000', 'RBI_REF', 'RBI Reference EUR/INR');
        $fxSvc->upsertFxRate($companyId, 'GBP', 'INR', '2026-04-01', '105.400000', 'RBI_REF', 'RBI Reference GBP/INR');
        $fxSvc->upsertFxRate($companyId, 'AED', 'INR', '2026-04-01', '22.740000', 'RBI_REF', 'RBI Reference AED/INR');

        $primaryBank = $bankSvc->registerBankAccount(
            companyId: $companyId,
            bankName: 'ICICI Bank Current A/c',
            accountNumber: '000405012345',
            accountId: $accs['1002'],
            branchId: $branchId,
            ifscCode: 'ICIC0000004',
            swiftCode: 'ICICINBBXXX',
            accountType: 'CURRENT',
            currency: 'INR',
            upiVpa: 'apexenterprises@icici',
            upiMerchantName: 'Apex Enterprises Pvt Ltd',
            isDefault: true,
            actor: 'founder',
        );
        $bankSvc->seedDefaultBankMappers($companyId);
        $bankSvc->importNormalizedLines($companyId, $primaryBank->id, [
            [
                'txn_date' => '2026-04-02',
                'reference_no' => 'CASHDEP-001',
                'narration' => 'Cash deposited to primary bank',
                'direction' => 'DEPOSIT',
                'amount_minor' => Money::toMinor('400000'),
                'running_balance_minor' => Money::toMinor('400000'),
            ],
            [
                'txn_date' => '2026-04-15',
                'reference_no' => 'NEFT-RENT-APR',
                'narration' => 'April office rent paid via bank',
                'direction' => 'WITHDRAWAL',
                'amount_minor' => Money::toMinor('20000'),
                'running_balance_minor' => Money::toMinor('380000'),
            ],
            [
                'txn_date' => '2026-04-22',
                'reference_no' => 'CHG-SMS-APR',
                'narration' => 'ICICI SMS & Maintenance Charges',
                'direction' => 'WITHDRAWAL',
                'amount_minor' => Money::toMinor('590'),
                'running_balance_minor' => Money::toMinor('379410'),
            ],
        ], fileName: 'icici-apr-2026.csv', actor: 'founder');
        $brsSvc->autoMatch($companyId, $primaryBank->id, actor: 'founder');

        $book = $chequeUpi->createChequeBook($companyId, $primaryBank->id, 'ICICI Chq Book #1', 100001, 100050);
        $chequeUpi->recordCheque(
            companyId: $companyId,
            branchId: $branchId,
            financialYearId: $fyId,
            bankAccountId: $primaryBank->id,
            direction: 'ISSUED',
            amountMinor: Money::toMinor('50000'),
            chequeDate: '2026-05-05',
            issueOrReceiveDate: '2026-04-22',
            payeeOrDrawerName: 'Bharat Micro Distributors',
            partyId: $msmeVendor->id,
            chequeBookId: $book->id,
            isPdc: true,
            actor: 'founder',
        );

        $chequeUpi->createDynamicUpiQr(
            companyId: $companyId,
            branchId: $branchId,
            financialYearId: $fyId,
            bankAccountId: $primaryBank->id,
            amountMinor: Money::toMinor('94700'),
            partyId: $customer->id,
            documentId: $inv->id,
            purposeNote: "Balance against {$inv->doc_no}",
            actor: 'founder',
        );

        // Export Invoice in USD ($2,000 @ 83.50) + partial FX receipt ($1,000 @ 85.00 => Realized FX Gain ₹1,500)
        $exportBuyer = $partyService->createParty(
            companyId: $companyId,
            partyType: 'CUSTOMER',
            code: 'EXP-001',
            name: 'NorthStar Imports LLC (USA)',
            placeOfSupplyState: '96',
            creditLimitMinor: Money::toMinor('2000000'),
            creditDays: 45,
            actor: 'founder',
        );
        $fxInv = $pipeline->createDocument(
            companyId: $companyId,
            branchId: $branchId,
            financialYearId: $fyId,
            partyId: $exportBuyer->id,
            docType: 'EXPORT_INVOICE',
            docDate: '2026-04-12',
            lines: [[
                'description' => 'Cloud ERP Export Consulting ($2,000)',
                'hsn_sac' => '9983',
                'quantity' => 1,
                'unit_price_minor' => Money::toMinor('2000'),
                'gst_rate_bps' => 0,
            ]],
            postImmediately: true,
            currency: 'USD',
            exchangeRate: '83.500000',
            actor: 'founder',
        );
        $fxSvc->settleForeignDocument(
            companyId: $companyId,
            branchId: $branchId,
            financialYearId: $fyId,
            documentId: $fxInv->id,
            bankAccountId: $primaryBank->id,
            foreignAmountMinor: Money::toMinor('1000'),
            settlementDate: '2026-04-23',
            settlementRate: '85.000000',
            referenceNo: 'SWIFT-US-9910',
            actor: 'founder',
        );

        // Phase 6: Fixed Assets Register & SLM/WDV/IT-Act Depreciation
        $faSvc = app(FixedAssetService::class);
        $depSvc = app(DepreciationService::class);
        $categories = $faSvc->seedStandardCategories($companyId);
        $compCat = collect($categories)->firstWhere('code', 'COMP_SW');
        $vehCat = collect($categories)->firstWhere('code', 'VEHICLES');

        $faSvc->registerAsset(
            companyId: $companyId,
            branchId: $branchId,
            categoryId: $compCat->id,
            assetCode: 'FA-SRV-001',
            name: 'Dell PowerEdge ERP Server',
            grossCostMinor: Money::toMinor('120000'),
            purchaseDate: '2026-04-01',
            putToUseDate: '2026-04-01',
            locationName: 'Mumbai HQ Server Room',
            serialOrTagNo: 'DLPE-2026-01',
            postCapitalizationVoucher: true,
            financialYearId: $fyId,
            creditAccountId: $accs['1002'],
            actor: 'founder',
        );
        $faSvc->registerAsset(
            companyId: $companyId,
            branchId: $branchId,
            categoryId: $vehCat->id,
            assetCode: 'FA-VEH-001',
            name: 'Tata Ace Delivery Van',
            grossCostMinor: Money::toMinor('250000'),
            purchaseDate: '2026-04-01',
            putToUseDate: '2026-04-01',
            locationName: 'Mumbai Logistics Yard',
            serialOrTagNo: 'MH01AB4512',
            postCapitalizationVoucher: true,
            financialYearId: $fyId,
            creditAccountId: $accs['1002'],
            actor: 'founder',
        );
        $depSvc->runBooksDepreciationSchedule($companyId, $fyId, '2026-04-01', '2026-04-30', postJournal: true, actor: 'founder');
        $depSvc->runIncomeTaxDepreciationSchedule($companyId, $fyId, actor: 'founder');

        // Phase 7: Payroll & Workforce Statutory Accounting (2 Employees: Sec 192 TDS Senior + ESIC Counter Cashier)
        $payrollSvc = app(PayrollRunService::class);
        $emp1 = $payrollSvc->createEmployee(
            companyId: $companyId,
            branchId: $branchId,
            employeeCode: 'EMP-001',
            fullName: 'Rohan Sharma',
            dateOfJoining: '2026-04-01',
            designation: 'Lead Financial Architect',
            department: 'Engineering',
            pan: 'ABCPS1234K',
            uan: '100998877665',
            bankName: 'HDFC Bank',
            bankAccountNo: '501000998877',
            ifscCode: 'HDFC0000240',
            taxRegime: 'NEW',
            actor: 'founder',
        );
        $payrollSvc->assignSalaryStructure($companyId, $emp1->id, '2026-04-01', [
            ['head_code' => 'BASIC', 'monthly_amount_minor' => Money::toMinor('85000')],
            ['head_code' => 'HRA', 'percentage_bps' => 4000],
            ['head_code' => 'CONV', 'monthly_amount_minor' => Money::toMinor('15000')],
        ]);

        $emp2 = $payrollSvc->createEmployee(
            companyId: $companyId,
            branchId: $branchId,
            employeeCode: 'EMP-002',
            fullName: 'Aarav Verma',
            dateOfJoining: '2026-04-01',
            designation: 'Retail POS Executive',
            department: 'Retail',
            pan: 'ABCPV5566M',
            uan: '100998877666',
            esicIpNumber: '3112233445',
            taxRegime: 'NEW',
            actor: 'founder',
        );
        $payrollSvc->assignSalaryStructure($companyId, $emp2->id, '2026-04-01', [
            ['head_code' => 'BASIC', 'monthly_amount_minor' => Money::toMinor('12000')],
            ['head_code' => 'HRA', 'percentage_bps' => 4000],
            ['head_code' => 'CONV', 'monthly_amount_minor' => Money::toMinor('1200')],
        ]);

        $payrollSvc->recordAttendance($companyId, $branchId, $fyId, $emp2->id, '2026-04', 30, 30, 0, overtimeHours: 4, overtimeRateMinor: Money::toMinor('200'));
        $payrollSvc->runMonthlyPayroll($companyId, $fyId, '2026-04', '2026-04-30', postJournal: true, actor: 'founder');

        // Phase 8: Enterprise RBAC, Approval Rules, UDFs, Print Studio, Webhooks & Initial Backup
        $rbacSvc = app(RbacAndApprovalService::class);
        $rbacSvc->seedStandardRoles($companyId);
        $rbacSvc->assignUserRole($companyId, 'founder', 'ADMIN', actor: 'founder');
        $rbacSvc->assignUserRole($companyId, 'ca_auditor', 'CA_AUDITOR', actor: 'founder');
        $rbacSvc->assignUserRole($companyId, 'approver_cfo', 'APPROVER', actor: 'founder');
        $rbacSvc->addApprovalRule($companyId, 'VOUCHER', Money::toMinor('100000'), 'APPROVER', true);

        $uapSvc = app(UdfAttachmentPrintService::class);
        $uapSvc->defineCustomField($companyId, 'COMMERCIAL_DOCUMENT', 'customer_po_ref', 'Customer PO Reference', 'TEXT');
        $uapSvc->setEntityCustomFields($companyId, 'COMMERCIAL_DOCUMENT', $inv->id, ['customer_po_ref' => 'REL-PO-2026-778']);
        $uapSvc->seedDefaultPrintTemplates($companyId);

        $intSvc = app(IntegrationBackupMigrationService::class);
        $intSvc->registerWebhook($companyId, 'ERP Telemetry Webhook', 'https://example.invalid/webhooks/ledgercraft', ['voucher.posted', 'invoice.posted']);
        $dests = $intSvc->seedDefaultBackupDestinations($companyId);
        $localDest = collect($dests)->firstWhere('provider_type', 'LOCAL');
        $multiRes = $intSvc->createBackupToDestinations($companyId, $localDest ? [$localDest->id] : [], 'JSON_BUNDLE', dispatchRemote: false, actor: 'founder');
        $intSvc->verifyBackupIntegrity($companyId, $multiRes['backups'][0]->id);

        $demoUser = User::query()->firstOrCreate(
            ['email' => 'founder@ledgercraft.local'],
            [
                'name' => 'Apex Founder',
                'password' => Hash::make('password'),
                'ui_mode' => 'SIMPLE',
                'locale' => 'hinglish',
            ]
        );
        $org->attachUserToCompany($companyId, $demoUser->id, $demoUser->email, 'ADMIN', $branchId, actor: 'founder');
    }
}
