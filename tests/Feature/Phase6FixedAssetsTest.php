<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Accounting\Services\FinancialReportService;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Assets\Services\DepreciationService;
use App\Domains\Assets\Services\FixedAssetService;
use App\Domains\Organization\Services\OrganizationService;
use App\Domains\Parties\Services\CommercialPipelineService;
use App\Domains\Parties\Services\PartyService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase6FixedAssetsTest extends TestCase
{
    use RefreshDatabase;

    private OrganizationService $org;

    private LedgerService $ledger;

    private PartyService $parties;

    private CommercialPipelineService $pipeline;

    private FixedAssetService $fa;

    private DepreciationService $dep;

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
        $this->fa = app(FixedAssetService::class);
        $this->dep = app(DepreciationService::class);
        $this->reports = app(FinancialReportService::class);

        $boot = $this->org->createCompany(
            code: 'FACORP',
            name: 'Apex Manufacturing India Pvt Ltd',
            stateCode: '27',
            hoGstin: '27AABCF1234L1Z9',
            actor: 'founder',
        );
        $this->companyId = $boot['company']->id;
        $this->branchId = $boot['branch']->id;
        $this->fyId = $boot['financial_year']->id;
        $this->accounts = $boot['accounts'];
    }

    public function test_standard_categories_and_purchase_bill_capitalization(): void
    {
        $cats = $this->fa->seedStandardCategories($this->companyId);
        $this->assertCount(6, $cats);
        $compCat = collect($cats)->firstWhere('code', 'COMP_SW');

        $vendor = $this->parties->createParty($this->companyId, 'VENDOR', 'DELL-V1', 'Dell India Pvt Ltd', gstin: '27AAACD1111A1Z1');
        $bill = $this->pipeline->createDocument($this->companyId, $this->branchId, $this->fyId, $vendor->id, 'PURCHASE_BILL', '2026-04-05', [[
            'description' => 'PowerEdge R750 Rack Server',
            'hsn_sac' => '8471',
            'quantity' => 1,
            'unit_price_minor' => Money::toMinor('100000'),
            'gst_rate_bps' => 1800,
        ]], postImmediately: true);

        $asset = $this->fa->capitalizeFromPurchaseBill(
            $this->companyId,
            $this->fyId,
            $bill->id,
            $compCat->id,
            'FA-CAP-01',
            'PowerEdge Rack Server',
            putToUseDate: '2026-04-06',
        );

        $this->assertSame('PURCHASE_BILL', $asset->source_type);
        $this->assertSame($bill->id, $asset->source_document_id);
        $this->assertSame(Money::toMinor('100000'), $asset->gross_cost_minor);
        $this->assertSame(Money::toMinor('5000'), $asset->salvage_value_minor); // 5% residual
        $this->assertNotNull($asset->capitalization_voucher_id);

        $bs = $this->reports->getBalanceSheet($this->companyId, $this->fyId);
        $this->assertTrue($bs['is_balanced']);
        $grossBlockLine = collect($bs['assets'])->firstWhere('code', '1501');
        $this->assertSame(Money::toMinor('100000'), $grossBlockLine['amount_minor']);
    }

    public function test_slm_and_wdv_books_depreciation_with_cost_centre_and_duplicate_guard(): void
    {
        $cats = $this->fa->seedStandardCategories($this->companyId);
        $compCat = collect($cats)->firstWhere('code', 'COMP_SW'); // SLM 36m 5% residual
        $vehCat = collect($cats)->firstWhere('code', 'VEHICLES');

        $cc = $this->ledger->createCostCentre($this->companyId, 'HO-IT', 'HQ IT Department', branchId: $this->branchId);

        // SLM: Cost ₹1,00,000, Salvage ₹5,000, 3 yrs => Annual = ₹95,000 / 3 = ₹31,666.67 (3166667 paise)
        $slmAsset = $this->fa->registerAsset(
            $this->companyId,
            $this->branchId,
            $compCat->id,
            'FA-SLM-01',
            'SLM Workstation',
            Money::toMinor('100000'),
            '2026-04-01',
            '2026-04-01',
            costCentreId: $cc->id,
            postCapitalizationVoucher: true,
            financialYearId: $this->fyId,
            creditAccountId: $this->accounts['3001'],
        );

        // WDV: Cost ₹2,00,000 @ explicit 20% WDV => Annual = ₹40,000 (4000000 paise)
        $wdvAsset = $this->fa->registerAsset(
            $this->companyId,
            $this->branchId,
            $vehCat->id,
            'FA-WDV-01',
            'Service Van',
            Money::toMinor('200000'),
            '2026-04-01',
            '2026-04-01',
            bookMethod: 'WDV',
            bookRateBps: 2000,
            postCapitalizationVoucher: true,
            financialYearId: $this->fyId,
            creditAccountId: $this->accounts['3001'],
        );

        $run = $this->dep->runBooksDepreciationSchedule($this->companyId, $this->fyId, '2026-04-01', '2027-03-31', postJournal: true);
        $this->assertSame(2, $run['assets_depreciated_count']);
        $this->assertSame(3166667 + 4000000, $run['total_depreciation_minor']);
        $this->assertNotNull($run['voucher_id']);

        $this->assertSame(Money::toMinor('100000') - 3166667, $slmAsset->fresh()->net_book_value_minor);
        $this->assertSame(Money::toMinor('160000'), $wdvAsset->fresh()->net_book_value_minor);

        // Duplicate run for exact same period skips cleanly
        $dup = $this->dep->runBooksDepreciationSchedule($this->companyId, $this->fyId, '2026-04-01', '2027-03-31', postJournal: true);
        $this->assertSame(0, $dup['assets_depreciated_count']);

        // Balance sheet nets 1501 Gross Block minus 1509 Accum Dep cleanly
        $bs = $this->reports->getBalanceSheet($this->companyId, $this->fyId);
        $this->assertTrue($bs['is_balanced']);
        $accumLine = collect($bs['assets'])->firstWhere('code', '1509');
        $this->assertSame(-(3166667 + 4000000), $accumLine['amount_minor']);
    }

    public function test_income_tax_act_block_wdv_and_180_day_half_rate_rule(): void
    {
        $cats = $this->fa->seedStandardCategories($this->companyId);
        $compCat = collect($cats)->firstWhere('code', 'COMP_SW'); // 40% IT Act WDV

        // Put to use Apr 1 (>=180 days) => full 40% = ₹40,000
        $fullAsset = $this->fa->registerAsset($this->companyId, $this->branchId, $compCat->id, 'IT-FULL', 'Server Full Year', Money::toMinor('100000'), '2026-04-01', '2026-04-01');
        // Put to use Nov 1 (<180 days in FY ending Mar 31) => half-rate 20% = ₹20,000
        $halfAsset = $this->fa->registerAsset($this->companyId, $this->branchId, $compCat->id, 'IT-HALF', 'Laptop Nov Addition', Money::toMinor('100000'), '2026-11-01', '2026-11-01');

        $itSched = $this->dep->runIncomeTaxDepreciationSchedule($this->companyId, $this->fyId);
        $this->assertSame(Money::toMinor('60000'), $itSched['total_it_act_depreciation_minor']);
        $this->assertCount(1, $itSched['blocks']);
        $this->assertSame(Money::toMinor('100000'), $itSched['blocks'][0]['half_rate_additions_minor']);
        $this->assertSame(Money::toMinor('140000'), $itSched['blocks'][0]['closing_wdv_minor']);

        $eHalf = collect($itSched['entries'])->firstWhere('asset_id', $halfAsset->id);
        $eFull = collect($itSched['entries'])->firstWhere('asset_id', $fullAsset->id);
        $this->assertTrue($eHalf->is_half_rate_applied);
        $this->assertFalse($eFull->is_half_rate_applied);
    }

    public function test_asset_transfer_impairment_and_disposal_gain_loss(): void
    {
        $cats = $this->fa->seedStandardCategories($this->companyId);
        $machCat = collect($cats)->firstWhere('code', 'PLANT_MACH');

        $b2 = $this->org->createBranch($this->companyId, 'PUNE', 'Pune Plant', '27');

        // Asset 1: Cost ₹1,00,000, impaired to ₹80,000 (₹20k loss), then sold for ₹90,000 (+₹10k Gain!)
        $a1 = $this->fa->registerAsset(
            $this->companyId,
            $this->branchId,
            $machCat->id,
            'FA-SALE-1',
            'CNC Lathe #1',
            Money::toMinor('100000'),
            '2026-04-01',
            '2026-04-01',
            postCapitalizationVoucher: true,
            financialYearId: $this->fyId,
            creditAccountId: $this->accounts['3001'],
        );

        $transferred = $this->fa->transferAsset($this->companyId, $a1->id, '2026-05-01', $b2->id, toLocation: 'Pune Bay 3');
        $this->assertSame($b2->id, $transferred->branch_id);

        $impaired = $this->fa->impairAsset($this->companyId, $this->fyId, $a1->id, '2026-05-15', Money::toMinor('80000'));
        $this->assertSame(Money::toMinor('20000'), $impaired['impairment_minor']);
        $this->assertSame(Money::toMinor('80000'), $impaired['asset']->net_book_value_minor);

        $disposed = $this->fa->disposeAsset($this->companyId, $this->fyId, $a1->id, '2026-06-01', Money::toMinor('90000'), $this->accounts['1002']);
        $this->assertSame(Money::toMinor('10000'), $disposed['gain_loss_minor']);
        $this->assertSame('DISPOSED', $disposed['asset']->status);
        $this->assertSame(0, $disposed['asset']->net_book_value_minor);

        // Balance Sheet: 1501 & 1509 completely cleared to 0 and BS balances cleanly
        $bs = $this->reports->getBalanceSheet($this->companyId, $this->fyId);
        $this->assertTrue($bs['is_balanced']);
        $this->assertNull(collect($bs['assets'])->firstWhere('code', '1501'));
        $this->assertNull(collect($bs['assets'])->firstWhere('code', '1509'));
    }

    public function test_phase6_http_api_endpoints(): void
    {
        $this->actingAsCompanyMember($this->companyId);

        $seedRes = $this->postJson("/api/v1/companies/{$this->companyId}/fixed-assets/seed-categories")
            ->assertCreated();
        $catId = (int) $seedRes->json('data.0.id');

        $assetRes = $this->postJson("/api/v1/companies/{$this->companyId}/fixed-assets", [
            'branch_id' => $this->branchId,
            'category_id' => $catId,
            'asset_code' => 'API-FA-01',
            'name' => 'API Mac Studio',
            'gross_cost_minor' => Money::toMinor('240000'),
            'purchase_date' => '2026-04-01',
            'put_to_use_date' => '2026-04-01',
            'post_capitalization_voucher' => true,
            'financial_year_id' => $this->fyId,
            'credit_account_id' => $this->accounts['3001'],
        ])->assertCreated();
        $assetId = (int) $assetRes->json('data.id');

        $this->postJson("/api/v1/companies/{$this->companyId}/fixed-assets/depreciation/books", [
            'financial_year_id' => $this->fyId,
            'period_start' => '2026-04-01',
            'period_end' => '2026-04-30',
        ])->assertCreated()->assertJsonPath('data.assets_depreciated_count', 1);

        $this->postJson("/api/v1/companies/{$this->companyId}/fixed-assets/depreciation/income-tax", [
            'financial_year_id' => $this->fyId,
        ])->assertCreated()->assertJsonPath('data.blocks.0.rate_pct', 40);

        $this->getJson("/api/v1/companies/{$this->companyId}/fixed-assets?financial_year_id={$this->fyId}")
            ->assertOk()
            ->assertJsonPath('data.summary.active_assets_count', 1);

        $this->postJson("/api/v1/companies/{$this->companyId}/fixed-assets/{$assetId}/dispose", [
            'financial_year_id' => $this->fyId,
            'disposal_date' => '2026-05-05',
            'proceeds_minor' => Money::toMinor('200000'),
            'proceeds_account_id' => $this->accounts['1002'],
        ])->assertCreated()->assertJsonPath('data.asset.status', 'DISPOSED');
    }
}
