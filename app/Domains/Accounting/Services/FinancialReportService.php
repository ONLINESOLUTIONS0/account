<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Services;

use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Models\Budget;
use App\Domains\Organization\Models\FinancialYear;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Generates real-time Trial Balance, Trading & P&L, Balance Sheet, Ledger Statements,
 * Day Book, Budget Variance, Comparative Statements, and Ratio Analysis directly from MySQL.
 */
final class FinancialReportService
{
    public function getTrialBalance(
        int $companyId,
        int $financialYearId,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?int $branchId = null,
        bool $includeZero = false,
    ): array {
        $fy = FinancialYear::query()->where('company_id', $companyId)->findOrFail($financialYearId);
        $start = $this->assertIsoDate($fromDate ?? $fy->start_date->format('Y-m-d'), 'from_date');
        $end = $this->assertIsoDate($toDate ?? $fy->end_date->format('Y-m-d'), 'to_date');

        $rows = $this->computeAccountBalances($companyId, $financialYearId, $start, $end, $branchId);
        $accountsOut = [];
        $totOpenDr = $totOpenCr = 0;
        $totPeriodDr = $totPeriodCr = 0;
        $totCloseDr = $totCloseCr = 0;

        foreach ($rows as $r) {
            [$openAmt, $openSide] = $this->splitSigned($r['opening_signed_minor']);
            [$closeAmt, $closeSide] = $this->splitSigned($r['closing_signed_minor']);
            $pDr = $r['period_dr_minor'];
            $pCr = $r['period_cr_minor'];

            if ($openAmt > 0) {
                if ($openSide === 'DR') {
                    $totOpenDr += $openAmt;
                } else {
                    $totOpenCr += $openAmt;
                }
            }
            $totPeriodDr += $pDr;
            $totPeriodCr += $pCr;
            if ($closeAmt > 0) {
                if ($closeSide === 'DR') {
                    $totCloseDr += $closeAmt;
                } else {
                    $totCloseCr += $closeAmt;
                }
            }

            if (! $includeZero && $openAmt === 0 && $pDr === 0 && $pCr === 0 && $closeAmt === 0) {
                continue;
            }

            $accountsOut[] = [
                'account_id' => $r['account_id'],
                'code' => $r['code'],
                'name' => $r['name'],
                'account_subtype' => $r['account_subtype'],
                'group_name' => $r['group_name'],
                'root_type' => $r['root_type'],
                'nature' => $r['nature'],
                'opening_dr_minor' => $openSide === 'DR' ? $openAmt : 0,
                'opening_cr_minor' => $openSide === 'CR' ? $openAmt : 0,
                'period_dr_minor' => $pDr,
                'period_cr_minor' => $pCr,
                'closing_dr_minor' => $closeSide === 'DR' ? $closeAmt : 0,
                'closing_cr_minor' => $closeSide === 'CR' ? $closeAmt : 0,
            ];
        }

        return [
            'company_id' => $companyId,
            'financial_year_id' => $financialYearId,
            'branch_id' => $branchId,
            'from_date' => $start,
            'to_date' => $end,
            'accounts' => $accountsOut,
            'totals' => [
                'opening_dr_minor' => $totOpenDr,
                'opening_cr_minor' => $totOpenCr,
                'opening_difference_minor' => $totOpenDr - $totOpenCr,
                'period_dr_minor' => $totPeriodDr,
                'period_cr_minor' => $totPeriodCr,
                'period_difference_minor' => $totPeriodDr - $totPeriodCr,
                'closing_dr_minor' => $totCloseDr,
                'closing_cr_minor' => $totCloseCr,
                'closing_difference_minor' => $totCloseDr - $totCloseCr,
            ],
            'is_balanced' => ($totPeriodDr === $totPeriodCr) && ($totCloseDr === $totCloseCr),
        ];
    }

    public function getProfitAndLoss(
        int $companyId,
        int $financialYearId,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?int $branchId = null,
        ?int $openingStockMinor = null,
        ?int $closingStockMinor = null,
    ): array {
        if ($openingStockMinor !== null && $openingStockMinor < 0) {
            throw new AccountingValidationException('openingStockMinor must be non-negative.');
        }
        if ($closingStockMinor !== null && $closingStockMinor < 0) {
            throw new AccountingValidationException('closingStockMinor must be non-negative.');
        }

        $fy = FinancialYear::query()->where('company_id', $companyId)->findOrFail($financialYearId);
        $start = $this->assertIsoDate($fromDate ?? $fy->start_date->format('Y-m-d'), 'from_date');
        $end = $this->assertIsoDate($toDate ?? $fy->end_date->format('Y-m-d'), 'to_date');
        $rows = $this->computeAccountBalances($companyId, $financialYearId, $start, $end, $branchId);

        $resolvedOpenStock = 0;
        $resolvedCloseStock = 0;
        if ($closingStockMinor !== null) {
            $resolvedCloseStock = $closingStockMinor;
            if ($openingStockMinor !== null) {
                $resolvedOpenStock = $openingStockMinor;
            } else {
                foreach ($rows as $r) {
                    if ($r['account_subtype'] === 'INVENTORY') {
                        $resolvedOpenStock += $r['opening_signed_minor'];
                    }
                }
            }
        }

        $directIncomes = [];
        $directExpenses = [];
        $indirectIncomes = [];
        $indirectExpenses = [];
        $totDirectInc = $totDirectExp = $totIndirectInc = $totIndirectExp = 0;

        foreach ($rows as $r) {
            if ($r['nature'] !== 'PL') {
                continue;
            }
            $periodNetSigned = $r['period_dr_minor'] - $r['period_cr_minor'];
            if ($periodNetSigned === 0) {
                continue;
            }

            if ($r['root_type'] === 'INCOME') {
                $amount = -$periodNetSigned;
                $entry = ['account_id' => $r['account_id'], 'code' => $r['code'], 'name' => $r['name'], 'group_name' => $r['group_name'], 'amount_minor' => $amount];
                if ($r['affects_gross_profit']) {
                    $directIncomes[] = $entry;
                    $totDirectInc += $amount;
                } else {
                    $indirectIncomes[] = $entry;
                    $totIndirectInc += $amount;
                }
            } elseif ($r['root_type'] === 'EXPENSE') {
                $amount = $periodNetSigned;
                $entry = ['account_id' => $r['account_id'], 'code' => $r['code'], 'name' => $r['name'], 'group_name' => $r['group_name'], 'amount_minor' => $amount];
                if ($r['affects_gross_profit']) {
                    $directExpenses[] = $entry;
                    $totDirectExp += $amount;
                } else {
                    $indirectExpenses[] = $entry;
                    $totIndirectExp += $amount;
                }
            }
        }

        $grossProfitMinor = ($totDirectInc + $resolvedCloseStock) - ($totDirectExp + $resolvedOpenStock);
        $netProfitMinor = $grossProfitMinor + $totIndirectInc - $totIndirectExp;

        return [
            'company_id' => $companyId,
            'financial_year_id' => $financialYearId,
            'branch_id' => $branchId,
            'from_date' => $start,
            'to_date' => $end,
            'trading' => [
                'opening_stock_minor' => $resolvedOpenStock,
                'closing_stock_minor' => $resolvedCloseStock,
                'direct_incomes' => $directIncomes,
                'direct_expenses' => $directExpenses,
                'total_direct_income_minor' => $totDirectInc,
                'total_direct_expense_minor' => $totDirectExp,
                'gross_profit_minor' => $grossProfitMinor,
            ],
            'indirect' => [
                'indirect_incomes' => $indirectIncomes,
                'indirect_expenses' => $indirectExpenses,
                'total_indirect_income_minor' => $totIndirectInc,
                'total_indirect_expense_minor' => $totIndirectExp,
            ],
            'net_profit_minor' => $netProfitMinor,
        ];
    }

    public function getBalanceSheet(
        int $companyId,
        int $financialYearId,
        ?string $asOfDate = null,
        ?int $branchId = null,
        ?int $openingStockMinor = null,
        ?int $closingStockMinor = null,
    ): array {
        $fy = FinancialYear::query()->where('company_id', $companyId)->findOrFail($financialYearId);
        $fyStart = $fy->start_date->format('Y-m-d');
        $asOf = $this->assertIsoDate($asOfDate ?? $fy->end_date->format('Y-m-d'), 'as_of_date');

        $rows = $this->computeAccountBalances($companyId, $financialYearId, $fyStart, $asOf, $branchId);
        $pnl = $this->getProfitAndLoss($companyId, $financialYearId, $fyStart, $asOf, $branchId, $openingStockMinor, $closingStockMinor);
        $netProfitMinor = $pnl['net_profit_minor'];

        $assets = [];
        $liabilities = [];
        $equity = [];
        $totAssets = $totLiabilities = $totEquity = $openingDiffSigned = 0;

        foreach ($rows as $r) {
            $openingDiffSigned += $r['opening_signed_minor'];
            if ($r['nature'] !== 'BS') {
                continue;
            }
            if ($closingStockMinor !== null && $r['account_subtype'] === 'INVENTORY') {
                continue;
            }

            $closingSigned = $r['closing_signed_minor'];
            if ($closingSigned === 0) {
                continue;
            }

            $item = [
                'account_id' => $r['account_id'],
                'code' => $r['code'],
                'name' => $r['name'],
                'group_code' => $r['group_code'],
                'group_name' => $r['group_name'],
                'amount_minor' => 0,
            ];

            if ($r['root_type'] === 'ASSET') {
                $item['amount_minor'] = $closingSigned;
                $assets[] = $item;
                $totAssets += $closingSigned;
            } elseif ($r['root_type'] === 'LIABILITY') {
                $item['amount_minor'] = -$closingSigned;
                $liabilities[] = $item;
                $totLiabilities += -$closingSigned;
            } elseif ($r['root_type'] === 'EQUITY') {
                $item['amount_minor'] = -$closingSigned;
                $equity[] = $item;
                $totEquity += -$closingSigned;
            }
        }

        if ($closingStockMinor !== null && $closingStockMinor > 0) {
            $assets[] = [
                'account_id' => null,
                'code' => 'CLOSING_STOCK',
                'name' => 'Closing Stock (Periodic Valuation)',
                'group_code' => 'STOCK',
                'group_name' => 'Stock-in-Hand',
                'amount_minor' => $closingStockMinor,
            ];
            $totAssets += $closingStockMinor;
        }

        $equity[] = [
            'account_id' => null,
            'code' => 'CURRENT_PNL',
            'name' => 'Current Period Net Profit / (Loss)',
            'group_code' => 'RES',
            'group_name' => 'Reserves & Surplus',
            'amount_minor' => $netProfitMinor,
        ];
        $totEquity += $netProfitMinor;

        $totLiabEq = $totLiabilities + $totEquity;
        $diff = $totAssets - $totLiabEq;

        return [
            'company_id' => $companyId,
            'financial_year_id' => $financialYearId,
            'branch_id' => $branchId,
            'as_of_date' => $asOf,
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'total_assets_minor' => $totAssets,
            'total_liabilities_minor' => $totLiabilities,
            'total_equity_minor' => $totEquity,
            'total_liabilities_and_equity_minor' => $totLiabEq,
            'opening_difference_minor' => $openingDiffSigned,
            'difference_minor' => $diff,
            'is_balanced' => $diff === 0,
        ];
    }

    public function getLedgerStatement(
        int $companyId,
        int $financialYearId,
        int $accountId,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?int $branchId = null,
    ): array {
        $fy = FinancialYear::query()->where('company_id', $companyId)->findOrFail($financialYearId);
        $account = Account::query()->where('company_id', $companyId)->findOrFail($accountId);
        $start = $this->assertIsoDate($fromDate ?? $fy->start_date->format('Y-m-d'), 'from_date');
        $end = $this->assertIsoDate($toDate ?? $fy->end_date->format('Y-m-d'), 'to_date');

        $obRow = DB::table('account_opening_balances')
            ->where('financial_year_id', $financialYearId)
            ->where('account_id', $accountId)
            ->first();

        $baseOpenMinor = $obRow ? (int) $obRow->opening_balance_minor : (int) $account->opening_balance_minor;
        $baseOpenType = $obRow ? (string) $obRow->opening_balance_type : (string) $account->opening_balance_type;
        $openingSigned = $baseOpenType === 'DR' ? $baseOpenMinor : -$baseOpenMinor;

        $priorQuery = DB::table('ledger_entries as le')
            ->join('vouchers as v', 'v.id', '=', 'le.voucher_id')
            ->where('le.company_id', $companyId)
            ->where('le.account_id', $accountId)
            ->where('v.financial_year_id', $financialYearId)
            ->whereIn('v.status', ['POSTED', 'REVERSED'])
            ->where('v.is_non_posting', 0)
            ->where('v.voucher_date', '<', $start);

        if ($branchId !== null) {
            $priorQuery->where('v.branch_id', $branchId);
        }

        $prior = $priorQuery->selectRaw("
            COALESCE(SUM(CASE WHEN le.entry_type = 'DR' THEN le.base_amount_minor ELSE 0 END), 0) AS dr_minor,
            COALESCE(SUM(CASE WHEN le.entry_type = 'CR' THEN le.base_amount_minor ELSE 0 END), 0) AS cr_minor
        ")->first();

        $openingSigned += (int) $prior->dr_minor - (int) $prior->cr_minor;

        $txQuery = DB::table('ledger_entries as le')
            ->join('vouchers as v', 'v.id', '=', 'le.voucher_id')
            ->where('le.company_id', $companyId)
            ->where('le.account_id', $accountId)
            ->where('v.financial_year_id', $financialYearId)
            ->whereIn('v.status', ['POSTED', 'REVERSED'])
            ->where('v.is_non_posting', 0)
            ->whereBetween('v.voucher_date', [$start, $end]);

        if ($branchId !== null) {
            $txQuery->where('v.branch_id', $branchId);
        }

        $txRows = $txQuery
            ->orderBy('v.voucher_date')
            ->orderBy('v.id')
            ->orderBy('le.line_no')
            ->get([
                'v.id as voucher_id', 'v.voucher_no', 'v.voucher_type', 'v.voucher_date',
                'v.status', 'v.narration', 'le.line_no', 'le.entry_type',
                'le.base_amount_minor', 'le.line_narration',
            ]);

        $runningSigned = $openingSigned;
        $entriesOut = [];
        $periodDr = $periodCr = 0;

        foreach ($txRows as $row) {
            $amt = (int) $row->base_amount_minor;
            if ($row->entry_type === 'DR') {
                $runningSigned += $amt;
                $periodDr += $amt;
            } else {
                $runningSigned -= $amt;
                $periodCr += $amt;
            }
            [$runAmt, $runSide] = $this->splitSigned($runningSigned);
            $entriesOut[] = [
                'voucher_id' => (int) $row->voucher_id,
                'voucher_no' => $row->voucher_no,
                'voucher_type' => $row->voucher_type,
                'voucher_date' => $row->voucher_date,
                'status' => $row->status,
                'narration' => $row->line_narration ?: $row->narration,
                'dr_minor' => $row->entry_type === 'DR' ? $amt : 0,
                'cr_minor' => $row->entry_type === 'CR' ? $amt : 0,
                'running_balance_minor' => $runAmt,
                'running_balance_type' => $runSide,
            ];
        }

        [$openAmt, $openSide] = $this->splitSigned($openingSigned);
        [$closeAmt, $closeSide] = $this->splitSigned($runningSigned);

        return [
            'account' => $account->toArray(),
            'from_date' => $start,
            'to_date' => $end,
            'opening_balance_minor' => $openAmt,
            'opening_balance_type' => $openSide,
            'period_dr_minor' => $periodDr,
            'period_cr_minor' => $periodCr,
            'closing_balance_minor' => $closeAmt,
            'closing_balance_type' => $closeSide,
            'entries' => $entriesOut,
        ];
    }

    public function getDayBook(
        int $companyId,
        int $financialYearId,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?string $voucherType = null,
        ?int $branchId = null,
    ): array {
        $fy = FinancialYear::query()->where('company_id', $companyId)->findOrFail($financialYearId);
        $start = $this->assertIsoDate($fromDate ?? $fy->start_date->format('Y-m-d'), 'from_date');
        $end = $this->assertIsoDate($toDate ?? $fy->end_date->format('Y-m-d'), 'to_date');

        $query = DB::table('vouchers as v')
            ->leftJoin('ledger_entries as le', 'le.voucher_id', '=', 'v.id')
            ->where('v.company_id', $companyId)
            ->where('v.financial_year_id', $financialYearId)
            ->whereBetween('v.voucher_date', [$start, $end]);

        if ($voucherType !== null) {
            $query->where('v.voucher_type', strtoupper(trim($voucherType)));
        }
        if ($branchId !== null) {
            $query->where('v.branch_id', $branchId);
        }

        return $query
            ->groupBy('v.id', 'v.voucher_no', 'v.voucher_type', 'v.voucher_date', 'v.status', 'v.narration', 'v.reference_no', 'v.branch_id')
            ->orderBy('v.voucher_date')
            ->orderBy('v.id')
            ->selectRaw("
                v.id, v.branch_id, v.voucher_no, v.voucher_type, v.voucher_date, v.status,
                v.narration, v.reference_no,
                COALESCE(SUM(CASE WHEN le.entry_type = 'DR' THEN le.base_amount_minor ELSE 0 END), 0) AS total_dr_minor,
                COALESCE(SUM(CASE WHEN le.entry_type = 'CR' THEN le.base_amount_minor ELSE 0 END), 0) AS total_cr_minor
            ")
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    public function getBudgetVariance(int $companyId, int $budgetId): array
    {
        $budget = Budget::query()->where('company_id', $companyId)->with('lines.account')->findOrFail($budgetId);
        $items = [];

        foreach ($budget->lines as $line) {
            $query = DB::table('ledger_entries as le')
                ->join('vouchers as v', 'v.id', '=', 'le.voucher_id')
                ->where('le.company_id', $companyId)
                ->where('le.account_id', $line->account_id)
                ->where('v.financial_year_id', $budget->financial_year_id)
                ->whereIn('v.status', ['POSTED', 'REVERSED'])
                ->where('v.is_non_posting', 0)
                ->whereBetween('v.voucher_date', [$line->period_start->format('Y-m-d'), $line->period_end->format('Y-m-d')]);

            if ($line->cost_centre_id !== null) {
                $query->where('le.cost_centre_id', $line->cost_centre_id);
            }

            $agg = $query->selectRaw("
                COALESCE(SUM(CASE WHEN le.entry_type = 'DR' THEN le.base_amount_minor ELSE 0 END), 0) AS dr_minor,
                COALESCE(SUM(CASE WHEN le.entry_type = 'CR' THEN le.base_amount_minor ELSE 0 END), 0) AS cr_minor
            ")->first();

            $actual = $line->account->normal_balance === 'DR'
                ? (int) $agg->dr_minor - (int) $agg->cr_minor
                : (int) $agg->cr_minor - (int) $agg->dr_minor;

            $budgeted = (int) $line->amount_minor;
            $variance = $budgeted - $actual;
            $pct = $budgeted > 0 ? round(($actual / $budgeted) * 100, 2) : 0.0;

            $items[] = [
                'account_id' => $line->account_id,
                'account_code' => $line->account->code,
                'account_name' => $line->account->name,
                'cost_centre_id' => $line->cost_centre_id,
                'period_start' => $line->period_start->format('Y-m-d'),
                'period_end' => $line->period_end->format('Y-m-d'),
                'budgeted_minor' => $budgeted,
                'actual_minor' => $actual,
                'variance_minor' => $variance,
                'utilization_pct' => $pct,
                'is_over_budget' => $actual > $budgeted,
            ];
        }

        return ['budget' => $budget->toArray(), 'lines' => $items];
    }

    public function getComparativeProfitAndLoss(
        int $companyId,
        int $fyAId,
        int $fyBId,
        ?int $closingStockAMinor = null,
        ?int $closingStockBMinor = null,
    ): array {
        $pnlA = $this->getProfitAndLoss($companyId, $fyAId, closingStockMinor: $closingStockAMinor);
        $pnlB = $this->getProfitAndLoss($companyId, $fyBId, closingStockMinor: $closingStockBMinor);

        return [
            'period_a' => $pnlA,
            'period_b' => $pnlB,
            'gross_profit_diff_minor' => $pnlB['trading']['gross_profit_minor'] - $pnlA['trading']['gross_profit_minor'],
            'net_profit_diff_minor' => $pnlB['net_profit_minor'] - $pnlA['net_profit_minor'],
        ];
    }

    public function getRatioAnalysis(
        int $companyId,
        int $financialYearId,
        ?string $asOfDate = null,
        ?int $closingStockMinor = null,
    ): array {
        $bs = $this->getBalanceSheet($companyId, $financialYearId, $asOfDate, closingStockMinor: $closingStockMinor);
        $pnl = $this->getProfitAndLoss($companyId, $financialYearId, toDate: $asOfDate, closingStockMinor: $closingStockMinor);

        $currentAssets = 0;
        $inventory = 0;
        $currentLiabilities = 0;
        $totalDebt = 0;

        foreach ($bs['assets'] as $a) {
            if (in_array($a['group_code'], ['STOCK', 'DEPOSITS', 'LOANS_ADV', 'SUNDRY_DR', 'CASH', 'BANK', 'GST_INPUT'], true)) {
                $currentAssets += $a['amount_minor'];
            }
            if ($a['group_code'] === 'STOCK') {
                $inventory += $a['amount_minor'];
            }
        }
        foreach ($bs['liabilities'] as $l) {
            if (in_array($l['group_code'], ['DUTIES', 'PROV', 'SUNDRY_CR', 'EMP_PAY'], true)) {
                $currentLiabilities += $l['amount_minor'];
            }
            if (in_array($l['group_code'], ['BANK_OD', 'SEC_LOAN', 'UNSEC_LOAN'], true)) {
                $totalDebt += $l['amount_minor'];
            }
        }

        $revenue = $pnl['trading']['total_direct_income_minor'];
        $grossProfit = $pnl['trading']['gross_profit_minor'];
        $netProfit = $pnl['net_profit_minor'];
        $equity = $bs['total_equity_minor'];

        return [
            'working_capital_minor' => $currentAssets - $currentLiabilities,
            'current_ratio' => $currentLiabilities > 0 ? round($currentAssets / $currentLiabilities, 2) : null,
            'quick_ratio' => $currentLiabilities > 0 ? round(($currentAssets - $inventory) / $currentLiabilities, 2) : null,
            'debt_to_equity_ratio' => $equity > 0 ? round($totalDebt / $equity, 2) : null,
            'gross_profit_margin_pct' => $revenue > 0 ? round(($grossProfit / $revenue) * 100, 2) : null,
            'net_profit_margin_pct' => $revenue > 0 ? round(($netProfit / $revenue) * 100, 2) : null,
        ];
    }

    /**
     * Indirect Cash Flow Statement reconciling Opening Cash/Bank to Closing Cash/Bank.
     */
    public function getCashFlowIndirect(
        int $companyId,
        int $financialYearId,
        ?string $asOfDate = null,
        ?int $closingStockMinor = null,
    ): array {
        $fy = FinancialYear::query()->where('company_id', $companyId)->findOrFail($financialYearId);
        $fyStart = $fy->start_date->format('Y-m-d');
        $asOf = $this->assertIsoDate($asOfDate ?? $fy->end_date->format('Y-m-d'), 'as_of_date');

        $rows = $this->computeAccountBalances($companyId, $financialYearId, $fyStart, $asOf, null);
        $pnl = $this->getProfitAndLoss($companyId, $financialYearId, $fyStart, $asOf, null, null, $closingStockMinor);

        $openingCashBank = 0;
        $closingCashBank = 0;
        $workingCapitalDelta = 0;
        $investingCash = 0;
        $financingCash = 0;

        foreach ($rows as $r) {
            if ($r['nature'] !== 'BS') {
                continue;
            }
            $delta = $r['closing_signed_minor'] - $r['opening_signed_minor'];

            if (in_array($r['group_code'], ['CASH', 'BANK'], true)) {
                $openingCashBank += $r['opening_signed_minor'];
                $closingCashBank += $r['closing_signed_minor'];
            } elseif (in_array($r['group_code'], ['FIXED_ASSETS', 'INVESTMENTS'], true)) {
                $investingCash -= $delta;
            } elseif (in_array($r['group_code'], ['CAP', 'RES', 'LOANS_LIAB', 'BANK_OD', 'SEC_LOAN', 'UNSEC_LOAN'], true)) {
                // Increase in liability/equity is a credit (negative signed delta => positive cash inflow).
                $financingCash -= $delta;
            } elseif ($closingStockMinor !== null && $r['account_subtype'] === 'INVENTORY') {
                $workingCapitalDelta -= ($closingStockMinor - $r['opening_signed_minor']);
            } else {
                // Current assets increase reduces cash; current liabilities increase increases cash.
                $workingCapitalDelta -= $delta;
            }
        }

        $operatingCash = $pnl['net_profit_minor'] + $workingCapitalDelta;
        $netCashChange = $operatingCash + $investingCash + $financingCash;

        return [
            'from_date' => $fyStart,
            'to_date' => $asOf,
            'operating_cash_flow_minor' => $operatingCash,
            'investing_cash_flow_minor' => $investingCash,
            'financing_cash_flow_minor' => $financingCash,
            'net_cash_change_minor' => $netCashChange,
            'opening_cash_and_bank_minor' => $openingCashBank,
            'closing_cash_and_bank_minor' => $closingCashBank,
            'reconciles' => ($openingCashBank + $netCashChange) === $closingCashBank,
        ];
    }

    /**
     * Direct Cash Flow Statement classifying actual Cash & Bank voucher receipts vs payments.
     */
    public function getCashFlowDirect(
        int $companyId,
        int $financialYearId,
        ?string $asOfDate = null,
    ): array {
        $fy = FinancialYear::query()->where('company_id', $companyId)->findOrFail($financialYearId);
        $fyStart = $fy->start_date->format('Y-m-d');
        $asOf = $this->assertIsoDate($asOfDate ?? $fy->end_date->format('Y-m-d'), 'as_of_date');

        $cashBankAccounts = DB::table('accounts as a')
            ->join('account_groups as g', 'g.id', '=', 'a.group_id')
            ->where('a.company_id', $companyId)
            ->whereIn('g.code', ['CASH', 'BANK'])
            ->pluck('a.id')
            ->all();

        $receiptsMinor = 0;
        $paymentsMinor = 0;
        $byCounterGroup = [];

        if ($cashBankAccounts !== []) {
            $rows = DB::table('ledger_entries as le')
                ->join('vouchers as v', 'v.id', '=', 'le.voucher_id')
                ->join('ledger_entries as opp', function ($j): void {
                    $j->on('opp.voucher_id', '=', 'le.voucher_id')
                        ->whereColumn('opp.id', '!=', 'le.id');
                })
                ->join('accounts as oa', 'oa.id', '=', 'opp.account_id')
                ->join('account_groups as og', 'og.id', '=', 'oa.group_id')
                ->where('le.company_id', $companyId)
                ->where('v.financial_year_id', $financialYearId)
                ->whereIn('v.status', ['POSTED', 'REVERSED'])
                ->where('v.is_non_posting', 0)
                ->whereBetween('v.voucher_date', [$fyStart, $asOf])
                ->whereIn('le.account_id', $cashBankAccounts)
                ->whereNotIn('og.code', ['CASH', 'BANK'])
                ->select([
                    'le.entry_type',
                    'le.base_amount_minor',
                    'opp.base_amount_minor as opp_amount',
                    'og.name as counter_group',
                ])
                ->get();

            $directRows = DB::table('ledger_entries as le')
                ->join('vouchers as v', 'v.id', '=', 'le.voucher_id')
                ->where('le.company_id', $companyId)
                ->where('v.financial_year_id', $financialYearId)
                ->whereIn('v.status', ['POSTED', 'REVERSED'])
                ->where('v.is_non_posting', 0)
                ->where('v.voucher_type', '!=', 'CONTRA')
                ->whereBetween('v.voucher_date', [$fyStart, $asOf])
                ->whereIn('le.account_id', $cashBankAccounts)
                ->selectRaw("
                    COALESCE(SUM(CASE WHEN le.entry_type = 'DR' THEN le.base_amount_minor ELSE 0 END), 0) AS dr_minor,
                    COALESCE(SUM(CASE WHEN le.entry_type = 'CR' THEN le.base_amount_minor ELSE 0 END), 0) AS cr_minor
                ")
                ->first();
            $receiptsMinor = (int) ($directRows->dr_minor ?? 0);
            $paymentsMinor = (int) ($directRows->cr_minor ?? 0);

            foreach ($rows as $r) {
                $bucket = $byCounterGroup[$r->counter_group] ?? ['inflow_minor' => 0, 'outflow_minor' => 0];
                if ($r->entry_type === 'DR') {
                    $bucket['inflow_minor'] += min((int) $r->base_amount_minor, (int) $r->opp_amount);
                } else {
                    $bucket['outflow_minor'] += min((int) $r->base_amount_minor, (int) $r->opp_amount);
                }
                $byCounterGroup[$r->counter_group] = $bucket;
            }
        }

        return [
            'from_date' => $fyStart,
            'to_date' => $asOf,
            'total_cash_receipts_minor' => $receiptsMinor,
            'total_cash_payments_minor' => $paymentsMinor,
            'net_direct_cash_flow_minor' => $receiptsMinor - $paymentsMinor,
            'breakdown_by_group' => $byCounterGroup,
        ];
    }

    /**
     * Funds Flow Statement tracking Sources of Funds vs Application of Funds & Working Capital Delta.
     */
    public function getFundsFlowStatement(
        int $companyId,
        int $financialYearId,
        ?string $asOfDate = null,
        ?int $closingStockMinor = null,
    ): array {
        $fy = FinancialYear::query()->where('company_id', $companyId)->findOrFail($financialYearId);
        $fyStart = $fy->start_date->format('Y-m-d');
        $asOf = $this->assertIsoDate($asOfDate ?? $fy->end_date->format('Y-m-d'), 'as_of_date');

        $rows = $this->computeAccountBalances($companyId, $financialYearId, $fyStart, $asOf, null);
        $pnl = $this->getProfitAndLoss($companyId, $financialYearId, $fyStart, $asOf, null, null, $closingStockMinor);

        $sourcesMinor = max(0, $pnl['net_profit_minor']);
        $applicationsMinor = $pnl['net_profit_minor'] < 0 ? abs($pnl['net_profit_minor']) : 0;
        $wcDelta = 0;

        foreach ($rows as $r) {
            if ($r['nature'] !== 'BS') {
                continue;
            }
            $delta = $r['closing_signed_minor'] - $r['opening_signed_minor'];
            if (in_array($r['group_code'], ['CAP', 'RES', 'SEC_LOAN', 'UNSEC_LOAN', 'LOANS_LIAB'], true)) {
                if ($delta < 0) {
                    $sourcesMinor += abs($delta);
                } elseif ($delta > 0) {
                    $applicationsMinor += $delta;
                }
            } elseif (in_array($r['group_code'], ['FIXED_ASSETS', 'INVESTMENTS'], true)) {
                if ($delta > 0) {
                    $applicationsMinor += $delta;
                } elseif ($delta < 0) {
                    $sourcesMinor += abs($delta);
                }
            } elseif ($closingStockMinor !== null && $r['account_subtype'] === 'INVENTORY') {
                $wcDelta += ($closingStockMinor - $r['opening_signed_minor']);
            } else {
                $wcDelta += $delta;
            }
        }

        return [
            'from_date' => $fyStart,
            'to_date' => $asOf,
            'sources_of_funds_minor' => $sourcesMinor,
            'applications_of_funds_minor' => $applicationsMinor,
            'net_working_capital_change_minor' => $wcDelta,
            'reconciles' => ($sourcesMinor - $applicationsMinor) === $wcDelta,
        ];
    }

    /**
     * Drill-down hierarchy: Group -> Account Ledgers -> Monthly Breakdown for UI drill-down.
     */
    public function getGroupDrillDown(int $companyId, int $financialYearId, string $groupCode): array
    {
        $fy = FinancialYear::query()->where('company_id', $companyId)->findOrFail($financialYearId);
        $balances = $this->computeAccountBalances($companyId, $financialYearId, $fy->start_date->format('Y-m-d'), $fy->end_date->format('Y-m-d'), null);
        $filtered = array_values(array_filter($balances, fn ($r) => $r['group_code'] === $groupCode));

        return [
            'group_code' => $groupCode,
            'financial_year' => $fy->code,
            'accounts' => $filtered,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function computeAccountBalances(
        int $companyId,
        int $financialYearId,
        string $fromDate,
        string $toDate,
        ?int $branchId,
    ): array {
        $branchSql = $branchId !== null ? 'AND v.branch_id = ?' : '';

        $sql = "
            SELECT
                a.id AS account_id,
                a.code,
                a.name,
                a.account_subtype,
                g.code AS group_code,
                g.name AS group_name,
                g.root_type,
                g.nature,
                g.affects_gross_profit,
                g.display_order,
                COALESCE(MAX(ob.opening_balance_minor), a.opening_balance_minor) AS resolved_opening_minor,
                COALESCE(MAX(ob.opening_balance_type), a.opening_balance_type) AS resolved_opening_type,
                COALESCE(SUM(CASE
                    WHEN v.id IS NOT NULL AND v.voucher_date < ? AND le.entry_type = 'DR'
                    THEN le.base_amount_minor ELSE 0 END), 0) AS prior_dr_minor,
                COALESCE(SUM(CASE
                    WHEN v.id IS NOT NULL AND v.voucher_date < ? AND le.entry_type = 'CR'
                    THEN le.base_amount_minor ELSE 0 END), 0) AS prior_cr_minor,
                COALESCE(SUM(CASE
                    WHEN v.id IS NOT NULL AND v.voucher_date BETWEEN ? AND ? AND le.entry_type = 'DR'
                    THEN le.base_amount_minor ELSE 0 END), 0) AS period_dr_minor,
                COALESCE(SUM(CASE
                    WHEN v.id IS NOT NULL AND v.voucher_date BETWEEN ? AND ? AND le.entry_type = 'CR'
                    THEN le.base_amount_minor ELSE 0 END), 0) AS period_cr_minor
            FROM accounts a
            JOIN account_groups g ON g.id = a.group_id
            LEFT JOIN account_opening_balances ob ON ob.account_id = a.id AND ob.financial_year_id = ?
            LEFT JOIN ledger_entries le ON le.account_id = a.id AND le.company_id = a.company_id
            LEFT JOIN vouchers v ON v.id = le.voucher_id
                AND v.financial_year_id = ?
                AND v.status IN ('POSTED', 'REVERSED')
                AND v.is_non_posting = 0
                {$branchSql}
            WHERE a.company_id = ?
            GROUP BY
                a.id, a.code, a.name, a.account_subtype, g.code, g.name,
                g.root_type, g.nature, g.affects_gross_profit, g.display_order,
                a.opening_balance_minor, a.opening_balance_type
            ORDER BY g.display_order ASC, a.code ASC
        ";

        // Note: ob join uses financial_year_id before v join! Reorder bindings accurately:
        $orderedBindings = [$fromDate, $fromDate, $fromDate, $toDate, $fromDate, $toDate, $financialYearId, $financialYearId];
        if ($branchId !== null) {
            $orderedBindings[] = $branchId;
        }
        $orderedBindings[] = $companyId;

        $rows = DB::select($sql, $orderedBindings);
        $out = [];
        foreach ($rows as $row) {
            $baseOpenSigned = $row->resolved_opening_type === 'DR'
                ? (int) $row->resolved_opening_minor
                : -(int) $row->resolved_opening_minor;
            $openingSigned = $baseOpenSigned + (int) $row->prior_dr_minor - (int) $row->prior_cr_minor;
            $pDr = (int) $row->period_dr_minor;
            $pCr = (int) $row->period_cr_minor;
            $closingSigned = $openingSigned + $pDr - $pCr;

            $out[] = [
                'account_id' => (int) $row->account_id,
                'code' => $row->code,
                'name' => $row->name,
                'account_subtype' => $row->account_subtype,
                'group_code' => $row->group_code,
                'group_name' => $row->group_name,
                'root_type' => $row->root_type,
                'nature' => $row->nature,
                'affects_gross_profit' => (bool) $row->affects_gross_profit,
                'opening_signed_minor' => $openingSigned,
                'period_dr_minor' => $pDr,
                'period_cr_minor' => $pCr,
                'closing_signed_minor' => $closingSigned,
            ];
        }

        return $out;
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function splitSigned(int $signedMinor): array
    {
        return $signedMinor >= 0 ? [$signedMinor, 'DR'] : [abs($signedMinor), 'CR'];
    }

    private function assertIsoDate(string $value, string $field): string
    {
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));
        if ($dt === false || $dt->format('Y-m-d') !== trim($value)) {
            throw new AccountingValidationException("Invalid {$field} (expected YYYY-MM-DD): {$value}");
        }

        return $dt->format('Y-m-d');
    }
}
