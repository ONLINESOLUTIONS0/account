import React, { useEffect, useMemo, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import {
    Activity,
    ArrowUpRight,
    BookOpen,
    Boxes,
    Building2,
    ChevronDown,
    ChevronRight,
    Clock,
    Factory,
    FileSpreadsheet,
    FileText,
    Landmark,
    Layers,
    Lock,
    Network,
    Package,
    PieChart,
    Plus,
    Receipt,
    Repeat,
    RotateCcw,
    Scale,
    Settings,
    ShieldCheck,
    Sparkles,
    Trash2,
    Truck,
    Users,
    Wallet,
} from 'lucide-react';
import AppShell from '../../Components/AppShell';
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

const SIDEBAR_GROUPS = [
    {
        id: 'books',
        label: 'Core Books & Vouchers',
        items: [
            { key: 'overview', label: 'Overview', icon: Activity },
            { key: 'voucher', label: 'Voucher Entry (F4–F9)', icon: Plus },
            { key: 'daybook', label: 'Day Book', icon: BookOpen },
            { key: 'recurring', label: 'Recurring Schedules', icon: Repeat },
        ],
    },
    {
        id: 'sales',
        label: 'Parties, Billing & Receivables',
        items: [
            { key: 'parties', label: 'Parties & Credit', icon: Users },
            { key: 'documents', label: 'Invoices & Pipelines', icon: FileText },
            { key: 'aging', label: 'Aging & MSME 43B(h)', icon: Clock },
        ],
    },
    {
        id: 'inventory_mfg',
        label: 'Inventory, Mfg & Distribution',
        items: [
            { key: 'inventory', label: 'Inventory & Godowns', icon: Package },
            { key: 'manufacturing', label: 'Manufacturing & Job Work', icon: Factory },
            { key: 'distribution', label: 'Distribution & Schemes', icon: Truck },
        ],
    },
    {
        id: 'treasury_tax',
        label: 'Treasury, Tax & People',
        items: [
            { key: 'banking', label: 'Banking, BRS & FX', icon: Landmark },
            { key: 'tax', label: 'GST, e-Invoice & TDS', icon: Receipt },
            { key: 'assets', label: 'Fixed Assets & Dep', icon: Boxes },
            { key: 'payroll', label: 'Payroll & Statutory', icon: Wallet },
        ],
    },
    {
        id: 'reports_ctrl',
        label: 'Statements, Budgets & Controls',
        items: [
            { key: 'trial', label: 'Trial Balance', icon: Scale },
            { key: 'pnl', label: 'P&L, Cash & Funds Flow', icon: FileSpreadsheet },
            { key: 'bs', label: 'Balance Sheet', icon: Layers },
            { key: 'coa', label: 'Chart of Accounts', icon: Building2 },
            { key: 'budgets', label: 'Budgets & Cost Centres', icon: PieChart },
            { key: 'intelligence', label: 'AI Intelligence & IMS', icon: Sparkles },
            { key: 'consolidation', label: 'Consolidation & ERP', icon: Network },
            { key: 'audit', label: 'MCA Audit Log', icon: ShieldCheck },
            { key: 'enterprise', label: 'Branches, RBAC & Backups', icon: Lock },
        ],
    },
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
    } = props;

    const [openGroupIds, setOpenGroupIds] = useState<string[]>(() => {
        const activeGroup = SIDEBAR_GROUPS.find((g) => g.items.some((it) => it.key === activeSection));
        return activeGroup ? [activeGroup.id, 'books'] : ['books', 'sales'];
    });
    const [dayBookFilter, setDayBookFilter] = useState<string>('ALL');
    const [dayBookSearch, setDayBookSearch] = useState('');
    const [trialSearch, setTrialSearch] = useState('');

    const toggleGroup = (id: string) =>
        setOpenGroupIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));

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
        <AppShell>
            <div className="grid gap-6 lg:grid-cols-12">
                <aside className="h-fit space-y-2 rounded-xl border border-slate-200/90 bg-white p-3 shadow-xs lg:sticky lg:top-18 lg:col-span-3 lg:max-h-[calc(100vh-5.5rem)] lg:overflow-y-auto">
                    <div className="flex items-center justify-between px-2 pb-1.5">
                        <div>
                            <div className="text-[11px] font-bold uppercase tracking-wider text-slate-400">ERP Navigator</div>
                            <div className="truncate text-xs font-semibold text-slate-800">{company?.name}</div>
                        </div>
                        <button
                            type="button"
                            onClick={() => setQuickLedgerOpen(true)}
                            className="rounded-lg bg-slate-100 px-2 py-1 text-[10px] font-semibold text-slate-700 hover:bg-slate-200 cursor-pointer"
                            title="Alt+C Quick Create Ledger"
                        >
                            Alt+C Ledger
                        </button>
                    </div>

                    {SIDEBAR_GROUPS.map((grp) => {
                        const isOpen = openGroupIds.includes(grp.id) || grp.items.some((it) => it.key === activeSection);
                        return (
                            <div key={grp.id} className="space-y-0.5 border-t border-slate-100 pt-2">
                                <button
                                    type="button"
                                    onClick={() => toggleGroup(grp.id)}
                                    className="flex w-full items-center justify-between rounded-lg px-2 py-1 text-[11px] font-bold uppercase tracking-wide text-slate-500 hover:bg-slate-50 cursor-pointer"
                                >
                                    <span>{grp.label}</span>
                                    {isOpen ? <ChevronDown className="h-3.5 w-3.5" /> : <ChevronRight className="h-3.5 w-3.5" />}
                                </button>
                                {isOpen && (
                                    <div className="space-y-0.5">
                                        {grp.items.map((s) => {
                                            const Icon = s.icon;
                                            const active = activeSection === s.key;
                                            return (
                                                <Link
                                                    key={s.key}
                                                    href={`/pro/${s.key}`}
                                                    className={`flex items-center gap-2.5 rounded-lg px-3 py-2 text-xs font-semibold transition ${
                                                        active
                                                            ? 'bg-slate-900 text-white shadow-xs'
                                                            : 'text-slate-700 hover:bg-slate-100'
                                                    }`}
                                                >
                                                    <Icon className="h-4 w-4 shrink-0" />
                                                    <span>{s.label}</span>
                                                </Link>
                                            );
                                        })}
                                    </div>
                                )}
                            </div>
                        );
                    })}

                    <div className="border-t border-slate-200 pt-2.5">
                        <button
                            type="button"
                            onClick={() => window.dispatchEvent(new CustomEvent('lc:open-settings'))}
                            className="flex w-full items-center justify-between rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-100 cursor-pointer"
                        >
                            <span className="flex items-center gap-2">
                                <Settings className="h-3.5 w-3.5 text-slate-500" />
                                <span>Company, FY & Settings</span>
                            </span>
                            <ChevronRight className="h-3.5 w-3.5 text-slate-400" />
                        </button>
                    </div>
                </aside>

                <section className="space-y-5 lg:col-span-9">
                    {activeSection === 'overview' && (
                        <div className="space-y-5">
                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200/90 bg-white px-5 py-4 shadow-xs">
                                <div>
                                    <div className="text-[11px] font-semibold uppercase tracking-wider text-indigo-600">
                                        {activeBranch?.name ?? 'Main Branch'} · FY {activeFy?.code ?? ''}
                                    </div>
                                    <h1 className="text-lg font-extrabold text-slate-900">{company?.name} — ERP Cockpit</h1>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <Link
                                        href="/pro/voucher"
                                        className="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-3.5 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                    >
                                        <Plus className="h-3.5 w-3.5" /> New Voucher
                                    </Link>
                                    <Link href="/pro/documents" className={btnOutlineCls}>
                                        <FileText className="h-3.5 w-3.5" /> Create Invoice / Bill
                                    </Link>
                                    <Link href="/pro/banking" className={btnOutlineCls}>
                                        <Landmark className="h-3.5 w-3.5" /> Banking & BRS
                                    </Link>
                                    <Link href="/pro/trial" className={btnOutlineCls}>
                                        <Scale className="h-3.5 w-3.5" /> Trial Balance
                                    </Link>
                                </div>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                <div className={cardCls}>
                                    <div className="text-xs font-medium text-slate-500">Net Profit (P&amp;L)</div>
                                    <div className="mt-1.5 text-xl font-extrabold text-emerald-700">
                                        {fmtINR(profitAndLoss?.net_profit_minor ?? 0)}
                                    </div>
                                    <Link href="/pro/pnl" className="mt-2 inline-flex items-center gap-1 text-[11px] font-semibold text-slate-500 hover:text-indigo-600">
                                        View P&amp;L Statement <ArrowUpRight className="h-3 w-3" />
                                    </Link>
                                </div>
                                <div className={cardCls}>
                                    <div className="text-xs font-medium text-slate-500">Balance Sheet Assets</div>
                                    <div className="mt-1.5 text-xl font-extrabold text-slate-900">
                                        {fmtINR(balanceSheet?.total_assets_minor ?? 0)}
                                    </div>
                                    <Link href="/pro/bs" className="mt-2 inline-flex items-center gap-1 text-[11px] font-semibold text-slate-500 hover:text-indigo-600">
                                        Open Balance Sheet <ArrowUpRight className="h-3 w-3" />
                                    </Link>
                                </div>
                                <div className={cardCls}>
                                    <div className="flex items-center justify-between text-xs font-medium text-slate-500">
                                        <span>Stock Valuation</span>
                                        {Number(stockSummary?.low_stock_count ?? 0) > 0 && (
                                            <ErpBadge tone="amber">{stockSummary.low_stock_count} Low</ErpBadge>
                                        )}
                                    </div>
                                    <div className="mt-1.5 text-xl font-extrabold text-indigo-700">
                                        {fmtINR(stockSummary?.total_valuation_minor ?? 0)}
                                    </div>
                                    <Link href="/pro/inventory" className="mt-2 inline-flex items-center gap-1 text-[11px] font-semibold text-slate-500 hover:text-indigo-600">
                                        Open Inventory <ArrowUpRight className="h-3 w-3" />
                                    </Link>
                                </div>
                                <div className={cardCls}>
                                    <div className="text-xs font-medium text-slate-500">MCA Audit Chain</div>
                                    <div className="mt-2">
                                        <ErpBadge tone={auditVerification?.valid ? 'emerald' : 'rose'}>
                                            {auditVerification?.valid ? `VALID CHAIN (${auditVerification.count})` : 'NEEDS CHECK'}
                                        </ErpBadge>
                                    </div>
                                    <Link href="/pro/audit" className="mt-2.5 inline-flex items-center gap-1 text-[11px] font-semibold text-slate-500 hover:text-indigo-600">
                                        Inspect Audit Log <ArrowUpRight className="h-3 w-3" />
                                    </Link>
                                </div>
                            </div>

                            <div className="grid gap-5 lg:grid-cols-2">
                                <div className={cardCls}>
                                    <div className="flex items-center justify-between">
                                        <h2 className="text-sm font-bold text-slate-900">Financial Health &amp; Ratios</h2>
                                        <Link href="/pro/aging" className="text-xs font-semibold text-indigo-600 hover:underline">
                                            Aging &amp; 43B(h) &rarr;
                                        </Link>
                                    </div>
                                    <div className="mt-4 grid grid-cols-2 gap-3 text-xs">
                                        <div className="rounded-lg bg-slate-50 p-3">
                                            <div className="text-slate-500">Working Capital</div>
                                            <div className="mt-1 font-mono text-sm font-bold text-slate-900">
                                                {fmtINR(ratios?.working_capital_minor ?? 0)}
                                            </div>
                                        </div>
                                        <div className="rounded-lg bg-slate-50 p-3">
                                            <div className="text-slate-500">Current Ratio</div>
                                            <div className="mt-1 font-mono text-sm font-bold text-slate-900">
                                                {ratios?.current_ratio ?? '—'}
                                            </div>
                                        </div>
                                        <div className="rounded-lg bg-slate-50 p-3">
                                            <div className="text-slate-500">Gross Margin</div>
                                            <div className="mt-1 font-mono text-sm font-bold text-slate-900">
                                                {ratios?.gross_profit_margin_pct ?? '—'}%
                                            </div>
                                        </div>
                                        <div className="rounded-lg bg-slate-50 p-3">
                                            <div className="text-slate-500">Net Margin</div>
                                            <div className="mt-1 font-mono text-sm font-bold text-slate-900">
                                                {ratios?.net_profit_margin_pct ?? '—'}%
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div className={cardCls}>
                                    <div className="flex items-center justify-between">
                                        <h2 className="text-sm font-bold text-slate-900">Recent Vouchers ({dayBook.length})</h2>
                                        <Link href="/pro/daybook" className="text-xs font-semibold text-indigo-600 hover:underline">
                                            Full Day Book &rarr;
                                        </Link>
                                    </div>
                                    <div className="mt-3 divide-y divide-slate-100 text-xs">
                                        {dayBook.slice(0, 5).map((v: any) => (
                                            <div key={v.id} className="flex items-center justify-between gap-2 py-2">
                                                <div className="min-w-0">
                                                    <div className="flex items-center gap-1.5">
                                                        <span className="font-mono font-bold text-slate-900">{v.voucher_no}</span>
                                                        <ErpBadge tone={v.status === 'POSTED' ? 'emerald' : 'amber'}>{v.voucher_type}</ErpBadge>
                                                    </div>
                                                    <div className="truncate text-[11px] text-slate-500">{v.narration || v.voucher_date}</div>
                                                </div>
                                                <div className="shrink-0 font-mono font-semibold text-slate-800">
                                                    {fmtINR(v.total_dr_minor)}
                                                </div>
                                            </div>
                                        ))}
                                        {dayBook.length === 0 && (
                                            <div className="py-6 text-center text-slate-400">No vouchers posted yet in this period.</div>
                                        )}
                                    </div>
                                </div>
                            </div>

                            <div className="rounded-xl border border-slate-200/90 bg-white p-4 shadow-xs">
                                <div className="text-xs font-bold uppercase tracking-wider text-slate-400">Quick Module Directory</div>
                                <div className="mt-3 grid gap-2 sm:grid-cols-3 lg:grid-cols-6 text-xs">
                                    {[
                                        { href: '/pro/parties', label: 'Parties & Credit', sub: `${parties.length} masters` },
                                        { href: '/pro/inventory', label: 'Stock & Items', sub: `${items.length} SKUs` },
                                        { href: '/pro/manufacturing', label: 'BOM & Job Work', sub: 'Production & MRP' },
                                        { href: '/pro/tax', label: 'GST & TDS', sub: 'Returns & GSTR-2B' },
                                        { href: '/pro/payroll', label: 'Payroll & HR', sub: 'Runs & Statutory' },
                                        { href: '/pro/enterprise', label: 'Enterprise Controls', sub: `${enterpriseSummary?.pending_approvals ?? 0} pending` },
                                    ].map((q) => (
                                        <Link
                                            key={q.href}
                                            href={q.href}
                                            className="rounded-lg border border-slate-200 bg-slate-50/70 p-2.5 transition hover:border-indigo-300 hover:bg-indigo-50/40"
                                        >
                                            <div className="font-semibold text-slate-900">{q.label}</div>
                                            <div className="text-[11px] text-slate-500">{q.sub}</div>
                                        </Link>
                                    ))}
                                </div>
                            </div>
                        </div>
                    )}

                    {activeSection === 'voucher' && (
                        <form onSubmit={submitVoucher} className={`${cardCls} space-y-5`}>
                            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                                <div>
                                    <h2 className="text-base font-bold text-slate-900">Double-Entry Voucher (F4–F9)</h2>
                                    <p className="text-xs text-slate-500">
                                        F4 Contra · F5 Payment · F6 Receipt · F7 Journal · F8 Sales · F9 Purchase · Alt+C New Ledger · Ctrl+A Post
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-1 rounded-lg bg-slate-100 p-1">
                                    {VOUCHER_TYPES.map((vt) => (
                                        <button
                                            key={vt}
                                            type="button"
                                            onClick={() => setVoucherType(vt)}
                                            className={`rounded-md px-2.5 py-1 text-[11px] font-bold transition cursor-pointer ${
                                                voucherType === vt ? 'bg-slate-900 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900'
                                            }`}
                                        >
                                            {vt}
                                        </button>
                                    ))}
                                </div>
                            </div>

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
                                                className={`${inputCls} text-right font-mono sm:col-span-3`}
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

                            <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
                                <button
                                    type="button"
                                    onClick={() => setLines((p) => [...p, { account_id: String(accounts[0]?.id ?? ''), entry_type: 'CR', amount: '', cost_centre_id: '' }])}
                                    className={btnOutlineCls}
                                >
                                    <Plus className="h-3.5 w-3.5" /> Add Line
                                </button>
                                <div className="flex flex-wrap items-center gap-4 font-mono text-xs">
                                    <span>Dr: <strong>{fmtINR(totals.dr)}</strong></span>
                                    <span>Cr: <strong>{fmtINR(totals.cr)}</strong></span>
                                    <ErpBadge tone={totals.dr > 0 && totals.diff === 0 ? 'emerald' : 'amber'}>
                                        Diff: {fmtINR(totals.diff)}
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
                                    <ErpBadge tone={trialBalance.is_balanced ? 'emerald' : 'rose'}>
                                        {trialBalance.is_balanced ? 'Balanced' : 'Unbalanced'}
                                    </ErpBadge>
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
            </div>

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
