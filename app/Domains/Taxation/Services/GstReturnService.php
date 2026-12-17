<?php

declare(strict_types=1);

namespace App\Domains\Taxation\Services;

use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Inventory\Models\PosInvoice;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Company;
use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Taxation\Models\GstRateSlab;
use App\Domains\Taxation\Models\Gstr2bEntry;
use Illuminate\Support\Facades\DB;

/**
 * Generates GSTR-1, GSTR-3B, Composition Tax summaries, HSN Rate Slabs,
 * and GSTR-2A/2B + IMS Reconciliation against booked Purchase Bills.
 */
final class GstReturnService
{
    public function defineRateSlab(
        int $companyId,
        string $hsnSac,
        string $description,
        int $gstRateBps,
        string $effectiveFrom,
        ?string $effectiveTo = null,
        int $cessBps = 0,
        bool $isExempt = false,
        bool $isNilRated = false,
    ): GstRateSlab {
        return GstRateSlab::query()->create([
            'company_id' => $companyId,
            'hsn_sac' => trim($hsnSac),
            'description' => trim($description),
            'gst_rate_bps' => ($isExempt || $isNilRated) ? 0 : $gstRateBps,
            'cess_bps' => $cessBps,
            'effective_from' => $effectiveFrom,
            'effective_to' => $effectiveTo,
            'is_exempt' => $isExempt,
            'is_nil_rated' => $isNilRated,
        ]);
    }

    public function resolveRateByHsn(int $companyId, string $hsnSac, string $asOfDate): ?GstRateSlab
    {
        return GstRateSlab::query()
            ->where('company_id', $companyId)
            ->where('hsn_sac', trim($hsnSac))
            ->where('effective_from', '<=', $asOfDate)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $asOfDate))
            ->orderByDesc('effective_from')
            ->first();
    }

    /**
     * Generate complete GSTR-1 (B2B, B2CL, B2CS, EXP, CDNR, CDNUR, HSN, Doc Issue) JSON + summary.
     */
    public function generateGstr1(
        int $companyId,
        int $branchId,
        string $fromDate,
        string $toDate,
        string $returnPeriod,
        int $b2clThresholdMinor = 25000000, // ₹2,50,000
    ): array {
        $branch = Branch::query()->where('company_id', $companyId)->findOrFail($branchId);

        $docs = CommercialDocument::query()
            ->where('company_id', $companyId)
            ->where('branch_id', $branchId)
            ->whereIn('doc_type', ['TAX_INVOICE', 'EXPORT_INVOICE', 'BILL_OF_SUPPLY', 'CREDIT_NOTE', 'DEBIT_NOTE'])
            ->whereIn('status', ['POSTED', 'PARTIALLY_PAID', 'PAID'])
            ->whereBetween('doc_date', [$fromDate, $toDate])
            ->with(['party', 'lines'])
            ->orderBy('doc_date')
            ->orderBy('id')
            ->get();

        $posBills = PosInvoice::query()
            ->where('company_id', $companyId)
            ->where('status', 'COMPLETED')
            ->whereBetween('bill_date', [$fromDate, $toDate])
            ->whereHas('posSession', fn ($q) => $q->where('branch_id', $branchId))
            ->get();

        $b2bByGstin = [];
        $b2cl = [];
        $b2csAgg = [];
        $exp = [];
        $cdnrByGstin = [];
        $cdnur = [];
        $hsnAgg = [];
        $docRanges = [];

        foreach ($docs as $doc) {
            $docType = $doc->doc_type;
            if (! isset($docRanges[$docType])) {
                $docRanges[$docType] = ['doc_type' => $docType, 'from_no' => $doc->doc_no, 'to_no' => $doc->doc_no, 'count' => 0];
            }
            $docRanges[$docType]['to_no'] = $doc->doc_no;
            $docRanges[$docType]['count']++;

            // Aggregate HSN summary for outward sales & returns
            foreach ($doc->lines as $line) {
                $sign = $docType === 'CREDIT_NOTE' ? -1 : ($docType === 'DEBIT_NOTE' ? 0 : 1);
                if ($sign !== 0) {
                    $hsn = $line->hsn_sac ?: '999999';
                    $ratePct = round($line->gst_rate_bps / 100, 2);
                    $hKey = "{$hsn}|{$line->unit_name}|{$ratePct}";
                    if (! isset($hsnAgg[$hKey])) {
                        $hsnAgg[$hKey] = [
                            'hsn_sc' => $hsn,
                            'uqc' => strtoupper($line->unit_name),
                            'rt' => $ratePct,
                            'qty' => 0.0,
                            'txval_minor' => 0,
                            'iamt_minor' => 0,
                            'camt_minor' => 0,
                            'samt_minor' => 0,
                            'csamt_minor' => 0,
                        ];
                    }
                    $hsnAgg[$hKey]['qty'] += $sign * (float) $line->quantity;
                    $hsnAgg[$hKey]['txval_minor'] += $sign * $line->taxable_minor;
                    $hsnAgg[$hKey]['iamt_minor'] += $sign * $line->igst_minor;
                    $hsnAgg[$hKey]['camt_minor'] += $sign * $line->cgst_minor;
                    $hsnAgg[$hKey]['samt_minor'] += $sign * $line->sgst_minor;
                    $hsnAgg[$hKey]['csamt_minor'] += $sign * $line->cess_minor;
                }
            }

            $partyGstin = $doc->party->gstin;
            $isInter = $branch->state_code !== $doc->place_of_supply_state;

            if ($docType === 'EXPORT_INVOICE') {
                $exp[] = [
                    'inum' => $doc->doc_no,
                    'idt' => $doc->doc_date->format('d-m-Y'),
                    'val' => $this->toRupees($doc->grand_total_minor),
                    'txval' => $this->toRupees($doc->taxable_minor),
                    'exp_typ' => $doc->igst_minor > 0 ? 'WPAY' : 'WOPAY',
                ];
                continue;
            }

            if ($docType === 'CREDIT_NOTE' || ($docType === 'DEBIT_NOTE' && $doc->flow_direction === 'SALES')) {
                $notePayload = [
                    'nt_num' => $doc->doc_no,
                    'nt_dt' => $doc->doc_date->format('d-m-Y'),
                    'ntty' => $docType === 'CREDIT_NOTE' ? 'C' : 'D',
                    'pos' => $doc->place_of_supply_state,
                    'val' => $this->toRupees($doc->grand_total_minor),
                    'txval' => $this->toRupees($doc->taxable_minor),
                    'iamt' => $this->toRupees($doc->igst_minor),
                    'camt' => $this->toRupees($doc->cgst_minor),
                    'samt' => $this->toRupees($doc->sgst_minor),
                ];
                if ($partyGstin) {
                    $cdnrByGstin[$partyGstin]['ctin'] = $partyGstin;
                    $cdnrByGstin[$partyGstin]['nt'][] = $notePayload;
                } else {
                    $cdnur[] = $notePayload;
                }
                continue;
            }

            if ($docType === 'PURCHASE_BILL' || $docType === 'DEBIT_NOTE') {
                continue;
            }

            if ($partyGstin) {
                $b2bByGstin[$partyGstin]['ctin'] = $partyGstin;
                $b2bByGstin[$partyGstin]['inv'][] = [
                    'inum' => $doc->doc_no,
                    'idt' => $doc->doc_date->format('d-m-Y'),
                    'val' => $this->toRupees($doc->grand_total_minor),
                    'pos' => $doc->place_of_supply_state,
                    'rchrg' => $doc->is_reverse_charge ? 'Y' : 'N',
                    'txval' => $this->toRupees($doc->taxable_minor),
                    'iamt' => $this->toRupees($doc->igst_minor),
                    'camt' => $this->toRupees($doc->cgst_minor),
                    'samt' => $this->toRupees($doc->sgst_minor),
                    'csamt' => $this->toRupees($doc->cess_minor),
                ];
            } elseif ($isInter && $doc->grand_total_minor > $b2clThresholdMinor) {
                $b2cl[] = [
                    'pos' => $doc->place_of_supply_state,
                    'inum' => $doc->doc_no,
                    'idt' => $doc->doc_date->format('d-m-Y'),
                    'val' => $this->toRupees($doc->grand_total_minor),
                    'txval' => $this->toRupees($doc->taxable_minor),
                    'iamt' => $this->toRupees($doc->igst_minor),
                ];
            } else {
                foreach ($doc->lines as $line) {
                    $splyTy = $isInter ? 'INTER' : 'INTRA';
                    $ratePct = round($line->gst_rate_bps / 100, 2);
                    $key = "{$splyTy}|{$doc->place_of_supply_state}|{$ratePct}";
                    if (! isset($b2csAgg[$key])) {
                        $b2csAgg[$key] = [
                            'sply_ty' => $splyTy,
                            'pos' => $doc->place_of_supply_state,
                            'rt' => $ratePct,
                            'txval_minor' => 0,
                            'iamt_minor' => 0,
                            'camt_minor' => 0,
                            'samt_minor' => 0,
                        ];
                    }
                    $b2csAgg[$key]['txval_minor'] += $line->taxable_minor;
                    $b2csAgg[$key]['iamt_minor'] += $line->igst_minor;
                    $b2csAgg[$key]['camt_minor'] += $line->cgst_minor;
                    $b2csAgg[$key]['samt_minor'] += $line->sgst_minor;
                }
            }
        }

        // Fold Retail POS intra-state invoices into B2CS
        foreach ($posBills as $posBill) {
            $ratePct = $posBill->taxable_minor > 0
                ? round((($posBill->cgst_minor + $posBill->sgst_minor) / $posBill->taxable_minor) * 100, 2)
                : 0.0;
            $key = "INTRA|{$branch->state_code}|{$ratePct}";
            if (! isset($b2csAgg[$key])) {
                $b2csAgg[$key] = [
                    'sply_ty' => 'INTRA',
                    'pos' => $branch->state_code,
                    'rt' => $ratePct,
                    'txval_minor' => 0,
                    'iamt_minor' => 0,
                    'camt_minor' => 0,
                    'samt_minor' => 0,
                ];
            }
            $b2csAgg[$key]['txval_minor'] += $posBill->taxable_minor;
            $b2csAgg[$key]['camt_minor'] += $posBill->cgst_minor;
            $b2csAgg[$key]['samt_minor'] += $posBill->sgst_minor;
        }

        $b2csOut = array_values(array_map(fn ($r) => [
            'sply_ty' => $r['sply_ty'],
            'pos' => $r['pos'],
            'rt' => $r['rt'],
            'txval' => $this->toRupees($r['txval_minor']),
            'iamt' => $this->toRupees($r['iamt_minor']),
            'camt' => $this->toRupees($r['camt_minor']),
            'samt' => $this->toRupees($r['samt_minor']),
        ], $b2csAgg));

        $hsnOut = array_values(array_map(fn ($h) => [
            'hsn_sc' => $h['hsn_sc'],
            'uqc' => $h['uqc'],
            'rt' => $h['rt'],
            'qty' => round($h['qty'], 2),
            'txval' => $this->toRupees($h['txval_minor']),
            'iamt' => $this->toRupees($h['iamt_minor']),
            'camt' => $this->toRupees($h['camt_minor']),
            'samt' => $this->toRupees($h['samt_minor']),
            'csamt' => $this->toRupees($h['csamt_minor']),
        ], $hsnAgg));

        return [
            'gstin' => $branch->gstin,
            'fp' => $returnPeriod,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'b2b' => array_values($b2bByGstin),
            'b2cl' => $b2cl,
            'b2cs' => $b2csOut,
            'exp' => $exp,
            'cdnr' => array_values($cdnrByGstin),
            'cdnur' => $cdnur,
            'hsn' => ['data' => $hsnOut],
            'doc_issue' => ['doc_det' => array_values($docRanges)],
        ];
    }

    /**
     * Generate GSTR-3B Monthly/Quarterly Return Summary (Table 3.1, 3.2, Table 4 ITC, Net Tax Payable).
     */
    public function generateGstr3b(
        int $companyId,
        int $branchId,
        string $fromDate,
        string $toDate,
        string $returnPeriod,
    ): array {
        $branch = Branch::query()->where('company_id', $companyId)->findOrFail($branchId);
        $docs = CommercialDocument::query()
            ->where('company_id', $companyId)
            ->where('branch_id', $branchId)
            ->whereIn('status', ['POSTED', 'PARTIALLY_PAID', 'PAID'])
            ->whereBetween('doc_date', [$fromDate, $toDate])
            ->with('party')
            ->get();

        $posBills = PosInvoice::query()
            ->where('company_id', $companyId)
            ->where('status', 'COMPLETED')
            ->whereBetween('bill_date', [$fromDate, $toDate])
            ->whereHas('posSession', fn ($q) => $q->where('branch_id', $branchId))
            ->get();

        $outTaxable = ['txval_minor' => 0, 'igst_minor' => 0, 'cgst_minor' => 0, 'sgst_minor' => 0, 'cess_minor' => 0];
        $outZeroRated = ['txval_minor' => 0, 'igst_minor' => 0];
        $outNilExempt = ['txval_minor' => 0];
        $inwardRcm = ['txval_minor' => 0, 'igst_minor' => 0, 'cgst_minor' => 0, 'sgst_minor' => 0, 'cess_minor' => 0];
        $itcOther = ['igst_minor' => 0, 'cgst_minor' => 0, 'sgst_minor' => 0, 'cess_minor' => 0];
        $itcReversed = ['igst_minor' => 0, 'cgst_minor' => 0, 'sgst_minor' => 0, 'cess_minor' => 0];
        $interUnreg32 = [];

        foreach ($docs as $doc) {
            if (in_array($doc->doc_type, ['TAX_INVOICE', 'CREDIT_NOTE'], true)) {
                $sign = $doc->doc_type === 'CREDIT_NOTE' ? -1 : 1;
                $outTaxable['txval_minor'] += $sign * $doc->taxable_minor;
                $outTaxable['igst_minor'] += $sign * $doc->igst_minor;
                $outTaxable['cgst_minor'] += $sign * $doc->cgst_minor;
                $outTaxable['sgst_minor'] += $sign * $doc->sgst_minor;
                $outTaxable['cess_minor'] += $sign * $doc->cess_minor;

                if (! $doc->party->gstin && $branch->state_code !== $doc->place_of_supply_state) {
                    $pos = $doc->place_of_supply_state;
                    $interUnreg32[$pos]['pos'] = $pos;
                    $interUnreg32[$pos]['txval_minor'] = ($interUnreg32[$pos]['txval_minor'] ?? 0) + ($sign * $doc->taxable_minor);
                    $interUnreg32[$pos]['iamt_minor'] = ($interUnreg32[$pos]['iamt_minor'] ?? 0) + ($sign * $doc->igst_minor);
                }
            } elseif ($doc->doc_type === 'EXPORT_INVOICE') {
                $outZeroRated['txval_minor'] += $doc->taxable_minor;
                $outZeroRated['igst_minor'] += $doc->igst_minor;
            } elseif ($doc->doc_type === 'BILL_OF_SUPPLY') {
                $outNilExempt['txval_minor'] += $doc->taxable_minor;
            } elseif ($doc->doc_type === 'PURCHASE_BILL') {
                if ($doc->is_reverse_charge) {
                    $inwardRcm['txval_minor'] += $doc->taxable_minor;
                    $inwardRcm['igst_minor'] += $doc->igst_minor;
                    $inwardRcm['cgst_minor'] += $doc->cgst_minor;
                    $inwardRcm['sgst_minor'] += $doc->sgst_minor;
                    $inwardRcm['cess_minor'] += $doc->cess_minor;
                } else {
                    $itcOther['igst_minor'] += $doc->igst_minor;
                    $itcOther['cgst_minor'] += $doc->cgst_minor;
                    $itcOther['sgst_minor'] += $doc->sgst_minor;
                    $itcOther['cess_minor'] += $doc->cess_minor;
                }
            } elseif ($doc->doc_type === 'DEBIT_NOTE' && $doc->flow_direction === 'PURCHASE') {
                $itcReversed['igst_minor'] += $doc->igst_minor;
                $itcReversed['cgst_minor'] += $doc->cgst_minor;
                $itcReversed['sgst_minor'] += $doc->sgst_minor;
                $itcReversed['cess_minor'] += $doc->cess_minor;
            }
        }

        foreach ($posBills as $pb) {
            $outTaxable['txval_minor'] += $pb->taxable_minor;
            $outTaxable['cgst_minor'] += $pb->cgst_minor;
            $outTaxable['sgst_minor'] += $pb->sgst_minor;
        }

        $netItc = [
            'igst_minor' => ($inwardRcm['igst_minor'] + $itcOther['igst_minor']) - $itcReversed['igst_minor'],
            'cgst_minor' => ($inwardRcm['cgst_minor'] + $itcOther['cgst_minor']) - $itcReversed['cgst_minor'],
            'sgst_minor' => ($inwardRcm['sgst_minor'] + $itcOther['sgst_minor']) - $itcReversed['sgst_minor'],
            'cess_minor' => ($inwardRcm['cess_minor'] + $itcOther['cess_minor']) - $itcReversed['cess_minor'],
        ];

        $totalOutputIgst = $outTaxable['igst_minor'] + $outZeroRated['igst_minor'] + $inwardRcm['igst_minor'];
        $totalOutputCgst = $outTaxable['cgst_minor'] + $inwardRcm['cgst_minor'];
        $totalOutputSgst = $outTaxable['sgst_minor'] + $inwardRcm['sgst_minor'];

        return [
            'gstin' => $branch->gstin,
            'ret_period' => $returnPeriod,
            'sup_details' => [
                '3_1_a_outward_taxable' => $outTaxable,
                '3_1_b_zero_rated' => $outZeroRated,
                '3_1_c_nil_exempt' => $outNilExempt,
                '3_1_d_inward_rcm' => $inwardRcm,
            ],
            'inter_sup_3_2' => array_values($interUnreg32),
            'itc_elg' => [
                '4_a_3_rcm_itc' => $inwardRcm,
                '4_a_5_all_other_itc' => $itcOther,
                '4_b_itc_reversed' => $itcReversed,
                '4_c_net_itc_available' => $netItc,
            ],
            'net_tax_summary' => [
                'output_igst_minor' => $totalOutputIgst,
                'output_cgst_minor' => $totalOutputCgst,
                'output_sgst_minor' => $totalOutputSgst,
                'eligible_itc_total_minor' => $netItc['igst_minor'] + $netItc['cgst_minor'] + $netItc['sgst_minor'],
                'net_cash_payable_minor' => max(0, ($totalOutputIgst + $totalOutputCgst + $totalOutputSgst) - ($netItc['igst_minor'] + $netItc['cgst_minor'] + $netItc['sgst_minor'])),
            ],
        ];
    }

    /**
     * Calculate Composition Scheme tax liability (1% Traders/Mfg, 5% Restaurants, 6% Service).
     */
    public function calculateCompositionTax(int $companyId, int $branchId, string $fromDate, string $toDate, int $schemeRateBps = 100): array
    {
        $company = Company::query()->findOrFail($companyId);
        $turnoverMinor = (int) CommercialDocument::query()
            ->where('company_id', $companyId)
            ->where('branch_id', $branchId)
            ->whereIn('doc_type', ['TAX_INVOICE', 'BILL_OF_SUPPLY'])
            ->whereIn('status', ['POSTED', 'PARTIALLY_PAID', 'PAID'])
            ->whereBetween('doc_date', [$fromDate, $toDate])
            ->sum('taxable_minor');

        $taxMinor = (int) round(($turnoverMinor * $schemeRateBps) / 10000);
        $cgst = intdiv($taxMinor, 2);

        return [
            'gst_scheme' => $company->gst_scheme,
            'turnover_minor' => $turnoverMinor,
            'rate_bps' => $schemeRateBps,
            'cgst_minor' => $cgst,
            'sgst_minor' => $taxMinor - $cgst,
            'total_composition_tax_minor' => $taxMinor,
        ];
    }

    /**
     * Import supplier B2B entries from GSTN GSTR-2B JSON.
     *
     * @param list<array{supplier_gstin:string, supplier_name?:string, invoice_no:string, invoice_date:string, invoice_value_minor:int, taxable_minor:int, igst_minor?:int, cgst_minor?:int, sgst_minor?:int, cess_minor?:int, is_reverse_charge?:bool}> $entries
     * @return list<Gstr2bEntry>
     */
    public function importGstr2b(int $companyId, int $branchId, string $returnPeriod, array $entries): array
    {
        Branch::query()->where('company_id', $companyId)->findOrFail($branchId);

        return DB::transaction(function () use ($companyId, $branchId, $returnPeriod, $entries): array {
            $saved = [];
            foreach ($entries as $e) {
                $saved[] = Gstr2bEntry::query()->create([
                    'company_id' => $companyId,
                    'branch_id' => $branchId,
                    'return_period' => $returnPeriod,
                    'supplier_gstin' => strtoupper(trim($e['supplier_gstin'])),
                    'supplier_name' => $e['supplier_name'] ?? null,
                    'invoice_no' => trim($e['invoice_no']),
                    'invoice_date' => $e['invoice_date'],
                    'invoice_value_minor' => (int) $e['invoice_value_minor'],
                    'taxable_minor' => (int) $e['taxable_minor'],
                    'igst_minor' => (int) ($e['igst_minor'] ?? 0),
                    'cgst_minor' => (int) ($e['cgst_minor'] ?? 0),
                    'sgst_minor' => (int) ($e['sgst_minor'] ?? 0),
                    'cess_minor' => (int) ($e['cess_minor'] ?? 0),
                    'is_reverse_charge' => (bool) ($e['is_reverse_charge'] ?? false),
                    'itc_eligible' => true,
                    'ims_action' => 'NONE',
                    'recon_status' => 'UNMATCHED',
                ]);
            }

            return $saved;
        });
    }

    /**
     * Reconcile GSTR-2B supplier invoices against booked Purchase Bills (1-click recon + IMS status).
     */
    public function reconcileGstr2b(
        int $companyId,
        int $branchId,
        string $returnPeriod,
        string $fromDate,
        string $toDate,
        int $toleranceMinor = 100,
    ): array {
        return DB::transaction(function () use ($companyId, $branchId, $returnPeriod, $fromDate, $toDate, $toleranceMinor): array {
            $entries2b = Gstr2bEntry::query()
                ->where('company_id', $companyId)
                ->where('branch_id', $branchId)
                ->where('return_period', $returnPeriod)
                ->lockForUpdate()
                ->get();

            $bills = CommercialDocument::query()
                ->where('company_id', $companyId)
                ->where('branch_id', $branchId)
                ->where('doc_type', 'PURCHASE_BILL')
                ->whereIn('status', ['POSTED', 'PARTIALLY_PAID', 'PAID'])
                ->whereBetween('doc_date', [$fromDate, $toDate])
                ->with('party')
                ->get();

            $matchedBillIds = [];
            $summary = ['matched' => 0, 'mismatched' => 0, 'missing_in_books' => 0, 'missing_in_2b' => 0];
            $mismatches = [];
            $missingInBooks = [];

            foreach ($entries2b as $g2b) {
                $candidate = $bills->first(function ($b) use ($g2b) {
                    $gstinMatch = strtoupper((string) $b->party->gstin) === $g2b->supplier_gstin;
                    $invMatch = strcasecmp((string) ($b->reference_no ?: $b->doc_no), $g2b->invoice_no) === 0;

                    return $gstinMatch && $invMatch;
                });

                if (! $candidate) {
                    $g2b->recon_status = 'MISSING_IN_BOOKS';
                    $g2b->matched_document_id = null;
                    $g2b->mismatch_reason = 'Invoice present in GSTR-2B but not recorded in Purchase Register.';
                    $g2b->save();
                    $summary['missing_in_books']++;
                    $missingInBooks[] = $g2b->toArray();
                    continue;
                }

                $matchedBillIds[] = $candidate->id;
                $tax2b = $g2b->igst_minor + $g2b->cgst_minor + $g2b->sgst_minor;
                $taxBooks = $candidate->igst_minor + $candidate->cgst_minor + $candidate->sgst_minor;
                $taxableDiff = abs($g2b->taxable_minor - $candidate->taxable_minor);
                $taxDiff = abs($tax2b - $taxBooks);

                if ($taxableDiff <= $toleranceMinor && $taxDiff <= $toleranceMinor) {
                    $g2b->recon_status = 'MATCHED';
                    $g2b->matched_document_id = $candidate->id;
                    $g2b->mismatch_reason = null;
                    $g2b->save();
                    $summary['matched']++;
                } else {
                    $reason = "Taxable diff {$taxableDiff}, Tax diff {$taxDiff}";
                    $g2b->recon_status = 'MISMATCHED';
                    $g2b->matched_document_id = $candidate->id;
                    $g2b->mismatch_reason = $reason;
                    $g2b->save();
                    $summary['mismatched']++;
                    $mismatches[] = [
                        'gstr2b_id' => $g2b->id,
                        'document_id' => $candidate->id,
                        'invoice_no' => $g2b->invoice_no,
                        'reason' => $reason,
                    ];
                }
            }

            $missingIn2b = [];
            foreach ($bills as $b) {
                if (! in_array($b->id, $matchedBillIds, true) && $b->party->gstin) {
                    $summary['missing_in_2b']++;
                    $missingIn2b[] = [
                        'document_id' => $b->id,
                        'doc_no' => $b->doc_no,
                        'reference_no' => $b->reference_no,
                        'supplier_gstin' => $b->party->gstin,
                        'tax_at_risk_minor' => $b->igst_minor + $b->cgst_minor + $b->sgst_minor,
                    ];
                }
            }

            return [
                'return_period' => $returnPeriod,
                'summary' => $summary,
                'mismatches' => $mismatches,
                'missing_in_books' => $missingInBooks,
                'missing_in_2b' => $missingIn2b,
            ];
        });
    }

    public function setImsAction(int $companyId, int $gstr2bEntryId, string $action): Gstr2bEntry
    {
        $act = strtoupper(trim($action));
        if (! in_array($act, ['ACCEPTED', 'REJECTED', 'PENDING', 'NONE'], true)) {
            throw new AccountingValidationException("Unsupported IMS action: {$action}");
        }

        $entry = Gstr2bEntry::query()->where('company_id', $companyId)->findOrFail($gstr2bEntryId);
        $entry->ims_action = $act;
        if ($act === 'REJECTED') {
            $entry->itc_eligible = false;
        }
        $entry->save();

        return $entry->fresh();
    }

    public function toggleGstr2bItc(int $companyId, int $gstr2bEntryId): Gstr2bEntry
    {
        $entry = Gstr2bEntry::query()->where('company_id', $companyId)->findOrFail($gstr2bEntryId);
        $entry->itc_eligible = ! (bool) $entry->itc_eligible;
        $entry->save();

        return $entry->fresh();
    }

    private function toRupees(int $minor): float
    {
        return round($minor / 100, 2);
    }
}
