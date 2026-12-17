<?php

declare(strict_types=1);

namespace App\Domains\Taxation\Services;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Organization\Models\FinancialYear;
use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Parties\Models\Party;
use App\Domains\Taxation\Models\TdsChallan;
use App\Domains\Taxation\Models\TdsEntry;
use App\Domains\Taxation\Models\TdsLowerCertificate;
use App\Domains\Taxation\Models\TdsSection;
use Illuminate\Support\Facades\DB;

/**
 * Handles TDS/TCS deductions, Section 206AA missing-PAN 20% rate, lower deduction certificates,
 * ITNS 281 Challan payment, Form 26Q/27Q quarterly summaries, and Tax Audit Form 3CD Clause 44.
 */
final class TdsTcsService
{
    public function __construct(
        private readonly LedgerService $ledger,
    ) {}

    public function seedStandardSections(int $companyId): void
    {
        $defs = [
            ['TDS', '194C', 'Payment to Contractors', 100, 200, 3000000, 10000000],
            ['TDS', '194J', 'Professional / Technical Fees', 1000, 1000, 3000000, 3000000],
            ['TDS', '194H', 'Commission or Brokerage', 200, 200, 1500000, 1500000],
            ['TDS', '194I_A', 'Rent - Plant & Machinery', 200, 200, 24000000, 24000000],
            ['TDS', '194I_B', 'Rent - Land / Building / Furniture', 1000, 1000, 24000000, 24000000],
            ['TDS', '194Q', 'Purchase of Goods > ₹50 Lakh', 10, 10, 500000000, 500000000],
            ['TCS', '206C_1H', 'TCS on Sale of Goods > ₹50 Lakh', 10, 10, 500000000, 500000000],
        ];

        foreach ($defs as [$type, $code, $desc, $ind, $comp, $single, $annual]) {
            TdsSection::query()->firstOrCreate(
                ['company_id' => $companyId, 'section_code' => $code],
                [
                    'tax_type' => $type,
                    'description' => $desc,
                    'rate_individual_bps' => $ind,
                    'rate_company_bps' => $comp,
                    'rate_no_pan_bps' => 2000,
                    'single_txn_threshold_minor' => $single,
                    'annual_threshold_minor' => $annual,
                    'is_active' => true,
                ]
            );
        }
    }

    public function addLowerCertificate(
        int $companyId,
        int $partyId,
        string $sectionCode,
        string $certificateNo,
        int $approvedRateBps,
        string $validFrom,
        string $validTo,
        int $limitMinor = 0,
    ): TdsLowerCertificate {
        Party::query()->where('company_id', $companyId)->findOrFail($partyId);
        $section = TdsSection::query()->where('company_id', $companyId)->where('section_code', strtoupper($sectionCode))->firstOrFail();

        return TdsLowerCertificate::query()->create([
            'company_id' => $companyId,
            'party_id' => $partyId,
            'tds_section_id' => $section->id,
            'certificate_no' => trim($certificateNo),
            'approved_rate_bps' => $approvedRateBps,
            'valid_from' => $validFrom,
            'valid_to' => $validTo,
            'limit_minor' => $limitMinor,
        ]);
    }

    /**
     * Deduct TDS (vendor) or collect TCS (customer) and post an atomic GL journal into 2010 TDS Payable.
     */
    public function deductTdsOrCollectTcs(
        int $companyId,
        int $branchId,
        int $financialYearId,
        int $partyId,
        string $sectionCode,
        int $grossAmountMinor,
        string $deductionDate,
        ?int $documentId = null,
        bool $enforceThresholds = true,
        string $actor = 'system',
    ): ?TdsEntry {
        if ($grossAmountMinor <= 0) {
            throw new AccountingValidationException('grossAmountMinor must be > 0.');
        }

        return DB::transaction(function () use (
            $companyId, $branchId, $financialYearId, $partyId, $sectionCode,
            $grossAmountMinor, $deductionDate, $documentId, $enforceThresholds, $actor
        ): ?TdsEntry {
            $section = TdsSection::query()
                ->where('company_id', $companyId)
                ->where('section_code', strtoupper(trim($sectionCode)))
                ->first();
            if (! $section) {
                $this->seedStandardSections($companyId);
                $section = TdsSection::query()
                    ->where('company_id', $companyId)
                    ->where('section_code', strtoupper(trim($sectionCode)))
                    ->firstOrFail();
            }

            $party = Party::query()->where('company_id', $companyId)->findOrFail($partyId);
            if ($party->account_id === null) {
                throw new AccountingValidationException("Party {$party->name} has no linked account.");
            }

            if ($enforceThresholds) {
                $priorCumulative = (int) TdsEntry::query()
                    ->where('company_id', $companyId)
                    ->where('financial_year_id', $financialYearId)
                    ->where('party_id', $partyId)
                    ->where('tds_section_id', $section->id)
                    ->sum('gross_amount_minor');

                $belowSingle = $section->single_txn_threshold_minor > 0 && $grossAmountMinor < $section->single_txn_threshold_minor;
                $belowAnnual = $section->annual_threshold_minor > 0 && ($priorCumulative + $grossAmountMinor) <= $section->annual_threshold_minor;
                if ($belowSingle && $belowAnnual) {
                    return null;
                }
            }

            $appliedRateBps = $this->resolveApplicableRateBps($companyId, $party, $section, $deductionDate);
            $taxMinor = (int) round((float) bcdiv(bcmul((string) $grossAmountMinor, (string) $appliedRateBps, 6), '10000', 4));
            if ($taxMinor <= 0) {
                return null;
            }

            $tdsPayableId = (int) Account::query()->where('company_id', $companyId)->where('code', '2010')->value('id');
            // For both TDS (reduces vendor net payable: Dr Vendor, Cr TDS Payable)
            // and TCS (collected on top of customer receivable: Dr Customer, Cr TDS/TCS Payable),
            // Party is DR and TDS Payable is CR!
            $voucher = $this->ledger->createVoucher(
                companyId: $companyId,
                branchId: $branchId,
                financialYearId: $financialYearId,
                voucherType: 'JOURNAL',
                voucherDate: $deductionDate,
                lines: [
                    new VoucherLineData((int) $party->account_id, 'DR', $taxMinor, lineNarration: "{$section->tax_type} {$section->section_code}"),
                    new VoucherLineData($tdsPayableId, 'CR', $taxMinor, lineNarration: "{$section->tax_type} {$section->section_code} @ ".($appliedRateBps / 100).'%'),
                ],
                narration: "{$section->tax_type} {$section->section_code} for {$party->name}",
                actor: $actor,
            );

            $quarter = $this->resolveIndianQuarter($deductionDate);

            return TdsEntry::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'financial_year_id' => $financialYearId,
                'party_id' => $partyId,
                'tds_section_id' => $section->id,
                'document_id' => $documentId,
                'voucher_id' => $voucher->id,
                'tax_type' => $section->tax_type,
                'deduction_date' => $deductionDate,
                'quarter' => $quarter,
                'gross_amount_minor' => $grossAmountMinor,
                'applied_rate_bps' => $appliedRateBps,
                'tax_minor' => $taxMinor,
                'status' => 'DEDUCTED',
            ]);
        });
    }

    /**
     * Record ITNS 281 Challan payment to Government & mark linked TDS entries DEPOSITED.
     *
     * @param list<int> $tdsEntryIds
     */
    public function recordChallanPayment(
        int $companyId,
        int $branchId,
        int $financialYearId,
        string $challanNo,
        string $bsrCode,
        string $paymentDate,
        string $sectionCode,
        array $tdsEntryIds,
        int $bankAccountId,
        int $interestMinor = 0,
        string $actor = 'system',
    ): TdsChallan {
        return DB::transaction(function () use (
            $companyId, $branchId, $financialYearId, $challanNo, $bsrCode,
            $paymentDate, $sectionCode, $tdsEntryIds, $bankAccountId, $interestMinor, $actor
        ): TdsChallan {
            $entries = TdsEntry::query()
                ->where('company_id', $companyId)
                ->whereIn('id', $tdsEntryIds)
                ->where('status', 'DEDUCTED')
                ->lockForUpdate()
                ->get();

            if ($entries->isEmpty()) {
                throw new AccountingValidationException('No pending DEDUCTED TDS entries found for challan.');
            }

            $taxMinor = $entries->sum('tax_minor');
            $totalPaid = $taxMinor + $interestMinor;

            $tdsPayableId = (int) Account::query()->where('company_id', $companyId)->where('code', '2010')->value('id');
            $bankChargesId = (int) Account::query()->where('company_id', $companyId)->where('code', '5203')->value('id');

            $lines = [
                new VoucherLineData($tdsPayableId, 'DR', $taxMinor, lineNarration: "Challan {$challanNo} ({$sectionCode})"),
            ];
            if ($interestMinor > 0) {
                $lines[] = new VoucherLineData($bankChargesId, 'DR', $interestMinor, lineNarration: 'TDS Challan Interest');
            }
            $lines[] = new VoucherLineData($bankAccountId, 'CR', $totalPaid, lineNarration: "ITNS 281 {$challanNo}");

            $voucher = $this->ledger->createVoucher(
                companyId: $companyId,
                branchId: $branchId,
                financialYearId: $financialYearId,
                voucherType: 'PAYMENT',
                voucherDate: $paymentDate,
                lines: $lines,
                narration: "TDS Challan ITNS 281 ({$challanNo} / BSR {$bsrCode})",
                referenceNo: $challanNo,
                actor: $actor,
            );

            $challan = TdsChallan::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'financial_year_id' => $financialYearId,
                'challan_no' => trim($challanNo),
                'bsr_code' => trim($bsrCode),
                'payment_date' => $paymentDate,
                'section_code' => strtoupper(trim($sectionCode)),
                'tax_amount_minor' => $taxMinor,
                'interest_minor' => $interestMinor,
                'total_paid_minor' => $totalPaid,
                'voucher_id' => $voucher->id,
            ]);

            foreach ($entries as $e) {
                $e->challan_id = $challan->id;
                $e->status = 'DEPOSITED';
                $e->save();
            }

            return $challan;
        });
    }

    public function generateForm26qSummary(int $companyId, int $financialYearId, string $quarter): array
    {
        $entries = DB::table('tds_entries as te')
            ->join('parties as p', 'p.id', '=', 'te.party_id')
            ->join('tds_sections as ts', 'ts.id', '=', 'te.tds_section_id')
            ->leftJoin('tds_challans as tc', 'tc.id', '=', 'te.challan_id')
            ->where('te.company_id', $companyId)
            ->where('te.financial_year_id', $financialYearId)
            ->where('te.quarter', strtoupper($quarter))
            ->where('te.tax_type', 'TDS')
            ->orderBy('te.deduction_date')
            ->get([
                'te.id', 'te.deduction_date', 'ts.section_code', 'p.name as deductee_name',
                'p.pan as deductee_pan', 'te.gross_amount_minor', 'te.applied_rate_bps',
                'te.tax_minor', 'te.status', 'tc.challan_no', 'tc.bsr_code',
            ]);

        return [
            'quarter' => strtoupper($quarter),
            'total_gross_minor' => (int) $entries->sum('gross_amount_minor'),
            'total_tds_deducted_minor' => (int) $entries->sum('tax_minor'),
            'total_tds_deposited_minor' => (int) $entries->where('status', 'DEPOSITED')->sum('tax_minor'),
            'deductees' => $entries->map(fn ($r) => (array) $r)->all(),
        ];
    }

    /**
     * Form 3CD Tax Audit Clause 44 summary: Breakup of total expenditure between GST-registered
     * (Composition vs Regular) and unregistered entities.
     */
    public function getTaxAuditClause44Report(int $companyId, int $financialYearId): array
    {
        FinancialYear::query()->where('company_id', $companyId)->findOrFail($financialYearId);

        $bills = CommercialDocument::query()
            ->where('company_id', $companyId)
            ->where('financial_year_id', $financialYearId)
            ->where('doc_type', 'PURCHASE_BILL')
            ->whereIn('status', ['POSTED', 'PARTIALLY_PAID', 'PAID'])
            ->with('party')
            ->get();

        $regComposition = 0;
        $regOther = 0;
        $unregistered = 0;

        foreach ($bills as $b) {
            $amt = $b->taxable_minor;
            $regType = $b->party->gst_registration_type;
            if (! $b->party->gstin || in_array($regType, ['UNREGISTERED', 'CONSUMER'], true)) {
                $unregistered += $amt;
            } elseif ($regType === 'COMPOSITION') {
                $regComposition += $amt;
            } else {
                $regOther += $amt;
            }
        }

        return [
            'total_expenditure_minor' => $regComposition + $regOther + $unregistered,
            'registered_composition_minor' => $regComposition,
            'registered_other_minor' => $regOther,
            'unregistered_minor' => $unregistered,
        ];
    }

    private function resolveApplicableRateBps(int $companyId, Party $party, TdsSection $section, string $date): int
    {
        if (! $party->pan) {
            return $section->rate_no_pan_bps;
        }

        $cert = TdsLowerCertificate::query()
            ->where('company_id', $companyId)
            ->where('party_id', $party->id)
            ->where('tds_section_id', $section->id)
            ->where('valid_from', '<=', $date)
            ->where('valid_to', '>=', $date)
            ->first();

        if ($cert) {
            return $cert->approved_rate_bps;
        }

        // 4th character of Indian PAN: 'P' = Individual/HUF, 'C' = Company/Firm
        $fourth = strtoupper(substr($party->pan, 3, 1));

        return $fourth === 'P' ? $section->rate_individual_bps : $section->rate_company_bps;
    }

    private function resolveIndianQuarter(string $date): string
    {
        $month = (int) date('n', strtotime($date));

        return match (true) {
            $month >= 4 && $month <= 6 => 'Q1',
            $month >= 7 && $month <= 9 => 'Q2',
            $month >= 10 && $month <= 12 => 'Q3',
            default => 'Q4',
        };
    }
}
