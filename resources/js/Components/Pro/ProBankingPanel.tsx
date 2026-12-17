import React, { useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { fmtINR } from '../../lib/format';
import { ErpBadge, ErpCollapsibleForm, ErpEmptyRow, ErpField } from './ErpUi';
import { btnAmberCls, btnDarkCls, btnEmeraldCls, btnIndigoCls, btnOutlineCls, btnRoseCls, cardCls, inputCls, selectCls, todayOrFyStart } from './proUi';
import { ProSubTabs } from './ProSubTabs';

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
    chequeBooks = [],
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
    chequeBooks?: any[];
    cheques?: any[];
    upiRequests?: any[];
    fxSummary?: any;
}) {
    const defaultDate = todayOrFyStart(fyStart);
    const activeBankId = selectedBankAccountId ?? bankAccounts[0]?.id ?? '';
    const activeBank = bankAccounts.find((b) => b.id === Number(activeBankId)) ?? bankAccounts[0];
    const bankGlCandidates = accounts.filter((a) => ['BANK', 'BANK_OD'].includes(a.account_subtype));
    const [tab, setTab] = useState<'accounts' | 'feed' | 'cheques' | 'upi_fx'>('accounts');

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
    const [mapperForm, setMapperForm] = useState({
        profile_code: '',
        bank_name: '',
        source_format: 'CSV',
        date_column: 'Date',
        date_format: 'Y-m-d',
        narration_column: 'Narration',
        debit_column: 'Debit',
        credit_column: 'Credit',
    });

    const [matchEntryByLine, setMatchEntryByLine] = useState<Record<number, string>>({});
    const [voucherLineModal, setVoucherLineModal] = useState<any | null>(null);
    const [lineCounterAcc, setLineCounterAcc] = useState(String(accounts[0]?.id ?? ''));

    const [bookForm, setBookForm] = useState({
        book_name: 'Main Cheque Book',
        start_number: '1001',
        end_number: '1050',
    });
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
    const [printLeafPayload, setPrintLeafPayload] = useState<any | null>(null);
    const chequePrintRef = useRef<HTMLIFrameElement>(null);
    const [chequeAction, setChequeAction] = useState<{
        mode: 'deposit' | 'clear' | 'bounce';
        cheque: any;
        date: string;
        reason: string;
        bank_charges: string;
    } | null>(null);

    const [upiForm, setUpiForm] = useState({ amount: '', purpose_note: 'Invoice Payment' });
    const [collectModal, setCollectModal] = useState<any | null>(null);
    const [collectForm, setCollectForm] = useState({ utr_no: '', collection_date: defaultDate });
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
                    setTab('feed');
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

    const openChequePrintWords = async (cheque: any) => {
        setCtsCheque(cheque);
        setPrintLeafPayload(null);
        const res = await fetch(`/cheques/${cheque.id}/print`, { headers: { Accept: 'application/json' } });
        if (res.ok) {
            const json = await res.json();
            setPrintLeafPayload(json.data);
        }
    };

    return (
        <div className="space-y-4">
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
                        Books: {chequeBooks.length} · VPA: {activeBank?.upi_vpa ?? 'Unset'}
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

            <ProSubTabs
                active={tab}
                onChange={(k) => setTab(k as any)}
                tabs={[
                    { key: 'accounts', label: 'Bank Accounts, Import & Mappers', badge: bankAccounts.length },
                    { key: 'feed', label: 'Statement BRS & 1-Click Voucher', badge: bankStatementLines.length },
                    { key: 'cheques', label: 'Cheque Books & CTS Leaf Print', badge: cheques.length },
                    { key: 'upi_fx', label: 'Dynamic UPI Links & Multi-Currency FX', badge: upiRequests.length },
                ]}
            />

            {tab === 'accounts' && (
                <div className="space-y-4">
                    <div className="grid gap-4 lg:grid-cols-2">
                        <form onSubmit={submitBankAccount} className={`${cardCls} space-y-3`}>
                            <h2 className="text-sm font-bold text-slate-900">Register / Link Bank Account</h2>
                            <div className="grid grid-cols-2 gap-3">
                                <ErpField label="Bank Name" required>
                                    <input required placeholder="e.g. HDFC Bank" value={bankForm.bank_name} onChange={(e) => setBankForm((p) => ({ ...p, bank_name: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Account Number" required>
                                    <input required placeholder="502000123456" value={bankForm.account_number} onChange={(e) => setBankForm((p) => ({ ...p, account_number: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="IFSC Code">
                                    <input placeholder="HDFC0001234" value={bankForm.ifsc_code} onChange={(e) => setBankForm((p) => ({ ...p, ifsc_code: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="UPI VPA">
                                    <input placeholder="merchant@okaxis" value={bankForm.upi_vpa} onChange={(e) => setBankForm((p) => ({ ...p, upi_vpa: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Account Type">
                                    <select value={bankForm.account_type} onChange={(e) => setBankForm((p) => ({ ...p, account_type: e.target.value }))} className={selectCls}>
                                        <option value="CURRENT">CURRENT</option>
                                        <option value="SAVINGS">SAVINGS</option>
                                        <option value="CC_OD">CC / OD</option>
                                        <option value="ESCROW">ESCROW</option>
                                    </select>
                                </ErpField>
                                <ErpField label="Link GL Ledger">
                                    <select value={bankForm.account_id} onChange={(e) => setBankForm((p) => ({ ...p, account_id: e.target.value }))} className={selectCls}>
                                        <option value="">Auto-Create GL Account</option>
                                        {bankGlCandidates.map((a) => (
                                            <option key={a.id} value={a.id}>{a.code} · {a.name}</option>
                                        ))}
                                    </select>
                                </ErpField>
                            </div>
                            <button type="submit" className={btnDarkCls}>Link Bank Account</button>
                        </form>

                        <form onSubmit={submitStatementImport} className={`${cardCls} space-y-3`}>
                            <div className="flex items-center justify-between gap-2">
                                <h2 className="text-sm font-bold text-slate-900">Import Statement &amp; Run BRS</h2>
                                {activeBankId && (
                                    <button
                                        type="button"
                                        onClick={() => router.post('/bank/auto-brs', { company_id: companyId, bank_account_id: Number(activeBankId) }, { preserveScroll: true })}
                                        className={btnEmeraldCls}
                                    >
                                        Run Auto-BRS
                                    </button>
                                )}
                            </div>
                            <div className="grid grid-cols-3 gap-2.5">
                                <ErpField label="File Format">
                                    <select value={stmtFormat} onChange={(e) => setStmtFormat(e.target.value as 'CSV' | 'OFX' | 'XLSX')} className={selectCls}>
                                        <option value="CSV">CSV</option>
                                        <option value="OFX">OFX</option>
                                        <option value="XLSX">XLSX (Excel)</option>
                                    </select>
                                </ErpField>
                                <ErpField label="Bank Mapping Profile" className="col-span-2">
                                    <select value={mapperId} onChange={(e) => setMapperId(e.target.value)} className={selectCls}>
                                        <option value="">Default Bank Mapper</option>
                                        {bankMappers.map((m) => (
                                            <option key={m.id} value={m.id}>{m.profile_code} · {m.bank_name}</option>
                                        ))}
                                    </select>
                                </ErpField>
                            </div>
                            <ErpField label="Upload Statement File (.csv, .xlsx, .ofx)">
                                <input
                                    type="file"
                                    accept=".csv,.ofx,.qfx,.xlsx"
                                    onChange={(e) => setStmtFile(e.target.files?.[0] ?? null)}
                                    className="block w-full rounded-lg border border-dashed border-slate-300 bg-slate-50/70 p-2 text-xs text-slate-600 file:mr-2 file:rounded file:border-0 file:bg-white file:px-2.5 file:py-1 file:text-xs file:font-semibold file:shadow-xs"
                                />
                            </ErpField>
                            <ErpField label="Or Paste Statement Rows (CSV / OFX)">
                                <textarea
                                    rows={2}
                                    placeholder="Date,Narration,Reference,Debit,Credit"
                                    value={stmtText}
                                    onChange={(e) => setStmtText(e.target.value)}
                                    className={`${inputCls} font-mono`}
                                />
                            </ErpField>
                            <button type="submit" disabled={!activeBankId} className={btnIndigoCls}>
                                Import Bank Statement
                            </button>
                        </form>
                    </div>

                    <ErpCollapsibleForm
                        title={`Bank Statement Mappers (${bankMappers.length})`}
                        subtitle="Define CSV column layouts or seed standard Indian bank templates"
                        buttonLabel="Add Statement Mapper"
                    >
                        <div className="space-y-3">
                            <div className="flex justify-end">
                                <button
                                    type="button"
                                    onClick={() => router.post('/bank/mappers/seed', {}, { preserveScroll: true })}
                                    className={btnOutlineCls}
                                >
                                    Seed Default Bank Mappers
                                </button>
                            </div>
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    router.post('/bank/mappers', mapperForm, {
                                        preserveScroll: true,
                                        onSuccess: () => setMapperForm((p) => ({ ...p, profile_code: '', bank_name: '' })),
                                    });
                                }}
                                className="grid gap-2.5 sm:grid-cols-6 items-end"
                            >
                                <ErpField label="Profile Code" required>
                                    <input required placeholder="AXIS-CSV" value={mapperForm.profile_code} onChange={(e) => setMapperForm((p) => ({ ...p, profile_code: e.target.value.toUpperCase() }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Bank Name" required>
                                    <input required placeholder="Axis Bank" value={mapperForm.bank_name} onChange={(e) => setMapperForm((p) => ({ ...p, bank_name: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Date Column" required>
                                    <input required value={mapperForm.date_column} onChange={(e) => setMapperForm((p) => ({ ...p, date_column: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Date Format" required>
                                    <input required value={mapperForm.date_format} onChange={(e) => setMapperForm((p) => ({ ...p, date_format: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Narration Column" required>
                                    <input required value={mapperForm.narration_column} onChange={(e) => setMapperForm((p) => ({ ...p, narration_column: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <button type="submit" className={btnDarkCls}>Add Mapper</button>
                            </form>
                        </div>
                    </ErpCollapsibleForm>
                </div>
            )}

            {tab === 'feed' && (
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
                    <div className="max-h-80 overflow-auto">
                        <table className="w-full text-left text-xs">
                            <thead className="border-b text-slate-500">
                                <tr>
                                    <th className="py-1.5">Date</th>
                                    <th>Narration / Ref</th>
                                    <th>Type</th>
                                    <th className="text-right">Amount</th>
                                    <th>Status</th>
                                    <th className="text-right">Match / 1-Click Voucher</th>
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
                                                    <button
                                                        type="button"
                                                        onClick={() => setVoucherLineModal(l)}
                                                        className="rounded bg-indigo-100 px-2 py-0.5 font-semibold text-indigo-800 cursor-pointer"
                                                    >
                                                        + Voucher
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
            )}

            {tab === 'cheques' && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <div className={`${cardCls} space-y-3`}>
                        <h2 className="text-sm font-bold text-slate-900">Cheque Books ({chequeBooks.length})</h2>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                if (!activeBankId) return;
                                router.post('/cheque-books', { bank_account_id: Number(activeBankId), ...bookForm }, { preserveScroll: true });
                            }}
                            className="grid grid-cols-3 gap-2.5 items-end"
                        >
                            <ErpField label="Book Name" required className="col-span-3">
                                <input required placeholder="Main Current Book" value={bookForm.book_name} onChange={(e) => setBookForm((p) => ({ ...p, book_name: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Start Leaf #" required>
                                <input required type="number" value={bookForm.start_number} onChange={(e) => setBookForm((p) => ({ ...p, start_number: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="End Leaf #" required>
                                <input required type="number" value={bookForm.end_number} onChange={(e) => setBookForm((p) => ({ ...p, end_number: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <button type="submit" disabled={!activeBankId} className={btnDarkCls}>Add Book</button>
                        </form>
                        <div className="divide-y divide-slate-100 text-xs">
                            {chequeBooks.map((cb) => (
                                <div key={cb.id} className="flex justify-between py-1.5">
                                    <span className="font-semibold">{cb.book_name}</span>
                                    <span className="font-mono text-slate-500">#{cb.start_number}..{cb.end_number} (Next: {cb.next_number})</span>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className={`${cardCls} space-y-3`}>
                        <h2 className="text-sm font-bold text-slate-900">Issue / Receive Cheques &amp; PDCs ({cheques.length})</h2>
                        <form onSubmit={submitCheque} className="grid grid-cols-2 gap-2.5 items-end">
                            <ErpField label="Direction">
                                <select value={chequeForm.direction} onChange={(e) => setChequeForm((p) => ({ ...p, direction: e.target.value }))} className={selectCls}>
                                    <option value="ISSUED">Issued</option>
                                    <option value="RECEIVED">Received</option>
                                </select>
                            </ErpField>
                            <ErpField label="Cheque No">
                                <input placeholder="Optional (auto from book)" value={chequeForm.cheque_no} onChange={(e) => setChequeForm((p) => ({ ...p, cheque_no: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Payee / Drawer Name" required className="col-span-2">
                                <input required placeholder="Recipient or Payer Name" value={chequeForm.payee_or_drawer_name} onChange={(e) => setChequeForm((p) => ({ ...p, payee_or_drawer_name: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Party Ledger (Optional)" className="col-span-2">
                                <select value={chequeForm.party_id} onChange={(e) => setChequeForm((p) => ({ ...p, party_id: e.target.value }))} className={selectCls}>
                                    <option value="">None</option>
                                    {parties.map((pt) => <option key={pt.id} value={pt.id}>{pt.name}</option>)}
                                </select>
                            </ErpField>
                            <ErpField label="Amount (₹)" required>
                                <input type="number" step="0.01" required placeholder="0.00" value={chequeForm.amount} onChange={(e) => setChequeForm((p) => ({ ...p, amount: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Cheque Date">
                                <input type="date" value={chequeForm.cheque_date} onChange={(e) => setChequeForm((p) => ({ ...p, cheque_date: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <label className="flex items-center gap-1.5 text-xs font-medium text-slate-700">
                                <input type="checkbox" checked={chequeForm.is_pdc} onChange={(e) => setChequeForm((p) => ({ ...p, is_pdc: e.target.checked }))} />
                                <span>Post-Dated (PDC Hold)</span>
                            </label>
                            <button type="submit" disabled={!activeBankId} className={btnDarkCls}>Record Cheque</button>
                        </form>
                        <div className="max-h-48 overflow-auto divide-y divide-slate-100 text-xs">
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
                                                <button type="button" onClick={() => openChequePrintWords(c)} className="rounded bg-slate-100 px-1.5 py-0.5 text-slate-700 cursor-pointer">
                                                    CTS Leaf
                                                </button>
                                            )}
                                            {!['CLEARED', 'BOUNCED', 'CANCELLED'].includes(c.status) && (
                                                <>
                                                    {c.status !== 'DEPOSITED' && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                setChequeAction({
                                                                    mode: 'deposit',
                                                                    cheque: c,
                                                                    date: c.is_pdc && c.cheque_date > defaultDate ? c.cheque_date : defaultDate,
                                                                    reason: '',
                                                                    bank_charges: '0',
                                                                })
                                                            }
                                                            className="rounded bg-sky-100 px-1.5 py-0.5 font-semibold text-sky-800 cursor-pointer"
                                                        >
                                                            Deposit
                                                        </button>
                                                    )}
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            setChequeAction({
                                                                mode: 'clear',
                                                                cheque: c,
                                                                date: c.is_pdc && c.cheque_date > defaultDate ? c.cheque_date : defaultDate,
                                                                reason: '',
                                                                bank_charges: '0',
                                                            })
                                                        }
                                                        className="rounded bg-emerald-100 px-1.5 py-0.5 font-semibold text-emerald-800 cursor-pointer"
                                                    >
                                                        Clear
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            setChequeAction({
                                                                mode: 'bounce',
                                                                cheque: c,
                                                                date: defaultDate,
                                                                reason: 'Insufficient Funds / Refer to Drawer',
                                                                bank_charges: '250',
                                                            })
                                                        }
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
                </div>
            )}

            {tab === 'upi_fx' && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <div className={`${cardCls} space-y-3`}>
                        <h2 className="text-sm font-bold text-slate-900">Dynamic UPI QR &amp; Payment Links ({upiRequests.length})</h2>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                if (!activeBankId) return;
                                router.post(
                                    '/upi/qr',
                                    { company_id: companyId, branch_id: branchId, financial_year_id: fyId, bank_account_id: Number(activeBankId), ...upiForm },
                                    { preserveScroll: true, onSuccess: () => setUpiForm((p) => ({ ...p, amount: '' })) }
                                );
                            }}
                            className="grid grid-cols-2 gap-2.5"
                        >
                            <ErpField label="Amount (₹)" required>
                                <input type="number" step="0.01" required placeholder="0.00" value={upiForm.amount} onChange={(e) => setUpiForm((p) => ({ ...p, amount: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Purpose / Invoice Note">
                                <input placeholder="Invoice Payment" value={upiForm.purpose_note} onChange={(e) => setUpiForm((p) => ({ ...p, purpose_note: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <button type="submit" disabled={!activeBankId} className={`${btnIndigoCls} col-span-2`}>Generate Dynamic UPI QR</button>
                        </form>
                        <div className="max-h-48 overflow-auto divide-y divide-slate-100 text-xs">
                            {upiRequests.map((u) => (
                                <div key={u.id} className="py-1.5 space-y-1">
                                    <div className="flex items-center justify-between font-semibold">
                                        <span className="font-mono text-indigo-700">{u.txn_ref} · {fmtINR(u.amount_minor)}</span>
                                        <div className="flex items-center gap-1">
                                            <ErpBadge tone={u.status === 'PAID' ? 'emerald' : 'slate'}>{u.status}</ErpBadge>
                                            {u.payment_link_token && (
                                                <a href={`/pay/${u.payment_link_token}`} target="_blank" rel="noreferrer" className="rounded bg-indigo-50 px-1.5 py-0.5 text-[10px] font-bold text-indigo-700">
                                                    Pay Link ↗
                                                </a>
                                            )}
                                            {u.status !== 'PAID' && (
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setCollectModal(u);
                                                        setCollectForm({ utr_no: '', collection_date: defaultDate });
                                                    }}
                                                    className="rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-bold text-emerald-800 cursor-pointer"
                                                >
                                                    Collect UTR
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                    <div className="truncate font-mono text-[10px] text-slate-400">{u.upi_uri}</div>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className={`${cardCls} space-y-3`}>
                        <div className="flex items-center justify-between">
                            <h2 className="text-sm font-bold text-slate-900">FX Rates &amp; AS-11 Revaluation</h2>
                            <button
                                type="button"
                                onClick={() => router.post('/fx/currencies/seed-indian', {}, { preserveScroll: true })}
                                className={btnOutlineCls}
                            >
                                Seed Currencies
                            </button>
                        </div>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/fx/rates', { company_id: companyId, ...fxForm }, { preserveScroll: true });
                            }}
                            className="grid grid-cols-2 gap-2.5"
                        >
                            <ErpField label="From Currency" required>
                                <input required maxLength={3} placeholder="USD" value={fxForm.from_currency} onChange={(e) => setFxForm((p) => ({ ...p, from_currency: e.target.value.toUpperCase() }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="To Currency" required>
                                <input required maxLength={3} placeholder="INR" value={fxForm.to_currency} onChange={(e) => setFxForm((p) => ({ ...p, to_currency: e.target.value.toUpperCase() }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Effective Date" required>
                                <input type="date" required value={fxForm.rate_date} onChange={(e) => setFxForm((p) => ({ ...p, rate_date: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Exchange Rate" required>
                                <input required placeholder="86.50" value={fxForm.rate} onChange={(e) => setFxForm((p) => ({ ...p, rate: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <button type="submit" className={`${btnDarkCls} col-span-2`}>Save FX Rate</button>
                        </form>
                        <div className="border-t border-slate-100 pt-3 flex items-end gap-2">
                            <ErpField label="AS-11 Revaluation Date" className="flex-1">
                                <input type="date" value={revalueDate} onChange={(e) => setRevalueDate(e.target.value)} className={inputCls} />
                            </ErpField>
                            <button
                                type="button"
                                onClick={() => router.post('/fx/revalue', { company_id: companyId, branch_id: branchId, financial_year_id: fyId, as_of_date: revalueDate }, { preserveScroll: true })}
                                className={btnAmberCls}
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
            )}

            {voucherLineModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(`/bank/lines/${voucherLineModal.id}/create-voucher`, {
                                bank_account_id: Number(activeBankId),
                                counter_account_id: Number(lineCounterAcc || accounts[0]?.id),
                                narration: voucherLineModal.narration,
                            }, { preserveScroll: true, onSuccess: () => setVoucherLineModal(null) });
                        }}
                        className="w-full max-w-sm rounded-2xl bg-white p-5 space-y-3 shadow-2xl"
                    >
                        <h3 className="text-sm font-bold text-slate-900">1-Click Create Voucher from Bank Line</h3>
                        <div className="rounded-lg bg-slate-50 p-2.5 text-xs">
                            {voucherLineModal.txn_date} · <strong>{fmtINR(voucherLineModal.amount_minor)}</strong> ({voucherLineModal.direction})
                        </div>
                        <ErpField label="Offset GL Account" required>
                            <select value={lineCounterAcc} onChange={(e) => setLineCounterAcc(e.target.value)} className={selectCls}>
                                {accounts.map((a) => <option key={a.id} value={a.id}>{a.code} · {a.name}</option>)}
                            </select>
                        </ErpField>
                        <div className="flex justify-end gap-2 pt-1">
                            <button type="button" onClick={() => setVoucherLineModal(null)} className={btnOutlineCls}>Cancel</button>
                            <button type="submit" className={btnEmeraldCls}>Post &amp; Reconcile</button>
                        </div>
                    </form>
                </div>
            )}

            {collectModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(`/upi/${collectModal.id}/collect`, collectForm, {
                                preserveScroll: true,
                                onSuccess: () => setCollectModal(null),
                            });
                        }}
                        className="w-full max-w-sm rounded-2xl bg-white p-5 space-y-3 shadow-2xl"
                    >
                        <h3 className="text-sm font-bold text-slate-900">Confirm UPI Settlement · {collectModal.txn_ref}</h3>
                        <ErpField label="Bank UTR Reference No" required>
                            <input required placeholder="412345678901" value={collectForm.utr_no} onChange={(e) => setCollectForm((p) => ({ ...p, utr_no: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <ErpField label="Collection Date" required>
                            <input type="date" required value={collectForm.collection_date} onChange={(e) => setCollectForm((p) => ({ ...p, collection_date: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <div className="flex justify-end gap-2 pt-1">
                            <button type="button" onClick={() => setCollectModal(null)} className={btnOutlineCls}>Cancel</button>
                            <button type="submit" className={btnEmeraldCls}>Record Receipt</button>
                        </div>
                    </form>
                </div>
            )}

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
                            <div className="text-sm font-bold">PAY: {printLeafPayload?.payee_line ?? ctsCheque.payee_or_drawer_name}</div>
                            {printLeafPayload?.amount_words && (
                                <div className="text-[11px] italic text-slate-700">RUPEES: {printLeafPayload.amount_words}</div>
                            )}
                            <div className="flex justify-between border-t border-slate-300 pt-2">
                                <span>CHQ #{ctsCheque.cheque_no}</span>
                                <span className="text-base font-extrabold">{printLeafPayload?.amount_box ?? fmtINR(ctsCheque.amount_minor)}</span>
                            </div>
                        </div>
                        <div className="flex justify-end gap-2">
                            <button type="button" onClick={() => chequePrintRef.current?.contentWindow?.print()} className={btnDarkCls}>
                                Print Cheque
                            </button>
                        </div>
                        <iframe
                            ref={chequePrintRef}
                            title="CTS Cheque Print Frame"
                            className="hidden"
                            srcDoc={`<!doctype html><html><body style="font-family:monospace;padding:18px;width:203mm;height:92mm;border:1px solid #999"><div style="display:flex;justify-content:space-between"><span><strong>A/C PAYEE ONLY</strong></span><span>DATE: ${String(ctsCheque.cheque_date ?? '').replace(/</g, '&lt;')}</span></div><h3 style="margin:20px 0 8px">PAY: ${String(printLeafPayload?.payee_line ?? ctsCheque.payee_or_drawer_name ?? '').replace(/</g, '&lt;')}</h3><p>${String(printLeafPayload?.amount_words ?? '').replace(/</g, '&lt;')}</p><div style="display:flex;justify-content:space-between;margin-top:20px"><span>CHQ #${String(ctsCheque.cheque_no ?? '').replace(/</g, '&lt;')}</span><strong>${String(printLeafPayload?.amount_box ?? fmtINR(ctsCheque.amount_minor)).replace(/</g, '&lt;')}</strong></div></body></html>`}
                        />
                    </div>
                </div>
            )}

            {chequeAction && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            if (chequeAction.mode === 'deposit') {
                                router.post(`/cheques/${chequeAction.cheque.id}/deposit`, { deposit_date: chequeAction.date }, { preserveScroll: true, onSuccess: () => setChequeAction(null) });
                            } else if (chequeAction.mode === 'clear') {
                                router.post(`/cheques/${chequeAction.cheque.id}/clear`, { company_id: companyId, clear_date: chequeAction.date }, { preserveScroll: true, onSuccess: () => setChequeAction(null) });
                            } else {
                                router.post(`/cheques/${chequeAction.cheque.id}/bounce`, { company_id: companyId, bounced_date: chequeAction.date, reason: chequeAction.reason, bank_charges: chequeAction.bank_charges }, { preserveScroll: true, onSuccess: () => setChequeAction(null) });
                            }
                        }}
                        className="w-full max-w-sm rounded-2xl bg-white p-5 space-y-3 shadow-2xl"
                    >
                        <h3 className="text-sm font-bold text-slate-900 capitalize">{chequeAction.mode} Cheque #{chequeAction.cheque.cheque_no}</h3>
                        <ErpField label={chequeAction.mode === 'deposit' ? 'Deposit Date' : chequeAction.mode === 'clear' ? 'Clearing Date' : 'Bounced Date'} required>
                            <input type="date" required value={chequeAction.date} onChange={(e) => setChequeAction((p) => p ? { ...p, date: e.target.value } : p)} className={inputCls} />
                        </ErpField>
                        {chequeAction.mode === 'bounce' && (
                            <>
                                <ErpField label="Dishonour Reason" required>
                                    <input required value={chequeAction.reason} onChange={(e) => setChequeAction((p) => p ? { ...p, reason: e.target.value } : p)} className={inputCls} />
                                </ErpField>
                                <ErpField label="Bank Return Charges (₹)">
                                    <input type="number" step="0.01" value={chequeAction.bank_charges} onChange={(e) => setChequeAction((p) => p ? { ...p, bank_charges: e.target.value } : p)} className={inputCls} />
                                </ErpField>
                            </>
                        )}
                        <div className="flex justify-end gap-2 pt-1">
                            <button type="button" onClick={() => setChequeAction(null)} className={btnOutlineCls}>Cancel</button>
                            <button type="submit" className={chequeAction.mode === 'bounce' ? btnRoseCls : btnEmeraldCls}>Confirm</button>
                        </div>
                    </form>
                </div>
            )}
        </div>
    );
}
