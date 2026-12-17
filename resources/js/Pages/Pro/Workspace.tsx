import React, { useEffect, useMemo, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Plus, RotateCcw, Trash2 } from 'lucide-react';
import AppShell from '../../Components/AppShell';
import { ErpDashboard } from '../../Components/Pro/ErpDashboard';
import { ErpBadge, ErpEmptyRow, ErpField, ErpSectionToolbar } from '../../Components/Pro/ErpUi';
import { btnOutlineCls, cardCls, inputCls, selectCls } from '../../Components/Pro/proUi';
import { ProAssetsPayrollPanel } from '../../Components/Pro/ProAssetsPayrollPanel';
import { ProBankingPanel } from '../../Components/Pro/ProBankingPanel';
import { ProEnterprisePanel } from '../../Components/Pro/ProEnterprisePanel';
import { ProManufacturingPanel } from '../../Components/Pro/ProManufacturingPanel';
import { ConsolidationPanel, DistributionPanel, IntelligencePanel, RecurringPanel } from '../../Components/Pro/ProNextGenPanels';
import {
    AgingPanel,
    DocumentsPanel,
    InventoryPanel,
    PartiesPanel,
    TaxPanel,
} from '../../Components/Pro/ProOpsPanels';
import { AuditPanel, BalanceSheetPanel, BudgetsPanel, CoaPanel, PnlPanel } from '../../Components/Pro/ProReportsPanels';
import { fmtINR } from '../../lib/format';

const VOUCHER_TYPES = [
    'CONTRA',
    'PAYMENT',
    'RECEIPT',
    'JOURNAL',
    'SALES',
    'PURCHASE',
    'CREDIT_NOTE',
    'DEBIT_NOTE',
    'MEMO',
    'STOCK_JOURNAL',
    'MANUFACTURING',
];

export default function ProWorkspace(props: Record<string, any>) {
    const {
        activeSection = 'overview',
        company,
        activeBranch,
        activeFy,
        allCompanies = [],
        branches = [],
        accounts = [],
        groups = [],
        costCentres = [],
        budgets = [],
        budgetVariances = [],
        parties = [],
        documents = [],
        units = [],
        unitConversions = [],
        godowns = [],
        priceLists = [],
        items = [],
        stockLots = [],
        stockSummary,
        stockAgeing,
        reorderAlerts = [],
        expiryAlerts = [],
        boms = [],
        jobWorkOrders = [],
        workCentres = [],
        warehouseBins = [],
        tradeSchemes = [],
        salesRoutes = [],
        recurringTemplates = [],
        aiOcrDocuments = [],
        aiAnomalyAlerts = [],
        cashForecast,
        imsActions = [],
        imsRiskAlerts = [],
        dpiSyncLogs = [],
        aaConsents = [],
        outboundMessages = [],
        companyGroups = [],
        selectedGroupId,
        consolidatedReport,
        revenueSchedules = [],
        landedCostVouchers = [],
        mrpRuns = [],
        trialBalance,
        profitAndLoss,
        comparativePnl,
        balanceSheet,
        cashFlow,
        cashFlowDirect,
        fundsFlow,
        ratios,
        dayBook = [],
        arAging,
        apAging,
        msmeCompliance,
        salesmanSummary = [],
        taxFilters,
        gstr1,
        gstr3b,
        gstr2bEntries = [],
        einvoices = [],
        ewayBills = [],
        form26q,
        clause44,
        tdsSections = [],
        tdsLowerCerts = [],
        gstRateSlabs = [],
        compositionTax,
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
        assetRegister,
        assetCategories = [],
        itDepSchedule,
        payrollSummary,
        auditVerification,
        auditLogs = [],
        auditDiffs = [],
        enterpriseSummary,
        pendingPoCount = 0,
        todayPosCount = 0,
    } = props;

    const [dayBookFilter, setDayBookFilter] = useState<string>('ALL');
    const [dayBookSearch, setDayBookSearch] = useState('');
    const [trialSearch, setTrialSearch] = useState('');

    const [voucherType, setVoucherType] = useState('JOURNAL');
    const [voucherDate, setVoucherDate] = useState(activeFy?.start_date ?? '2026-04-01');
    const [referenceNo, setReferenceNo] = useState('');
    const [narration, setNarration] = useState('');
    const [lines, setLines] = useState([
        { account_id: String(accounts[0]?.id ?? ''), entry_type: 'DR', amount: '', cost_centre_id: '' },
        { account_id: String(accounts[1]?.id ?? accounts[0]?.id ?? ''), entry_type: 'CR', amount: '', cost_centre_id: '' },
    ]);

    const [quickLedgerOpen, setQuickLedgerOpen] = useState(false);
    const [newLedger, setNewLedger] = useState({ group_id: String(groups[0]?.id ?? ''), code: '', name: '' });

    useEffect(() => {
        if (groups.length > 0 && !newLedger.group_id) {
            setNewLedger((p) => ({ ...p, group_id: String(groups[0].id) }));
        }
    }, [groups, newLedger.group_id]);

    useEffect(() => {
        if (accounts.length > 0) {
            setLines((prev) =>
                prev.map((l, idx) =>
                    l.account_id
                        ? l
                        : { ...l, account_id: String((idx === 0 ? accounts[0] : accounts[1] ?? accounts[0])?.id ?? '') }
                )
            );
        }
    }, [accounts]);

    const totals = useMemo(() => {
        let dr = 0;
        let cr = 0;
        for (const l of lines) {
            const minor = Math.round((Number(l.amount) || 0) * 100);
            if (l.entry_type === 'DR') dr += minor;
            else cr += minor;
        }
        return { dr, cr, diff: Math.abs(dr - cr) };
    }, [lines]);

    const submitVoucher = (e?: React.FormEvent) => {
        e?.preventDefault();
        router.post('/vouchers', {
            company_id: company.id,
            branch_id: activeBranch.id,
            financial_year_id: activeFy.id,
            voucher_type: voucherType,
            voucher_date: voucherDate,
            reference_no: referenceNo || null,
            narration,
            lines: lines.map((l) => ({
                account_id: Number(l.account_id),
                entry_type: l.entry_type,
                amount: l.amount,
                cost_centre_id: l.cost_centre_id ? Number(l.cost_centre_id) : null,
            })),
        });
    };

    useEffect(() => {
        const fMap: Record<string, string> = {
            F4: 'CONTRA',
            F5: 'PAYMENT',
            F6: 'RECEIPT',
            F7: 'JOURNAL',
            F8: 'SALES',
            F9: 'PURCHASE',
        };
        const onKeyDown = (e: KeyboardEvent) => {
            if (e.altKey && e.key.toLowerCase() === 'c') {
                e.preventDefault();
                setQuickLedgerOpen(true);
                return;
            }
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'a' && activeSection === 'voucher') {
                e.preventDefault();
                if (totals.dr > 0 && totals.diff === 0) submitVoucher();
                return;
            }
            if (e.key === 'Escape') {
                setQuickLedgerOpen(false);
                return;
            }
            if (fMap[e.key]) {
                e.preventDefault();
                setVoucherType(fMap[e.key]);
                if (activeSection !== 'voucher') {
                    router.visit('/pro/voucher');
                }
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    });

    const purchaseBills = useMemo(
        () => documents.filter((d: any) => d.doc_type === 'PURCHASE_BILL'),
        [documents]
    );

    const filteredDayBook = useMemo(() => {
        const q = dayBookSearch.trim().toLowerCase();
        return dayBook.filter((v: any) => {
            if (dayBookFilter !== 'ALL' && v.voucher_type !== dayBookFilter) return false;
            if (!q) return true;
            return `${v.voucher_no} ${v.voucher_date} ${v.narration ?? ''} ${v.status}`.toLowerCase().includes(q);
        });
    }, [dayBook, dayBookFilter, dayBookSearch]);

    const filteredTrialAccounts = useMemo(() => {
        if (!trialBalance?.accounts) return [];
        const q = trialSearch.trim().toLowerCase();
        if (!q) return trialBalance.accounts;
        return trialBalance.accounts.filter((a: any) => `${a.code} ${a.name}`.toLowerCase().includes(q));
    }, [trialBalance, trialSearch]);

    return (
        <AppShell activeProSection={activeSection} onQuickCreateLedger={() => setQuickLedgerOpen(true)}>
            <section className="w-full space-y-5">
                {activeSection === 'overview' && (
                    <ErpDashboard
                        company={company}
                        activeBranch={activeBranch}
                        activeFy={activeFy}
                        profitAndLoss={profitAndLoss}
                        balanceSheet={balanceSheet}
                        stockSummary={stockSummary}
                        ratios={ratios}
                        auditVerification={auditVerification}
                        arAging={arAging}
                        apAging={apAging}
                        msmeCompliance={msmeCompliance}
                        bankAccounts={bankAccounts}
                        documents={documents}
                        dayBook={dayBook}
                        parties={parties}
                        items={items}
                        reorderAlerts={reorderAlerts}
                        expiryAlerts={expiryAlerts}
                        pendingPoCount={pendingPoCount}
                        todayPosCount={todayPosCount}
                    />
                )}

                {activeSection === 'voucher' && (
                    <form onSubmit={submitVoucher} className={`${cardCls} !p-0 overflow-hidden`}>
                        <div className="bg-slate-900 px-5 py-4 text-white">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <div className="flex items-center gap-2">
                                        <span className="rounded bg-emerald-500 px-2 py-0.5 font-mono text-xs font-extrabold text-slate-950">
                                            {voucherType}
                                        </span>
                                        <h2 className="text-base font-bold">Double-Entry Voucher Entry (Tally Mode)</h2>
                                    </div>
                                    <p className="mt-1 text-[11px] text-slate-300">
                                        F4 Contra · F5 Payment · F6 Receipt · F7 Journal · F8 Sales · F9 Purchase · Alt+C New Ledger · Ctrl+A Post
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setQuickLedgerOpen(true)}
                                    className="rounded-lg border border-white/20 bg-white/10 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-white/20 cursor-pointer"
                                >
                                    + Alt+C Ledger
                                </button>
                            </div>
                            <div className="mt-3 flex flex-wrap gap-1 border-t border-white/10 pt-3">
                                {VOUCHER_TYPES.map((vt) => (
                                    <button
                                        key={vt}
                                        type="button"
                                        onClick={() => setVoucherType(vt)}
                                        className={`rounded-md px-2.5 py-1 text-[11px] font-bold transition cursor-pointer ${
                                            voucherType === vt ? 'bg-emerald-500 text-slate-950 shadow-xs' : 'bg-white/10 text-slate-200 hover:bg-white/20'
                                        }`}
                                    >
                                        {vt}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div className="space-y-4 p-5">
                            <div className="grid gap-3 sm:grid-cols-4">
                                <ErpField label="Voucher Date" required>
                                    <input type="date" required value={voucherDate} onChange={(e) => setVoucherDate(e.target.value)} className={inputCls} />
                                </ErpField>
                                <ErpField label="Ref / Bill No">
                                    <input placeholder="e.g. INV-001 (optional)" value={referenceNo} onChange={(e) => setReferenceNo(e.target.value)} className={inputCls} />
                                </ErpField>
                                <ErpField label="Narration / Memo" className="sm:col-span-2">
                                    <input placeholder="Purpose of entry..." value={narration} onChange={(e) => setNarration(e.target.value)} className={inputCls} />
                                </ErpField>
                            </div>

                            <div className="overflow-x-auto rounded-lg border border-slate-200">
                                <div className="hidden bg-slate-50 px-3 py-2 text-[11px] font-semibold uppercase tracking-wide text-slate-500 sm:grid sm:grid-cols-12 sm:gap-2">
                                    <div className="sm:col-span-1">Dr/Cr</div>
                                    <div className="sm:col-span-5">Account Ledger</div>
                                    <div className="sm:col-span-2">Cost Centre</div>
                                    <div className="text-right sm:col-span-3">Amount (₹)</div>
                                    <div className="text-center sm:col-span-1">Del</div>
                                </div>
                                <div className="divide-y divide-slate-100 p-2 space-y-2">
                                    {lines.map((line, i) => (
                                        <div key={i} className="grid items-center gap-2 pt-1 first:pt-0 sm:grid-cols-12">
                                            <select
                                                aria-label={`Line ${i + 1} Dr or Cr`}
                                                value={line.entry_type}
                                                onChange={(e) => setLines((p) => p.map((r, idx) => (idx === i ? { ...r, entry_type: e.target.value } : r)))}
                                                className={`${selectCls} font-bold sm:col-span-1`}
                                            >
                                                <option value="DR">DR</option>
                                                <option value="CR">CR</option>
                                            </select>
                                            <select
                                                aria-label={`Line ${i + 1} Account Ledger`}
                                                value={line.account_id}
                                                onChange={(e) => setLines((p) => p.map((r, idx) => (idx === i ? { ...r, account_id: e.target.value } : r)))}
                                                className={`${selectCls} sm:col-span-5`}
                                            >
                                                {accounts.map((a: any) => (
                                                    <option key={a.id} value={a.id}>{a.code} · {a.name}</option>
                                                ))}
                                            </select>
                                            <select
                                                aria-label={`Line ${i + 1} Cost Centre`}
                                                value={line.cost_centre_id}
                                                onChange={(e) => setLines((p) => p.map((r, idx) => (idx === i ? { ...r, cost_centre_id: e.target.value } : r)))}
                                                className={`${selectCls} sm:col-span-2`}
                                            >
                                                <option value="">No Cost Ctr</option>
                                                {costCentres.map((cc: any) => (
                                                    <option key={cc.id} value={cc.id}>{cc.code} · {cc.name}</option>
                                                ))}
                                            </select>
                                            <input
                                                aria-label={`Line ${i + 1} Amount`}
                                                type="number"
                                                step="0.01"
                                                required
                                                placeholder="0.00"
                                                value={line.amount}
                                                onChange={(e) => setLines((p) => p.map((r, idx) => (idx === i ? { ...r, amount: e.target.value } : r)))}
                                                className={`${inputCls} text-right font-mono tabular-nums sm:col-span-3`}
                                            />
                                            <button
                                                type="button"
                                                disabled={lines.length <= 2}
                                                onClick={() => lines.length > 2 && setLines((p) => p.filter((_, idx) => idx !== i))}
                                                className="flex justify-center text-slate-400 hover:text-rose-600 disabled:opacity-30 cursor-pointer sm:col-span-1"
                                                title="Remove line"
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </button>
                                        </div>
                                    ))}
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-slate-50 p-3.5">
                                <button
                                    type="button"
                                    onClick={() => setLines((p) => [...p, { account_id: String(accounts[0]?.id ?? ''), entry_type: 'CR', amount: '', cost_centre_id: '' }])}
                                    className={btnOutlineCls}
                                >
                                    <Plus className="h-3.5 w-3.5" /> Add Row
                                </button>
                                <div className="flex flex-wrap items-center gap-4 font-mono text-xs">
                                    <span>Debit: <strong className="text-slate-900">{fmtINR(totals.dr)}</strong></span>
                                    <span>Credit: <strong className="text-slate-900">{fmtINR(totals.cr)}</strong></span>
                                    <ErpBadge tone={totals.dr > 0 && totals.diff === 0 ? 'emerald' : 'amber'}>
                                        {totals.dr > 0 && totals.diff === 0 ? 'BALANCED' : `Diff: ${fmtINR(totals.diff)}`}
                                    </ErpBadge>
                                    <button
                                        type="submit"
                                        disabled={totals.dr <= 0 || totals.diff !== 0}
                                        className="rounded-lg bg-emerald-600 px-5 py-2.5 font-sans text-xs font-bold text-white shadow-xs transition hover:bg-emerald-700 disabled:opacity-40 cursor-pointer"
                                    >
                                        Post Voucher (Ctrl+A)
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                )}

                    {activeSection === 'daybook' && (
                        <div className="space-y-4">
                            <ErpSectionToolbar
                                title="Day Book Register"
                                subtitle="All posted, draft and pending vouchers for the active FY"
                                count={filteredDayBook.length}
                                search={dayBookSearch}
                                onSearchChange={setDayBookSearch}
                                searchPlaceholder="Search voucher #, narration..."
                                actions={
                                    <>
                                        <select
                                            aria-label="Filter Day Book by Voucher Type"
                                            value={dayBookFilter}
                                            onChange={(e) => setDayBookFilter(e.target.value)}
                                            className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700"
                                        >
                                            <option value="ALL">All Types ({dayBook.length})</option>
                                            {VOUCHER_TYPES.map((vt) => <option key={vt} value={vt}>{vt}</option>)}
                                        </select>
                                        <a href="/pro/reports/export/daybook" className={btnOutlineCls}>
                                            Export CSV
                                        </a>
                                        <Link href="/pro/voucher" className={btnOutlineCls}>
                                            <Plus className="h-3.5 w-3.5" /> New Voucher
                                        </Link>
                                    </>
                                }
                            />
                            <div className={cardCls}>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left text-xs">
                                        <thead className="border-b border-slate-200 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                            <tr>
                                                <th className="py-2 pr-3">Voucher #</th>
                                                <th className="py-2 pr-3">Date</th>
                                                <th className="py-2 pr-3">Type</th>
                                                <th className="py-2 pr-3">Narration</th>
                                                <th className="py-2 pr-3">Status</th>
                                                <th className="py-2 pr-3 text-right">Amount</th>
                                                <th className="py-2 text-right">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100">
                                            {filteredDayBook.map((v: any) => (
                                                <tr key={v.id} className="hover:bg-slate-50/70">
                                                    <td className="py-2.5 pr-3 font-mono font-bold text-slate-900">{v.voucher_no}</td>
                                                    <td className="py-2.5 pr-3 text-slate-600">{v.voucher_date}</td>
                                                    <td className="py-2.5 pr-3 font-semibold text-slate-700">{v.voucher_type}</td>
                                                    <td className="py-2.5 pr-3 text-slate-600">{v.narration || '—'}</td>
                                                    <td className="py-2.5 pr-3">
                                                        <ErpBadge tone={v.status === 'POSTED' ? 'emerald' : v.status === 'CANCELLED' ? 'rose' : 'amber'}>
                                                            {v.status}
                                                        </ErpBadge>
                                                    </td>
                                                    <td className="py-2.5 pr-3 text-right font-mono font-bold text-slate-900">{fmtINR(v.total_dr_minor)}</td>
                                                    <td className="py-2.5 text-right">
                                                        <div className="inline-flex items-center gap-1.5">
                                                            {(v.status === 'DRAFT' || v.status === 'PENDING_APPROVAL') && (
                                                                <>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => router.post(`/vouchers/${v.id}/approve`, {}, { preserveScroll: true })}
                                                                        className="rounded-md bg-emerald-100 px-2 py-1 text-[11px] font-semibold text-emerald-800 hover:bg-emerald-200 cursor-pointer"
                                                                    >
                                                                        Approve &amp; Post
                                                                    </button>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => router.post(`/vouchers/${v.id}/cancel`, { reason: 'Cancelled from Day Book' }, { preserveScroll: true })}
                                                                        className="rounded-md bg-rose-50 px-2 py-1 text-[11px] font-semibold text-rose-700 hover:bg-rose-100 cursor-pointer"
                                                                    >
                                                                        Cancel
                                                                    </button>
                                                                </>
                                                            )}
                                                            {v.status === 'POSTED' && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => router.post(`/vouchers/${v.id}/reverse`, { company_id: company.id })}
                                                                    className="inline-flex items-center gap-1 rounded-md border border-slate-300 bg-white px-2 py-1 text-[11px] font-medium text-slate-700 hover:bg-slate-50 cursor-pointer"
                                                                >
                                                                    <RotateCcw className="h-3 w-3" /> Reverse
                                                                </button>
                                                            )}
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))}
                                            {filteredDayBook.length === 0 && (
                                                <ErpEmptyRow colSpan={7} message="No vouchers match the selected type or search query." />
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    )}

                    {activeSection === 'recurring' && (
                        <RecurringPanel
                            companyId={company.id}
                            fyStart={activeFy.start_date}
                            recurringTemplates={recurringTemplates}
                            parties={parties}
                            accounts={accounts}
                        />
                    )}

                    {activeSection === 'budgets' && (
                        <BudgetsPanel
                            companyId={company.id}
                            accounts={accounts}
                            costCentres={costCentres}
                            budgets={budgets}
                            budgetVariances={budgetVariances}
                        />
                    )}

                    {activeSection === 'trial' && trialBalance && (
                        <div className="space-y-4">
                            <ErpSectionToolbar
                                title="Trial Balance"
                                subtitle="Closing Debit & Credit balances across all active ledgers"
                                count={filteredTrialAccounts.length}
                                search={trialSearch}
                                onSearchChange={setTrialSearch}
                                searchPlaceholder="Search ledger code or name..."
                                actions={
                                    <div className="flex items-center gap-2">
                                        <a href="/pro/reports/export/trial" className={btnOutlineCls}>Export CSV</a>
                                        <ErpBadge tone={trialBalance.is_balanced ? 'emerald' : 'rose'}>
                                            {trialBalance.is_balanced ? 'Balanced' : 'Unbalanced'}
                                        </ErpBadge>
                                    </div>
                                }
                            />
                            <div className={cardCls}>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left text-xs">
                                        <thead className="border-b border-slate-200 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                            <tr>
                                                <th className="py-2 pr-3">Code</th>
                                                <th className="py-2 pr-3">Ledger Account</th>
                                                <th className="py-2 pr-3 text-right">Closing Dr</th>
                                                <th className="py-2 text-right">Closing Cr</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100">
                                            {filteredTrialAccounts.map((a: any) => (
                                                <tr key={a.account_id} className="hover:bg-slate-50/70">
                                                    <td className="py-2 pr-3 font-mono text-slate-500">{a.code}</td>
                                                    <td className="py-2 pr-3 font-medium text-slate-900">{a.name}</td>
                                                    <td className="py-2 pr-3 text-right font-mono">{fmtINR(a.closing_dr_minor)}</td>
                                                    <td className="py-2 text-right font-mono">{fmtINR(a.closing_cr_minor)}</td>
                                                </tr>
                                            ))}
                                            {filteredTrialAccounts.length === 0 && (
                                                <ErpEmptyRow colSpan={4} message="No ledgers match your search." />
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    )}

                    {activeSection === 'pnl' && (
                        <PnlPanel
                            profitAndLoss={profitAndLoss}
                            comparativePnl={comparativePnl}
                            cashFlow={cashFlow}
                            cashFlowDirect={cashFlowDirect}
                            fundsFlow={fundsFlow}
                        />
                    )}
                    {activeSection === 'bs' && <BalanceSheetPanel balanceSheet={balanceSheet} />}
                    {activeSection === 'coa' && (
                        <CoaPanel companyId={company.id} financialYearId={activeFy.id} accounts={accounts} groups={groups} />
                    )}
                    {activeSection === 'audit' && (
                        <AuditPanel auditVerification={auditVerification} auditLogs={auditLogs} auditDiffs={auditDiffs} />
                    )}
                    {activeSection === 'parties' && (
                        <PartiesPanel companyId={company.id} fyStart={activeFy.start_date} parties={parties} />
                    )}
                    {activeSection === 'documents' && (
                        <DocumentsPanel
                            companyId={company.id}
                            branchId={activeBranch.id}
                            fyId={activeFy.id}
                            fyStart={activeFy.start_date}
                            documents={documents}
                            parties={parties}
                            accounts={accounts}
                            items={items}
                            assetCategories={assetCategories}
                            bankAccounts={bankAccounts}
                        />
                    )}
                    {activeSection === 'aging' && (
                        <AgingPanel
                            arAging={arAging}
                            apAging={apAging}
                            msmeCompliance={msmeCompliance}
                            salesmanSummary={salesmanSummary}
                        />
                    )}
                    {activeSection === 'inventory' && (
                        <InventoryPanel
                            companyId={company.id}
                            branchId={activeBranch.id}
                            fyStart={activeFy.start_date}
                            items={items}
                            units={units}
                            unitConversions={unitConversions}
                            godowns={godowns}
                            priceLists={priceLists}
                            stockSummary={stockSummary}
                            stockAgeing={stockAgeing}
                            reorderAlerts={reorderAlerts}
                            expiryAlerts={expiryAlerts}
                        />
                    )}
                    {activeSection === 'manufacturing' && (
                        <ProManufacturingPanel
                            companyId={company.id}
                            fyStart={activeFy.start_date}
                            items={items}
                            godowns={godowns}
                            parties={parties}
                            boms={boms}
                            jobWorkOrders={jobWorkOrders}
                            workCentres={workCentres}
                            mrpRuns={mrpRuns}
                        />
                    )}
                    {activeSection === 'distribution' && (
                        <DistributionPanel
                            companyId={company.id}
                            godowns={godowns}
                            items={items}
                            parties={parties}
                            warehouseBins={warehouseBins}
                            tradeSchemes={tradeSchemes}
                            salesRoutes={salesRoutes}
                            stockLots={stockLots}
                        />
                    )}
                    {activeSection === 'intelligence' && (
                        <IntelligencePanel
                            companyId={company.id}
                            aiOcrDocuments={aiOcrDocuments}
                            aiAnomalyAlerts={aiAnomalyAlerts}
                            cashForecast={cashForecast}
                            imsActions={imsActions}
                            imsRiskAlerts={imsRiskAlerts}
                            dpiSyncLogs={dpiSyncLogs}
                            aaConsents={aaConsents}
                            outboundMessages={outboundMessages}
                            bankAccounts={bankAccounts}
                            purchaseBills={purchaseBills}
                        />
                    )}
                    {activeSection === 'consolidation' && (
                        <ConsolidationPanel
                            companyId={company.id}
                            branchId={activeBranch.id}
                            fyId={activeFy.id}
                            accounts={accounts}
                            items={items}
                            allCompanies={allCompanies}
                            stockLots={stockLots}
                            companyGroups={companyGroups}
                            selectedGroupId={selectedGroupId}
                            consolidatedReport={consolidatedReport}
                            revenueSchedules={revenueSchedules}
                            landedCostVouchers={landedCostVouchers}
                            workCentres={workCentres}
                            mrpRuns={mrpRuns}
                        />
                    )}
                    {activeSection === 'tax' && (
                        <TaxPanel
                            companyId={company.id}
                            branchId={activeBranch.id}
                            fyId={activeFy.id}
                            fyStart={activeFy.start_date}
                            fyEnd={activeFy.end_date}
                            taxFilters={taxFilters}
                            gstr1={gstr1}
                            gstr3b={gstr3b}
                            gstr2bEntries={gstr2bEntries}
                            einvoices={einvoices}
                            ewayBills={ewayBills}
                            form26q={form26q}
                            clause44={clause44}
                            tdsSections={tdsSections}
                            tdsLowerCerts={tdsLowerCerts}
                            gstRateSlabs={gstRateSlabs}
                            compositionTax={compositionTax}
                            imsActions={imsActions}
                            imsRiskAlerts={imsRiskAlerts}
                            dpiSyncLogs={dpiSyncLogs}
                            parties={parties}
                            bankAccounts={bankAccounts}
                        />
                    )}
                    {activeSection === 'banking' && (
                        <ProBankingPanel
                            companyId={company.id}
                            branchId={activeBranch.id}
                            fyId={activeFy.id}
                            fyStart={activeFy.start_date}
                            accounts={accounts}
                            parties={parties}
                            bankAccounts={bankAccounts}
                            selectedBankAccountId={selectedBankAccountId}
                            bankMappers={bankMappers}
                            bankStatementLines={bankStatementLines}
                            recentLedgerEntries={recentLedgerEntries}
                            brsReport={brsReport}
                            chequeBooks={chequeBooks}
                            cheques={cheques}
                            upiRequests={upiRequests}
                            fxSummary={fxSummary}
                        />
                    )}
                    {(activeSection === 'assets' || activeSection === 'payroll') && (
                        <ProAssetsPayrollPanel
                            mode={activeSection}
                            companyId={company.id}
                            branchId={activeBranch.id}
                            fyId={activeFy.id}
                            fyStart={activeFy.start_date}
                            fyEnd={activeFy.end_date}
                            accounts={accounts}
                            branches={branches}
                            bankAccounts={bankAccounts}
                            documents={documents}
                            assetRegister={assetRegister}
                            itDepSchedule={itDepSchedule}
                            payrollSummary={payrollSummary}
                        />
                    )}
                    {activeSection === 'enterprise' && (
                        <ProEnterprisePanel
                            companyId={company.id}
                            branchId={activeBranch.id}
                            fyId={activeFy.id}
                            fyStart={activeFy.start_date}
                            branches={branches}
                            enterpriseSummary={enterpriseSummary}
                            documents={documents}
                        />
                    )}
                </section>

            {quickLedgerOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(
                                '/accounts',
                                { company_id: company.id, group_id: Number(newLedger.group_id || groups[0]?.id), code: newLedger.code, name: newLedger.name },
                                {
                                    preserveScroll: true,
                                    onSuccess: () => {
                                        setQuickLedgerOpen(false);
                                        setNewLedger((p) => ({ ...p, code: '', name: '' }));
                                    },
                                }
                            );
                        }}
                        className="w-full max-w-md rounded-2xl bg-white p-5 space-y-3 shadow-2xl"
                    >
                        <h3 className="text-sm font-bold text-slate-900">Quick Create Ledger (Alt+C)</h3>
                        <ErpField label="Account Group" required>
                            <select
                                value={newLedger.group_id || String(groups[0]?.id ?? '')}
                                onChange={(e) => setNewLedger((p) => ({ ...p, group_id: e.target.value }))}
                                className={selectCls}
                            >
                                {groups.map((g: any) => (
                                    <option key={g.id} value={g.id}>{g.name} ({g.root_type})</option>
                                ))}
                            </select>
                        </ErpField>
                        <ErpField label="Ledger Code" required>
                            <input required placeholder="e.g. EXP-099" value={newLedger.code} onChange={(e) => setNewLedger((p) => ({ ...p, code: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <ErpField label="Ledger Name" required>
                            <input required placeholder="e.g. Freight & Forwarding" value={newLedger.name} onChange={(e) => setNewLedger((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <div className="flex justify-end gap-2 pt-1">
                            <button type="button" onClick={() => setQuickLedgerOpen(false)} className={btnOutlineCls}>Cancel</button>
                            <button type="submit" className="rounded-lg bg-emerald-600 px-4 py-1.5 text-xs font-bold text-white hover:bg-emerald-700 cursor-pointer">Create Ledger</button>
                        </div>
                    </form>
                </div>
            )}
        </AppShell>
    );
}
