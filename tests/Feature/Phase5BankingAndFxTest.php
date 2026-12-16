<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Services\FinancialReportService;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Banking\Services\BankAccountAndStatementService;
use App\Domains\Banking\Services\BankReconciliationService;
use App\Domains\Banking\Services\ChequeAndUpiService;
use App\Domains\Banking\Services\MultiCurrencyService;
use App\Domains\Organization\Services\OrganizationService;
use App\Domains\Parties\Services\CommercialPipelineService;
use App\Domains\Parties\Services\PartyService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

class Phase5BankingAndFxTest extends TestCase
{
    use RefreshDatabase;

    private OrganizationService $org;

    private LedgerService $ledger;

    private PartyService $parties;

    private CommercialPipelineService $pipeline;

    private BankAccountAndStatementService $banks;

    private BankReconciliationService $brs;

    private ChequeAndUpiService $chequeUpi;

    private MultiCurrencyService $fx;

    private FinancialReportService $reports;

    private int $companyId;

    private int $branchId;

    private int $fyId;

    /** @var array<string, int> */
    private array $accounts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = app(OrganizationService::class);
        $this->ledger = app(LedgerService::class);
        $this->parties = app(PartyService::class);
        $this->pipeline = app(CommercialPipelineService::class);
        $this->banks = app(BankAccountAndStatementService::class);
        $this->brs = app(BankReconciliationService::class);
        $this->chequeUpi = app(ChequeAndUpiService::class);
        $this->fx = app(MultiCurrencyService::class);
        $this->reports = app(FinancialReportService::class);

        $boot = $this->org->createCompany(
            code: 'BANKCO',
            name: 'Bharat Banking Corp',
            stateCode: '27',
            hoGstin: '27AABCB5555K1Z1',
            actor: 'founder',
        );
        $this->companyId = $boot['company']->id;
        $this->branchId = $boot['branch']->id;
        $this->fyId = $boot['financial_year']->id;
        $this->accounts = $boot['accounts'];
    }

    public function test_csv_xlsx_and_ofx_statement_import_with_duplicate_skip(): void
    {
        $bank = $this->banks->registerBankAccount(
            $this->companyId,
            'HDFC Corporate Current',
            '50200011223344',
            $this->accounts['1002'],
            $this->branchId,
            ifscCode: 'HDFC0000240',
            upiVpa: 'bankco@hdfcbank',
            isDefault: true,
        );
        $this->banks->seedDefaultBankMappers($this->companyId);
        $hdfcMapperId = (int) DB::table('bank_statement_mappers')
            ->where('company_id', $this->companyId)
            ->where('profile_code', 'HDFC_CSV')
            ->value('id');

        $csv = <<<CSV
Date,Narration,Chq./Ref.No.,Withdrawal Amt.,Deposit Amt.,Closing Balance
10/04/2026,NEFT CR-RELIANCE MARTS,UTR991100,,125000.00,125000.00
11/04/2026,CHQ-000101 VENDOR PAY,000101,45000.00,,80000.00
CSV;

        $res1 = $this->banks->importStatementContent($this->companyId, $bank->id, 'CSV', $csv, $hdfcMapperId, 'hdfc.csv');
        $this->assertSame(2, $res1['imported_count']);
        $this->assertSame(0, $res1['skipped_duplicates']);

        // Re-importing identical CSV should skip duplicates idempotently.
        $res2 = $this->banks->importStatementContent($this->companyId, $bank->id, 'CSV', $csv, $hdfcMapperId, 'hdfc.csv');
        $this->assertSame(0, $res2['imported_count']);
        $this->assertSame(2, $res2['skipped_duplicates']);

        // Real XLSX OOXML archive import
        $xlsxBinary = $this->buildMinimalXlsxBinary([
            ['Date', 'Description', 'Reference', 'Debit', 'Credit', 'Balance'],
            ['2026-04-12', 'XLSX Bank Deposit', 'XLSX001', '', '15000.50', '95000.50'],
        ]);
        $resXlsx = $this->banks->importStatementContent($this->companyId, $bank->id, 'XLSX', $xlsxBinary, fileName: 'stmt.xlsx');
        $this->assertSame(1, $resXlsx['imported_count']);
        $this->assertSame(Money::toMinor('15000.50'), $resXlsx['lines'][0]->amount_minor);
        $this->assertSame('DEPOSIT', $resXlsx['lines'][0]->direction);

        // OFX import
        $ofx = <<<OFX
<OFX>
<BANKMSGSRSV1><STMTTRNRS><STMTRS><BANKTRANLIST>
<STMTTRN><TRNTYPE>DEBIT<DTPOSTED>20260413120000<TRNAMT>-750.00<FITID>OFX901<MEMO>Bank Locker Fee</STMTTRN>
</BANKTRANLIST></STMTRS></STMTTRNRS></BANKMSGSRSV1>
</OFX>
OFX;
        $resOfx = $this->banks->importStatementContent($this->companyId, $bank->id, 'OFX', $ofx, fileName: 'stmt.ofx');
        $this->assertSame(1, $resOfx['imported_count']);
        $this->assertSame('WITHDRAWAL', $resOfx['lines'][0]->direction);
        $this->assertSame(Money::toMinor('750'), $resOfx['lines'][0]->amount_minor);
    }

    public function test_smart_auto_brs_matching_voucher_creation_and_brs_report(): void
    {
        $bank = $this->banks->registerBankAccount($this->companyId, 'ICICI Current', '0044556677', $this->accounts['1002'], $this->branchId);

        // Books: Cash deposit + Cheque Payment + Unpresented Payment
        $this->ledger->createVoucher($this->companyId, $this->branchId, $this->fyId, 'CONTRA', '2026-04-02', [
            new VoucherLineData($this->accounts['1002'], 'DR', Money::toMinor('100000')),
            new VoucherLineData($this->accounts['1001'], 'CR', Money::toMinor('100000')),
        ], 'Cash deposited to ICICI', referenceNo: 'CASHDEP-100');

        $this->ledger->createVoucher($this->companyId, $this->branchId, $this->fyId, 'PAYMENT', '2026-04-05', [
            new VoucherLineData($this->accounts['5201'], 'DR', Money::toMinor('25000')),
            new VoucherLineData($this->accounts['1002'], 'CR', Money::toMinor('25000')),
        ], 'Office rent cheque 000412', referenceNo: '000412');

        // Statement feed includes Deposit + Cleared Cheque (lag 2 days) + Unbooked Bank Charge ₹590
        $import = $this->banks->importNormalizedLines($this->companyId, $bank->id, [
            ['txn_date' => '2026-04-02', 'reference_no' => 'CASHDEP-100', 'narration' => 'Cash deposit ICICI', 'direction' => 'DEPOSIT', 'amount_minor' => Money::toMinor('100000'), 'running_balance_minor' => Money::toMinor('100000')],
            ['txn_date' => '2026-04-07', 'reference_no' => '412', 'narration' => 'CLG CHQ 412 RENT', 'direction' => 'WITHDRAWAL', 'amount_minor' => Money::toMinor('25000'), 'running_balance_minor' => Money::toMinor('75000')],
            ['txn_date' => '2026-04-08', 'reference_no' => 'CHG-APR', 'narration' => 'Debit Card Fee', 'direction' => 'WITHDRAWAL', 'amount_minor' => Money::toMinor('590'), 'running_balance_minor' => Money::toMinor('74410')],
        ]);

        $auto = $this->brs->autoMatch($this->companyId, $bank->id);
        $this->assertSame(2, $auto['matched_count']);
        $this->assertSame(1, $auto['remaining_unmatched']);

        // Reconcile missing Bank Charge directly into 5203 Bank Charges
        $unmatchedLine = $import['lines'][2];
        $created = $this->brs->createVoucherAndReconcile(
            $this->companyId,
            $bank->id,
            $this->branchId,
            $this->fyId,
            $unmatchedLine->id,
            $this->accounts['5203'],
        );
        $this->assertSame('VOUCHER_CREATED', $created['statement_line']->recon_status);

        $brs = $this->brs->getBrsReport($this->companyId, $bank->id, '2026-04-10');
        $this->assertSame(Money::toMinor('74410'), $brs['balance_as_per_books_minor']);
        $this->assertSame(Money::toMinor('74410'), $brs['computed_bank_balance_minor']);
        $this->assertSame(0, $brs['reconciliation_difference_minor']);
    }

    public function test_cheque_books_cts_printing_pdc_maturity_and_bounce_reversal(): void
    {
        $bank = $this->banks->registerBankAccount($this->companyId, 'Axis Current', '919000112233', $this->accounts['1002'], $this->branchId);
        $vendor = $this->parties->createParty($this->companyId, 'VENDOR', 'V-CHQ', 'Shree Logistics');

        // Book vendor purchase bill ₹12,500
        $bill = $this->pipeline->createDocument($this->companyId, $this->branchId, $this->fyId, $vendor->id, 'PURCHASE_BILL', '2026-04-01', [[
            'description' => 'Freight Services',
            'quantity' => 1,
            'unit_price_minor' => Money::toMinor('12500'),
            'gst_rate_bps' => 0,
        ]], postImmediately: true);

        $book = $this->chequeUpi->createChequeBook($this->companyId, $bank->id, 'Axis Book 1', 500001, 500050);

        // Issue Post-Dated Cheque maturing 2026-04-25
        $pdc = $this->chequeUpi->recordCheque(
            companyId: $this->companyId,
            branchId: $this->branchId,
            financialYearId: $this->fyId,
            bankAccountId: $bank->id,
            direction: 'ISSUED',
            amountMinor: Money::toMinor('12500'),
            chequeDate: '2026-04-25',
            issueOrReceiveDate: '2026-04-10',
            payeeOrDrawerName: 'Shree Logistics',
            partyId: $vendor->id,
            documentId: $bill->id,
            chequeBookId: $book->id,
            isPdc: true,
        );

        $this->assertSame('500001', $pdc->cheque_no);
        $this->assertSame('PDC_HOLD', $pdc->status);
        $this->assertSame(0, $this->banks->computeBookBalanceMinor($this->companyId, $bank->account));

        // Print CTS Cheque Payload
        $print = $this->chequeUpi->generateChequePrintPayload($this->companyId, $pdc->id);
        $this->assertSame('Rupees Twelve Thousand Five Hundred Only', $print['amount_words']);
        $this->assertSame('**12,500.00/-', $print['amount_box']);

        // Guard early maturity
        $blocked = false;
        try {
            $this->chequeUpi->clearOrMatureCheque($this->companyId, $pdc->id, '2026-04-18');
        } catch (AccountingValidationException) {
            $blocked = true;
        }
        $this->assertTrue($blocked);

        // Clear PDC on maturity date
        $cleared = $this->chequeUpi->clearOrMatureCheque($this->companyId, $pdc->id, '2026-04-25');
        $this->assertSame('CLEARED', $cleared->status);
        $this->assertNotNull($cleared->clearing_voucher_id);
        $this->assertSame('PAID', $bill->fresh()->status);

        // Simulate Dishonour / Bounce with ₹500 bank charges
        $bounced = $this->chequeUpi->bounceCheque($this->companyId, $pdc->id, '2026-04-26', 'Signature mismatch', Money::toMinor('500'));
        $this->assertSame('BOUNCED', $bounced->status);
        $this->assertSame('REVERSED', $cleared->clearingVoucher->fresh()->status);
        $this->assertSame('POSTED', $bill->fresh()->status);
        $this->assertSame(0, $bill->fresh()->settled_minor);
        $this->assertSame(-Money::toMinor('500'), $this->banks->computeBookBalanceMinor($this->companyId, $bank->account));
    }

    public function test_dynamic_upi_qr_and_payment_settlement(): void
    {
        $bank = $this->banks->registerBankAccount($this->companyId, 'Kotak Business', '7788990011', $this->accounts['1002'], $this->branchId, upiVpa: 'bharatbank@kotak');
        $buyer = $this->parties->createParty($this->companyId, 'CUSTOMER', 'UPI-C1', 'Metro Mart');

        $inv = $this->pipeline->createDocument($this->companyId, $this->branchId, $this->fyId, $buyer->id, 'TAX_INVOICE', '2026-04-10', [[
            'description' => 'Retail Software License',
            'quantity' => 1,
            'unit_price_minor' => Money::toMinor('50000'),
            'gst_rate_bps' => 1800,
        ]], postImmediately: true);

        $upiReq = $this->chequeUpi->createDynamicUpiQr(
            $this->companyId,
            $this->branchId,
            $this->fyId,
            $bank->id,
            Money::toMinor('59000'),
            $buyer->id,
            $inv->id,
            purposeNote: "Invoice {$inv->doc_no}",
        );

        $this->assertStringStartsWith('upi://pay?', $upiReq->upi_uri);
        $this->assertStringContainsString('am=59000.00', $upiReq->upi_uri);
        $this->assertStringContainsString('cu=INR', $upiReq->upi_uri);

        $this->getJson($upiReq->payment_link_url)->assertOk()->assertJsonPath('data.txn_ref', $upiReq->txn_ref);

        $paid = $this->chequeUpi->recordUpiCollection($this->companyId, $upiReq->id, 'UTR6114889900', '2026-04-12');
        $this->assertSame('PAID', $paid->status);
        $this->assertSame('PAID', $inv->fresh()->status);
        $this->assertSame(Money::toMinor('59000'), $this->banks->computeBookBalanceMinor($this->companyId, $bank->account));
    }

    public function test_india_multi_currency_realized_and_unrealized_fx_revaluation(): void
    {
        $seed = $this->fx->seedIndianCurrencyDefaults($this->companyId);
        $this->assertGreaterThanOrEqual(8, count($seed['currencies']));

        $this->fx->upsertFxRate($this->companyId, 'USD', 'INR', '2026-04-01', '83.000000', 'RBI_REF');
        $this->fx->upsertFxRate($this->companyId, 'JPY', 'INR', '2026-04-01', '0.560000', 'RBI_REF');

        // Verify inverse INR->USD calculation & scale-aware JPY conversion (1,000 JPY @ 0.56 = ₹560.00)
        $invRate = $this->fx->getEffectiveRate($this->companyId, 'INR', 'USD', '2026-04-05');
        $this->assertSame('0.012048', $invRate);
        $this->assertSame(Money::toMinor('560'), $this->fx->convertMinorWithRate($this->companyId, 1000, 'JPY', 'INR', '0.560000'));

        $bank = $this->banks->registerBankAccount($this->companyId, 'SBI Export EEFC/INR', '3344556677', $this->accounts['1002'], $this->branchId);
        $usBuyer = $this->parties->createParty($this->companyId, 'CUSTOMER', 'US-EXP1', 'Acme Inc USA', placeOfSupplyState: '96', creditLimitMinor: Money::toMinor('5000000'));

        // Book $1,000 Export Invoice @ 83.00 = ₹83,000.00 base
        $expInv = $this->pipeline->createDocument(
            companyId: $this->companyId,
            branchId: $this->branchId,
            financialYearId: $this->fyId,
            partyId: $usBuyer->id,
            docType: 'EXPORT_INVOICE',
            docDate: '2026-04-05',
            lines: [[
                'description' => 'SaaS Export ($1,000)',
                'hsn_sac' => '9983',
                'quantity' => 1,
                'unit_price_minor' => Money::toMinor('1000'),
                'gst_rate_bps' => 0,
            ]],
            postImmediately: true,
            currency: 'USD',
            exchangeRate: '83.000000',
        );

        // Partial Settlement #1: $400 received @ 85.00 => ₹34,000 vs ₹33,200 = +₹800 Realized FX Gain
        $s1 = $this->fx->settleForeignDocument($this->companyId, $this->branchId, $this->fyId, $expInv->id, $bank->id, Money::toMinor('400'), '2026-04-15', '85.000000');
        $this->assertSame(Money::toMinor('800'), $s1['realized_fx_gain_loss_minor']);

        // Partial Settlement #2: $200 received @ 81.00 => ₹16,200 vs ₹16,600 = -₹400 Realized FX Loss
        $s2 = $this->fx->settleForeignDocument($this->companyId, $this->branchId, $this->fyId, $expInv->id, $bank->id, Money::toMinor('200'), '2026-04-20', '81.000000');
        $this->assertSame(-Money::toMinor('400'), $s2['realized_fx_gain_loss_minor']);

        // Remaining $400 unpaid MTM Revaluation @ closing 86.00 => ₹34,400 vs ₹33,200 = +₹1,200 Unrealized FX Gain
        $reval1 = $this->fx->revalueOpenForeignBalances($this->companyId, $this->branchId, $this->fyId, '2026-04-30', ['USD' => '86.000000']);
        $this->assertSame(1, $reval1['revalued_documents_count']);
        $this->assertSame(Money::toMinor('1200'), $reval1['net_unrealized_gain_loss_minor']);

        // Idempotent re-run at same closing rate must yield 0 delta
        $reval2 = $this->fx->revalueOpenForeignBalances($this->companyId, $this->branchId, $this->fyId, '2026-04-30', ['USD' => '86.000000']);
        $this->assertSame(0, $reval2['revalued_documents_count']);

        $summary = $this->fx->getFxSummaryReport($this->companyId);
        $this->assertSame(Money::toMinor('400'), $summary['realized_fx_gain_loss_minor']); // +800 - 400 = +400
        $this->assertSame(Money::toMinor('1200'), $summary['unrealized_fx_gain_loss_minor']);

        $tb = $this->reports->getTrialBalance($this->companyId, $this->fyId);
        $this->assertTrue($tb['is_balanced']);
    }

    public function test_phase5_http_api_endpoints(): void
    {
        $this->actingAsCompanyMember($this->companyId);

        $this->postJson("/api/v1/companies/{$this->companyId}/currencies/seed-indian")
            ->assertCreated();

        $this->postJson("/api/v1/companies/{$this->companyId}/fx-rates", [
            'from_currency' => 'USD',
            'to_currency' => 'INR',
            'rate_date' => '2026-04-01',
            'rate' => '84.100000',
        ])->assertCreated();

        $bankResp = $this->postJson("/api/v1/companies/{$this->companyId}/bank-accounts", [
            'bank_name' => 'API Test Bank',
            'account_number' => '1122334455',
            'account_id' => $this->accounts['1002'],
            'branch_id' => $this->branchId,
            'upi_vpa' => 'apibank@icici',
        ])->assertCreated();
        $bankId = (int) $bankResp->json('data.id');

        $this->postJson("/api/v1/companies/{$this->companyId}/upi/qr", [
            'branch_id' => $this->branchId,
            'financial_year_id' => $this->fyId,
            'bank_account_id' => $bankId,
            'amount_minor' => Money::toMinor('1500'),
            'purpose_note' => 'API QR Test',
        ])->assertCreated()->assertJsonPath('data.currency', 'INR');

        $this->postJson("/api/v1/companies/{$this->companyId}/bank-accounts/{$bankId}/import", [
            'format' => 'CSV',
            'content' => "Date,Description,Reference,Amount,Type\n2026-04-10,Deposit,REF1,1000.00,CR",
        ])->assertCreated()->assertJsonPath('data.imported_count', 1);

        $this->getJson("/api/v1/companies/{$this->companyId}/bank-accounts/{$bankId}/brs")
            ->assertOk()
            ->assertJsonPath('data.bank_account_id', $bankId);

        $this->getJson("/api/v1/companies/{$this->companyId}/fx/summary")
            ->assertOk()
            ->assertJsonPath('data.base_currency', 'INR');
    }

    /**
     * Build a real OOXML .xlsx binary archive in memory via PHP ZipArchive.
     *
     * @param list<list<string>> $rows
     */
    private function buildMinimalXlsxBinary(array $rows): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'test_xlsx_');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheets><sheet name="Sheet1" sheetId="1" r:id="rId1" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');

        $rowsXml = '';
        foreach ($rows as $rIdx => $cols) {
            $rNum = $rIdx + 1;
            $cellsXml = '';
            foreach ($cols as $cIdx => $val) {
                $colLetter = chr(ord('A') + $cIdx);
                $escaped = htmlspecialchars($val, ENT_XML1);
                $cellsXml .= "<c r=\"{$colLetter}{$rNum}\" t=\"inlineStr\"><is><t>{$escaped}</t></is></c>";
            }
            $rowsXml .= "<row r=\"{$rNum}\">{$cellsXml}</row>";
        }

        $zip->addFromString('xl/worksheets/sheet1.xml', "<?xml version=\"1.0\" encoding=\"UTF-8\"?><worksheet xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\"><sheetData>{$rowsXml}</sheetData></worksheet>");
        $zip->close();

        $bin = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $bin;
    }
}
