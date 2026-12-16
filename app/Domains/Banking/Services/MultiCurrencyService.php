<?php

declare(strict_types=1);

namespace App\Domains\Banking\Services;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Models\AccountGroup;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Banking\Models\BankAccount;
use App\Domains\Banking\Models\CurrencyDefinition;
use App\Domains\Banking\Models\FxRate;
use App\Domains\Banking\Models\FxTransaction;
use App\Domains\Governance\Services\AuditLogService;
use App\Domains\Organization\Models\Company;
use App\Domains\Parties\Models\BillAllocation;
use App\Domains\Parties\Models\CommercialDocument;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * India-centric Multi-Currency FX Engine (INR base + foreign currencies), RBI/SBI/Custom FX rates,
 * Realized FX Gain/Loss settlement, and AS-11/Ind AS 21 Period-End Unrealized FX Revaluation.
 */
final class MultiCurrencyService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly AuditLogService $auditLog,
    ) {}

    /**
     * @return array{currencies: list<CurrencyDefinition>, fx_gain_account_id: int, fx_loss_account_id: int}
     */
    public function seedIndianCurrencyDefaults(int $companyId): array
    {
        $company = Company::query()->findOrFail($companyId);
        $base = strtoupper($company->base_currency);

        $defs = [
            ['INR', 'Indian Rupee', '₹', 100, 'Paise'],
            ['USD', 'US Dollar', '$', 100, 'Cents'],
            ['EUR', 'Euro', '€', 100, 'Cents'],
            ['GBP', 'British Pound', '£', 100, 'Pence'],
            ['AED', 'UAE Dirham', 'د.إ', 100, 'Fils'],
            ['SGD', 'Singapore Dollar', 'S$', 100, 'Cents'],
            ['JPY', 'Japanese Yen', '¥', 1, 'Yen'],
            ['AUD', 'Australian Dollar', 'A$', 100, 'Cents'],
            ['CAD', 'Canadian Dollar', 'C$', 100, 'Cents'],
        ];

        $saved = [];
        foreach ($defs as [$code, $name, $symbol, $scale, $subunit]) {
            $saved[] = CurrencyDefinition::query()->firstOrCreate(
                ['company_id' => $companyId, 'code' => $code],
                [
                    'name' => $name,
                    'symbol' => $symbol,
                    'scale' => $scale,
                    'subunit_name' => $subunit,
                    'is_base' => $code === $base,
                    'is_active' => true,
                ]
            );
        }

        $fxAccounts = $this->ensureFxAccounts($companyId);

        return [
            'currencies' => $saved,
            'fx_gain_account_id' => $fxAccounts['gain_id'],
            'fx_loss_account_id' => $fxAccounts['loss_id'],
        ];
    }

    public function upsertFxRate(
        int $companyId,
        string $fromCurrency,
        string $toCurrency,
        string $rateDate,
        int|string $rate,
        string $source = 'RBI_REF',
        ?string $notes = null,
    ): FxRate {
        $from = strtoupper(trim($fromCurrency));
        $to = strtoupper(trim($toCurrency));
        if ($from === $to) {
            throw new AccountingValidationException('from_currency and to_currency must differ.');
        }

        return FxRate::query()->updateOrCreate(
            [
                'company_id' => $companyId,
                'from_currency' => $from,
                'to_currency' => $to,
                'rate_date' => $rateDate,
                'source' => strtoupper(trim($source)),
            ],
            [
                'rate' => Money::normalizeFxRate($rate),
                'notes' => $notes,
            ]
        );
    }

    public function getEffectiveRate(
        int $companyId,
        string $fromCurrency,
        string $toCurrency,
        string $asOfDate,
        ?string $source = null,
    ): string {
        $from = strtoupper(trim($fromCurrency));
        $to = strtoupper(trim($toCurrency));
        if ($from === $to) {
            return '1.000000';
        }

        $directQuery = FxRate::query()
            ->where('company_id', $companyId)
            ->where('from_currency', $from)
            ->where('to_currency', $to)
            ->where('rate_date', '<=', $asOfDate);
        if ($source !== null) {
            $directQuery->where('source', strtoupper(trim($source)));
        }
        $direct = $directQuery->orderByDesc('rate_date')->orderByDesc('id')->first();
        if ($direct) {
            return Money::normalizeFxRate((string) $direct->rate);
        }

        $invQuery = FxRate::query()
            ->where('company_id', $companyId)
            ->where('from_currency', $to)
            ->where('to_currency', $from)
            ->where('rate_date', '<=', $asOfDate);
        if ($source !== null) {
            $invQuery->where('source', strtoupper(trim($source)));
        }
        $inv = $invQuery->orderByDesc('rate_date')->orderByDesc('id')->first();
        if ($inv) {
            return Money::normalizeFxRate(bcdiv('1', (string) $inv->rate, 8));
        }

        throw new AccountingValidationException("No FX rate found for {$from}/{$to} on or before {$asOfDate}.");
    }

    /**
     * Exact scale-aware conversion across differing currency scales (e.g. JPY scale=1 <-> INR scale=100).
     */
    public function convertMinorWithRate(
        int $companyId,
        int $amountMinor,
        string $fromCurrency,
        string $toCurrency,
        string $rate,
    ): int {
        $from = strtoupper(trim($fromCurrency));
        $to = strtoupper(trim($toCurrency));
        if ($from === $to) {
            return $amountMinor;
        }

        $scales = CurrencyDefinition::query()
            ->where('company_id', $companyId)
            ->whereIn('code', [$from, $to])
            ->pluck('scale', 'code');

        $fromScale = (int) ($scales[$from] ?? 100);
        $toScale = (int) ($scales[$to] ?? 100);
        $normRate = Money::normalizeFxRate($rate);

        if ($fromScale === $toScale) {
            return Money::convertToBaseMinor($amountMinor, $normRate);
        }

        $effectiveRate = bcdiv(bcmul($normRate, (string) $toScale, 8), (string) $fromScale, 6);

        return Money::convertToBaseMinor($amountMinor, $effectiveRate);
    }

    /**
     * Settle a foreign-currency Invoice or Purchase Bill and automatically post Realized FX Gain or Loss.
     */
    public function settleForeignDocument(
        int $companyId,
        int $branchId,
        int $financialYearId,
        int $documentId,
        int $bankAccountId,
        int $foreignAmountMinor,
        string $settlementDate,
        ?string $settlementRate = null,
        ?string $referenceNo = null,
        string $actor = 'system',
    ): array {
        if ($foreignAmountMinor <= 0) {
            throw new AccountingValidationException('Settlement foreign_amount_minor must be > 0.');
        }

        return DB::transaction(function () use (
            $companyId, $branchId, $financialYearId, $documentId, $bankAccountId,
            $foreignAmountMinor, $settlementDate, $settlementRate, $referenceNo, $actor
        ): array {
            $company = Company::query()->findOrFail($companyId);
            $doc = CommercialDocument::query()
                ->where('company_id', $companyId)
                ->with('party')
                ->lockForUpdate()
                ->findOrFail($documentId);

            if ($doc->currency === $company->base_currency) {
                throw new AccountingValidationException("Document {$doc->doc_no} is already in base currency {$company->base_currency}.");
            }
            if (! in_array($doc->status, ['POSTED', 'PARTIALLY_PAID'], true)) {
                throw new AccountingValidationException("Document {$doc->doc_no} status '{$doc->status}' cannot be settled.");
            }

            $unpaidForeign = max(0, $doc->grand_total_minor - $doc->settled_minor);
            if ($foreignAmountMinor > $unpaidForeign) {
                throw new AccountingValidationException("Settlement {$foreignAmountMinor} exceeds unpaid foreign balance {$unpaidForeign}.");
            }

            $bank = BankAccount::query()->where('company_id', $companyId)->findOrFail($bankAccountId);
            $effectiveSettlementRate = $settlementRate !== null
                ? Money::normalizeFxRate($settlementRate)
                : $this->getEffectiveRate($companyId, $doc->currency, $company->base_currency, $settlementDate);

            $bookedBaseMinor = $this->convertMinorWithRate($companyId, $foreignAmountMinor, $doc->currency, $company->base_currency, (string) $doc->exchange_rate);
            $settledBaseMinor = $this->convertMinorWithRate($companyId, $foreignAmountMinor, $doc->currency, $company->base_currency, $effectiveSettlementRate);

            $isSales = $doc->flow_direction === 'SALES';
            // Sales: receive MORE base INR => Gain; Purchase: pay LESS base INR => Gain.
            $fxGainLossMinor = $isSales
                ? ($settledBaseMinor - $bookedBaseMinor)
                : ($bookedBaseMinor - $settledBaseMinor);

            $fxAccounts = $this->ensureFxAccounts($companyId);

            $bankIsForeign = strtoupper($bank->currency) === strtoupper($doc->currency);
            $bankAmtMinor = $bankIsForeign ? $foreignAmountMinor : $settledBaseMinor;
            $bankCurr = $bankIsForeign ? $doc->currency : $company->base_currency;
            $bankScaleRate = $this->effectiveLedgerRate($companyId, $bankCurr, $company->base_currency, $effectiveSettlementRate);

            $partyScaleRate = $this->effectiveLedgerRate($companyId, $doc->currency, $company->base_currency, (string) $doc->exchange_rate);
            $partySide = $isSales ? 'CR' : 'DR';
            $bankSide = $isSales ? 'DR' : 'CR';

            $lines = [
                new VoucherLineData(
                    accountId: $bank->account_id,
                    entryType: $bankSide,
                    amountMinor: $bankAmtMinor,
                    currency: $bankCurr,
                    exchangeRate: $bankScaleRate,
                    lineNarration: "{$doc->currency} settlement {$doc->doc_no} @ {$effectiveSettlementRate}",
                ),
                new VoucherLineData(
                    accountId: (int) $doc->party->account_id,
                    entryType: $partySide,
                    amountMinor: $foreignAmountMinor,
                    currency: $doc->currency,
                    exchangeRate: $partyScaleRate,
                    lineNarration: "Clear {$doc->doc_no} @ booked rate {$doc->exchange_rate}",
                ),
            ];

            if ($fxGainLossMinor > 0) {
                $lines[] = new VoucherLineData(
                    accountId: $fxAccounts['gain_id'],
                    entryType: 'CR',
                    amountMinor: $fxGainLossMinor,
                    currency: $company->base_currency,
                    exchangeRate: '1.000000',
                    lineNarration: "Realized FX Gain on {$doc->doc_no}",
                );
            } elseif ($fxGainLossMinor < 0) {
                $lines[] = new VoucherLineData(
                    accountId: $fxAccounts['loss_id'],
                    entryType: 'DR',
                    amountMinor: abs($fxGainLossMinor),
                    currency: $company->base_currency,
                    exchangeRate: '1.000000',
                    lineNarration: "Realized FX Loss on {$doc->doc_no}",
                );
            }

            $voucher = $this->ledger->createVoucher(
                companyId: $companyId,
                branchId: $branchId,
                financialYearId: $financialYearId,
                voucherType: $isSales ? 'RECEIPT' : 'PAYMENT',
                voucherDate: $settlementDate,
                lines: $lines,
                narration: "FX Settlement {$doc->doc_no} ({$doc->currency} @ {$effectiveSettlementRate})",
                referenceNo: $referenceNo ?? $doc->doc_no,
                postImmediately: true,
                actor: $actor,
            );

            $doc->settled_minor += $foreignAmountMinor;
            $doc->status = $doc->settled_minor >= $doc->grand_total_minor ? 'PAID' : 'PARTIALLY_PAID';
            $doc->save();

            BillAllocation::query()->create([
                'company_id' => $companyId,
                'party_id' => $doc->party_id,
                'voucher_id' => $voucher->id,
                'document_id' => $doc->id,
                'allocation_type' => 'AGAINST_REF',
                'bill_ref_no' => $doc->doc_no,
                'allocation_date' => $settlementDate,
                'entry_type' => $partySide,
                'amount_minor' => $foreignAmountMinor,
                'notes' => "FX settlement @ {$effectiveSettlementRate} (Gain/Loss base: {$fxGainLossMinor})",
            ]);

            $fxTxn = FxTransaction::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'financial_year_id' => $financialYearId,
                'party_id' => $doc->party_id,
                'document_id' => $doc->id,
                'voucher_id' => $voucher->id,
                'event_type' => 'SETTLEMENT_REALIZED',
                'foreign_currency' => $doc->currency,
                'foreign_amount_minor' => $foreignAmountMinor,
                'booking_rate' => $doc->exchange_rate,
                'settlement_or_closing_rate' => $effectiveSettlementRate,
                'booked_base_minor' => $bookedBaseMinor,
                'settled_or_revalued_base_minor' => $settledBaseMinor,
                'fx_gain_loss_minor' => $fxGainLossMinor,
                'event_date' => $settlementDate,
            ]);

            return [
                'voucher' => $voucher,
                'document' => $doc->fresh(),
                'fx_transaction' => $fxTxn,
                'realized_fx_gain_loss_minor' => $fxGainLossMinor,
            ];
        });
    }

    /**
     * AS-11 / Ind AS 21 Period-End Unrealized FX Revaluation across open foreign AR/AP invoices & bills.
     *
     * @param array<string, string|int> $closingRates Map e.g. ['USD' => '85.50']
     */
    public function revalueOpenForeignBalances(
        int $companyId,
        int $branchId,
        int $financialYearId,
        string $asOfDate,
        array $closingRates = [],
        bool $postJournal = true,
        string $actor = 'system',
    ): array {
        return DB::transaction(function () use ($companyId, $branchId, $financialYearId, $asOfDate, $closingRates, $postJournal, $actor): array {
            $company = Company::query()->findOrFail($companyId);
            $fxAccounts = $this->ensureFxAccounts($companyId);

            $openDocs = CommercialDocument::query()
                ->where('company_id', $companyId)
                ->where('currency', '!=', $company->base_currency)
                ->where('doc_date', '<=', $asOfDate)
                ->whereIn('status', ['POSTED', 'PARTIALLY_PAID'])
                ->with('party')
                ->orderBy('doc_date')
                ->get();

            $journalLines = [];
            $items = [];
            $totalUnrealizedNet = 0;

            foreach ($openDocs as $doc) {
                $unpaidForeign = max(0, $doc->grand_total_minor - $doc->settled_minor);
                if ($unpaidForeign <= 0 || $doc->party?->account_id === null) {
                    continue;
                }

                $curr = strtoupper($doc->currency);
                $closingRate = isset($closingRates[$curr])
                    ? Money::normalizeFxRate($closingRates[$curr])
                    : $this->getEffectiveRate($companyId, $curr, $company->base_currency, $asOfDate);

                $origBase = $this->convertMinorWithRate($companyId, $unpaidForeign, $curr, $company->base_currency, (string) $doc->exchange_rate);
                $priorReval = (int) FxTransaction::query()
                    ->where('company_id', $companyId)
                    ->where('document_id', $doc->id)
                    ->where('event_type', 'PERIOD_END_REVALUATION')
                    ->sum('fx_gain_loss_minor');

                $isSales = $doc->flow_direction === 'SALES';
                // Current carrying value in books (base INR): Sales increases on Gain / decreases on Loss; Purchase decreases on Gain / increases on Loss
                $carryingBase = $isSales ? ($origBase + $priorReval) : ($origBase - $priorReval);
                $mtmBase = $this->convertMinorWithRate($companyId, $unpaidForeign, $curr, $company->base_currency, $closingRate);

                $deltaGainLoss = $isSales ? ($mtmBase - $carryingBase) : ($carryingBase - $mtmBase);
                if ($deltaGainLoss === 0) {
                    continue;
                }

                $totalUnrealizedNet += $deltaGainLoss;
                if ($postJournal) {
                    if ($deltaGainLoss > 0) {
                        $journalLines[] = new VoucherLineData(
                            accountId: (int) $doc->party->account_id,
                            entryType: 'DR',
                            amountMinor: $deltaGainLoss,
                            currency: $company->base_currency,
                            exchangeRate: '1.000000',
                            lineNarration: "Unrealized FX Gain on {$doc->doc_no} ({$curr} @ {$closingRate})",
                        );
                        $journalLines[] = new VoucherLineData(
                            accountId: $fxAccounts['gain_id'],
                            entryType: 'CR',
                            amountMinor: $deltaGainLoss,
                            currency: $company->base_currency,
                            exchangeRate: '1.000000',
                            lineNarration: "Unrealized FX Gain on {$doc->doc_no}",
                        );
                    } else {
                        $absLoss = abs($deltaGainLoss);
                        $journalLines[] = new VoucherLineData(
                            accountId: $fxAccounts['loss_id'],
                            entryType: 'DR',
                            amountMinor: $absLoss,
                            currency: $company->base_currency,
                            exchangeRate: '1.000000',
                            lineNarration: "Unrealized FX Loss on {$doc->doc_no} ({$curr} @ {$closingRate})",
                        );
                        $journalLines[] = new VoucherLineData(
                            accountId: (int) $doc->party->account_id,
                            entryType: 'CR',
                            amountMinor: $absLoss,
                            currency: $company->base_currency,
                            exchangeRate: '1.000000',
                            lineNarration: "Unrealized FX Loss on {$doc->doc_no}",
                        );
                    }
                }

                $items[] = [
                    'document' => $doc,
                    'foreign_currency' => $curr,
                    'unpaid_foreign_minor' => $unpaidForeign,
                    'closing_rate' => $closingRate,
                    'carrying_base_minor' => $carryingBase,
                    'mtm_base_minor' => $mtmBase,
                    'delta_gain_loss_minor' => $deltaGainLoss,
                ];
            }

            $voucher = null;
            if ($postJournal && $journalLines !== []) {
                $voucher = $this->ledger->createVoucher(
                    companyId: $companyId,
                    branchId: $branchId,
                    financialYearId: $financialYearId,
                    voucherType: 'JOURNAL',
                    voucherDate: $asOfDate,
                    lines: $journalLines,
                    narration: "AS-11 Period-End Unrealized FX Revaluation as of {$asOfDate}",
                    referenceNo: "FXREVAL-{$asOfDate}",
                    postImmediately: true,
                    actor: $actor,
                );
            }

            foreach ($items as $item) {
                if (! $postJournal) {
                    continue;
                }
                /** @var CommercialDocument $doc */
                $doc = $item['document'];
                FxTransaction::query()->create([
                    'company_id' => $companyId,
                    'branch_id' => $branchId,
                    'financial_year_id' => $financialYearId,
                    'party_id' => $doc->party_id,
                    'document_id' => $doc->id,
                    'voucher_id' => $voucher?->id,
                    'event_type' => 'PERIOD_END_REVALUATION',
                    'foreign_currency' => $item['foreign_currency'],
                    'foreign_amount_minor' => $item['unpaid_foreign_minor'],
                    'booking_rate' => $doc->exchange_rate,
                    'settlement_or_closing_rate' => $item['closing_rate'],
                    'booked_base_minor' => $item['carrying_base_minor'],
                    'settled_or_revalued_base_minor' => $item['mtm_base_minor'],
                    'fx_gain_loss_minor' => $item['delta_gain_loss_minor'],
                    'event_date' => $asOfDate,
                ]);
            }

            return [
                'as_of_date' => $asOfDate,
                'revalued_documents_count' => count($items),
                'net_unrealized_gain_loss_minor' => $totalUnrealizedNet,
                'voucher_id' => $voucher?->id,
                'voucher_no' => $voucher?->voucher_no,
                'details' => array_map(fn ($i) => [
                    'document_id' => $i['document']->id,
                    'doc_no' => $i['document']->doc_no,
                    'foreign_currency' => $i['foreign_currency'],
                    'unpaid_foreign_minor' => $i['unpaid_foreign_minor'],
                    'closing_rate' => $i['closing_rate'],
                    'carrying_base_minor' => $i['carrying_base_minor'],
                    'mtm_base_minor' => $i['mtm_base_minor'],
                    'delta_gain_loss_minor' => $i['delta_gain_loss_minor'],
                ], $items),
            ];
        });
    }

    public function getFxSummaryReport(int $companyId): array
    {
        $company = Company::query()->findOrFail($companyId);
        $currencies = CurrencyDefinition::query()
            ->where('company_id', $companyId)
            ->orderByDesc('is_base')
            ->orderBy('code')
            ->get();

        $latestRates = [];
        foreach ($currencies as $curr) {
            if ($curr->code === $company->base_currency) {
                continue;
            }
            $r = FxRate::query()
                ->where('company_id', $companyId)
                ->where('from_currency', $curr->code)
                ->where('to_currency', $company->base_currency)
                ->orderByDesc('rate_date')
                ->orderByDesc('id')
                ->first();
            if ($r) {
                $latestRates[] = $r;
            }
        }

        $realized = (int) FxTransaction::query()
            ->where('company_id', $companyId)
            ->where('event_type', 'SETTLEMENT_REALIZED')
            ->sum('fx_gain_loss_minor');

        $unrealized = (int) FxTransaction::query()
            ->where('company_id', $companyId)
            ->where('event_type', 'PERIOD_END_REVALUATION')
            ->sum('fx_gain_loss_minor');

        $openForeignDocs = CommercialDocument::query()
            ->where('company_id', $companyId)
            ->where('currency', '!=', $company->base_currency)
            ->whereIn('status', ['POSTED', 'PARTIALLY_PAID'])
            ->with('party')
            ->get();

        return [
            'base_currency' => $company->base_currency,
            'currencies' => $currencies,
            'latest_rates' => $latestRates,
            'realized_fx_gain_loss_minor' => $realized,
            'unrealized_fx_gain_loss_minor' => $unrealized,
            'open_foreign_documents' => $openForeignDocs,
        ];
    }

    /**
     * @return array{gain_id: int, loss_id: int}
     */
    private function ensureFxAccounts(int $companyId): array
    {
        $company = Company::query()->findOrFail($companyId);
        $incGroup = AccountGroup::query()->where('company_id', $companyId)->where('code', 'INDIRECT_INC')->firstOrFail();
        $expGroup = AccountGroup::query()->where('company_id', $companyId)->where('code', 'INDIRECT_EXP')->firstOrFail();

        $gain = Account::query()->firstOrCreate(
            ['company_id' => $companyId, 'code' => '4102'],
            [
                'group_id' => $incGroup->id,
                'name' => 'Foreign Exchange Gain',
                'normal_balance' => 'CR',
                'account_subtype' => 'FX_GAIN',
                'opening_balance_minor' => 0,
                'opening_balance_type' => 'CR',
                'currency' => $company->base_currency,
                'is_system' => true,
                'is_active' => true,
            ]
        );

        $loss = Account::query()->firstOrCreate(
            ['company_id' => $companyId, 'code' => '5204'],
            [
                'group_id' => $expGroup->id,
                'name' => 'Foreign Exchange Loss',
                'normal_balance' => 'DR',
                'account_subtype' => 'FX_LOSS',
                'opening_balance_minor' => 0,
                'opening_balance_type' => 'DR',
                'currency' => $company->base_currency,
                'is_system' => true,
                'is_active' => true,
            ]
        );

        return ['gain_id' => $gain->id, 'loss_id' => $loss->id];
    }

    private function effectiveLedgerRate(int $companyId, string $fromCurr, string $baseCurr, string $rate): string
    {
        if (strtoupper($fromCurr) === strtoupper($baseCurr)) {
            return '1.000000';
        }
        $scales = CurrencyDefinition::query()
            ->where('company_id', $companyId)
            ->whereIn('code', [strtoupper($fromCurr), strtoupper($baseCurr)])
            ->pluck('scale', 'code');
        $fromScale = (int) ($scales[strtoupper($fromCurr)] ?? 100);
        $baseScale = (int) ($scales[strtoupper($baseCurr)] ?? 100);
        if ($fromScale === $baseScale) {
            return Money::normalizeFxRate($rate);
        }

        return Money::normalizeFxRate(bcdiv(bcmul($rate, (string) $baseScale, 8), (string) $fromScale, 6));
    }
}
