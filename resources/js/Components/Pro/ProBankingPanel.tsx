import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { fmtINR } from '../../lib/format';
import { btnAmberCls, btnDarkCls, btnEmeraldCls, btnIndigoCls, btnRoseCls, cardCls, inputCls, selectCls, todayOrFyStart } from './proUi';

export function ProBankingPanel({
    companyId,
    branchId,
    fyId,
    fyStart,
    accounts = [],
    parties = [],
    bankAccounts = [],
    selectedBankAccountId,
    bankMappers = [],
    bankStatementLines = [],
    recentLedgerEntries = [],
    brsReport,
    cheques = [],
    upiRequests = [],
    fxSummary,
}: {
    companyId: number;
    branchId: number;
    fyId: number;
    fyStart?: string;
    accounts?: any[];
    parties?: any[];
    bankAccounts?: any[];
    selectedBankAccountId?: number | null;
    bankMappers?: any[];
    bankStatementLines?: any[];
    recentLedgerEntries?: any[];
    brsReport?: any;
    cheques?: any[];
    upiRequests?: any[];
    fxSummary?: any;
}) {
    const defaultDate = todayOrFyStart(fyStart);
    const activeBankId = selectedBankAccountId ?? bankAccounts[0]?.id ?? '';
    const activeBank = bankAccounts.find((b) => b.id === Number(activeBankId)) ?? bankAccounts[0];
    const bankGlCandidates = accounts.filter((a) => ['BANK', 'BANK_OD'].includes(a.account_subtype));

    const [bankForm, setBankForm] = useState({
        bank_name: '',
        account_number: '',
        ifsc_code: '',
        account_id: '',
        account_type: 'CURRENT',
        upi_vpa: '',
    });

    const [stmtFormat, setStmtFormat] = useState<'CSV' | 'OFX' | 'XLSX'>('CSV');
    const [mapperId, setMapperId] = useState(String(bankMappers[0]?.id ?? ''));
    const [stmtText, setStmtText] = useState('');
    const [stmtFile, setStmtFile] = useState<File | null>(null);
    const [matchEntryByLine, setMatchEntryByLine] = useState<Record<number, string>>({});

    const [chequeForm, setChequeForm] = useState({
        direction: 'ISSUED',
        payee_or_drawer_name: '',
        party_id: '',
        amount: '',
        cheque_no: '',
        cheque_date: defaultDate,
        issue_or_receive_date: defaultDate,
        is_pdc: false,
    });
    const [ctsCheque, setCtsCheque] = useState<any | null>(null);

    const [upiForm, setUpiForm] = useState({ amount: '', purpose_note: 'Invoice Payment' });
    const [fxForm, setFxForm] = useState({ from_currency: 'USD', to_currency: 'INR', rate_date: defaultDate, rate: '86.50' });
    const [revalueDate, setRevalueDate] = useState(defaultDate);

    const submitBankAccount = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            '/bank/accounts',
            {
                company_id: companyId,
                branch_id: branchId,
                ...bankForm,
                account_id: bankForm.account_id ? Number(bankForm.account_id) : null,
            },
            {
                preserveScroll: true,
                onSuccess: () => setBankForm((p) => ({ ...p, bank_name: '', account_number: '', ifsc_code: '', upi_vpa: '' })),
            }
        );
    };

    const submitStatementImport = (e: React.FormEvent) => {
        e.preventDefault();
        if (!activeBankId) return;
        router.post(
            '/bank/statements/import',
            {
                company_id: companyId,
                bank_account_id: Number(activeBankId),
                format: stmtFormat,
                mapper_id: mapperId ? Number(mapperId) : null,
                content: stmtText || null,
                statement_file: stmtFile,
                file_name: stmtFile?.name ?? `statement.${stmtFormat.toLowerCase()}`,
            },
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    setStmtText('');
                    setStmtFile(null);
                },
            }
        );
    };

    const submitCheque = (e: React.FormEvent) => {
        e.preventDefault();
        if (!activeBankId) return;
        router.post(
            '/cheques',
            {
                company_id: companyId,
                branch_id: branchId,
                financial_year_id: fyId,
                bank_account_id: Number(activeBankId),
                ...chequeForm,
                party_id: chequeForm.party_id ? Number(chequeForm.party_id) : null,
            },
            {
                preserveScroll: true,
                onSuccess: () => setChequeForm((p) => ({ ...p, payee_or_drawer_name: '', amount: '', cheque_no: '' })),
            }
        );
    };

    return (
        <div className="space-y-4">
            {/* KPI Bar + Bank Switcher */}
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 text-xs">
                <div className={cardCls}>
                    <div className="text-slate-500">Active Bank Account</div>
                    <select
                        aria-label="Select Bank Account"
                        value={activeBankId}
                        onChange={(e) => router.get('/pro/banking', { bank_account_id: e.target.value })}
                        className={`${selectCls} mt-1.5 font-semibold`}
                    >
                        {bankAccounts.length === 0 && <option value="">No bank linked</option>}
                        {bankAccounts.map((b) => (
                            <option key={b.id} value={b.id}>
                                {b.bank_name} ({b.account_number})
                            </option>
                        ))}
                    </select>
                    <div className="mt-1.5 font-mono font-bold text-emerald-700">
                        Books: {fmtINR(activeBank?.book_balance_minor ?? 0)}
                    </div>
                </div>

                <div className={cardCls}>
                    <div className="text-slate-500">BRS Reconciliation</div>
                    <div className="mt-1 text-lg font-extrabold text-slate-900">
                        {fmtINR(brsReport?.reconciliation_difference_minor ?? 0)}
                    </div>
                    <div className="mt-1 text-slate-500">
                        Unmatched: <strong>{activeBank?.unmatched_statement_lines ?? 0}</strong> · Bank Bal: {fmtINR(brsReport?.computed_bank_balance_minor ?? 0)}
                    </div>
                </div>

                <div className={cardCls}>
                    <div className="text-slate-500">Cheques / PDCs & UPI</div>
                    <div className="mt-1 text-lg font-extrabold text-indigo-700">
                        {cheques.length} Cheques · {upiRequests.length} UPI
                    </div>
                    <div className="mt-1 text-slate-500">
                        PDC Hold: {cheques.filter((c) => c.status === 'PDC_HOLD').length} · VPA: {activeBank?.upi_vpa ?? 'Unset'}
                    </div>
                </div>

                <div className={cardCls}>
                    <div className="text-slate-500">Multi-Currency FX ({fxSummary?.base_currency ?? 'INR'})</div>
                    <div className="mt-1 text-lg font-extrabold text-emerald-700">
                        {fmtINR(fxSummary?.realized_fx_gain_loss_minor ?? 0)}
                    </div>
                    <div className="mt-1 text-slate-500">
                        Unrealized: {fmtINR(fxSummary?.unrealized_fx_gain_loss_minor ?? 0)} · {fxSummary?.currencies?.length ?? 0} currencies
                    </div>
                </div>
            </div>

            {/* Register Bank & Import Statement */}
            <div className="grid gap-4 lg:grid-cols-2">
                <form onSubmit={submitBankAccount} className={`${cardCls} space-y-2.5`}>
                    <h2 className="text-sm font-bold text-slate-900">Register / Link Bank Account</h2>
                    <div className="grid grid-cols-2 gap-2">
                        <input
                            required
                            placeholder="Bank Name (e.g. HDFC Bank)"
                            value={bankForm.bank_name}
                            onChange={(e) => setBankForm((p) => ({ ...p, bank_name: e.target.value }))}
                            className={inputCls}
                        />
                        <input
                            required
                            placeholder="Account Number"
                            value={bankForm.account_number}
                            onChange={(e) => setBankForm((p) => ({ ...p, account_number: e.target.value }))}
                            className={inputCls}
                        />
                        <input
                            placeholder="IFSC Code"
                            value={bankForm.ifsc_code}
                            onChange={(e) => setBankForm((p) => ({ ...p, ifsc_code: e.target.value }))}
                            className={inputCls}
                        />
                        <input
                            placeholder="UPI VPA (merchant@okaxis)"
                            value={bankForm.upi_vpa}
                            onChange={(e) => setBankForm((p) => ({ ...p, upi_vpa: e.target.value }))}
                            className={inputCls}
                        />
                        <select
                            value={bankForm.account_type}
                            onChange={(e) => setBankForm((p) => ({ ...p, account_type: e.target.value }))}
                            className={selectCls}
                        >
                            <option value="CURRENT">CURRENT</option>
                            <option value="SAVINGS">SAVINGS</option>
                            <option value="CC_OD">CC / OD</option>
                            <option value="ESCROW">ESCROW</option>
                        </select>
                        <select
                            value={bankForm.account_id}
                            onChange={(e) => setBankForm((p) => ({ ...p, account_id: e.target.value }))}
                            className={selectCls}
                        >
                            <option value="">Auto-Create GL Account</option>
                            {bankGlCandidates.map((a) => (
                                <option key={a.id} value={a.id}>
                                    {a.code} · {a.name}
                                </option>
                            ))}
                        </select>
                    </div>
                    <button type="submit" className={btnDarkCls}>
                        Link Bank Account
                    </button>
                </form>

                <form onSubmit={submitStatementImport} className={`${cardCls} space-y-2.5`}>
                    <div className="flex items-center justify-between gap-2">
                        <h2 className="text-sm font-bold text-slate-900">Import Statement (CSV / XLSX / OFX) & BRS</h2>
                        {activeBankId && (
                            <button
                                type="button"
                                onClick={() =>
                                    router.post('/bank/auto-brs', { company_id: companyId, bank_account_id: Number(activeBankId) }, { preserveScroll: true })
                                }
                                className={btnEmeraldCls}
                            >
                                Run Auto-BRS
                            </button>
                        )}
                    </div>
                    <div className="grid grid-cols-3 gap-2">
                        <select
                            value={stmtFormat}
                            onChange={(e) => setStmtFormat(e.target.value as 'CSV' | 'OFX' | 'XLSX')}
                            className={selectCls}
                        >
                            <option value="CSV">CSV</option>
                            <option value="OFX">OFX</option>
                            <option value="XLSX">XLSX (Excel)</option>
                        </select>
                        <select value={mapperId} onChange={(e) => setMapperId(e.target.value)} className={`${selectCls} col-span-2`}>
                            <option value="">Default Bank Mapper</option>
                            {bankMappers.map((m) => (
                                <option key={m.id} value={m.id}>
                                    {m.profile_code} · {m.bank_name}
                                </option>
                            ))}
                        </select>
                    </div>
                    <input
                        type="file"
                        accept=".csv,.ofx,.qfx,.xlsx"
                        onChange={(e) => setStmtFile(e.target.files?.[0] ?? null)}
                        className="block w-full text-xs text-slate-600 file:mr-2 file:rounded file:border-0 file:bg-slate-100 file:px-2.5 file:py-1 file:text-xs file:font-semibold"
                    />
                    <textarea
                        rows={2}
                        placeholder="Or paste CSV / OFX rows (e.g. Date,Narration,Reference,Debit,Credit)"
                        value={stmtText}
                        onChange={(e) => setStmtText(e.target.value)}
                        className={`${inputCls} font-mono`}
                    />
                    <button type="submit" disabled={!activeBankId} className={`${btnIndigoCls} disabled:opacity-50`}>
                        Import Bank Statement
                    </button>
                </form>
            </div>

            {/* Statement Lines with Manual Match / Unmatch */}
            <div className={`${cardCls} space-y-3`}>
                <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                    <h2 className="text-sm font-bold text-slate-900">Bank Statement Feed ({bankStatementLines.length})</h2>
                    {brsReport && (
                        <div className="flex flex-wrap gap-3 text-slate-600">
                            <span>Unpresented Payments: <strong>{fmtINR(brsReport.add_unpresented_payments_minor ?? 0)}</strong></span>
                            <span>Uncleared Deposits: <strong>{fmtINR(brsReport.less_uncleared_deposits_minor ?? 0)}</strong></span>
                        </div>
                    )}
                </div>
                <div className="max-h-64 overflow-auto">
                    <table className="w-full text-left text-xs">
                        <thead className="border-b text-slate-500">
                            <tr>
                                <th className="py-1.5">Date</th>
                                <th>Narration / Ref</th>
                                <th>Type</th>
                                <th className="text-right">Amount</th>
                                <th>Status</th>
                                <th className="text-right">Match / Unmatch</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {bankStatementLines.length === 0 && (
                                <tr>
                                    <td colSpan={6} className="py-4 text-center text-slate-500">
                                        No statement lines imported for this bank account yet.
                                    </td>
                                </tr>
                            )}
                            {bankStatementLines.map((l) => (
                                <tr key={l.id}>
                                    <td className="py-1.5 font-mono">{l.txn_date}</td>
                                    <td>
                                        <div className="font-medium text-slate-900">{l.narration}</div>
                                        <div className="text-[11px] text-slate-400">{l.reference_no ?? 'No Ref'}</div>
                                    </td>
                                    <td>{l.direction}</td>
                                    <td className={`text-right font-mono font-bold ${l.direction === 'DEPOSIT' ? 'text-emerald-700' : 'text-rose-700'}`}>
                                        {fmtINR(l.amount_minor)}
                                    </td>
                                    <td>
                                        <span className="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold">
                                            {l.recon_status} ({l.match_confidence}%)
                                        </span>
                                    </td>
                                    <td className="text-right">
                                        {l.recon_status === 'UNMATCHED' ? (
                                            <div className="inline-flex items-center gap-1">
                                                <select
                                                    value={matchEntryByLine[l.id] ?? String(recentLedgerEntries[0]?.id ?? '')}
                                                    onChange={(e) => setMatchEntryByLine((p) => ({ ...p, [l.id]: e.target.value }))}
                                                    className="max-w-36 rounded border border-slate-300 px-1.5 py-0.5 text-[11px]"
                                                >
                                                    {recentLedgerEntries.map((le) => (
                                                        <option key={le.id} value={le.id}>
                                                            {le.voucher_no} · {fmtINR(le.base_amount_minor)}
                                                        </option>
                                                    ))}
                                                </select>
                                                <button
                                                    type="button"
                                                    disabled={recentLedgerEntries.length === 0}
                                                    onClick={() =>
                                                        router.post(
                                                            `/bank/lines/${l.id}/match`,
                                                            {
                                                                company_id: companyId,
                                                                ledger_entry_id: Number(matchEntryByLine[l.id] ?? recentLedgerEntries[0]?.id),
                                                            },
                                                            { preserveScroll: true }
                                                        )
                                                    }
                                                    className="rounded bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-800 cursor-pointer disabled:opacity-40"
                                                >
                                                    Match
                                                </button>
                                            </div>
                                        ) : (
                                            <button
                                                type="button"
                                                onClick={() => router.post(`/bank/lines/${l.id}/unmatch`, { company_id: companyId }, { preserveScroll: true })}
                                                className="rounded bg-slate-100 px-2 py-0.5 font-semibold text-slate-700 cursor-pointer"
                                            >
                                                Unmatch
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>

            {/* Cheques/PDC, Dynamic UPI QR, and FX Rates */}
            <div className="grid gap-4 lg:grid-cols-3">
                {/* Cheques */}
                <div className={`${cardCls} space-y-3`}>
                    <h2 className="text-sm font-bold text-slate-900">Cheques & PDCs ({cheques.length})</h2>
                    <form onSubmit={submitCheque} className="grid grid-cols-2 gap-2">
                        <select
                            value={chequeForm.direction}
                            onChange={(e) => setChequeForm((p) => ({ ...p, direction: e.target.value }))}
                            className={selectCls}
                        >
                            <option value="ISSUED">Issued</option>
                            <option value="RECEIVED">Received</option>
                        </select>
                        <input
                            placeholder="Cheque # (optional)"
                            value={chequeForm.cheque_no}
                            onChange={(e) => setChequeForm((p) => ({ ...p, cheque_no: e.target.value }))}
                            className={inputCls}
                        />
                        <input
                            required
                            placeholder="Payee / Drawer Name"
                            value={chequeForm.payee_or_drawer_name}
                            onChange={(e) => setChequeForm((p) => ({ ...p, payee_or_drawer_name: e.target.value }))}
                            className={`${inputCls} col-span-2`}
                        />
                        <select
                            value={chequeForm.party_id}
                            onChange={(e) => setChequeForm((p) => ({ ...p, party_id: e.target.value }))}
                            className={`${selectCls} col-span-2`}
                        >
                            <option value="">Optional Party Link</option>
                            {parties.map((pt) => (
                                <option key={pt.id} value={pt.id}>
                                    {pt.name}
                                </option>
                            ))}
                        </select>
                        <input
                            required
                            placeholder="Amount ₹"
                            value={chequeForm.amount}
                            onChange={(e) => setChequeForm((p) => ({ ...p, amount: e.target.value }))}
                            className={inputCls}
                        />
                        <input
                            type="date"
                            value={chequeForm.cheque_date}
                            onChange={(e) => setChequeForm((p) => ({ ...p, cheque_date: e.target.value }))}
                            className={inputCls}
                        />
                        <label className="flex items-center gap-1.5 text-xs text-slate-700">
                            <input
                                type="checkbox"
                                checked={chequeForm.is_pdc}
                                onChange={(e) => setChequeForm((p) => ({ ...p, is_pdc: e.target.checked }))}
                            />
                            <span>PDC Hold</span>
                        </label>
                        <button type="submit" disabled={!activeBankId} className={btnDarkCls}>
                            Record Cheque
                        </button>
                    </form>
                    <div className="max-h-44 overflow-auto divide-y divide-slate-100 text-xs">
                        {cheques.map((c) => (
                            <div key={c.id} className="py-1.5 space-y-1">
                                <div className="flex justify-between font-semibold">
                                    <span>#{c.cheque_no} · {c.payee_or_drawer_name}</span>
                                    <span className="font-mono">{fmtINR(c.amount_minor)}</span>
                                </div>
                                <div className="flex items-center justify-between text-[11px] text-slate-500">
                                    <span>{c.direction} · {c.cheque_date} · {c.status}</span>
                                    <div className="flex gap-1">
                                        {c.direction === 'ISSUED' && (
                                            <button type="button" onClick={() => setCtsCheque(c)} className="rounded bg-slate-100 px-1.5 py-0.5 text-slate-700 cursor-pointer">
                                                CTS
                                            </button>
                                        )}
                                        {!['CLEARED', 'BOUNCED', 'CANCELLED'].includes(c.status) && (
                                            <>
                                                <button
                                                    type="button"
                                                    onClick={() => router.post(`/cheques/${c.id}/clear`, { company_id: companyId, clear_date: c.cheque_date }, { preserveScroll: true })}
                                                    className="rounded bg-emerald-100 px-1.5 py-0.5 font-semibold text-emerald-800 cursor-pointer"
                                                >
                                                    Clear
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => router.post(`/cheques/${c.id}/bounce`, { company_id: companyId, bounced_date: defaultDate }, { preserveScroll: true })}
                                                    className="rounded bg-rose-100 px-1.5 py-0.5 font-semibold text-rose-800 cursor-pointer"
                                                >
                                                    Bounce
                                                </button>
                                            </>
                                        )}
                                    </div>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>

                {/* UPI QR */}
                <div className={`${cardCls} space-y-3`}>
                    <h2 className="text-sm font-bold text-slate-900">Dynamic UPI QR & Links ({upiRequests.length})</h2>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            if (!activeBankId) return;
                            router.post(
                                '/upi/qr',
                                {
                                    company_id: companyId,
                                    branch_id: branchId,
                                    financial_year_id: fyId,
                                    bank_account_id: Number(activeBankId),
                                    ...upiForm,
                                },
                                { preserveScroll: true, onSuccess: () => setUpiForm((p) => ({ ...p, amount: '' })) }
                            );
                        }}
                        className="space-y-2"
                    >
                        <input
                            required
                            placeholder="Amount ₹"
                            value={upiForm.amount}
                            onChange={(e) => setUpiForm((p) => ({ ...p, amount: e.target.value }))}
                            className={inputCls}
                        />
                        <input
                            placeholder="Purpose Note"
                            value={upiForm.purpose_note}
                            onChange={(e) => setUpiForm((p) => ({ ...p, purpose_note: e.target.value }))}
                            className={inputCls}
                        />
                        <button type="submit" disabled={!activeBankId} className={`${btnIndigoCls} w-full`}>
                            Generate Dynamic UPI QR
                        </button>
                    </form>
                    <div className="max-h-44 overflow-auto divide-y divide-slate-100 text-xs">
                        {upiRequests.map((u) => (
                            <div key={u.id} className="py-1.5 space-y-0.5">
                                <div className="flex justify-between font-semibold">
                                    <span className="font-mono text-indigo-700">{u.txn_ref}</span>
                                    <span>{fmtINR(u.amount_minor)} · {u.status}</span>
                                </div>
                                <div className="truncate font-mono text-[10px] text-slate-400">{u.upi_uri}</div>
                            </div>
                        ))}
                    </div>
                </div>

                {/* Multi-Currency FX */}
                <div className={`${cardCls} space-y-3`}>
                    <h2 className="text-sm font-bold text-slate-900">FX Rates & AS-11 Revaluation</h2>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/fx/rates', { company_id: companyId, ...fxForm }, { preserveScroll: true });
                        }}
                        className="grid grid-cols-2 gap-2"
                    >
                        <input
                            required
                            maxLength={3}
                            placeholder="From (USD)"
                            value={fxForm.from_currency}
                            onChange={(e) => setFxForm((p) => ({ ...p, from_currency: e.target.value.toUpperCase() }))}
                            className={inputCls}
                        />
                        <input
                            required
                            maxLength={3}
                            placeholder="To (INR)"
                            value={fxForm.to_currency}
                            onChange={(e) => setFxForm((p) => ({ ...p, to_currency: e.target.value.toUpperCase() }))}
                            className={inputCls}
                        />
                        <input
                            type="date"
                            required
                            value={fxForm.rate_date}
                            onChange={(e) => setFxForm((p) => ({ ...p, rate_date: e.target.value }))}
                            className={inputCls}
                        />
                        <input
                            required
                            placeholder="Rate (e.g. 86.50)"
                            value={fxForm.rate}
                            onChange={(e) => setFxForm((p) => ({ ...p, rate: e.target.value }))}
                            className={inputCls}
                        />
                        <button type="submit" className={`${btnDarkCls} col-span-2`}>
                            Save FX Rate
                        </button>
                    </form>
                    <div className="border-t border-slate-200 pt-2.5 flex gap-2">
                        <input
                            type="date"
                            value={revalueDate}
                            onChange={(e) => setRevalueDate(e.target.value)}
                            className={inputCls}
                        />
                        <button
                            type="button"
                            onClick={() =>
                                router.post(
                                    '/fx/revalue',
                                    { company_id: companyId, branch_id: branchId, financial_year_id: fyId, as_of_date: revalueDate },
                                    { preserveScroll: true }
                                )
                            }
                            className={`${btnAmberCls} whitespace-nowrap`}
                        >
                            AS-11 Revalue
                        </button>
                    </div>
                    <div className="flex flex-wrap gap-1.5 text-[11px]">
                        {(fxSummary?.latest_rates ?? []).map((r: any, idx: number) => (
                            <span key={idx} className="rounded bg-slate-100 px-2 py-0.5 font-mono">
                                1 {r.from_currency} = {Number(r.rate).toFixed(2)} {r.to_currency}
                            </span>
                        ))}
                    </div>
                </div>
            </div>

            {ctsCheque && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <div className="w-full max-w-lg rounded-2xl border border-slate-300 bg-white p-6 space-y-3">
                        <div className="flex items-center justify-between">
                            <h3 className="text-sm font-bold">CTS-2010 Cheque Leaf Preview #{ctsCheque.cheque_no}</h3>
                            <button type="button" onClick={() => setCtsCheque(null)} className="rounded bg-slate-100 px-2 py-1 text-xs cursor-pointer">
                                Close
                            </button>
                        </div>
                        <div className="rounded-xl border-2 border-dashed border-slate-400 bg-emerald-50/40 p-5 space-y-3 font-mono text-xs">
                            <div className="flex justify-between">
                                <span className="border border-slate-800 px-2 py-0.5 text-[10px] font-bold">A/C PAYEE ONLY</span>
                                <span>DATE: {ctsCheque.cheque_date}</span>
                            </div>
                            <div className="text-sm font-bold">PAY: {ctsCheque.payee_or_drawer_name}</div>
                            <div className="flex justify-between border-t border-slate-300 pt-2">
                                <span>CHQ #{ctsCheque.cheque_no}</span>
                                <span className="text-base font-extrabold">{fmtINR(ctsCheque.amount_minor)}</span>
                            </div>
                        </div>
                        <div className="flex justify-end gap-2">
                            <button type="button" onClick={() => window.print()} className={btnDarkCls}>
                                Print Cheque
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
