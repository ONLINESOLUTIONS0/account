<?php

declare(strict_types=1);

use App\Domains\Accounting\Models\RevenueSchedule;
use App\Domains\Accounting\Services\IndAs115ScheduleService;
use App\Domains\Integrations\Services\DpiAndMessagingService;
use App\Domains\Intelligence\Services\FinanceIntelligenceService;
use App\Domains\Organization\Models\Company;
use App\Domains\Parties\Services\RecurringAndPortalService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('ledgercraft:daily-maintenance {--date= : Optional YYYY-MM-DD override}', function (
    DpiAndMessagingService $dpi,
    FinanceIntelligenceService $intelligence,
    IndAs115ScheduleService $indAs,
    RecurringAndPortalService $recurring,
): int {
    $today = (string) ($this->option('date') ?: now('Asia/Kolkata')->format('Y-m-d'));
    $companies = Company::query()->where('is_active', true)->orderBy('id')->get();
    $summary = [];

    foreach ($companies as $company) {
        $ims = $dpi->getImsCutoffRiskAlerts($company->id, $today);
        $anomalies = $intelligence->scanAnomalies($company->id, $today);
        $recur = $recurring->processDueTemplates($company->id, $today, 'scheduler');

        $recognizedPeriods = 0;
        $schedules = RevenueSchedule::query()
            ->where('company_id', $company->id)
            ->where('status', 'ACTIVE')
            ->get();

        foreach ($schedules as $sched) {
            $res = $indAs->recognizeDuePeriods($company->id, $sched->id, $today, 'scheduler');
            $recognizedPeriods += (int) ($res['recognized_count'] ?? 0);
        }

        $entry = [
            'company_id' => $company->id,
            'ims_at_risk' => count($ims),
            'anomalies' => count($anomalies),
            'recurring_generated' => count($recur),
            'indas115_periods' => $recognizedPeriods,
        ];
        $summary[] = $entry;
    }

    Log::channel('cert_in_siem')->info('ledgercraft.daily_maintenance.completed', [
        'ist_timestamp' => now('Asia/Kolkata')->toIso8601String(),
        'run_date' => $today,
        'companies_processed' => count($summary),
        'summary' => $summary,
    ]);

    $this->info("LedgerCraft daily maintenance completed for {$today} (".count($summary).' companies).');

    return 0;
})->purpose('Run daily IMS 14th cutoff check, anomaly scan, recurring billing, and Ind AS 115 recognition');

Schedule::command('ledgercraft:daily-maintenance')
    ->dailyAt('02:00')
    ->timezone('Asia/Kolkata')
    ->withoutOverlapping();
