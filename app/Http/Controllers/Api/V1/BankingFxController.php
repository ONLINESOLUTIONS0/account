<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Accounting\Exceptions\AccountingException;
use App\Domains\Banking\Models\BankStatementLine;
use App\Domains\Banking\Models\BankStatementMapper;
use App\Domains\Banking\Models\ChequeInstrument;
use App\Domains\Banking\Models\UpiPaymentRequest;
use App\Domains\Banking\Services\BankAccountAndStatementService;
use App\Domains\Banking\Services\BankReconciliationService;
use App\Domains\Banking\Services\ChequeAndUpiService;
use App\Domains\Banking\Services\MultiCurrencyService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BankingFxController extends Controller
{
    public function listBankAccounts(int $companyId, BankAccountAndStatementService $banks): JsonResponse
    {
        return response()->json(['data' => $banks->listBankAccounts($companyId)]);
    }

    public function createBankAccount(Request $request, int $companyId, BankAccountAndStatementService $banks): JsonResponse
    {
        $data = $request->validate([
            'bank_name' => ['required', 'string', 'max:150'],
            'account_number' => ['required', 'string', 'max:48'],
            'account_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'ifsc_code' => ['nullable', 'string', 'max:20'],
            'swift_code' => ['nullable', 'string', 'max:20'],
            'account_type' => ['nullable', 'in:CURRENT,SAVINGS,CC_OD,ESCROW'],
            'currency' => ['nullable', 'string', 'size:3'],
            'upi_vpa' => ['nullable', 'string', 'max:120'],
            'upi_merchant_name' => ['nullable', 'string', 'max:120'],
            'od_limit_minor' => ['nullable', 'integer', 'min:0'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        try {
            $bank = $banks->registerBankAccount(
                companyId: $companyId,
                bankName: $data['bank_name'],
                accountNumber: $data['account_number'],
                accountId: isset($data['account_id']) ? (int) $data['account_id'] : null,
                branchId: isset($data['branch_id']) ? (int) $data['branch_id'] : null,
                ifscCode: $data['ifsc_code'] ?? null,
                swiftCode: $data['swift_code'] ?? null,
                accountType: $data['account_type'] ?? 'CURRENT',
                currency: $data['currency'] ?? 'INR',
                upiVpa: $data['upi_vpa'] ?? null,
                upiMerchantName: $data['upi_merchant_name'] ?? null,
                odLimitMinor: (int) ($data['od_limit_minor'] ?? 0),
                isDefault: (bool) ($data['is_default'] ?? false),
                actor: $this->actorEmail($request),
            );

            return response()->json(['data' => $bank], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function listMappers(int $companyId): JsonResponse
    {
        return response()->json([
            'data' => BankStatementMapper::query()->where('company_id', $companyId)->orderBy('id')->get(),
        ]);
    }

    public function createMapper(Request $request, int $companyId, BankAccountAndStatementService $banks): JsonResponse
    {
        $data = $request->validate([
            'profile_code' => ['required', 'string', 'max:48'],
            'bank_name' => ['required', 'string', 'max:120'],
            'source_format' => ['nullable', 'in:CSV,XLSX,OFX'],
            'date_column' => ['nullable', 'string', 'max:64'],
            'date_format' => ['nullable', 'string', 'max:32'],
            'narration_column' => ['nullable', 'string', 'max:64'],
            'reference_column' => ['nullable', 'string', 'max:64'],
            'debit_column' => ['nullable', 'string', 'max:64'],
            'credit_column' => ['nullable', 'string', 'max:64'],
            'amount_column' => ['nullable', 'string', 'max:64'],
            'dr_cr_indicator_column' => ['nullable', 'string', 'max:64'],
            'balance_column' => ['nullable', 'string', 'max:64'],
            'skip_rows' => ['nullable', 'integer', 'min:0'],
            'delimiter' => ['nullable', 'string', 'max:4'],
        ]);

        return response()->json(['data' => $banks->createMapperProfile($companyId, $data)], 201);
    }

    public function importStatement(Request $request, int $companyId, int $bankAccountId, BankAccountAndStatementService $banks): JsonResponse
    {
        $data = $request->validate([
            'format' => ['required', 'in:CSV,XLSX,OFX,MANUAL_ARRAY'],
            'content' => ['nullable', 'string'],
            'content_base64' => ['nullable', 'string'],
            'rows' => ['nullable', 'array'],
            'mapper_id' => ['nullable', 'integer'],
            'file_name' => ['nullable', 'string', 'max:255'],
            'skip_duplicates' => ['nullable', 'boolean'],
        ]);

        try {
            if ($data['format'] === 'MANUAL_ARRAY') {
                $res = $banks->importNormalizedLines(
                    $companyId,
                    $bankAccountId,
                    $data['rows'] ?? [],
                    $data['file_name'] ?? null,
                    (bool) ($data['skip_duplicates'] ?? true),
                    $this->actorEmail($request),
                );
            } else {
                $raw = ! empty($data['content_base64'])
                    ? base64_decode((string) $data['content_base64'], true)
                    : ($data['content'] ?? '');
                $res = $banks->importStatementContent(
                    $companyId,
                    $bankAccountId,
                    $data['format'],
                    (string) $raw,
                    isset($data['mapper_id']) ? (int) $data['mapper_id'] : null,
                    $data['file_name'] ?? null,
                    (bool) ($data['skip_duplicates'] ?? true),
                    $this->actorEmail($request),
                );
            }

            return response()->json(['data' => $res], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function autoMatchBrs(Request $request, int $companyId, int $bankAccountId, BankReconciliationService $brs): JsonResponse
    {
        $window = (int) $request->input('date_window_days', 7);

        return response()->json([
            'data' => $brs->autoMatch($companyId, $bankAccountId, $window, $this->actorEmail($request)),
        ]);
    }

    public function manualMatchBrs(Request $request, int $companyId, int $bankLineId, BankReconciliationService $brs): JsonResponse
    {
        $data = $request->validate(['ledger_entry_id' => ['required', 'integer']]);

        try {
            return response()->json([
                'data' => $brs->manualMatch($companyId, $bankLineId, (int) $data['ledger_entry_id'], $this->actorEmail($request)),
            ]);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function unmatchBrs(Request $request, int $companyId, int $bankLineId, BankReconciliationService $brs): JsonResponse
    {
        return response()->json([
            'data' => $brs->unmatch($companyId, $bankLineId, $this->actorEmail($request)),
        ]);
    }

    public function createVoucherFromBankLine(Request $request, int $companyId, int $bankAccountId, int $bankLineId, BankReconciliationService $brs): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'counter_account_id' => ['required', 'integer'],
            'cost_centre_id' => ['nullable', 'integer'],
            'narration' => ['nullable', 'string'],
        ]);

        try {
            return response()->json([
                'data' => $brs->createVoucherAndReconcile(
                    $companyId,
                    $bankAccountId,
                    (int) $data['branch_id'],
                    (int) $data['financial_year_id'],
                    $bankLineId,
                    (int) $data['counter_account_id'],
                    isset($data['cost_centre_id']) ? (int) $data['cost_centre_id'] : null,
                    $data['narration'] ?? null,
                    $this->actorEmail($request),
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function brsReport(Request $request, int $companyId, int $bankAccountId, BankReconciliationService $brs): JsonResponse
    {
        return response()->json([
            'data' => $brs->getBrsReport($companyId, $bankAccountId, $request->query('as_of_date')),
        ]);
    }

    public function listStatementLines(Request $request, int $companyId, int $bankAccountId): JsonResponse
    {
        $q = BankStatementLine::query()
            ->where('company_id', $companyId)
            ->where('bank_account_id', $bankAccountId)
            ->orderByDesc('txn_date')
            ->orderByDesc('id');
        if ($status = $request->query('status')) {
            $q->where('recon_status', $status);
        }

        return response()->json(['data' => $q->get()]);
    }

    public function createChequeBook(Request $request, int $companyId, ChequeAndUpiService $cheques): JsonResponse
    {
        $data = $request->validate([
            'bank_account_id' => ['required', 'integer'],
            'book_name' => ['required', 'string', 'max:100'],
            'start_number' => ['required', 'integer', 'min:1'],
            'end_number' => ['required', 'integer', 'min:1'],
            'leaf_padding' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);

        try {
            return response()->json([
                'data' => $cheques->createChequeBook(
                    $companyId,
                    (int) $data['bank_account_id'],
                    $data['book_name'],
                    (int) $data['start_number'],
                    (int) $data['end_number'],
                    (int) ($data['leaf_padding'] ?? 6),
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function listCheques(Request $request, int $companyId): JsonResponse
    {
        $q = ChequeInstrument::query()
            ->where('company_id', $companyId)
            ->with(['bankAccount', 'party'])
            ->orderByDesc('cheque_date')
            ->orderByDesc('id');
        if ($status = $request->query('status')) {
            $q->where('status', $status);
        }

        return response()->json(['data' => $q->get()]);
    }

    public function recordCheque(Request $request, int $companyId, ChequeAndUpiService $cheques): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'bank_account_id' => ['required', 'integer'],
            'direction' => ['required', 'in:ISSUED,RECEIVED'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'cheque_date' => ['required', 'date_format:Y-m-d'],
            'issue_or_receive_date' => ['required', 'date_format:Y-m-d'],
            'payee_or_drawer_name' => ['required', 'string', 'max:200'],
            'party_id' => ['nullable', 'integer'],
            'document_id' => ['nullable', 'integer'],
            'counter_account_id' => ['nullable', 'integer'],
            'cheque_book_id' => ['nullable', 'integer'],
            'cheque_no' => ['nullable', 'string', 'max:32'],
            'drawee_bank_name' => ['nullable', 'string', 'max:150'],
            'is_pdc' => ['nullable', 'boolean'],
            'is_crossed_ac_payee' => ['nullable', 'boolean'],
        ]);

        try {
            return response()->json([
                'data' => $cheques->recordCheque(
                    $companyId,
                    (int) $data['branch_id'],
                    (int) $data['financial_year_id'],
                    (int) $data['bank_account_id'],
                    $data['direction'],
                    (int) $data['amount_minor'],
                    $data['cheque_date'],
                    $data['issue_or_receive_date'],
                    $data['payee_or_drawer_name'],
                    isset($data['party_id']) ? (int) $data['party_id'] : null,
                    isset($data['document_id']) ? (int) $data['document_id'] : null,
                    isset($data['counter_account_id']) ? (int) $data['counter_account_id'] : null,
                    isset($data['cheque_book_id']) ? (int) $data['cheque_book_id'] : null,
                    $data['cheque_no'] ?? null,
                    $data['drawee_bank_name'] ?? null,
                    (bool) ($data['is_pdc'] ?? false),
                    (bool) ($data['is_crossed_ac_payee'] ?? true),
                    $this->actorEmail($request),
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function printCheque(int $companyId, int $chequeId, ChequeAndUpiService $cheques): JsonResponse
    {
        return response()->json(['data' => $cheques->generateChequePrintPayload($companyId, $chequeId)]);
    }

    public function clearCheque(Request $request, int $companyId, int $chequeId, ChequeAndUpiService $cheques): JsonResponse
    {
        $data = $request->validate([
            'clear_date' => ['required', 'date_format:Y-m-d'],
            'force_early_pdc' => ['nullable', 'boolean'],
            'counter_account_id' => ['nullable', 'integer'],
        ]);

        try {
            return response()->json([
                'data' => $cheques->clearOrMatureCheque(
                    $companyId,
                    $chequeId,
                    $data['clear_date'],
                    (bool) ($data['force_early_pdc'] ?? false),
                    isset($data['counter_account_id']) ? (int) $data['counter_account_id'] : null,
                    $this->actorEmail($request),
                ),
            ]);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function bounceCheque(Request $request, int $companyId, int $chequeId, ChequeAndUpiService $cheques): JsonResponse
    {
        $data = $request->validate([
            'bounced_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:255'],
            'bank_charges_minor' => ['nullable', 'integer', 'min:0'],
        ]);

        try {
            return response()->json([
                'data' => $cheques->bounceCheque(
                    $companyId,
                    $chequeId,
                    $data['bounced_date'],
                    $data['reason'] ?? 'Insufficient Funds / Refer to Drawer',
                    (int) ($data['bank_charges_minor'] ?? 0),
                    $this->actorEmail($request),
                ),
            ]);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function listUpiRequests(int $companyId): JsonResponse
    {
        return response()->json([
            'data' => UpiPaymentRequest::query()->where('company_id', $companyId)->orderByDesc('id')->get(),
        ]);
    }

    public function createUpiQr(Request $request, int $companyId, ChequeAndUpiService $cheques): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'bank_account_id' => ['required', 'integer'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'party_id' => ['nullable', 'integer'],
            'document_id' => ['nullable', 'integer'],
            'pos_invoice_id' => ['nullable', 'integer'],
            'purpose_note' => ['nullable', 'string', 'max:160'],
            'override_vpa' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            return response()->json([
                'data' => $cheques->createDynamicUpiQr(
                    $companyId,
                    (int) $data['branch_id'],
                    (int) $data['financial_year_id'],
                    (int) $data['bank_account_id'],
                    (int) $data['amount_minor'],
                    isset($data['party_id']) ? (int) $data['party_id'] : null,
                    isset($data['document_id']) ? (int) $data['document_id'] : null,
                    isset($data['pos_invoice_id']) ? (int) $data['pos_invoice_id'] : null,
                    $data['purpose_note'] ?? null,
                    $data['override_vpa'] ?? null,
                    actor: $this->actorEmail($request),
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function collectUpi(Request $request, int $companyId, int $upiRequestId, ChequeAndUpiService $cheques): JsonResponse
    {
        $data = $request->validate([
            'utr_no' => ['required', 'string', 'max:64'],
            'collection_date' => ['required', 'date_format:Y-m-d'],
            'counter_account_id' => ['nullable', 'integer'],
        ]);

        try {
            return response()->json([
                'data' => $cheques->recordUpiCollection(
                    $companyId,
                    $upiRequestId,
                    $data['utr_no'],
                    $data['collection_date'],
                    isset($data['counter_account_id']) ? (int) $data['counter_account_id'] : null,
                    $this->actorEmail($request),
                ),
            ]);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function showPaymentLink(string $token): JsonResponse
    {
        $req = UpiPaymentRequest::query()
            ->where('payment_link_token', $token)
            ->firstOrFail();

        return response()->json(['data' => $req]);
    }

    public function seedIndianCurrencies(int $companyId, MultiCurrencyService $fx): JsonResponse
    {
        return response()->json(['data' => $fx->seedIndianCurrencyDefaults($companyId)], 201);
    }

    public function upsertFxRate(Request $request, int $companyId, MultiCurrencyService $fx): JsonResponse
    {
        $data = $request->validate([
            'from_currency' => ['required', 'string', 'size:3'],
            'to_currency' => ['required', 'string', 'size:3'],
            'rate_date' => ['required', 'date_format:Y-m-d'],
            'rate' => ['required', 'string'],
            'source' => ['nullable', 'string', 'max:48'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            return response()->json([
                'data' => $fx->upsertFxRate(
                    $companyId,
                    $data['from_currency'],
                    $data['to_currency'],
                    $data['rate_date'],
                    $data['rate'],
                    $data['source'] ?? 'RBI_REF',
                    $data['notes'] ?? null,
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function getEffectiveFxRate(Request $request, int $companyId, MultiCurrencyService $fx): JsonResponse
    {
        $data = $request->validate([
            'from_currency' => ['required', 'string', 'size:3'],
            'to_currency' => ['required', 'string', 'size:3'],
            'as_of_date' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            return response()->json([
                'data' => [
                    'rate' => $fx->getEffectiveRate($companyId, $data['from_currency'], $data['to_currency'], $data['as_of_date']),
                ],
            ]);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function settleForeignDocument(Request $request, int $companyId, int $documentId, MultiCurrencyService $fx): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'bank_account_id' => ['required', 'integer'],
            'foreign_amount_minor' => ['required', 'integer', 'min:1'],
            'settlement_date' => ['required', 'date_format:Y-m-d'],
            'settlement_rate' => ['nullable', 'string'],
            'reference_no' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            return response()->json([
                'data' => $fx->settleForeignDocument(
                    $companyId,
                    (int) $data['branch_id'],
                    (int) $data['financial_year_id'],
                    $documentId,
                    (int) $data['bank_account_id'],
                    (int) $data['foreign_amount_minor'],
                    $data['settlement_date'],
                    $data['settlement_rate'] ?? null,
                    $data['reference_no'] ?? null,
                    $this->actorEmail($request),
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function revalueFxBalances(Request $request, int $companyId, MultiCurrencyService $fx): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'as_of_date' => ['required', 'date_format:Y-m-d'],
            'closing_rates' => ['nullable', 'array'],
            'post_journal' => ['nullable', 'boolean'],
        ]);

        try {
            return response()->json([
                'data' => $fx->revalueOpenForeignBalances(
                    $companyId,
                    (int) $data['branch_id'],
                    (int) $data['financial_year_id'],
                    $data['as_of_date'],
                    $data['closing_rates'] ?? [],
                    (bool) ($data['post_journal'] ?? true),
                    $this->actorEmail($request),
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function fxSummary(int $companyId, MultiCurrencyService $fx): JsonResponse
    {
        return response()->json(['data' => $fx->getFxSummaryReport($companyId)]);
    }
}
