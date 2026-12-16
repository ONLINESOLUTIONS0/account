<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Accounting\Services\FinancialReportService;
use App\Domains\Governance\Services\AuditLogService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function trialBalance(Request $request, int $companyId, FinancialReportService $reports): JsonResponse
    {
        $fyId = (int) $request->query('financial_year_id');
        $branchId = $request->query('branch_id') !== null ? (int) $request->query('branch_id') : null;

        return response()->json([
            'data' => $reports->getTrialBalance(
                companyId: $companyId,
                financialYearId: $fyId,
                fromDate: $request->query('from_date'),
                toDate: $request->query('to_date'),
                branchId: $branchId,
                includeZero: filter_var($request->query('include_zero', false), FILTER_VALIDATE_BOOLEAN),
            ),
        ]);
    }

    public function profitAndLoss(Request $request, int $companyId, FinancialReportService $reports): JsonResponse
    {
        $fyId = (int) $request->query('financial_year_id');
        $branchId = $request->query('branch_id') !== null ? (int) $request->query('branch_id') : null;
        $closingStock = $request->query('closing_stock_minor') !== null ? (int) $request->query('closing_stock_minor') : null;

        return response()->json([
            'data' => $reports->getProfitAndLoss(
                companyId: $companyId,
                financialYearId: $fyId,
                fromDate: $request->query('from_date'),
                toDate: $request->query('to_date'),
                branchId: $branchId,
                closingStockMinor: $closingStock,
            ),
        ]);
    }

    public function balanceSheet(Request $request, int $companyId, FinancialReportService $reports): JsonResponse
    {
        $fyId = (int) $request->query('financial_year_id');
        $branchId = $request->query('branch_id') !== null ? (int) $request->query('branch_id') : null;
        $closingStock = $request->query('closing_stock_minor') !== null ? (int) $request->query('closing_stock_minor') : null;

        return response()->json([
            'data' => $reports->getBalanceSheet(
                companyId: $companyId,
                financialYearId: $fyId,
                asOfDate: $request->query('as_of_date'),
                branchId: $branchId,
                closingStockMinor: $closingStock,
            ),
        ]);
    }

    public function dayBook(Request $request, int $companyId, FinancialReportService $reports): JsonResponse
    {
        $fyId = (int) $request->query('financial_year_id');
        $branchId = $request->query('branch_id') !== null ? (int) $request->query('branch_id') : null;

        return response()->json([
            'data' => $reports->getDayBook(
                companyId: $companyId,
                financialYearId: $fyId,
                fromDate: $request->query('from_date'),
                toDate: $request->query('to_date'),
                voucherType: $request->query('voucher_type'),
                branchId: $branchId,
            ),
        ]);
    }

    public function ledgerStatement(Request $request, int $companyId, int $accountId, FinancialReportService $reports): JsonResponse
    {
        $fyId = (int) $request->query('financial_year_id');

        return response()->json([
            'data' => $reports->getLedgerStatement(
                companyId: $companyId,
                financialYearId: $fyId,
                accountId: $accountId,
                fromDate: $request->query('from_date'),
                toDate: $request->query('to_date'),
            ),
        ]);
    }

    public function auditVerify(int $companyId, AuditLogService $audit): JsonResponse
    {
        return response()->json(['data' => $audit->verifyChain($companyId)]);
    }

    public function cashFlow(Request $request, int $companyId, FinancialReportService $reports): JsonResponse
    {
        $fyId = (int) $request->query('financial_year_id');
        $closingStock = $request->query('closing_stock_minor') !== null ? (int) $request->query('closing_stock_minor') : null;

        return response()->json([
            'data' => $reports->getCashFlowIndirect(
                companyId: $companyId,
                financialYearId: $fyId,
                asOfDate: $request->query('as_of_date'),
                closingStockMinor: $closingStock,
            ),
        ]);
    }
}
