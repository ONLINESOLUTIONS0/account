<?php

declare(strict_types=1);

namespace App\Domains\Banking\Services;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Models\Voucher;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Banking\Models\BankAccount;
use App\Domains\Banking\Models\ChequeBook;
use App\Domains\Banking\Models\ChequeInstrument;
use App\Domains\Banking\Models\UpiPaymentRequest;
use App\Domains\Governance\Services\AuditLogService;
use App\Domains\Parties\Models\BillAllocation;
use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Parties\Models\Party;
use App\Domains\Parties\Services\BillSettlementService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Manages Cheque Books, CTS-2010 Cheque Printing, Post-Dated Cheques (PDCs),
 * Cheque Dishonour/Bounce Reversals, Dynamic NPCI UPI QR Payloads, and Payment Links.
 */
final class ChequeAndUpiService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly BillSettlementService $settlements,
        private readonly AuditLogService $auditLog,
    ) {}

    public function createChequeBook(
        int $companyId,
        int $bankAccountId,
        string $bookName,
        int $startNumber,
        int $endNumber,
        int $leafPadding = 6,
    ): ChequeBook {
        if ($startNumber <= 0 || $endNumber < $startNumber) {
            throw new AccountingValidationException('Cheque book end_number must be >= start_number > 0.');
        }

        BankAccount::query()->where('company_id', $companyId)->findOrFail($bankAccountId);

        return ChequeBook::query()->create([
            'company_id' => $companyId,
            'bank_account_id' => $bankAccountId,
            'book_name' => trim($bookName),
            'start_number' => $startNumber,
            'end_number' => $endNumber,
            'next_number' => $startNumber,
            'leaf_padding' => $leafPadding,
            'is_active' => true,
        ]);
    }

    /**
     * Issue a Vendor/Expense cheque or receive a Customer cheque (regular or Post-Dated PDC).
     */
    public function recordCheque(
        int $companyId,
        int $branchId,
        int $financialYearId,
        int $bankAccountId,
        string $direction,
        int $amountMinor,
        string $chequeDate,
        string $issueOrReceiveDate,
        string $payeeOrDrawerName,
        ?int $partyId = null,
        ?int $documentId = null,
        ?int $counterAccountId = null,
        ?int $chequeBookId = null,
        ?string $chequeNo = null,
        ?string $draweeBankName = null,
        bool $isPdc = false,
        bool $isCrossedAcPayee = true,
        string $actor = 'system',
    ): ChequeInstrument {
        if ($amountMinor <= 0) {
            throw new AccountingValidationException('Cheque amount must be > 0.');
        }

        $dir = strtoupper(trim($direction));
        if (! in_array($dir, ['ISSUED', 'RECEIVED'], true)) {
            throw new AccountingValidationException("direction must be 'ISSUED' or 'RECEIVED'.");
        }

        $effectiveIsPdc = $isPdc || ($chequeDate > $issueOrReceiveDate);

        return DB::transaction(function () use (
            $companyId, $branchId, $financialYearId, $bankAccountId, $dir,
            $amountMinor, $chequeDate, $issueOrReceiveDate, $payeeOrDrawerName,
            $partyId, $documentId, $counterAccountId, $chequeBookId, $chequeNo,
            $draweeBankName, $effectiveIsPdc, $isCrossedAcPayee, $actor
        ): ChequeInstrument {
            $bank = BankAccount::query()->where('company_id', $companyId)->findOrFail($bankAccountId);

            $resolvedNo = $chequeNo !== null ? trim($chequeNo) : null;
            if ($dir === 'ISSUED' && $chequeBookId !== null) {
                $book = ChequeBook::query()
                    ->where('company_id', $companyId)
                    ->where('bank_account_id', $bank->id)
                    ->lockForUpdate()
                    ->findOrFail($chequeBookId);

                if ($resolvedNo === null || $resolvedNo === '') {
                    if ($book->next_number > $book->end_number) {
                        throw new AccountingValidationException("Cheque book '{$book->book_name}' is exhausted.");
                    }
                    $resolvedNo = str_pad((string) $book->next_number, $book->leaf_padding, '0', STR_PAD_LEFT);
                    $book->next_number += 1;
                    $book->is_active = $book->next_number <= $book->end_number;
                    $book->save();
                } else {
                    $num = (int) ltrim($resolvedNo, '0');
                    if ($num < $book->start_number || $num > $book->end_number) {
                        throw new AccountingValidationException("Cheque #{$resolvedNo} is outside book range {$book->start_number}..{$book->end_number}.");
                    }
                }
            }

            if ($resolvedNo === null || $resolvedNo === '') {
                throw new AccountingValidationException('cheque_no is required when no cheque book auto-allocation is used.');
            }

            if ($dir === 'ISSUED') {
                $dup = ChequeInstrument::query()
                    ->where('company_id', $companyId)
                    ->where('bank_account_id', $bank->id)
                    ->where('direction', 'ISSUED')
                    ->where('cheque_no', $resolvedNo)
                    ->exists();
                if ($dup) {
                    throw new AccountingValidationException("Issued cheque #{$resolvedNo} already exists for {$bank->bank_name}.");
                }
            }

            $party = $partyId ? Party::query()->where('company_id', $companyId)->findOrFail($partyId) : null;
            $initialVoucherId = null;

            if ($effectiveIsPdc) {
                // Tally pattern: post a non-posting MEMO PDC voucher for audit visibility without affecting real Bank/GL balances yet.
                $memoTargetAccountId = $party?->account_id ?? $counterAccountId;
                if ($memoTargetAccountId !== null) {
                    $memoVoucher = $this->ledger->createVoucher(
                        companyId: $companyId,
                        branchId: $branchId,
                        financialYearId: $financialYearId,
                        voucherType: 'MEMO',
                        voucherDate: $issueOrReceiveDate,
                        lines: [
                            new VoucherLineData($memoTargetAccountId, $dir === 'ISSUED' ? 'DR' : 'CR', $amountMinor, lineNarration: "PDC #{$resolvedNo} due {$chequeDate}"),
                            new VoucherLineData($bank->account_id, $dir === 'ISSUED' ? 'CR' : 'DR', $amountMinor, lineNarration: "PDC #{$resolvedNo} due {$chequeDate}"),
                        ],
                        narration: "Post-Dated Cheque #{$resolvedNo} ({$dir}) maturing {$chequeDate} - {$payeeOrDrawerName}",
                        referenceNo: $resolvedNo,
                        postImmediately: false,
                        actor: $actor,
                    );
                    $initialVoucherId = $memoVoucher->id;
                }
                $status = 'PDC_HOLD';
            } else {
                $voucher = $this->postChequeGlVoucher(
                    companyId: $companyId,
                    branchId: $branchId,
                    financialYearId: $financialYearId,
                    bank: $bank,
                    direction: $dir,
                    amountMinor: $amountMinor,
                    postingDate: $issueOrReceiveDate,
                    chequeNo: $resolvedNo,
                    party: $party,
                    documentId: $documentId,
                    counterAccountId: $counterAccountId,
                    narration: "Cheque #{$resolvedNo} - {$payeeOrDrawerName}",
                    actor: $actor,
                );
                $initialVoucherId = $voucher->id;
                $status = $dir === 'ISSUED' ? 'ISSUED' : 'DEPOSITED';
            }

            $cheque = ChequeInstrument::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'financial_year_id' => $financialYearId,
                'bank_account_id' => $bank->id,
                'cheque_book_id' => $chequeBookId,
                'party_id' => $party?->id,
                'document_id' => $documentId,
                'direction' => $dir,
                'cheque_no' => $resolvedNo,
                'cheque_date' => $chequeDate,
                'issue_or_receive_date' => $issueOrReceiveDate,
                'payee_or_drawer_name' => trim($payeeOrDrawerName),
                'drawee_bank_name' => $draweeBankName ? trim($draweeBankName) : null,
                'amount_minor' => $amountMinor,
                'currency' => $bank->currency,
                'is_pdc' => $effectiveIsPdc,
                'is_crossed_ac_payee' => $isCrossedAcPayee,
                'status' => $status,
                'initial_voucher_id' => $initialVoucherId,
            ]);

            $this->auditLog->append($companyId, 'CHEQUE', $cheque->id, $effectiveIsPdc ? 'PDC_HOLD' : 'RECORD', $actor, after: $cheque->toArray());

            return $cheque->fresh(['bankAccount', 'party']);
        });
    }

    /**
     * Mature a Post-Dated Cheque into a real GL Payment/Receipt voucher, or mark a regular cheque Cleared.
     */
    public function clearOrMatureCheque(
        int $companyId,
        int $chequeId,
        string $clearDate,
        bool $forceEarlyPdc = false,
        ?int $counterAccountId = null,
        string $actor = 'system',
    ): ChequeInstrument {
        return DB::transaction(function () use ($companyId, $chequeId, $clearDate, $forceEarlyPdc, $counterAccountId, $actor): ChequeInstrument {
            $cheque = ChequeInstrument::query()
                ->where('company_id', $companyId)
                ->with(['bankAccount', 'party'])
                ->lockForUpdate()
                ->findOrFail($chequeId);

            if (in_array($cheque->status, ['CLEARED', 'BOUNCED', 'CANCELLED'], true)) {
                throw new AccountingValidationException("Cheque #{$cheque->cheque_no} is {$cheque->status} and cannot be cleared.");
            }

            if ($cheque->status === 'PDC_HOLD' || ($cheque->status === 'DEPOSITED' && $cheque->initial_voucher_id === null)) {
                $maturityDate = $cheque->cheque_date->format('Y-m-d');
                if ($clearDate < $maturityDate && ! $forceEarlyPdc) {
                    throw new AccountingValidationException(
                        "PDC #{$cheque->cheque_no} matures on {$maturityDate}; cannot clear on {$clearDate} without forceEarlyPdc."
                    );
                }

                $voucher = $this->postChequeGlVoucher(
                    companyId: $companyId,
                    branchId: $cheque->branch_id,
                    financialYearId: $cheque->financial_year_id,
                    bank: $cheque->bankAccount,
                    direction: $cheque->direction,
                    amountMinor: $cheque->amount_minor,
                    postingDate: $clearDate,
                    chequeNo: $cheque->cheque_no,
                    party: $cheque->party,
                    documentId: $cheque->document_id,
                    counterAccountId: $counterAccountId,
                    narration: "PDC Cleared #{$cheque->cheque_no} - {$cheque->payee_or_drawer_name}",
                    actor: $actor,
                );
                $cheque->clearing_voucher_id = $voucher->id;
            } else {
                $cheque->clearing_voucher_id = $cheque->initial_voucher_id;
            }

            $cheque->status = 'CLEARED';
            $cheque->cleared_date = $clearDate;
            $cheque->save();

            $this->auditLog->append($companyId, 'CHEQUE', $cheque->id, 'CLEAR', $actor, after: [
                'status' => 'CLEARED',
                'cleared_date' => $clearDate,
                'clearing_voucher_id' => $cheque->clearing_voucher_id,
            ]);

            return $cheque->fresh(['bankAccount', 'party', 'clearingVoucher']);
        });
    }

    /**
     * Handle Cheque Bounce / Dishonour: atomically reverses posted GL voucher, reverts AR/AP bill allocations,
     * and posts optional bank bounce charges into 5203 Bank Charges.
     */
    public function bounceCheque(
        int $companyId,
        int $chequeId,
        string $bouncedDate,
        string $reason = 'Insufficient Funds / Refer to Drawer',
        int $bankChargesMinor = 0,
        string $actor = 'system',
    ): ChequeInstrument {
        return DB::transaction(function () use ($companyId, $chequeId, $bouncedDate, $reason, $bankChargesMinor, $actor): ChequeInstrument {
            $cheque = ChequeInstrument::query()
                ->where('company_id', $companyId)
                ->with(['bankAccount', 'party'])
                ->lockForUpdate()
                ->findOrFail($chequeId);

            if (in_array($cheque->status, ['BOUNCED', 'CANCELLED'], true)) {
                throw new AccountingValidationException("Cheque #{$cheque->cheque_no} is already {$cheque->status}.");
            }

            $postedVoucherId = $cheque->clearing_voucher_id ?? ($cheque->status !== 'PDC_HOLD' ? $cheque->initial_voucher_id : null);
            $reversalVoucherId = null;

            if ($postedVoucherId !== null) {
                $origVoucher = Voucher::query()->where('company_id', $companyId)->findOrFail($postedVoucherId);
                if ($origVoucher->status === 'POSTED') {
                    $revRes = $this->ledger->reverseVoucher(
                        companyId: $companyId,
                        voucherId: $origVoucher->id,
                        reversalDate: $bouncedDate,
                        reason: "Cheque #{$cheque->cheque_no} bounced: {$reason}",
                        actor: $actor,
                    );
                    $reversalVoucherId = $revRes['reversal_voucher']->id;

                    // Revert any bill_allocations applied by that voucher so invoice returns to UNPAID / PARTIALLY_PAID
                    $allocs = BillAllocation::query()->where('voucher_id', $origVoucher->id)->whereNotNull('document_id')->get();
                    foreach ($allocs as $alloc) {
                        $doc = CommercialDocument::query()->where('company_id', $companyId)->lockForUpdate()->find($alloc->document_id);
                        if ($doc) {
                            $doc->settled_minor = max(0, $doc->settled_minor - $alloc->amount_minor);
                            $doc->status = $doc->settled_minor <= 0 ? 'POSTED' : 'PARTIALLY_PAID';
                            $doc->save();
                        }
                    }
                }
            }

            if ($bankChargesMinor > 0) {
                $bankChargeAcc = Account::query()->where('company_id', $companyId)->where('code', '5203')->firstOrFail();
                $chargeVoucher = $this->ledger->createVoucher(
                    companyId: $companyId,
                    branchId: $cheque->branch_id,
                    financialYearId: $cheque->financial_year_id,
                    voucherType: 'PAYMENT',
                    voucherDate: $bouncedDate,
                    lines: [
                        new VoucherLineData($bankChargeAcc->id, 'DR', $bankChargesMinor, lineNarration: "Cheque bounce charges #{$cheque->cheque_no}"),
                        new VoucherLineData($cheque->bankAccount->account_id, 'CR', $bankChargesMinor, lineNarration: "Cheque bounce charges #{$cheque->cheque_no}"),
                    ],
                    narration: "Bank return charges on bounced cheque #{$cheque->cheque_no}",
                    referenceNo: $cheque->cheque_no,
                    postImmediately: true,
                    actor: $actor,
                );
                $reversalVoucherId ??= $chargeVoucher->id;
            }

            $cheque->status = 'BOUNCED';
            $cheque->bounced_date = $bouncedDate;
            $cheque->bounce_reason = trim($reason);
            $cheque->bounce_charges_minor = max(0, $bankChargesMinor);
            $cheque->bounce_voucher_id = $reversalVoucherId;
            $cheque->save();

            $this->auditLog->append($companyId, 'CHEQUE', $cheque->id, 'BOUNCE', $actor, after: [
                'status' => 'BOUNCED',
                'reason' => $cheque->bounce_reason,
                'charges_minor' => $cheque->bounce_charges_minor,
            ]);

            return $cheque->fresh(['bankAccount', 'party']);
        });
    }

    /**
     * Mark a received, issued, or matured PDC cheque as deposited in the bank clearing queue.
     */
    public function depositCheque(
        int $companyId,
        int $chequeId,
        string $depositDate,
        string $actor = 'system',
    ): ChequeInstrument {
        return DB::transaction(function () use ($companyId, $chequeId, $depositDate, $actor): ChequeInstrument {
            $cheque = ChequeInstrument::query()
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->findOrFail($chequeId);

            if (! in_array($cheque->status, ['RECEIVED', 'ISSUED', 'PDC_HOLD'], true)) {
                throw new AccountingValidationException("Cheque #{$cheque->cheque_no} in status {$cheque->status} cannot be marked deposited.");
            }
            if ($cheque->is_pdc && $depositDate < $cheque->cheque_date->format('Y-m-d')) {
                throw new AccountingValidationException(
                    "Post-dated cheque #{$cheque->cheque_no} matures on {$cheque->cheque_date->format('Y-m-d')} and cannot be deposited early."
                );
            }

            $cheque->status = 'DEPOSITED';
            $cheque->save();

            $this->auditLog->append($companyId, 'CHEQUE', $cheque->id, 'DEPOSIT', $actor, after: [
                'status' => 'DEPOSITED',
                'deposit_date' => $depositDate,
            ]);

            return $cheque->fresh(['bankAccount', 'party']);
        });
    }

    /**
     * Generate CTS-2010 Indian cheque print coordinates, date digit boxes, and Indian Rupee words.
     */
    public function generateChequePrintPayload(int $companyId, int $chequeId): array
    {
        $cheque = ChequeInstrument::query()
            ->where('company_id', $companyId)
            ->with('bankAccount')
            ->findOrFail($chequeId);

        $dateDigits = str_split($cheque->cheque_date->format('dmY'));
        $words = $this->formatIndianRupeesWords($cheque->amount_minor);
        $formattedAmt = '**'.str_replace('₹', '', Money::formatIndian($cheque->amount_minor, symbol: '')).'/-';

        $payload = [
            'cheque_id' => $cheque->id,
            'cheque_no' => $cheque->cheque_no,
            'bank_name' => $cheque->bankAccount->bank_name,
            'cts_dimensions_mm' => ['width' => 203, 'height' => 92],
            'crossing' => $cheque->is_crossed_ac_payee ? 'A/C PAYEE ONLY' : null,
            'date_digits' => $dateDigits,
            'payee_line' => $cheque->payee_or_drawer_name,
            'amount_words' => $words,
            'amount_box' => $formattedAmt,
            'fields_mm' => [
                'date' => ['x' => 152, 'y' => 11],
                'payee' => ['x' => 20, 'y' => 24],
                'amount_words' => ['x' => 26, 'y' => 34],
                'amount_box' => ['x' => 154, 'y' => 42],
                'crossing' => ['x' => 8, 'y' => 8],
            ],
        ];

        $cheque->print_count += 1;
        $cheque->last_printed_at = now();
        $cheque->print_payload_json = $payload;
        $cheque->save();

        return $payload;
    }

    /**
     * Create a dynamic NPCI UPI QR URI (`upi://pay?...`) and trackable payment link for an invoice or POS counter.
     */
    public function createDynamicUpiQr(
        int $companyId,
        int $branchId,
        int $financialYearId,
        int $bankAccountId,
        int $amountMinor,
        ?int $partyId = null,
        ?int $documentId = null,
        ?int $posInvoiceId = null,
        ?string $purposeNote = null,
        ?string $overrideVpa = null,
        int $expiresInMinutes = 1440,
        string $actor = 'system',
    ): UpiPaymentRequest {
        if ($amountMinor <= 0) {
            throw new AccountingValidationException('UPI payment request amount must be > 0.');
        }

        $bank = BankAccount::query()->where('company_id', $companyId)->findOrFail($bankAccountId);
        $vpa = trim((string) ($overrideVpa ?? $bank->upi_vpa ?? ''));
        if ($vpa === '' || ! str_contains($vpa, '@')) {
            throw new AccountingValidationException("Bank account '{$bank->bank_name}' has no valid UPI VPA configured.");
        }

        $payeeName = trim((string) ($bank->upi_merchant_name ?: $bank->bank_name));
        $note = trim((string) ($purposeNote ?? 'LedgerCraft Payment'));
        $txnRef = 'LCU'.date('YmdHis').strtoupper(bin2hex(random_bytes(3)));
        $token = bin2hex(random_bytes(16));
        $decimalAmount = Money::fromMinor($amountMinor);

        $query = http_build_query([
            'pa' => $vpa,
            'pn' => $payeeName,
            'tr' => $txnRef,
            'tn' => $note,
            'am' => $decimalAmount,
            'cu' => 'INR',
            'mc' => $bank->upi_merchant_code ?: '5999',
            'mode' => '02',
        ], '', '&', PHP_QUERY_RFC3986);

        $upiUri = 'upi://pay?'.$query;

        $req = UpiPaymentRequest::query()->create([
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'financial_year_id' => $financialYearId,
            'bank_account_id' => $bank->id,
            'party_id' => $partyId,
            'document_id' => $documentId,
            'pos_invoice_id' => $posInvoiceId,
            'txn_ref' => $txnRef,
            'payee_vpa' => $vpa,
            'payee_name' => $payeeName,
            'amount_minor' => $amountMinor,
            'currency' => 'INR',
            'purpose_note' => mb_substr($note, 0, 160),
            'upi_uri' => $upiUri,
            'payment_link_token' => $token,
            'payment_link_url' => "/api/v1/upi/links/{$token}",
            'status' => 'ACTIVE',
            'expires_at' => now()->addMinutes($expiresInMinutes),
        ]);

        $this->auditLog->append($companyId, 'UPI_REQUEST', $req->id, 'CREATE', $actor, after: [
            'txn_ref' => $txnRef,
            'amount_minor' => $amountMinor,
            'vpa' => $vpa,
        ]);

        return $req;
    }

    /**
     * Confirm UPI settlement with bank UTR and post RECEIPT + auto-allocate linked invoice if party is set.
     */
    public function recordUpiCollection(
        int $companyId,
        int $upiRequestId,
        string $utrNo,
        string $collectionDate,
        ?int $counterAccountId = null,
        string $actor = 'system',
    ): UpiPaymentRequest {
        return DB::transaction(function () use ($companyId, $upiRequestId, $utrNo, $collectionDate, $counterAccountId, $actor): UpiPaymentRequest {
            $req = UpiPaymentRequest::query()
                ->where('company_id', $companyId)
                ->with('bankAccount')
                ->lockForUpdate()
                ->findOrFail($upiRequestId);

            if ($req->status !== 'ACTIVE') {
                throw new AccountingValidationException("UPI request {$req->txn_ref} is {$req->status}.");
            }

            $allocs = $req->document_id !== null
                ? [['document_id' => $req->document_id, 'amount_minor' => $req->amount_minor]]
                : [];

            if ($req->party_id !== null) {
                $settled = $this->settlements->recordPartyReceiptOrPayment(
                    companyId: $companyId,
                    branchId: $req->branch_id,
                    financialYearId: $req->financial_year_id,
                    partyId: $req->party_id,
                    cashOrBankAccountId: $req->bankAccount->account_id,
                    amountMinor: $req->amount_minor,
                    settlementDate: $collectionDate,
                    direction: 'RECEIPT',
                    allocations: $allocs,
                    autoAllocateFifo: $allocs === [],
                    narration: "UPI Receipt {$req->txn_ref} (UTR: {$utrNo})",
                    referenceNo: $utrNo,
                    actor: $actor,
                );
                $voucherId = $settled['voucher']->id;
            } else {
                $fallbackCredit = $counterAccountId ?? (int) Account::query()->where('company_id', $companyId)->where('code', '4001')->value('id');
                $voucher = $this->ledger->createVoucher(
                    companyId: $companyId,
                    branchId: $req->branch_id,
                    financialYearId: $req->financial_year_id,
                    voucherType: 'RECEIPT',
                    voucherDate: $collectionDate,
                    lines: [
                        new VoucherLineData($req->bankAccount->account_id, 'DR', $req->amount_minor, lineNarration: "UPI UTR {$utrNo}"),
                        new VoucherLineData($fallbackCredit, 'CR', $req->amount_minor, lineNarration: "UPI UTR {$utrNo}"),
                    ],
                    narration: "Direct UPI collection {$req->txn_ref} (UTR: {$utrNo})",
                    referenceNo: $utrNo,
                    postImmediately: true,
                    actor: $actor,
                );
                $voucherId = $voucher->id;
            }

            $req->status = 'PAID';
            $req->utr_no = trim($utrNo);
            $req->paid_at = now();
            $req->receipt_voucher_id = $voucherId;
            $req->save();

            return $req->fresh(['bankAccount', 'receiptVoucher']);
        });
    }

    private function postChequeGlVoucher(
        int $companyId,
        int $branchId,
        int $financialYearId,
        BankAccount $bank,
        string $direction,
        int $amountMinor,
        string $postingDate,
        string $chequeNo,
        ?Party $party,
        ?int $documentId,
        ?int $counterAccountId,
        string $narration,
        string $actor,
    ): Voucher {
        if ($party !== null) {
            $allocs = $documentId !== null ? [['document_id' => $documentId, 'amount_minor' => $amountMinor]] : [];
            $res = $this->settlements->recordPartyReceiptOrPayment(
                companyId: $companyId,
                branchId: $branchId,
                financialYearId: $financialYearId,
                partyId: $party->id,
                cashOrBankAccountId: $bank->account_id,
                amountMinor: $amountMinor,
                settlementDate: $postingDate,
                direction: $direction === 'ISSUED' ? 'PAYMENT' : 'RECEIPT',
                allocations: $allocs,
                autoAllocateFifo: $allocs === [],
                narration: $narration,
                referenceNo: $chequeNo,
                actor: $actor,
            );

            return $res['voucher'];
        }

        if ($counterAccountId === null) {
            throw new AccountingValidationException('Either party_id or counter_account_id is required to post a cheque voucher.');
        }

        $vType = $direction === 'ISSUED' ? 'PAYMENT' : 'RECEIPT';
        $lines = $direction === 'ISSUED'
            ? [
                new VoucherLineData($counterAccountId, 'DR', $amountMinor, lineNarration: $narration),
                new VoucherLineData($bank->account_id, 'CR', $amountMinor, lineNarration: $narration),
            ]
            : [
                new VoucherLineData($bank->account_id, 'DR', $amountMinor, lineNarration: $narration),
                new VoucherLineData($counterAccountId, 'CR', $amountMinor, lineNarration: $narration),
            ];

        return $this->ledger->createVoucher(
            companyId: $companyId,
            branchId: $branchId,
            financialYearId: $financialYearId,
            voucherType: $vType,
            voucherDate: $postingDate,
            lines: $lines,
            narration: $narration,
            referenceNo: $chequeNo,
            postImmediately: true,
            actor: $actor,
        );
    }

    public function formatIndianRupeesWords(int $minorAmount): string
    {
        $rupees = intdiv($minorAmount, 100);
        $paise = $minorAmount % 100;

        $rupeeWords = $rupees === 0 ? 'Zero' : $this->indianNumberWords($rupees);
        if ($paise > 0) {
            $paiseWords = $this->indianNumberWords($paise);

            return "Rupees {$rupeeWords} And {$paiseWords} Paise Only";
        }

        return "Rupees {$rupeeWords} Only";
    }

    private function indianNumberWords(int $num): string
    {
        $ones = [
            0 => '', 1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four', 5 => 'Five',
            6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine', 10 => 'Ten',
            11 => 'Eleven', 12 => 'Twelve', 13 => 'Thirteen', 14 => 'Fourteen', 15 => 'Fifteen',
            16 => 'Sixteen', 17 => 'Seventeen', 18 => 'Eighteen', 19 => 'Nineteen',
        ];
        $tens = [2 => 'Twenty', 3 => 'Thirty', 4 => 'Forty', 5 => 'Fifty', 6 => 'Sixty', 7 => 'Seventy', 8 => 'Eighty', 9 => 'Ninety'];

        $twoDigits = static function (int $n) use ($ones, $tens): string {
            if ($n < 20) {
                return $ones[$n];
            }
            $t = intdiv($n, 10);
            $o = $n % 10;

            return trim($tens[$t].($o > 0 ? ' '.$ones[$o] : ''));
        };

        $parts = [];
        $crore = intdiv($num, 10000000);
        $num %= 10000000;
        if ($crore > 0) {
            $parts[] = ($crore >= 100 ? $this->indianNumberWords($crore) : $twoDigits($crore)).' Crore';
        }

        $lakh = intdiv($num, 100000);
        $num %= 100000;
        if ($lakh > 0) {
            $parts[] = $twoDigits($lakh).' Lakh';
        }

        $thousand = intdiv($num, 1000);
        $num %= 1000;
        if ($thousand > 0) {
            $parts[] = $twoDigits($thousand).' Thousand';
        }

        $hundred = intdiv($num, 100);
        $num %= 100;
        if ($hundred > 0) {
            $parts[] = $ones[$hundred].' Hundred';
        }

        if ($num > 0) {
            $parts[] = $twoDigits($num);
        }

        return implode(' ', $parts);
    }
}
