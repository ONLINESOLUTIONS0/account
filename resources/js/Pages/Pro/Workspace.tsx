import React, { useEffect, useMemo, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import {
    Activity,
    BookOpen,
    Boxes,
    Building2,
    Clock,
    FileSpreadsheet,
    FileText,
    Landmark,
    Layers,
    Lock,
    Network,
    Package,
    Plus,
    Receipt,
    RotateCcw,
    Scale,
    ShieldCheck,
    Sparkles,
    Trash2,
    Truck,
    Users,
    Wallet,
} from 'lucide-react';
import AppShell from '../../Components/AppShell';
import { ProAssetsPayrollPanel } from '../../Components/Pro/ProAssetsPayrollPanel';
import { ProBankingPanel } from '../../Components/Pro/ProBankingPanel';
import { ProEnterprisePanel } from '../../Components/Pro/ProEnterprisePanel';
import { ConsolidationPanel, DistributionPanel, IntelligencePanel } from '../../Components/Pro/ProNextGenPanels';
import {
    AgingPanel,
    DocumentsPanel,
    InventoryPanel,
    PartiesPanel,
    TaxPanel,
} from '../../Components/Pro/ProOpsPanels';
import { AuditPanel, BalanceSheetPanel, CoaPanel, PnlPanel } from '../../Components/Pro/ProReportsPanels';
import { fmtINR } from '../../lib/format';

const SECTIONS = [
    { key: 'overview', label: 'Overview', icon: Activity },
    { key: 'voucher', label: 'Voucher Entry (F4–F9)', icon: Plus },
    { key: 'daybook', label: 'Day Book', icon: BookOpen },
    { key: 'parties', label: 'Parties & Credit', icon: Users },
    { key: 'documents', label: 'Invoices & Pipelines', icon: FileText },
    { key: 'aging', label: 'Aging & MSME 43B(h)', icon: Clock },
    { key: 'inventory', label: 'Inventory & Godowns', icon: Package },
    { key: 'distribution', label: 'Distribution & Schemes', icon: Truck },
    { key: 'intelligence', label: 'AI Intelligence & IMS', icon: Sparkles },
    { key: 'consolidation', label: 'Consolidation & ERP', icon: Network },
    { key: 'tax', label: 'GST, e-Invoice & TDS', icon: Receipt },
    { key: 'banking', label: 'Banking, BRS & FX', icon: Landmark },
    { key: 'assets', label: 'Fixed Assets & Dep', icon: Boxes },
    { key: 'payroll', label: 'Payroll & Statutory', icon: Wallet },
    { key: 'trial', label: 'Trial Balance', icon: Scale },
    { key: 'pnl', label: 'Profit & Loss', icon: FileSpreadsheet },
    { key: 'bs', label: 'Balance Sheet', icon: Layers },
    { key: 'coa', label: 'Chart of Accounts', icon: Building2 },
    { key: 'audit', label: 'MCA Audit Log', icon: ShieldCheck },
    { key: 'enterprise', label: 'RBAC, DPDP & Backups', icon: Lock },
] as const;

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
        parties = [],
        documents = [],
        units = [],
        godowns = [],
        items = [],
        stockLots = [],
        stockSummary,
        stockAgeing,
        reorderAlerts = [],
        expiryAlerts = [],
        warehouseBins = [],
        tradeSchemes = [],
        salesRoutes = [],
        aiOcrDocuments = [],
        aiAnomalyAlerts = [],
        cashForecast,
        imsActions = [],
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
        balanceSheet,
        ratios,
        dayBook = [],
        arAging,
        apAging,
        msmeCompliance,
        taxFilters,
        gstr1,
        gstr3b,
        gstr2bEntries = [],
        einvoices = [],
        ewayBills = [],
        form26q,
        clause44,
        tdsSections = [],
        bankAccounts = [],
        selectedBankAccountId,
        bankMappers = [],
        bankStatementLines = [],
        recentLedgerEntries = [],
        brsReport,
        cheques = [],
        upiRequests = [],
        fxSummary,
        assetRegister,
        itDepSchedule,
        payrollSummary,
        auditVerification,
        auditLogs = [],
        auditDiffs = [],
        enterpriseSummary,
    } = props;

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

    // TallyPrime F4-F9, Alt+C, and Ctrl+A shortcuts in Pro Workspace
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

    return (
        <AppShell>
            <div className="grid gap-6 lg:grid-cols-12">
                <aside className="space-y-1 rounded-2xl border border-slate-200 bg-white p-3 lg:col-span-3">
                    <div className="flex items-center justify-between px-2 pb-2 text-xs font-bold uppercase tracking-wider text-slate-400">
                        <span>Pro / CA Modules</span>
                        <button
                            type="button"
                            onClick={() => setQuickLedgerOpen(true)}
                            className="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600 hover:bg-slate-200 cursor-pointer"
                            title="Alt+C Quick Create Ledger"
                        >
                            Alt+C Ledger
                        </button>
                    </div>
                    {SECTIONS.map((s) => {
                        const Icon = s.icon;
                        const active = activeSection === s.key;
                        return (
                            <Link
                                key={s.key}
                                href={`/pro/${s.key}`}
                                className={`flex items-center gap-2 rounded-xl px-3 py-2 text-xs font-semibold transition ${
                                    active ? 'bg-slate-900 text-white' : 'text-slate-700 hover:bg-slate-100'
                                }`}
                            >
                                <Icon className="h-4 w-4" />
                                <span>{s.label}</span>
                            </Link>
                        );
                    })}
                </aside>

                <section className="space-y-5 lg:col-span-9">
                    {activeSection === 'overview' && (
                        <div className="space-y-4">
                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                <div className="rounded-2xl border border-slate-200 bg-white p-4">
                                    <div className="text-xs text-slate-500">Net Profit</div>
                                    <div className="mt-1 text-xl font-extrabold text-emerald-700">
                                        {fmtINR(profitAndLoss?.net_profit_minor ?? 0)}
                                    </div>
                                </div>
                                <div className="rounded-2xl border border-slate-200 bg-white p-4">
                                    <div className="text-xs text-slate-500">Balance Sheet Total</div>
                                    <div className="mt-1 text-xl font-extrabold text-slate-900">
                                        {fmtINR(balanceSheet?.total_assets_minor ?? 0)}
                                    </div>
                                </div>
                                <div className="rounded-2xl border border-slate-200 bg-white p-4">
                                    <div className="text-xs text-slate-500">Stock Valuation</div>
                                    <div className="mt-1 text-xl font-extrabold text-indigo-700">
                                        {fmtINR(stockSummary?.total_valuation_minor ?? 0)}
                                    </div>
                                </div>
                                <div className="rounded-2xl border border-slate-200 bg-white p-4">
                                    <div className="text-xs text-slate-500">MCA Audit Chain</div>
                                    <div className="mt-1 text-sm font-extrabold text-emerald-700">
                                        {auditVerification?.valid ? `VALID (${auditVerification.count})` : 'CHECK'}
                                    </div>
                                </div>
                            </div>
                            <div className="rounded-2xl border border-slate-200 bg-white p-5">
                                <h2 className="text-sm font-bold text-slate-900">Financial Ratios & Health</h2>
                                <div className="mt-3 grid gap-3 sm:grid-cols-4 text-xs">
                                    <div>Working Capital: <strong>{fmtINR(ratios?.working_capital_minor ?? 0)}</strong></div>
                                    <div>Current Ratio: <strong>{ratios?.current_ratio ?? '—'}</strong></div>
                                    <div>Gross Margin: <strong>{ratios?.gross_profit_margin_pct ?? '—'}%</strong></div>
                                    <div>Net Margin: <strong>{ratios?.net_profit_margin_pct ?? '—'}%</strong></div>
                                </div>
                            </div>
                        </div>
                    )}

                    {activeSection === 'voucher' && (
                        <form onSubmit={submitVoucher} className="space-y-4 rounded-2xl border border-slate-200 bg-white p-6">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h2 className="text-base font-bold text-slate-900">Double-Entry Voucher (F4–F9)</h2>
                                    <p className="text-[11px] text-slate-500">
                                        F4 Contra · F5 Payment · F6 Receipt · F7 Journal · F8 Sales · F9 Purchase · Alt+C New Ledger · Ctrl+A Post
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-1">
                                    {VOUCHER_TYPES.map((vt) => (
                                        <button
                                            key={vt}
                                            type="button"
                                            onClick={() => setVoucherType(vt)}
                                            className={`rounded-lg px-2 py-1 text-[11px] font-bold cursor-pointer ${
                                                voucherType === vt ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700'
                                            }`}
                                        >
                                            {vt}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            <div className="grid gap-3 sm:grid-cols-4">
                                <input
                                    type="date"
                                    required
                                    value={voucherDate}
                                    onChange={(e) => setVoucherDate(e.target.value)}
                                    className="rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                                <input
                                    placeholder="Ref / Bill No (Optional)"
                                    value={referenceNo}
                                    onChange={(e) => setReferenceNo(e.target.value)}
                                    className="rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                                <input
                                    placeholder="Narration"
                                    value={narration}
                                    onChange={(e) => setNarration(e.target.value)}
                                    className="rounded-xl border border-slate-300 px-3 py-2 text-sm sm:col-span-2"
                                />
                            </div>

                            {lines.map((line, i) => (
                                <div key={i} className="grid gap-2 sm:grid-cols-12 items-center">
                                    <select
                                        value={line.entry_type}
                                        onChange={(e) =>
                                            setLines((p) => p.map((r, idx) => (idx === i ? { ...r, entry_type: e.target.value } : r)))
                                        }
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs font-bold sm:col-span-1"
                                    >
                                        <option value="DR">DR</option>
                                        <option value="CR">CR</option>
                                    </select>
                                    <select
                                        value={line.account_id}
                                        onChange={(e) =>
                                            setLines((p) => p.map((r, idx) => (idx === i ? { ...r, account_id: e.target.value } : r)))
                                        }
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs sm:col-span-5"
                                    >
                                        {accounts.map((a: any) => (
                                            <option key={a.id} value={a.id}>
                                                {a.code} · {a.name}
                                            </option>
                                        ))}
                                    </select>
                                    <select
                                        value={line.cost_centre_id}
                                        onChange={(e) =>
                                            setLines((p) => p.map((r, idx) => (idx === i ? { ...r, cost_centre_id: e.target.value } : r)))
                                        }
                                        className="rounded-lg border border-slate-300 px-2 py-2 text-xs sm:col-span-2"
                                    >
                                        <option value="">No Cost Ctr</option>
                                        {costCentres.map((cc: any) => (
                                            <option key={cc.id} value={cc.id}>
                                                {cc.code} · {cc.name}
                                            </option>
                                        ))}
                                    </select>
                                    <input
                                        type="number"
                                        step="0.01"
                                        required
                                        placeholder="Amount ₹"
                                        value={line.amount}
                                        onChange={(e) =>
                                            setLines((p) => p.map((r, idx) => (idx === i ? { ...r, amount: e.target.value } : r)))
                                        }
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-right font-mono text-xs sm:col-span-3"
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

                            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-3">
                                <button
                                    type="button"
                                    onClick={() =>
                                        setLines((p) => [
                                            ...p,
                                            { account_id: String(accounts[0]?.id ?? ''), entry_type: 'CR', amount: '', cost_centre_id: '' },
                                        ])
                                    }
                                    className="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-200 cursor-pointer"
                                >
                                    + Add Line
                                </button>
                                <div className="flex flex-wrap items-center gap-4 font-mono text-xs">
                                    <span>Dr: <strong>{fmtINR(totals.dr)}</strong></span>
                                    <span>Cr: <strong>{fmtINR(totals.cr)}</strong></span>
                                    <span className={totals.dr > 0 && totals.diff === 0 ? 'font-bold text-emerald-700' : 'font-bold text-amber-700'}>
                                        Diff: {fmtINR(totals.diff)}
                                    </span>
                                    <button
                                        type="submit"
                                        disabled={totals.dr <= 0 || totals.diff !== 0}
                                        className="rounded-xl bg-emerald-600 px-5 py-2.5 font-sans text-sm font-bold text-white hover:bg-emerald-700 disabled:opacity-40 cursor-pointer"
                                    >
                                        Post Voucher (Ctrl+A)
                                    </button>
                                </div>
                            </div>
                        </form>
                    )}

                    {activeSection === 'daybook' && (
                        <div className="rounded-2xl border border-slate-200 bg-white p-5">
                            <h2 className="mb-3 text-base font-bold">Day Book ({dayBook.length})</h2>
                            <div className="divide-y divide-slate-100 text-xs">
                                {dayBook.map((v: any) => (
                                    <div key={v.id} className="flex items-center justify-between py-2.5">
                                        <div>
                                            <span className="font-mono font-bold">{v.voucher_no}</span> · {v.voucher_date} · {v.voucher_type}
                                            <div className="text-slate-500">{v.narration}</div>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <span className="font-bold">{fmtINR(v.total_dr_minor)}</span>
                                            {v.status === 'POSTED' && (
                                                <button
                                                    type="button"
                                                    onClick={() => router.post(`/vouchers/${v.id}/reverse`, { company_id: company.id })}
                                                    className="inline-flex items-center gap-1 rounded border border-slate-300 px-2 py-1 cursor-pointer"
                                                >
                                                    <RotateCcw className="h-3 w-3" /> Reverse
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    {activeSection === 'trial' && trialBalance && (
                        <div className="rounded-2xl border border-slate-200 bg-white p-5">
                            <h2 className="mb-3 text-base font-bold">
                                Trial Balance · {trialBalance.is_balanced ? 'Balanced' : 'Unbalanced'}
                            </h2>
                            <table className="w-full text-left text-xs">
                                <thead className="border-b text-slate-500">
                                    <tr>
                                        <th className="py-2">Ledger</th>
                                        <th className="text-right">Closing Dr</th>
                                        <th className="text-right">Closing Cr</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {trialBalance.accounts.map((a: any) => (
                                        <tr key={a.account_id}>
                                            <td className="py-1.5">{a.code} · {a.name}</td>
                                            <td className="text-right font-mono">{fmtINR(a.closing_dr_minor)}</td>
                                            <td className="text-right font-mono">{fmtINR(a.closing_cr_minor)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}

                    {activeSection === 'pnl' && <PnlPanel profitAndLoss={profitAndLoss} />}
                    {activeSection === 'bs' && <BalanceSheetPanel balanceSheet={balanceSheet} />}
                    {activeSection === 'coa' && (
                        <CoaPanel companyId={company.id} financialYearId={activeFy.id} accounts={accounts} groups={groups} />
                    )}
                    {activeSection === 'audit' && (
                        <AuditPanel auditVerification={auditVerification} auditLogs={auditLogs} auditDiffs={auditDiffs} />
                    )}
                    {activeSection === 'parties' && <PartiesPanel companyId={company.id} parties={parties} />}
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
                        />
                    )}
                    {activeSection === 'aging' && (
                        <AgingPanel arAging={arAging} apAging={apAging} msmeCompliance={msmeCompliance} />
                    )}
                    {activeSection === 'inventory' && (
                        <InventoryPanel
                            companyId={company.id}
                            branchId={activeBranch.id}
                            fyStart={activeFy.start_date}
                            items={items}
                            units={units}
                            godowns={godowns}
                            stockSummary={stockSummary}
                            stockAgeing={stockAgeing}
                            reorderAlerts={reorderAlerts}
                            expiryAlerts={expiryAlerts}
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
                            enterpriseSummary={enterpriseSummary}
                            documents={documents}
                        />
                    )}
                </section>
            </div>

            {/* Tally Alt+C Quick Create Ledger Modal */}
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
                        <select
                            value={newLedger.group_id || String(groups[0]?.id ?? '')}
                            onChange={(e) => setNewLedger((p) => ({ ...p, group_id: e.target.value }))}
                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                        >
                            {groups.map((g: any) => (
                                <option key={g.id} value={g.id}>
                                    {g.name} ({g.root_type})
                                </option>
                            ))}
                        </select>
                        <input
                            required
                            placeholder="Ledger Code (e.g. EXP-099)"
                            value={newLedger.code}
                            onChange={(e) => setNewLedger((p) => ({ ...p, code: e.target.value }))}
                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                        />
                        <input
                            required
                            placeholder="Ledger Name"
                            value={newLedger.name}
                            onChange={(e) => setNewLedger((p) => ({ ...p, name: e.target.value }))}
                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                        />
                        <div className="flex justify-end gap-2">
                            <button type="button" onClick={() => setQuickLedgerOpen(false)} className="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-semibold cursor-pointer">
                                Cancel
                            </button>
                            <button type="submit" className="rounded-lg bg-emerald-600 px-4 py-1.5 text-xs font-bold text-white cursor-pointer">
                                Create Ledger
                            </button>
                        </div>
                    </form>
                </div>
            )}
        </AppShell>
    );
}
