import React, { useMemo, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowDownLeft,
    ArrowUpRight,
    CheckCircle2,
    FileText,
    Landmark,
    Package,
    Plus,
    Scale,
    ShieldCheck,
    ShoppingCart,
    SlidersHorizontal,
    Store,
    TrendingUp,
} from 'lucide-react';
import type { SharedProps } from '../AppShell';
import { buildCategoryDashboardTiles, resolveCategoryMeta } from '../../lib/businessCategories';
import { fmtINR } from '../../lib/format';
import { ErpBadge, ErpEmptyRow } from './ErpUi';
import { cardCls } from './proUi';

function sumMinor(rows: any[] | undefined): number {
    if (!Array.isArray(rows)) return 0;
    return rows.reduce((acc, r) => acc + Number(r?.amount_minor ?? 0), 0);
}

export function ErpDashboard({
    company,
    activeBranch,
    activeFy,
    profitAndLoss,
    balanceSheet,
    stockSummary,
    ratios,
    auditVerification,
    arAging,
    apAging,
    msmeCompliance,
    bankAccounts = [],
    documents = [],
    dayBook = [],
    parties = [],
    items = [],
    reorderAlerts = [],
    expiryAlerts = [],
    pendingPoCount = 0,
    todayPosCount = 0,
}: Record<string, any>) {
    const { tenant } = usePage<SharedProps>().props;
    const categoryCode = company?.business_category ?? tenant?.company?.business_category ?? 'GENERAL_RETAIL';
    const categoryMeta = resolveCategoryMeta(categoryCode, tenant?.categories);
    const categoryTiles = buildCategoryDashboardTiles(
        categoryCode,
        {
            todayPosCount,
            pendingPoCount,
            lowStockCount: reorderAlerts.length,
            expiryAlertsCount: expiryAlerts.length,
            stockValueFormatted: fmtINR(stockSummary?.total_valuation_minor ?? 0),
        },
        'PRO',
    );
    const [chartView, setChartView] = useState<'pnl' | 'aging'>('pnl');

    const arTotal = Number(arAging?.total_outstanding_minor ?? 0);
    const arNotDue = Number(arAging?.summary?.not_due_minor ?? 0);
    const arOverdue = Math.max(0, arTotal - arNotDue);
    const arCurrentPct = arTotal > 0 ? Math.min(100, Math.round((arNotDue / arTotal) * 100)) : 100;

    const apTotal = Number(apAging?.total_outstanding_minor ?? 0);
    const apNotDue = Number(apAging?.summary?.not_due_minor ?? 0);
    const apOverdue = Math.max(0, apTotal - apNotDue);
    const apCurrentPct = apTotal > 0 ? Math.min(100, Math.round((apNotDue / apTotal) * 100)) : 100;

    const pnlBars = useMemo(() => {
        const directIn = sumMinor(profitAndLoss?.trading?.direct_incomes);
        const directOut = sumMinor(profitAndLoss?.trading?.direct_expenses);
        const indirectIn = sumMinor(profitAndLoss?.indirect?.indirect_incomes);
        const indirectOut = sumMinor(profitAndLoss?.indirect?.indirect_expenses);
        const grossProfit = Number(profitAndLoss?.trading?.gross_profit_minor ?? 0);
        const netProfit = Number(profitAndLoss?.net_profit_minor ?? 0);
        return [
            { label: 'Direct Sales', value: directIn, color: '#10b981' },
            { label: 'Direct Cost', value: directOut, color: '#f59e0b' },
            { label: 'Gross Profit', value: Math.max(0, grossProfit), color: '#6366f1' },
            { label: 'Indirect Inc', value: indirectIn, color: '#0ea5e9' },
            { label: 'Indirect Exp', value: indirectOut, color: '#f43f5e' },
            { label: 'Net Profit', value: Math.max(0, netProfit), color: '#059669' },
        ];
    }, [profitAndLoss]);

    const agingBuckets = useMemo(() => {
        const keys = [
            { key: 'not_due_minor', label: 'Current' },
            { key: '0_30_minor', label: '1–30d' },
            { key: '31_60_minor', label: '31–60d' },
            { key: '61_90_minor', label: '61–90d' },
            { key: '90_plus_minor', label: '90+d' },
        ];
        return keys.map((k) => ({
            label: k.label,
            ar: Number(arAging?.summary?.[k.key] ?? 0),
            ap: Number(apAging?.summary?.[k.key] ?? 0),
        }));
    }, [arAging, apAging]);

    const maxPnl = Math.max(100, ...pnlBars.map((b) => Math.abs(b.value)));
    const maxAging = Math.max(100, ...agingBuckets.flatMap((b) => [b.ar, b.ap]));

    return (
        <div className="space-y-5">
            {/* Hero Executive Cockpit Strip */}
            <div className="overflow-hidden rounded-2xl bg-gradient-to-r from-slate-950 via-slate-900 to-indigo-950 p-5 text-white shadow-sm">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div className="space-y-1">
                        <div className="flex flex-wrap items-center gap-2 text-[11px] font-semibold uppercase tracking-wider text-emerald-300">
                            <span>{activeBranch?.name ?? 'Head Office'}</span>
                            <span className="text-slate-500">·</span>
                            <span>FY {activeFy?.code ?? '2026-27'}</span>
                            <span className="text-slate-500">·</span>
                            <span className="rounded bg-white/10 px-2 py-0.5 text-[10px] text-slate-200">
                                {company?.gst_scheme ?? 'REGULAR'} GST
                            </span>
                            <span className="rounded bg-indigo-500/30 px-2 py-0.5 text-[10px] text-indigo-100 ring-1 ring-indigo-300/30">
                                {categoryMeta.label}
                            </span>
                        </div>
                        <h1 className="text-xl font-extrabold tracking-tight sm:text-2xl">{company?.name}</h1>
                        <p className="text-xs text-slate-300">
                            Tally Keys: <span className="font-mono text-emerald-300">F4 Contra · F5 Pay · F6 Rcpt · F7 Jrnl · F8 Sales · F9 Purch · Alt+C Ledger · Ctrl+K Go To</span>
                        </p>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        <button
                            type="button"
                            onClick={() => window.dispatchEvent(new CustomEvent('lc:open-settings'))}
                            className="inline-flex items-center gap-1.5 rounded-xl border border-indigo-300/30 bg-indigo-500/20 px-3.5 py-2 text-xs font-semibold text-indigo-100 transition hover:bg-indigo-500/30 cursor-pointer"
                        >
                            <SlidersHorizontal className="h-3.5 w-3.5 text-indigo-200" /> Store Category Settings
                        </button>
                        <Link
                            href="/pro/documents"
                            className="inline-flex items-center gap-1.5 rounded-xl bg-emerald-500 px-3.5 py-2 text-xs font-bold text-slate-950 shadow-xs transition hover:bg-emerald-400"
                        >
                            <Plus className="h-3.5 w-3.5" /> New Invoice / Bill
                        </Link>
                        <Link
                            href="/pro/voucher"
                            className="inline-flex items-center gap-1.5 rounded-xl border border-white/20 bg-white/10 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-white/20"
                        >
                            <Scale className="h-3.5 w-3.5 text-emerald-300" /> Voucher Entry (F7)
                        </Link>
                        <Link
                            href="/pos"
                            className="inline-flex items-center gap-1.5 rounded-xl border border-white/20 bg-white/10 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-white/20"
                        >
                            <ShoppingCart className="h-3.5 w-3.5 text-amber-300" /> POS Counter
                        </Link>
                    </div>
                </div>
            </div>

            {/* Category-Wise Operations Strip (driven by Admin Main Settings) */}
            <div className="rounded-2xl border border-indigo-200/80 bg-gradient-to-br from-indigo-50/60 via-white to-slate-50 p-4">
                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                        <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-indigo-600 text-white">
                            <Store className="h-4 w-4" />
                        </span>
                        <div>
                            <div className="text-xs font-extrabold text-slate-900">
                                {categoryMeta.label} Dashboard
                            </div>
                            <div className="text-[11px] text-slate-600">{categoryMeta.dashboard_focus}</div>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={() => window.dispatchEvent(new CustomEvent('lc:open-settings'))}
                        className="rounded-lg border border-indigo-200 bg-white px-2.5 py-1 text-[11px] font-bold text-indigo-700 hover:bg-indigo-50 cursor-pointer"
                    >
                        Switch Store Category &amp; POS Config
                    </button>
                </div>
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {categoryTiles.map((tile) => {
                        const valCls =
                            tile.tone === 'rose'
                                ? 'text-rose-700'
                                : tile.tone === 'amber'
                                  ? 'text-amber-700'
                                  : tile.tone === 'emerald'
                                    ? 'text-emerald-700'
                                    : tile.tone === 'indigo'
                                      ? 'text-indigo-700'
                                      : 'text-slate-800';
                        return (
                            <Link
                                key={tile.title}
                                href={tile.href ?? '/pos'}
                                className="rounded-xl border border-slate-200/90 bg-white p-3 transition hover:border-indigo-300 hover:shadow-xs"
                            >
                                <div className="text-[11px] font-semibold text-slate-500">{tile.title}</div>
                                <div className={`mt-1 text-base font-extrabold ${valCls}`}>{tile.value}</div>
                                <div className="mt-0.5 text-[11px] text-slate-500">{tile.hint}</div>
                            </Link>
                        );
                    })}
                </div>
            </div>

            {/* 4 Fluid KPI Cards with Progress Bars */}
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {/* Receivables */}
                <div className={cardCls}>
                    <div className="flex items-center justify-between">
                        <span className="text-xs font-semibold text-slate-500">Total Receivables (AR)</span>
                        <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600">
                            <ArrowDownLeft className="h-4 w-4" />
                        </span>
                    </div>
                    <div className="mt-2 font-mono text-2xl font-extrabold tabular-nums text-slate-900">
                        {fmtINR(arTotal)}
                    </div>
                    <div className="mt-3 h-2 w-full overflow-hidden rounded-full bg-rose-100">
                        <div className="h-full bg-emerald-500 transition-all" style={{ width: `${arCurrentPct}%` }} />
                    </div>
                    <div className="mt-2 flex items-center justify-between text-[11px]">
                        <span className="text-slate-500">Current: <strong>{fmtINR(arNotDue)}</strong></span>
                        <span className="font-semibold text-rose-600">Overdue: {fmtINR(arOverdue)}</span>
                    </div>
                </div>

                {/* Payables */}
                <div className={cardCls}>
                    <div className="flex items-center justify-between">
                        <span className="text-xs font-semibold text-slate-500">Total Payables (AP)</span>
                        <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-rose-50 text-rose-600">
                            <ArrowUpRight className="h-4 w-4" />
                        </span>
                    </div>
                    <div className="mt-2 font-mono text-2xl font-extrabold tabular-nums text-slate-900">
                        {fmtINR(apTotal)}
                    </div>
                    <div className="mt-3 h-2 w-full overflow-hidden rounded-full bg-amber-100">
                        <div className="h-full bg-indigo-500 transition-all" style={{ width: `${apCurrentPct}%` }} />
                    </div>
                    <div className="mt-2 flex items-center justify-between text-[11px]">
                        <span className="text-slate-500">Current: <strong>{fmtINR(apNotDue)}</strong></span>
                        <span className="font-semibold text-amber-700">
                            43B(h): {fmtINR(msmeCompliance?.total_msme_overdue_minor ?? apOverdue)}
                        </span>
                    </div>
                </div>

                {/* Net Profit */}
                <div className={cardCls}>
                    <div className="flex items-center justify-between">
                        <span className="text-xs font-semibold text-slate-500">Net Profit &amp; Margins</span>
                        <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
                            <TrendingUp className="h-4 w-4" />
                        </span>
                    </div>
                    <div className="mt-2 font-mono text-2xl font-extrabold tabular-nums text-emerald-700">
                        {fmtINR(profitAndLoss?.net_profit_minor ?? 0)}
                    </div>
                    <div className="mt-3 flex items-center gap-2 text-[11px]">
                        <ErpBadge tone="indigo">Gross {ratios?.gross_profit_margin_pct ?? '—'}%</ErpBadge>
                        <ErpBadge tone="emerald">Net {ratios?.net_profit_margin_pct ?? '—'}%</ErpBadge>
                    </div>
                    <div className="mt-2 flex items-center justify-between text-[11px] text-slate-500">
                        <span>Balance Sheet Assets</span>
                        <Link href="/pro/bs" className="font-semibold text-indigo-600 hover:underline">
                            {fmtINR(balanceSheet?.total_assets_minor ?? 0)} &rarr;
                        </Link>
                    </div>
                </div>

                {/* Cash, Stock & Audit */}
                <div className={cardCls}>
                    <div className="flex items-center justify-between">
                        <span className="text-xs font-semibold text-slate-500">Inventory &amp; Compliance</span>
                        <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-amber-50 text-amber-600">
                            <Package className="h-4 w-4" />
                        </span>
                    </div>
                    <div className="mt-2 font-mono text-2xl font-extrabold tabular-nums text-slate-900">
                        {fmtINR(stockSummary?.total_valuation_minor ?? 0)}
                    </div>
                    <div className="mt-3 flex flex-wrap items-center gap-1.5">
                        <ErpBadge tone={auditVerification?.valid ? 'emerald' : 'rose'}>
                            <ShieldCheck className="mr-1 h-3 w-3" />
                            {auditVerification?.valid ? `Audit Chain (${auditVerification.count})` : 'Verify Audit'}
                        </ErpBadge>
                        {Number(stockSummary?.low_stock_count ?? reorderAlerts.length) > 0 && (
                            <ErpBadge tone="amber">
                                <AlertTriangle className="mr-1 h-3 w-3" />
                                {stockSummary?.low_stock_count ?? reorderAlerts.length} Low Stock
                            </ErpBadge>
                        )}
                    </div>
                    <div className="mt-2 flex items-center justify-between text-[11px] text-slate-500">
                        <span>{items.length} SKUs · {parties.length} Parties</span>
                        <Link href="/pro/inventory" className="font-semibold text-indigo-600 hover:underline">
                            Stock Summary &rarr;
                        </Link>
                    </div>
                </div>
            </div>

            {/* Visual Analytics & Banking / Health Row */}
            <div className="grid grid-cols-1 gap-5 xl:grid-cols-12">
                {/* Interactive SVG Analytics Card */}
                <div className={`${cardCls} xl:col-span-7 flex flex-col justify-between`}>
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                        <div>
                            <h2 className="text-sm font-bold text-slate-900">
                                {chartView === 'pnl' ? 'Profit & Loss Financial Breakdown' : 'Receivables vs Payables Aging Buckets'}
                            </h2>
                            <p className="text-xs text-slate-500">
                                {chartView === 'pnl'
                                    ? 'Live double-entry trading & indirect ledger summary for active FY'
                                    : 'Overdue distribution across aging windows'}
                            </p>
                        </div>
                        <div className="inline-flex rounded-lg bg-slate-100 p-0.5 text-xs font-semibold">
                            <button
                                type="button"
                                onClick={() => setChartView('pnl')}
                                className={`rounded-md px-3 py-1 transition cursor-pointer ${
                                    chartView === 'pnl' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
                                }`}
                            >
                                P&amp;L Breakdown
                            </button>
                            <button
                                type="button"
                                onClick={() => setChartView('aging')}
                                className={`rounded-md px-3 py-1 transition cursor-pointer ${
                                    chartView === 'aging' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
                                }`}
                            >
                                AR / AP Aging
                            </button>
                        </div>
                    </div>

                    {chartView === 'pnl' ? (
                        <div className="mt-4">
                            <svg viewBox="0 0 600 210" className="h-52 w-full overflow-visible" role="img" aria-label="P&L Breakdown Chart">
                                {[0, 0.25, 0.5, 0.75, 1].map((t, idx) => (
                                    <line
                                        key={idx}
                                        x1="10"
                                        x2="590"
                                        y1={170 - t * 140}
                                        y2={170 - t * 140}
                                        stroke="#e2e8f0"
                                        strokeDasharray={t === 0 ? undefined : '4 4'}
                                    />
                                ))}
                                {pnlBars.map((bar, i) => {
                                    const colWidth = 560 / pnlBars.length;
                                    const x = 25 + i * colWidth;
                                    const barW = 46;
                                    const barH = Math.max(4, Math.round((Math.abs(bar.value) / maxPnl) * 135));
                                    const y = 170 - barH;
                                    return (
                                        <g key={bar.label}>
                                            <rect x={x} y={y} width={barW} height={barH} rx="6" fill={bar.color} />
                                            <text x={x + barW / 2} y={y - 6} textAnchor="middle" className="fill-slate-700 text-[10px] font-bold">
                                                {fmtINR(bar.value).replace('.00', '')}
                                            </text>
                                            <text x={x + barW / 2} y={192} textAnchor="middle" className="fill-slate-500 text-[10px] font-medium">
                                                {bar.label}
                                            </text>
                                        </g>
                                    );
                                })}
                            </svg>
                        </div>
                    ) : (
                        <div className="mt-4">
                            <div className="mb-2 flex items-center justify-end gap-4 text-[11px] font-semibold">
                                <span className="flex items-center gap-1.5 text-slate-700">
                                    <span className="h-2.5 w-2.5 rounded-sm bg-emerald-500" /> Receivables (AR)
                                </span>
                                <span className="flex items-center gap-1.5 text-slate-700">
                                    <span className="h-2.5 w-2.5 rounded-sm bg-rose-500" /> Payables (AP)
                                </span>
                            </div>
                            <svg viewBox="0 0 600 200" className="h-48 w-full overflow-visible" role="img" aria-label="Aging Comparison Chart">
                                {[0, 0.33, 0.66, 1].map((t, idx) => (
                                    <line key={idx} x1="10" x2="590" y1={165 - t * 135} y2={165 - t * 135} stroke="#e2e8f0" strokeDasharray={t === 0 ? undefined : '4 4'} />
                                ))}
                                {agingBuckets.map((b, i) => {
                                    const colWidth = 560 / agingBuckets.length;
                                    const x = 30 + i * colWidth;
                                    const hAr = Math.max(3, Math.round((b.ar / maxAging) * 130));
                                    const hAp = Math.max(3, Math.round((b.ap / maxAging) * 130));
                                    return (
                                        <g key={b.label}>
                                            <rect x={x} y={165 - hAr} width="24" height={hAr} rx="4" fill="#10b981" />
                                            <rect x={x + 28} y={165 - hAp} width="24" height={hAp} rx="4" fill="#f43f5e" />
                                            <text x={x + 26} y={185} textAnchor="middle" className="fill-slate-600 text-[11px] font-semibold">
                                                {b.label}
                                            </text>
                                        </g>
                                    );
                                })}
                            </svg>
                        </div>
                    )}
                </div>

                {/* Banking & Financial Health Panel */}
                <div className={`${cardCls} xl:col-span-5 flex flex-col justify-between space-y-4`}>
                    <div>
                        <div className="flex items-center justify-between border-b border-slate-100 pb-3">
                            <h2 className="flex items-center gap-2 text-sm font-bold text-slate-900">
                                <Landmark className="h-4 w-4 text-indigo-600" /> Bank &amp; Treasury Summary
                            </h2>
                            <Link href="/pro/banking" className="text-xs font-semibold text-indigo-600 hover:underline">
                                Manage BRS &rarr;
                            </Link>
                        </div>
                        <div className="mt-3 space-y-2">
                            {bankAccounts.map((b: any) => (
                                <div key={b.id} className="flex items-center justify-between rounded-xl border border-slate-200/80 bg-slate-50/70 px-3.5 py-2.5 text-xs">
                                    <div className="min-w-0">
                                        <div className="truncate font-bold text-slate-900">{b.bank_name}</div>
                                        <div className="font-mono text-[11px] text-slate-500">
                                            {b.account_number} · {b.account_type}
                                        </div>
                                    </div>
                                    <ErpBadge tone="emerald">
                                        <CheckCircle2 className="mr-1 h-3 w-3" /> Linked
                                    </ErpBadge>
                                </div>
                            ))}
                            {bankAccounts.length === 0 && (
                                <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-4 text-center text-xs text-slate-500">
                                    No bank accounts linked yet.{' '}
                                    <Link href="/pro/banking" className="font-semibold text-indigo-600 hover:underline">
                                        Connect Bank &rarr;
                                    </Link>
                                </div>
                            )}
                        </div>
                    </div>

                    <div className="grid grid-cols-2 gap-2.5 border-t border-slate-100 pt-3 text-xs">
                        <div className="rounded-xl bg-slate-50 p-3">
                            <div className="text-slate-500">Working Capital</div>
                            <div className="mt-1 font-mono text-sm font-bold text-slate-900">
                                {fmtINR(ratios?.working_capital_minor ?? 0)}
                            </div>
                        </div>
                        <div className="rounded-xl bg-slate-50 p-3">
                            <div className="text-slate-500">Current Ratio</div>
                            <div className="mt-1 font-mono text-sm font-bold text-slate-900">
                                {ratios?.current_ratio ?? '—'}
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {/* Dual Recent Registers: Invoices + Vouchers */}
            <div className="grid grid-cols-1 gap-5 xl:grid-cols-2">
                <div className={cardCls}>
                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="flex items-center gap-2 text-sm font-bold text-slate-900">
                            <FileText className="h-4 w-4 text-emerald-600" /> Recent Invoices &amp; Bills ({documents.length})
                        </h2>
                        <Link href="/pro/documents" className="text-xs font-semibold text-indigo-600 hover:underline">
                            Open Register &rarr;
                        </Link>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-xs">
                            <thead className="border-b border-slate-200 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th className="py-2 pr-2">Doc #</th>
                                    <th className="py-2 pr-2">Party</th>
                                    <th className="py-2 pr-2">Status</th>
                                    <th className="py-2 text-right">Amount</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {documents.slice(0, 6).map((d: any) => (
                                    <tr key={d.id} className="hover:bg-slate-50/70">
                                        <td className="py-2 pr-2 font-mono font-bold text-slate-900">
                                            <div>{d.doc_no}</div>
                                            <div className="text-[10px] font-normal text-slate-400">{d.doc_date}</div>
                                        </td>
                                        <td className="py-2 pr-2 font-medium text-slate-700">{d.party?.name ?? '—'}</td>
                                        <td className="py-2 pr-2">
                                            <ErpBadge tone={d.status === 'POSTED' || d.status === 'PAID' ? 'emerald' : 'amber'}>{d.status}</ErpBadge>
                                        </td>
                                        <td className="py-2 text-right font-mono font-bold tabular-nums">{fmtINR(d.grand_total_minor)}</td>
                                    </tr>
                                ))}
                                {documents.length === 0 && <ErpEmptyRow colSpan={4} message="No commercial documents recorded yet." />}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className={cardCls}>
                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="flex items-center gap-2 text-sm font-bold text-slate-900">
                            <Scale className="h-4 w-4 text-indigo-600" /> Recent Accounting Vouchers ({dayBook.length})
                        </h2>
                        <Link href="/pro/daybook" className="text-xs font-semibold text-indigo-600 hover:underline">
                            Full Day Book &rarr;
                        </Link>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-xs">
                            <thead className="border-b border-slate-200 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th className="py-2 pr-2">Voucher #</th>
                                    <th className="py-2 pr-2">Type &amp; Memo</th>
                                    <th className="py-2 pr-2">Status</th>
                                    <th className="py-2 text-right">Amount</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {dayBook.slice(0, 6).map((v: any) => (
                                    <tr key={v.id} className="hover:bg-slate-50/70">
                                        <td className="py-2 pr-2 font-mono font-bold text-slate-900">
                                            <div>{v.voucher_no}</div>
                                            <div className="text-[10px] font-normal text-slate-400">{v.voucher_date}</div>
                                        </td>
                                        <td className="py-2 pr-2">
                                            <span className="font-semibold text-slate-800">{v.voucher_type}</span>
                                            <div className="max-w-[200px] truncate text-[11px] text-slate-500">{v.narration || '—'}</div>
                                        </td>
                                        <td className="py-2 pr-2">
                                            <ErpBadge tone={v.status === 'POSTED' ? 'emerald' : v.status === 'CANCELLED' ? 'rose' : 'amber'}>
                                                {v.status}
                                            </ErpBadge>
                                        </td>
                                        <td className="py-2 text-right font-mono font-bold tabular-nums">{fmtINR(v.total_dr_minor)}</td>
                                    </tr>
                                ))}
                                {dayBook.length === 0 && <ErpEmptyRow colSpan={4} message="No vouchers posted yet in this period." />}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    );
}
