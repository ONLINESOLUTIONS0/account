<?php

declare(strict_types=1);

namespace App\Domains\Assets\Services;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Models\AccountGroup;
use App\Domains\Accounting\Models\CostCentre;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Assets\Models\FixedAsset;
use App\Domains\Assets\Models\FixedAssetCategory;
use App\Domains\Assets\Models\FixedAssetMovement;
use App\Domains\Governance\Services\AuditLogService;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Company;
use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Parties\Models\CommercialDocumentLine;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Manages Fixed Asset Categories, Capitalization (manual & from Purchase Bills),
 * Inter-Branch/Cost-Centre Transfers, Impairment Write-downs, and Disposal Gain/Loss GL posting.
 */
final class FixedAssetService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly AuditLogService $auditLog,
    ) {}

    /**
     * @return array{gross_block_id: int, accum_dep_id: int, dep_expense_id: int, loss_id: int, gain_id: int}
     */
    public function ensureFixedAssetAccounts(int $companyId): array
    {
        $company = Company::query()->findOrFail($companyId);
        $faGroup = AccountGroup::query()->where('company_id', $companyId)->where('code', 'FIXED_ASSETS')->firstOrFail();
        $expGroup = AccountGroup::query()->where('company_id', $companyId)->where('code', 'INDIRECT_EXP')->firstOrFail();
        $incGroup = AccountGroup::query()->where('company_id', $companyId)->where('code', 'INDIRECT_INC')->firstOrFail();

        $mk = static function (string $code, string $name, int $groupId, string $normal, string $subtype) use ($companyId, $company): int {
            $acc = Account::query()->firstOrCreate(
                ['company_id' => $companyId, 'code' => $code],
                [
                    'group_id' => $groupId,
                    'name' => $name,
                    'normal_balance' => $normal,
                    'account_subtype' => $subtype,
                    'opening_balance_minor' => 0,
                    'opening_balance_type' => $normal,
                    'currency' => $company->base_currency,
                    'is_system' => true,
                    'is_active' => true,
                ]
            );

            return $acc->id;
        };

        return [
            'gross_block_id' => $mk('1501', 'Fixed Assets - Gross Block', $faGroup->id, 'DR', 'FIXED_ASSET'),
            'accum_dep_id' => $mk('1509', 'Accumulated Depreciation', $faGroup->id, 'CR', 'ACCUMULATED_DEPRECIATION'),
            'dep_expense_id' => $mk('5205', 'Depreciation & Amortization Expense', $expGroup->id, 'DR', 'DEPRECIATION_EXPENSE'),
            'loss_id' => $mk('5206', 'Loss on Sale / Impairment of Assets', $expGroup->id, 'DR', 'ASSET_LOSS'),
            'gain_id' => $mk('4103', 'Gain on Sale of Fixed Assets', $incGroup->id, 'CR', 'ASSET_GAIN'),
        ];
    }

    /**
     * @return list<FixedAssetCategory>
     */
    public function seedStandardCategories(int $companyId): array
    {
        $accs = $this->ensureFixedAssetAccounts($companyId);

        $defs = [
            ['COMP_SW', 'Computers & Data Processing', 'SLM', 36, 500, null, 'Computers & Software (40%)', 4000],
            ['PLANT_MACH', 'Plant & Machinery', 'SLM', 180, 500, null, 'Plant & Machinery (15%)', 1500],
            ['FURN_FIX', 'Furniture & Fixtures', 'SLM', 120, 500, null, 'Furniture & Fittings (10%)', 1000],
            ['OFFICE_EQ', 'Office Equipment', 'SLM', 60, 500, null, 'Plant & Machinery (15%)', 1500],
            ['VEHICLES', 'Motor Vehicles', 'WDV', 96, 500, 3123, 'Motor Vehicles (15%)', 1500],
            ['BUILDINGS', 'Buildings & Civil Works', 'SLM', 360, 500, null, 'Buildings (10%)', 1000],
        ];

        $saved = [];
        foreach ($defs as [$code, $name, $method, $months, $resBps, $bookRateBps, $blockName, $itRateBps]) {
            $saved[] = FixedAssetCategory::query()->firstOrCreate(
                ['company_id' => $companyId, 'code' => $code],
                [
                    'name' => $name,
                    'asset_account_id' => $accs['gross_block_id'],
                    'accum_dep_account_id' => $accs['accum_dep_id'],
                    'dep_expense_account_id' => $accs['dep_expense_id'],
                    'default_book_method' => $method,
                    'default_book_useful_life_months' => $months,
                    'default_residual_pct_bps' => $resBps,
                    'default_book_rate_bps' => $bookRateBps,
                    'it_act_block_name' => $blockName,
                    'default_it_act_rate_bps' => $itRateBps,
                    'is_active' => true,
                ]
            );
        }

        return $saved;
    }

    public function createCategory(int $companyId, array $data): FixedAssetCategory
    {
        $accs = $this->ensureFixedAssetAccounts($companyId);

        return FixedAssetCategory::query()->create([
            'company_id' => $companyId,
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'asset_account_id' => (int) ($data['asset_account_id'] ?? $accs['gross_block_id']),
            'accum_dep_account_id' => (int) ($data['accum_dep_account_id'] ?? $accs['accum_dep_id']),
            'dep_expense_account_id' => (int) ($data['dep_expense_account_id'] ?? $accs['dep_expense_id']),
            'default_book_method' => strtoupper((string) ($data['default_book_method'] ?? 'SLM')),
            'default_book_useful_life_months' => (int) ($data['default_book_useful_life_months'] ?? 60),
            'default_residual_pct_bps' => (int) ($data['default_residual_pct_bps'] ?? 500),
            'default_book_rate_bps' => isset($data['default_book_rate_bps']) ? (int) $data['default_book_rate_bps'] : null,
            'it_act_block_name' => $data['it_act_block_name'] ?? 'Plant & Machinery (15%)',
            'default_it_act_rate_bps' => (int) ($data['default_it_act_rate_bps'] ?? 1500),
            'is_active' => true,
        ]);
    }

    public function registerAsset(
        int $companyId,
        int $branchId,
        int $categoryId,
        string $assetCode,
        string $name,
        int $grossCostMinor,
        string $purchaseDate,
        string $putToUseDate,
        ?int $salvageValueMinor = null,
        ?string $bookMethod = null,
        ?int $usefulLifeMonths = null,
        ?int $bookRateBps = null,
        ?int $itActRateBps = null,
        ?int $costCentreId = null,
        ?string $locationName = null,
        ?string $serialOrTagNo = null,
        string $sourceType = 'MANUAL',
        bool $postCapitalizationVoucher = false,
        ?int $financialYearId = null,
        ?int $creditAccountId = null,
        ?int $sourceDocumentId = null,
        ?int $vendorPartyId = null,
        ?string $notes = null,
        string $actor = 'system',
    ): FixedAsset {
        if ($grossCostMinor <= 0) {
            throw new AccountingValidationException('Asset gross_cost_minor must be > 0.');
        }
        if ($putToUseDate < $purchaseDate) {
            throw new AccountingValidationException('put_to_use_date cannot precede purchase_date.');
        }

        return DB::transaction(function () use (
            $companyId, $branchId, $categoryId, $assetCode, $name, $grossCostMinor,
            $purchaseDate, $putToUseDate, $salvageValueMinor, $bookMethod, $usefulLifeMonths,
            $bookRateBps, $itActRateBps, $costCentreId, $locationName, $serialOrTagNo,
            $sourceType, $postCapitalizationVoucher, $financialYearId, $creditAccountId,
            $sourceDocumentId, $vendorPartyId, $notes, $actor
        ): FixedAsset {
            Branch::query()->where('company_id', $companyId)->findOrFail($branchId);
            $category = FixedAssetCategory::query()->where('company_id', $companyId)->findOrFail($categoryId);
            if ($costCentreId !== null) {
                CostCentre::query()->where('company_id', $companyId)->findOrFail($costCentreId);
            }

            $salvage = $salvageValueMinor ?? $this->roundHalfUpInt(
                bcdiv(bcmul((string) $grossCostMinor, (string) $category->default_residual_pct_bps, 6), '10000', 6)
            );
            if ($salvage < 0 || $salvage >= $grossCostMinor) {
                throw new AccountingValidationException('salvage_value_minor must be >= 0 and < gross_cost_minor.');
            }

            $method = strtoupper($bookMethod ?? $category->default_book_method);
            if (! in_array($method, ['SLM', 'WDV'], true)) {
                throw new AccountingValidationException("Unsupported depreciation method: {$method}");
            }

            $capVoucherId = null;
            if ($postCapitalizationVoucher) {
                if ($financialYearId === null || $creditAccountId === null) {
                    throw new AccountingValidationException('financial_year_id and credit_account_id are required to post capitalization voucher.');
                }
                Account::query()->where('company_id', $companyId)->findOrFail($creditAccountId);
                $voucher = $this->ledger->createVoucher(
                    companyId: $companyId,
                    branchId: $branchId,
                    financialYearId: $financialYearId,
                    voucherType: 'JOURNAL',
                    voucherDate: $purchaseDate,
                    lines: [
                        new VoucherLineData($category->asset_account_id, 'DR', $grossCostMinor, $costCentreId, lineNarration: "Capitalize asset {$assetCode} - {$name}"),
                        new VoucherLineData($creditAccountId, 'CR', $grossCostMinor, $costCentreId, lineNarration: "Capitalize asset {$assetCode} - {$name}"),
                    ],
                    narration: "Fixed Asset Capitalization: {$assetCode} ({$name})",
                    referenceNo: $assetCode,
                    postImmediately: true,
                    actor: $actor,
                );
                $capVoucherId = $voucher->id;
            }

            $asset = FixedAsset::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'category_id' => $category->id,
                'cost_centre_id' => $costCentreId,
                'asset_code' => strtoupper(trim($assetCode)),
                'name' => trim($name),
                'serial_or_tag_no' => $serialOrTagNo ? trim($serialOrTagNo) : null,
                'location_name' => $locationName ? trim($locationName) : null,
                'source_type' => strtoupper(trim($sourceType)),
                'source_document_id' => $sourceDocumentId,
                'vendor_party_id' => $vendorPartyId,
                'capitalization_voucher_id' => $capVoucherId,
                'purchase_date' => $purchaseDate,
                'put_to_use_date' => $putToUseDate,
                'gross_cost_minor' => $grossCostMinor,
                'salvage_value_minor' => $salvage,
                'accumulated_dep_book_minor' => 0,
                'impairment_loss_minor' => 0,
                'net_book_value_minor' => $grossCostMinor,
                'it_act_opening_wdv_minor' => $grossCostMinor,
                'it_act_accumulated_dep_minor' => 0,
                'book_method' => $method,
                'useful_life_months' => $usefulLifeMonths ?? $category->default_book_useful_life_months,
                'book_rate_bps' => $bookRateBps ?? $category->default_book_rate_bps,
                'it_act_block_name' => $category->it_act_block_name,
                'it_act_rate_bps' => $itActRateBps ?? $category->default_it_act_rate_bps,
                'status' => 'ACTIVE',
                'notes' => $notes,
            ]);

            FixedAssetMovement::query()->create([
                'company_id' => $companyId,
                'asset_id' => $asset->id,
                'movement_type' => 'CAPITALIZATION',
                'movement_date' => $purchaseDate,
                'to_branch_id' => $branchId,
                'to_cost_centre_id' => $costCentreId,
                'to_location' => $asset->location_name,
                'amount_minor' => $grossCostMinor,
                'voucher_id' => $capVoucherId,
                'remarks' => "Capitalized ({$sourceType})",
                'actor' => $actor,
            ]);

            $this->auditLog->append($companyId, 'FIXED_ASSET', $asset->id, 'CAPITALIZE', $actor, after: $asset->toArray());

            return $asset->fresh(['category', 'branch']);
        });
    }

    /**
     * Capitalize a posted Purchase Bill (or specific line) into the Fixed Asset Register,
     * reclassifying expense/purchase account to Fixed Assets Gross Block (1501).
     */
    public function capitalizeFromPurchaseBill(
        int $companyId,
        int $financialYearId,
        int $documentId,
        int $categoryId,
        string $assetCode,
        string $assetName,
        ?string $putToUseDate = null,
        ?int $documentLineId = null,
        ?int $costCentreId = null,
        ?string $locationName = null,
        ?string $serialOrTagNo = null,
        ?int $salvageValueMinor = null,
        string $actor = 'system',
    ): FixedAsset {
        return DB::transaction(function () use (
            $companyId, $financialYearId, $documentId, $categoryId, $assetCode, $assetName,
            $putToUseDate, $documentLineId, $costCentreId, $locationName, $serialOrTagNo, $salvageValueMinor, $actor
        ): FixedAsset {
            $company = Company::query()->findOrFail($companyId);
            $doc = CommercialDocument::query()
                ->where('company_id', $companyId)
                ->with('lines')
                ->lockForUpdate()
                ->findOrFail($documentId);

            if ($doc->doc_type !== 'PURCHASE_BILL' || ! in_array($doc->status, ['POSTED', 'PARTIALLY_PAID', 'PAID'], true)) {
                throw new AccountingValidationException("Document {$doc->doc_no} must be a posted PURCHASE_BILL to capitalize.");
            }

            /** @var CommercialDocumentLine $targetLine */
            $targetLine = $documentLineId !== null
                ? $doc->lines->firstWhere('id', $documentLineId) ?? throw new AccountingValidationException("Line #{$documentLineId} not found on {$doc->doc_no}.")
                : $doc->lines->first();

            $grossBase = $doc->currency === $company->base_currency
                ? (int) $targetLine->taxable_minor
                : Money::convertToBaseMinor((int) $targetLine->taxable_minor, (string) $doc->exchange_rate);

            $purchaseDate = $doc->doc_date->format('Y-m-d');

            return $this->registerAsset(
                companyId: $companyId,
                branchId: $doc->branch_id,
                categoryId: $categoryId,
                assetCode: $assetCode,
                name: $assetName,
                grossCostMinor: $grossBase,
                purchaseDate: $purchaseDate,
                putToUseDate: $putToUseDate ?? $purchaseDate,
                salvageValueMinor: $salvageValueMinor,
                costCentreId: $costCentreId ?? $targetLine->cost_centre_id,
                locationName: $locationName,
                serialOrTagNo: $serialOrTagNo,
                sourceType: 'PURCHASE_BILL',
                postCapitalizationVoucher: true,
                financialYearId: $financialYearId,
                creditAccountId: $targetLine->account_id,
                sourceDocumentId: $doc->id,
                vendorPartyId: $doc->party_id,
                notes: "Capitalized from {$doc->doc_no}",
                actor: $actor,
            );
        });
    }

    public function transferAsset(
        int $companyId,
        int $assetId,
        string $movementDate,
        int $toBranchId,
        ?int $toCostCentreId = null,
        ?string $toLocation = null,
        string $remarks = '',
        string $actor = 'system',
    ): FixedAsset {
        return DB::transaction(function () use ($companyId, $assetId, $movementDate, $toBranchId, $toCostCentreId, $toLocation, $remarks, $actor): FixedAsset {
            $asset = FixedAsset::query()->where('company_id', $companyId)->lockForUpdate()->findOrFail($assetId);
            if (in_array($asset->status, ['DISPOSED', 'WRITTEN_OFF'], true)) {
                throw new AccountingValidationException("Cannot transfer {$asset->status} asset {$asset->asset_code}.");
            }
            Branch::query()->where('company_id', $companyId)->findOrFail($toBranchId);
            if ($toCostCentreId !== null) {
                CostCentre::query()->where('company_id', $companyId)->findOrFail($toCostCentreId);
            }

            $before = $asset->toArray();
            $fromBranch = $asset->branch_id;
            $fromCc = $asset->cost_centre_id;
            $fromLoc = $asset->location_name;

            $asset->branch_id = $toBranchId;
            $asset->cost_centre_id = $toCostCentreId;
            $asset->location_name = $toLocation ? trim($toLocation) : $asset->location_name;
            $asset->save();

            FixedAssetMovement::query()->create([
                'company_id' => $companyId,
                'asset_id' => $asset->id,
                'movement_type' => 'TRANSFER',
                'movement_date' => $movementDate,
                'from_branch_id' => $fromBranch,
                'to_branch_id' => $toBranchId,
                'from_cost_centre_id' => $fromCc,
                'to_cost_centre_id' => $toCostCentreId,
                'from_location' => $fromLoc,
                'to_location' => $asset->location_name,
                'amount_minor' => $asset->net_book_value_minor,
                'remarks' => trim($remarks) ?: 'Branch / Location transfer',
                'actor' => $actor,
            ]);

            $this->auditLog->append($companyId, 'FIXED_ASSET', $asset->id, 'TRANSFER', $actor, $before, $asset->toArray());

            return $asset->fresh(['category', 'branch', 'costCentre']);
        });
    }

    public function impairAsset(
        int $companyId,
        int $financialYearId,
        int $assetId,
        string $impairmentDate,
        int $recoverableAmountMinor,
        string $reason = 'Impairment loss per AS-28 / Ind AS 36',
        string $actor = 'system',
    ): array {
        if ($recoverableAmountMinor < 0) {
            throw new AccountingValidationException('recoverable_amount_minor must be >= 0.');
        }

        return DB::transaction(function () use ($companyId, $financialYearId, $assetId, $impairmentDate, $recoverableAmountMinor, $reason, $actor): array {
            $asset = FixedAsset::query()->where('company_id', $companyId)->with('category')->lockForUpdate()->findOrFail($assetId);
            if (in_array($asset->status, ['DISPOSED', 'WRITTEN_OFF'], true)) {
                throw new AccountingValidationException("Asset {$asset->asset_code} is {$asset->status}.");
            }
            if ($recoverableAmountMinor >= $asset->net_book_value_minor) {
                throw new AccountingValidationException('Recoverable amount is >= current NBV; no impairment required.');
            }

            $impairmentMinor = $asset->net_book_value_minor - $recoverableAmountMinor;
            $accs = $this->ensureFixedAssetAccounts($companyId);

            $voucher = $this->ledger->createVoucher(
                companyId: $companyId,
                branchId: $asset->branch_id,
                financialYearId: $financialYearId,
                voucherType: 'JOURNAL',
                voucherDate: $impairmentDate,
                lines: [
                    new VoucherLineData($accs['loss_id'], 'DR', $impairmentMinor, $asset->cost_centre_id, lineNarration: "Impairment {$asset->asset_code}: {$reason}"),
                    new VoucherLineData($asset->category->accum_dep_account_id, 'CR', $impairmentMinor, $asset->cost_centre_id, lineNarration: "Impairment allowance {$asset->asset_code}"),
                ],
                narration: "Asset Impairment {$asset->asset_code} ({$asset->name}): {$reason}",
                referenceNo: $asset->asset_code,
                postImmediately: true,
                actor: $actor,
            );

            $asset->impairment_loss_minor += $impairmentMinor;
            $asset->net_book_value_minor = $recoverableAmountMinor;
            if ($asset->net_book_value_minor <= $asset->salvage_value_minor) {
                $asset->status = 'FULLY_DEPRECIATED';
            }
            $asset->save();

            FixedAssetMovement::query()->create([
                'company_id' => $companyId,
                'asset_id' => $asset->id,
                'movement_type' => 'IMPAIRMENT',
                'movement_date' => $impairmentDate,
                'amount_minor' => $impairmentMinor,
                'gain_loss_minor' => -$impairmentMinor,
                'voucher_id' => $voucher->id,
                'remarks' => $reason,
                'actor' => $actor,
            ]);

            return ['asset' => $asset->fresh(), 'impairment_minor' => $impairmentMinor, 'voucher' => $voucher];
        });
    }

    /**
     * Dispose / Sell / Write-Off a fixed asset and post full Gross Block reversal,
     * Accumulated Depreciation reversal, Sale Proceeds, and Profit/Loss on Disposal.
     */
    public function disposeAsset(
        int $companyId,
        int $financialYearId,
        int $assetId,
        string $disposalDate,
        int $proceedsMinor,
        int $proceedsAccountId,
        string $remarks = 'Fixed asset disposal / retirement',
        string $actor = 'system',
    ): array {
        if ($proceedsMinor < 0) {
            throw new AccountingValidationException('disposal proceeds_minor cannot be negative.');
        }

        return DB::transaction(function () use ($companyId, $financialYearId, $assetId, $disposalDate, $proceedsMinor, $proceedsAccountId, $remarks, $actor): array {
            $asset = FixedAsset::query()->where('company_id', $companyId)->with('category')->lockForUpdate()->findOrFail($assetId);
            if (in_array($asset->status, ['DISPOSED', 'WRITTEN_OFF'], true)) {
                throw new AccountingValidationException("Asset {$asset->asset_code} is already {$asset->status}.");
            }

            $accs = $this->ensureFixedAssetAccounts($companyId);
            $nbv = $asset->net_book_value_minor;
            $totalAccum = $asset->accumulated_dep_book_minor + $asset->impairment_loss_minor;
            $gainLoss = $proceedsMinor - $nbv;

            $lines = [];
            if ($proceedsMinor > 0) {
                Account::query()->where('company_id', $companyId)->findOrFail($proceedsAccountId);
                $lines[] = new VoucherLineData($proceedsAccountId, 'DR', $proceedsMinor, $asset->cost_centre_id, lineNarration: "Sale proceeds {$asset->asset_code}");
            }
            if ($totalAccum > 0) {
                $lines[] = new VoucherLineData($asset->category->accum_dep_account_id, 'DR', $totalAccum, $asset->cost_centre_id, lineNarration: "Clear accum dep/impairment {$asset->asset_code}");
            }
            if ($gainLoss < 0) {
                $lines[] = new VoucherLineData($accs['loss_id'], 'DR', abs($gainLoss), $asset->cost_centre_id, lineNarration: "Loss on disposal {$asset->asset_code}");
            }
            $lines[] = new VoucherLineData($asset->category->asset_account_id, 'CR', $asset->gross_cost_minor, $asset->cost_centre_id, lineNarration: "Derecognize gross cost {$asset->asset_code}");
            if ($gainLoss > 0) {
                $lines[] = new VoucherLineData($accs['gain_id'], 'CR', $gainLoss, $asset->cost_centre_id, lineNarration: "Gain on disposal {$asset->asset_code}");
            }

            $voucher = $this->ledger->createVoucher(
                companyId: $companyId,
                branchId: $asset->branch_id,
                financialYearId: $financialYearId,
                voucherType: 'JOURNAL',
                voucherDate: $disposalDate,
                lines: $lines,
                narration: "Fixed Asset Disposal {$asset->asset_code} ({$asset->name}) - {$remarks}",
                referenceNo: $asset->asset_code,
                postImmediately: true,
                actor: $actor,
            );

            $status = $proceedsMinor > 0 ? 'DISPOSED' : 'WRITTEN_OFF';
            $asset->status = $status;
            $asset->disposal_date = $disposalDate;
            $asset->disposal_proceeds_minor = $proceedsMinor;
            $asset->disposal_gain_loss_minor = $gainLoss;
            $asset->disposal_voucher_id = $voucher->id;
            $asset->net_book_value_minor = 0;
            $asset->save();

            FixedAssetMovement::query()->create([
                'company_id' => $companyId,
                'asset_id' => $asset->id,
                'movement_type' => $proceedsMinor > 0 ? 'DISPOSAL' : 'WRITE_OFF',
                'movement_date' => $disposalDate,
                'from_branch_id' => $asset->branch_id,
                'amount_minor' => $proceedsMinor,
                'gain_loss_minor' => $gainLoss,
                'voucher_id' => $voucher->id,
                'remarks' => $remarks,
                'actor' => $actor,
            ]);

            $this->auditLog->append($companyId, 'FIXED_ASSET', $asset->id, $status, $actor, after: [
                'proceeds_minor' => $proceedsMinor,
                'gain_loss_minor' => $gainLoss,
                'voucher_id' => $voucher->id,
            ]);

            return [
                'asset' => $asset->fresh(),
                'proceeds_minor' => $proceedsMinor,
                'nbv_at_disposal_minor' => $nbv,
                'gain_loss_minor' => $gainLoss,
                'voucher' => $voucher,
            ];
        });
    }

    private function roundHalfUpInt(string $decimalString): int
    {
        $negative = str_starts_with($decimalString, '-');
        $absValue = ltrim($decimalString, '+-');
        if (! str_contains($absValue, '.')) {
            return $negative ? -(int) $absValue : (int) $absValue;
        }
        [$whole, $frac] = explode('.', $absValue, 2);
        $roundedAbs = $whole === '' ? '0' : $whole;
        if (isset($frac[0]) && (int) $frac[0] >= 5) {
            $roundedAbs = bcadd($roundedAbs, '1', 0);
        }
        $res = (int) $roundedAbs;

        return $negative ? -$res : $res;
    }
}
