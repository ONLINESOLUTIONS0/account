<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingException;
use App\Domains\Accounting\Exceptions\DuplicateIdempotencyException;
use App\Domains\Accounting\Models\Voucher;
use App\Domains\Accounting\Services\LedgerService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VoucherController extends Controller
{
    public function show(int $companyId, int $voucherId): JsonResponse
    {
        $voucher = Voucher::query()
            ->where('company_id', $companyId)
            ->with('entries.account')
            ->findOrFail($voucherId);

        return response()->json(['data' => $voucher]);
    }

    public function store(Request $request, int $companyId, LedgerService $ledger): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'voucher_type' => ['required', 'string', 'in:'.implode(',', LedgerService::VALID_VOUCHER_TYPES)],
            'voucher_date' => ['required', 'date_format:Y-m-d'],
            'narration' => ['nullable', 'string'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'post_immediately' => ['nullable', 'boolean'],
            'submit_for_approval' => ['nullable', 'boolean'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.account_id' => ['required', 'integer'],
            'lines.*.entry_type' => ['required', 'in:DR,CR'],
            'lines.*.amount_minor' => ['required', 'integer', 'min:1'],
            'lines.*.cost_centre_id' => ['nullable', 'integer'],
            'lines.*.currency' => ['nullable', 'string', 'size:3'],
            'lines.*.exchange_rate' => ['nullable', 'string'],
            'lines.*.line_narration' => ['nullable', 'string', 'max:500'],
        ]);

        $lines = array_map(
            fn (array $l) => new VoucherLineData(
                accountId: (int) $l['account_id'],
                entryType: $l['entry_type'],
                amountMinor: (int) $l['amount_minor'],
                costCentreId: isset($l['cost_centre_id']) ? (int) $l['cost_centre_id'] : null,
                currency: $l['currency'] ?? null,
                exchangeRate: $l['exchange_rate'] ?? '1.000000',
                lineNarration: $l['line_narration'] ?? '',
            ),
            $data['lines'],
        );

        try {
            $voucher = $ledger->createVoucher(
                companyId: $companyId,
                branchId: (int) $data['branch_id'],
                financialYearId: (int) $data['financial_year_id'],
                voucherType: $data['voucher_type'],
                voucherDate: $data['voucher_date'],
                lines: $lines,
                narration: $data['narration'] ?? '',
                referenceNo: $data['reference_no'] ?? null,
                postImmediately: (bool) ($data['post_immediately'] ?? true),
                submitForApproval: (bool) ($data['submit_for_approval'] ?? false),
                idempotencyKey: $data['idempotency_key'] ?? $request->header('Idempotency-Key'),
                actor: $this->actorEmail($request),
            );
        } catch (DuplicateIdempotencyException $e) {
            return response()->json(['error' => $e->getMessage()], 409);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $voucher], 201);
    }

    public function approve(Request $request, int $companyId, int $voucherId, LedgerService $ledger): JsonResponse
    {
        try {
            $voucher = $ledger->approveAndPostVoucher($companyId, $voucherId, $this->actorEmail($request));
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $voucher]);
    }

    public function reverse(Request $request, int $companyId, int $voucherId, LedgerService $ledger): JsonResponse
    {
        $data = $request->validate([
            'reversal_date' => ['nullable', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $res = $ledger->reverseVoucher(
                companyId: $companyId,
                voucherId: $voucherId,
                reversalDate: $data['reversal_date'] ?? null,
                reason: $data['reason'] ?? 'Correction reversal',
                actor: $this->actorEmail($request),
            );
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $res]);
    }
}
