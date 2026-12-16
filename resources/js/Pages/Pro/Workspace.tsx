import React, { useState } from 'react';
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
    Truck,
    Users,
    Wallet,
} from 'lucide-react';
import AppShell from '../../Components/AppShell';
import { ConsolidationPanel, DistributionPanel, IntelligencePanel } from '../../Components/Pro/ProNextGenPanels';
import {
    AgingPanel,
    AssetsPayrollPanel,
    BankingPanel,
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

export default function ProWorkspace(props: Record<string, any>) {
    const {
        activeSection = 'overview',
        company,
        activeBranch,
        activeFy,
        accounts = [],
        groups = [],
        parties = [],
        documents = [],
        godowns = [],
        items = [],
        stockSummary,
        reorderAlerts = [],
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
        gstr1,
        gstr3b,
        einvoices = [],
        form26q,
        clause44,
        bankAccounts = [],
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
    const [narration, setNarration] = useState('');
    const [lines, setLines] = useState([
        { account_id: String(accounts[0]?.id ?? ''), entry_type: 'DR', amount: '' },
        { account_id: String(accounts[1]?.id ?? accounts[0]?.id ?? ''), entry_type: 'CR', amount: '' },
    ]);

    const [dpdpForm, setDpdpForm] = useState({ subject_type: 'PARTY', subject_id: '', reason: '' });

    const submitVoucher = (e: React.FormEvent) => {
        e.preventDefault();
        router.post('/vouchers', {
            company_id: company.id,
            branch_id: activeBranch.id,
            financial_year_id: activeFy.id,
            voucher_type: voucherType,
            voucher_date: voucherDate,
            narration,
            lines,
        });
    };

    const submitDpdp = (e: React.FormEvent) => {
        e.preventDefault();
        router.post('/enterprise/dpdp/pseudonymize', {
            company_id: company.id,
            subject_type: dpdpForm.subject_type,
            subject_id: Number(dpdpForm.subject_id),
            reason: dpdpForm.reason,
        });
    };

    return (
        <AppShell>
            <div className="grid gap-6 lg:grid-cols-12">
                <aside className="space-y-1 rounded-2xl border border-slate-200 bg-white p-3 lg:col-span-3">
                    <div className="px-2 pb-2 text-xs font-bold uppercase tracking-wider text-slate-400">
                        Pro / CA Modules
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
                                <h2 className="text-base font-bold text-slate-900">Double-Entry Voucher (F4–F9)</h2>
                                <div className="flex flex-wrap gap-1">
                                    {['CONTRA', 'PAYMENT', 'RECEIPT', 'JOURNAL', 'SALES', 'PURCHASE'].map((vt) => (
                                        <button
                                            key={vt}
                                            type="button"
                                            onClick={() => setVoucherType(vt)}
                                            className={`rounded-lg px-2.5 py-1 text-xs font-bold cursor-pointer ${
                                                voucherType === vt ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700'
                                            }`}
                                        >
                                            {vt}
                                        </button>
                                    ))}
                                </div>
                            </div>
                            <div className="grid gap-3 sm:grid-cols-3">
                                <input
                                    type="date"
                                    required
                                    value={voucherDate}
                                    onChange={(e) => setVoucherDate(e.target.value)}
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
                                <div key={i} className="grid gap-2 sm:grid-cols-12">
                                    <select
                                        value={line.account_id}
                                        onChange={(e) =>
                                            setLines((p) => p.map((r, idx) => (idx === i ? { ...r, account_id: e.target.value } : r)))
                                        }
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs sm:col-span-6"
                                    >
                                        {accounts.map((a: any) => (
                                            <option key={a.id} value={a.id}>
                                                {a.code} · {a.name}
                                            </option>
                                        ))}
                                    </select>
                                    <select
                                        value={line.entry_type}
                                        onChange={(e) =>
                                            setLines((p) => p.map((r, idx) => (idx === i ? { ...r, entry_type: e.target.value } : r)))
                                        }
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs sm:col-span-2"
                                    >
                                        <option value="DR">DR</option>
                                        <option value="CR">CR</option>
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
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs sm:col-span-4"
                                    />
                                </div>
                            ))}
                            <button type="submit" className="rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-bold text-white cursor-pointer">
                                Post Immutable Voucher
                            </button>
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
                    {activeSection === 'coa' && <CoaPanel accounts={accounts} groups={groups} />}
                    {activeSection === 'audit' && (
                        <AuditPanel auditVerification={auditVerification} auditLogs={auditLogs} auditDiffs={auditDiffs} />
                    )}
                    {activeSection === 'parties' && <PartiesPanel parties={parties} />}
                    {activeSection === 'documents' && <DocumentsPanel companyId={company.id} documents={documents} />}
                    {activeSection === 'aging' && (
                        <AgingPanel arAging={arAging} apAging={apAging} msmeCompliance={msmeCompliance} />
                    )}
                    {activeSection === 'inventory' && (
                        <InventoryPanel items={items} stockSummary={stockSummary} reorderAlerts={reorderAlerts} />
                    )}
                    {activeSection === 'distribution' && (
                        <DistributionPanel
                            godowns={godowns}
                            items={items}
                            warehouseBins={warehouseBins}
                            tradeSchemes={tradeSchemes}
                            salesRoutes={salesRoutes}
                        />
                    )}
                    {activeSection === 'intelligence' && (
                        <IntelligencePanel
                            aiOcrDocuments={aiOcrDocuments}
                            aiAnomalyAlerts={aiAnomalyAlerts}
                            cashForecast={cashForecast}
                            imsActions={imsActions}
                            aaConsents={aaConsents}
                            outboundMessages={outboundMessages}
                        />
                    )}
                    {activeSection === 'consolidation' && (
                        <ConsolidationPanel
                            accounts={accounts}
                            items={items}
                            companyGroups={companyGroups}
                            consolidatedReport={consolidatedReport}
                            revenueSchedules={revenueSchedules}
                            landedCostVouchers={landedCostVouchers}
                            mrpRuns={mrpRuns}
                        />
                    )}
                    {activeSection === 'tax' && (
                        <TaxPanel gstr1={gstr1} gstr3b={gstr3b} einvoices={einvoices} form26q={form26q} clause44={clause44} />
                    )}
                    {activeSection === 'banking' && (
                        <BankingPanel
                            companyId={company.id}
                            bankAccounts={bankAccounts}
                            brsReport={brsReport}
                            cheques={cheques}
                            upiRequests={upiRequests}
                            fxSummary={fxSummary}
                        />
                    )}
                    {(activeSection === 'assets' || activeSection === 'payroll') && (
                        <AssetsPayrollPanel
                            mode={activeSection}
                            assetRegister={assetRegister}
                            itDepSchedule={itDepSchedule}
                            payrollSummary={payrollSummary}
                        />
                    )}

                    {activeSection === 'enterprise' && (
                        <div className="space-y-4">
                            <div className="rounded-2xl border border-slate-200 bg-white p-5">
                                <h2 className="text-base font-bold text-slate-900">
                                    DPDP Act PII Pseudonymization (Preserves 8-Year Ledger & Hash Chain)
                                </h2>
                                <form onSubmit={submitDpdp} className="mt-3 grid gap-2 sm:grid-cols-4">
                                    <select
                                        value={dpdpForm.subject_type}
                                        onChange={(e) => setDpdpForm((p) => ({ ...p, subject_type: e.target.value }))}
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                                    >
                                        <option value="PARTY">Party</option>
                                        <option value="EMPLOYEE">Employee</option>
                                        <option value="USER">User</option>
                                    </select>
                                    <input
                                        type="number"
                                        required
                                        placeholder="Subject ID"
                                        value={dpdpForm.subject_id}
                                        onChange={(e) => setDpdpForm((p) => ({ ...p, subject_id: e.target.value }))}
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                                    />
                                    <input
                                        required
                                        placeholder="Erasure Request Reason"
                                        value={dpdpForm.reason}
                                        onChange={(e) => setDpdpForm((p) => ({ ...p, reason: e.target.value }))}
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                                    />
                                    <button type="submit" className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-bold text-white cursor-pointer">
                                        Pseudonymize PII
                                    </button>
                                </form>
                                <div className="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
                                    <span>
                                        Backups: {enterpriseSummary?.backups?.length ?? 0} · Roles: {enterpriseSummary?.roles?.length ?? 0} · DPDP Requests: {enterpriseSummary?.dpdp_requests?.length ?? 0}
                                    </span>
                                    <button
                                        type="button"
                                        onClick={() => router.post('/enterprise/backups', { company_id: company.id })}
                                        className="rounded-lg bg-emerald-600 px-3 py-1.5 font-bold text-white cursor-pointer"
                                    >
                                        Create Encrypted Backup
                                    </button>
                                </div>
                            </div>
                        </div>
                    )}
                </section>
            </div>
        </AppShell>
    );
}
