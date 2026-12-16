<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Services;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Models\RevenueSchedule;
use App\Domains\Accounting\Models\RevenueScheduleLine;
use Illuminate\Support\Facades\DB;

/**
 * Ind AS 115 / ASC 606 Deferred Revenue & Prepaid Expense Amortization Engine.
 */
final class IndAs115ScheduleService
{
    public function __construct(
        private readonly LedgerService $ledger,
    ) {}

    public function createSchedule(
        int $companyId,
        int $branchId,
        int $financialYearId,
        string $scheduleType,
        string $contractRef,
        int $deferredAccountId,
        int $recognitionAccountId,
        int $totalAmountMinor,
        int $periodsCount,
        string $startDate,
        ?int $counterPartyOrBankAccountId = null,
        string $actor = 'system',
    ): RevenueSchedule {
        $type = strtoupper(trim($scheduleType));
        if (! in_array($type, ['DEFERRED_REVENUE', 'PREPAID_EXPENSE'], true)) {
            throw new AccountingValidationException("schedule_type must be DEFERRED_REVENUE or PREPAID_EXPENSE.");
        }
        if ($totalAmountMinor <= 0 || $periodsCount < 1) {
            throw new AccountingValidationException('totalAmountMinor and periodsCount must be > 0.');
        }

        return DB::transaction(function () use (
            $companyId, $branchId, $financialYearId, $type, $contractRef,
            $deferredAccountId, $recognitionAccountId, $totalAmountMinor, $periodsCount,
            $startDate, $counterPartyOrBankAccountId, $actor
        ): RevenueSchedule {
            Account::query()->where('company_id', $companyId)->findOrFail($deferredAccountId);
            Account::query()->where('company_id', $companyId)->findOrFail($recognitionAccountId);

            if ($counterPartyOrBankAccountId !== null) {
                $lines = $type === 'DEFERRED_REVENUE'
                    ? [
                        new VoucherLineData($counterPartyOrBankAccountId, 'DR', $totalAmountMinor, lineNarration: "Deferred contract {$contractRef}"),
                        new VoucherLineData($deferredAccountId, 'CR', $totalAmountMinor, lineNarration: "Unearned revenue {$contractRef}"),
                    ]
                    : [
                        new VoucherLineData($deferredAccountId, 'DR', $totalAmountMinor, lineNarration: "Prepaid asset {$contractRef}"),
                        new VoucherLineData($counterPartyOrBankAccountId, 'CR', $totalAmountMinor, lineNarration: "Prepaid payment {$contractRef}"),
                    ];

                $this->ledger->createVoucher(
                    companyId: $companyId,
                    branchId: $branchId,
                    financialYearId: $financialYearId,
                    voucherType: 'JOURNAL',
                    voucherDate: $startDate,
                    lines: $lines,
                    narration: "Ind AS 115 Initial Deferral ({$contractRef})",
                    actor: $actor,
                );
            }

            $schedule = RevenueSchedule::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'financial_year_id' => $financialYearId,
                'schedule_type' => $type,
                'contract_ref' => strtoupper(trim($contractRef)),
                'deferred_account_id' => $deferredAccountId,
                'recognition_account_id' => $recognitionAccountId,
                'total_amount_minor' => $totalAmountMinor,
                'periods_count' => $periodsCount,
                'start_date' => $startDate,
                'status' => 'ACTIVE',
            ]);

            $basePerPeriod = intdiv($totalAmountMinor, $periodsCount);
            $remainder = $totalAmountMinor - ($basePerPeriod * $periodsCount);

            for ($i = 1; $i <= $periodsCount; $i++) {
                $amt = $i === $periodsCount ? $basePerPeriod + $remainder : $basePerPeriod;
                $recDate = date('Y-m-d', strtotime($startDate.' +'.($i - 1).' month'));

                RevenueScheduleLine::query()->create([
                    'revenue_schedule_id' => $schedule->id,
                    'period_no' => $i,
                    'recognition_date' => $recDate,
                    'amount_minor' => $amt,
                    'status' => 'PENDING',
                ]);
            }

            return $schedule->fresh('lines');
        });
    }

    /**
     * Recognize all due PENDING periods up to $asOfDate via balanced JOURNAL vouchers.
     *
     * @return array{recognized_count:int, recognized_amount_minor:int, schedule:RevenueSchedule}
     */
    public function recognizeDuePeriods(
        int $companyId,
        int $scheduleId,
        string $asOfDate,
        string $actor = 'scheduler',
    ): array {
        return DB::transaction(function () use ($companyId, $scheduleId, $asOfDate, $actor): array {
            $schedule = RevenueSchedule::query()->where('company_id', $companyId)->lockForUpdate()->findOrFail($scheduleId);
            $dueLines = RevenueScheduleLine::query()
                ->where('revenue_schedule_id', $schedule->id)
                ->where('status', 'PENDING')
                ->where('recognition_date', '<=', $asOfDate)
                ->orderBy('period_no')
                ->lockForUpdate()
                ->get();

            $count = 0;
            $totalRecognized = 0;

            foreach ($dueLines as $line) {
                $vLines = $schedule->schedule_type === 'DEFERRED_REVENUE'
                    ? [
                        new VoucherLineData($schedule->deferred_account_id, 'DR', $line->amount_minor, lineNarration: "Recognize period {$line->period_no}"),
                        new VoucherLineData($schedule->recognition_account_id, 'CR', $line->amount_minor, lineNarration: "Revenue recognized {$schedule->contract_ref}"),
                    ]
                    : [
                        new VoucherLineData($schedule->recognition_account_id, 'DR', $line->amount_minor, lineNarration: "Amortize expense {$schedule->contract_ref}"),
                        new VoucherLineData($schedule->deferred_account_id, 'CR', $line->amount_minor, lineNarration: "Prepaid period {$line->period_no}"),
                    ];

                $voucher = $this->ledger->createVoucher(
                    companyId: $companyId,
                    branchId: $schedule->branch_id,
                    financialYearId: $schedule->financial_year_id,
                    voucherType: 'JOURNAL',
                    voucherDate: $line->recognition_date->format('Y-m-d'),
                    lines: $vLines,
                    narration: "Ind AS 115 Period {$line->period_no}/{$schedule->periods_count} ({$schedule->contract_ref})",
                    actor: $actor,
                );

                $line->status = 'RECOGNIZED';
                $line->voucher_id = $voucher->id;
                $line->save();
                $count++;
                $totalRecognized += $line->amount_minor;
            }

            $remaining = RevenueScheduleLine::query()
                ->where('revenue_schedule_id', $schedule->id)
                ->where('status', 'PENDING')
                ->count();
            if ($remaining === 0) {
                $schedule->status = 'COMPLETED';
                $schedule->save();
            }

            return [
                'recognized_count' => $count,
                'recognized_amount_minor' => $totalRecognized,
                'schedule' => $schedule->fresh('lines'),
            ];
        });
    }
}
