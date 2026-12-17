import React, { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import {
    ArrowDownLeft,
    ArrowUpRight,
    Bot,
    Boxes,
    FilePlus2,
    MessageCircle,
    Printer,
    RotateCcw,
    ScanText,
    UserPlus,
} from 'lucide-react';
import AppShell, { type SharedProps } from '../../Components/AppShell';
import { getLabels } from '../../i18n/labels';
import { buildCategoryDashboardTiles, resolveCategoryMeta } from '../../lib/businessCategories';
import { buildWhatsAppShareUrl, fmtINR } from '../../lib/format';

interface SimpleHomeProps {
    summary: {
        to_receive_minor: number;
        to_pay_minor: number;
        cash_and_bank_minor: number;
        month_sales_minor: number;
        stock_value_minor: number;
        low_stock_count: number;
        expiry_alerts_count?: number;
        pending_po_count?: number;
        today_pos_count?: number;
    };
    recentBills: Array<{
        id: number;
        doc_no: string;
        doc_type: string;
        doc_date: string;
        grand_total_minor: number;
        settled_minor: number;
        status: string;
        party?: { name: string; phone?: string | null };
    }>;
    recentVouchers: Array<{
        id: number;
        voucher_no: string;
        voucher_type: string;
        voucher_date: string;
        narration: string;
        status: string;
    }>;
}

function readXsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

export default function SimpleHome({ summary, recentBills, recentVouchers }: SimpleHomeProps) {
    const { auth, tenant } = usePage().props as unknown as SharedProps;
    const t = getLabels(auth?.user?.locale);
    const companyId = tenant?.company?.id ?? 0;
    const categoryMeta = resolveCategoryMeta(tenant?.company?.business_category, tenant?.categories);
    const categoryTiles = buildCategoryDashboardTiles(
        tenant?.company?.business_category,
        {
            todayPosCount: summary.today_pos_count ?? 0,
            pendingPoCount: summary.pending_po_count ?? 0,
            lowStockCount: summary.low_stock_count ?? 0,
            expiryAlertsCount: summary.expiry_alerts_count ?? 0,
            stockValueFormatted: fmtINR(summary.stock_value_minor),
        },
        'SIMPLE',
    );

    const [question, setQuestion] = useState('');
    const [copilotReply, setCopilotReply] = useState<string | null>(null);
    const [copilotLoading, setCopilotLoading] = useState(false);
    const [ocrText, setOcrText] = useState('');
    const [showPartyQuick, setShowPartyQuick] = useState(false);
    const [quickParty, setQuickParty] = useState({ party_type: 'CUSTOMER', name: '', phone: '', gstin: '' });

    const askCopilot = async (q: string) => {
        const trimmed = q.trim();
        if (!trimmed) return;
        setQuestion(trimmed);
        setCopilotLoading(true);
        try {
            const res = await fetch('/simple/copilot', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': readXsrfToken(),
                },
                body: JSON.stringify({ question: trimmed }),
            });
            const json = await res.json();
            setCopilotReply(json?.data?.answer ?? 'Check KPIs above for live figures.');
        } catch {
            setCopilotReply('Unable to fetch assistant answer right now.');
        } finally {
            setCopilotLoading(false);
        }
    };

    return (
        <AppShell title={tenant?.company?.name ?? 'Business Home'}>
            <div className="space-y-5">
                {/* Executive Simple Mode Banner */}
                <div className="rounded-2xl bg-gradient-to-r from-slate-950 via-slate-900 to-indigo-950 p-5 text-white shadow-sm">
                    <div className="flex flex-wrap items-center justify-between gap-4">
                        <div className="space-y-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="rounded-full bg-indigo-500/20 px-2.5 py-0.5 text-[11px] font-bold text-indigo-200 ring-1 ring-indigo-400/30">
                                    {categoryMeta.label}
                                </span>
                                <button
                                    type="button"
                                    onClick={() => window.dispatchEvent(new CustomEvent('lc:open-settings'))}
                                    className="text-[11px] font-semibold text-emerald-300 hover:underline cursor-pointer"
                                >
                                    Change Category &rarr;
                                </button>
                            </div>
                            <h1 className="text-xl font-extrabold tracking-tight sm:text-2xl">{t.greeting}</h1>
                            <p className="text-xs text-slate-300">{categoryMeta.dashboard_focus}</p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <Link
                                href="/simple/bill"
                                className="inline-flex items-center gap-1.5 rounded-xl bg-emerald-500 px-3.5 py-2 text-xs font-bold text-slate-950 shadow-xs hover:bg-emerald-400"
                            >
                                <FilePlus2 className="h-4 w-4" />
                                <span>{t.createBill}</span>
                            </Link>
                            <button
                                type="button"
                                onClick={() => setShowPartyQuick((v) => !v)}
                                className="inline-flex items-center gap-1.5 rounded-xl border border-white/20 bg-white/10 px-3.5 py-2 text-xs font-bold text-white hover:bg-white/20 cursor-pointer"
                            >
                                <UserPlus className="h-4 w-4 text-emerald-300" />
                                <span>+ Add Customer / Vendor</span>
                            </button>
                        </div>
                    </div>
                    {showPartyQuick && (
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/simple/parties', quickParty, {
                                    onSuccess: () => {
                                        setShowPartyQuick(false);
                                        setQuickParty({ party_type: 'CUSTOMER', name: '', phone: '', gstin: '' });
                                    },
                                });
                            }}
                            className="mt-4 grid gap-2 rounded-xl border border-white/15 bg-white/10 p-3 sm:grid-cols-5 text-xs text-slate-900"
                        >
                            <select
                                value={quickParty.party_type}
                                onChange={(e) => setQuickParty((p) => ({ ...p, party_type: e.target.value }))}
                                className="rounded-lg bg-white px-2.5 py-2 font-semibold"
                            >
                                <option value="CUSTOMER">Customer</option>
                                <option value="VENDOR">Vendor / Supplier</option>
                            </select>
                            <input
                                required
                                placeholder="Name"
                                value={quickParty.name}
                                onChange={(e) => setQuickParty((p) => ({ ...p, name: e.target.value }))}
                                className="rounded-lg bg-white px-2.5 py-2"
                            />
                            <input
                                placeholder="Phone"
                                value={quickParty.phone}
                                onChange={(e) => setQuickParty((p) => ({ ...p, phone: e.target.value }))}
                                className="rounded-lg bg-white px-2.5 py-2"
                            />
                            <input
                                placeholder="GSTIN (optional)"
                                value={quickParty.gstin}
                                onChange={(e) => setQuickParty((p) => ({ ...p, gstin: e.target.value.toUpperCase() }))}
                                className="rounded-lg bg-white px-2.5 py-2"
                            />
                            <button
                                type="submit"
                                className="rounded-lg bg-emerald-500 px-3 py-2 font-bold text-slate-950 hover:bg-emerald-400 cursor-pointer"
                            >
                                Save Party
                            </button>
                        </form>
                    )}
                </div>

                {/* Category-Wise Operations Strip */}
                <div className="rounded-2xl border border-indigo-200/80 bg-indigo-50/40 p-4">
                    <div className="mb-2.5 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span className="font-extrabold text-indigo-950">
                            {categoryMeta.label} · Store Snapshot
                        </span>
                        <button
                            type="button"
                            onClick={() => window.dispatchEvent(new CustomEvent('lc:open-settings'))}
                            className="font-semibold text-indigo-700 hover:underline cursor-pointer"
                        >
                            Configure Category &amp; POS &rarr;
                        </button>
                    </div>
                    <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                        {categoryTiles.map((tile) => (
                            <Link
                                key={tile.title}
                                href={tile.href ?? '/pos'}
                                className="rounded-xl border border-slate-200 bg-white p-3 transition hover:border-indigo-300"
                            >
                                <div className="text-[11px] font-medium text-slate-500">{tile.title}</div>
                                <div className="mt-1 text-base font-extrabold text-slate-900">{tile.value}</div>
                                <div className="mt-0.5 text-[11px] text-slate-500">{tile.hint}</div>
                            </Link>
                        ))}
                    </div>
                </div>

                {/* 4 Action Cards */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <Link
                        href="/simple/bill"
                        className="group flex items-start gap-3.5 rounded-xl border border-slate-200 bg-white p-4 shadow-xs transition hover:border-emerald-500 hover:shadow-sm"
                    >
                        <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-600 text-white">
                            <FilePlus2 className="h-5 w-5" />
                        </div>
                        <div className="min-w-0">
                            <h2 className="text-sm font-bold text-slate-900">{t.createBill}</h2>
                            <p className="mt-0.5 text-xs text-slate-500">{t.createBillDesc}</p>
                        </div>
                    </Link>

                    <Link
                        href="/simple/money-in"
                        className="group flex items-start gap-3.5 rounded-xl border border-slate-200 bg-white p-4 shadow-xs transition hover:border-sky-500 hover:shadow-sm"
                    >
                        <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-sky-600 text-white">
                            <ArrowDownLeft className="h-5 w-5" />
                        </div>
                        <div className="min-w-0">
                            <h2 className="text-sm font-bold text-slate-900">{t.moneyIn}</h2>
                            <p className="mt-0.5 text-xs text-slate-500">{t.moneyInDesc}</p>
                        </div>
                    </Link>

                    <Link
                        href="/simple/money-out"
                        className="group flex items-start gap-3.5 rounded-xl border border-slate-200 bg-white p-4 shadow-xs transition hover:border-amber-500 hover:shadow-sm"
                    >
                        <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-600 text-white">
                            <ArrowUpRight className="h-5 w-5" />
                        </div>
                        <div className="min-w-0">
                            <h2 className="text-sm font-bold text-slate-900">{t.moneyOut}</h2>
                            <p className="mt-0.5 text-xs text-slate-500">{t.moneyOutDesc}</p>
                        </div>
                    </Link>

                    <Link
                        href="/simple/stock"
                        className="group flex items-start gap-3.5 rounded-xl border border-slate-200 bg-white p-4 shadow-xs transition hover:border-violet-500 hover:shadow-sm"
                    >
                        <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-violet-600 text-white">
                            <Boxes className="h-5 w-5" />
                        </div>
                        <div className="min-w-0">
                            <h2 className="text-sm font-bold text-slate-900">{t.stockCheck}</h2>
                            <p className="mt-0.5 text-xs text-slate-500">{t.stockCheckDesc}</p>
                        </div>
                    </Link>
                </div>

                {/* 4 Financial KPIs */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                        <div className="text-xs font-semibold text-slate-500">{t.toReceive}</div>
                        <div className="mt-1.5 font-mono text-2xl font-extrabold tabular-nums text-emerald-700">
                            {fmtINR(summary.to_receive_minor)}
                        </div>
                    </div>
                    <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                        <div className="text-xs font-semibold text-slate-500">{t.toPay}</div>
                        <div className="mt-1.5 font-mono text-2xl font-extrabold tabular-nums text-rose-700">
                            {fmtINR(summary.to_pay_minor)}
                        </div>
                    </div>
                    <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                        <div className="text-xs font-semibold text-slate-500">{t.cashAndBank}</div>
                        <div className="mt-1.5 font-mono text-2xl font-extrabold tabular-nums text-slate-900">
                            {fmtINR(summary.cash_and_bank_minor)}
                        </div>
                    </div>
                    <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                        <div className="text-xs font-semibold text-slate-500">{t.monthSales}</div>
                        <div className="mt-1.5 font-mono text-2xl font-extrabold tabular-nums text-indigo-700">
                            {fmtINR(summary.month_sales_minor)}
                        </div>
                    </div>
                </div>

                {/* Multilingual AI Copilot & Smart Bill OCR */}
                <div className="grid gap-6 lg:grid-cols-2">
                    <div className="rounded-2xl border border-indigo-200 bg-white p-5">
                        <div className="flex items-center gap-2 text-sm font-bold text-slate-900">
                            <Bot className="h-4 w-4 text-indigo-600" />
                            <span>{t.copilotTitle}</span>
                        </div>
                        <div className="mt-2 flex flex-wrap gap-1.5">
                            {t.copilotPresets.map((preset) => (
                                <button
                                    key={preset}
                                    type="button"
                                    onClick={() => askCopilot(preset)}
                                    className="rounded-full bg-indigo-50 px-2.5 py-1 text-[11px] font-semibold text-indigo-700 hover:bg-indigo-100 cursor-pointer"
                                >
                                    {preset}
                                </button>
                            ))}
                        </div>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                void askCopilot(question);
                            }}
                            className="mt-3 flex gap-2"
                        >
                            <input
                                value={question}
                                onChange={(e) => setQuestion(e.target.value)}
                                placeholder={t.copilotPlaceholder}
                                className="flex-1 rounded-xl border border-slate-300 px-3 py-2 text-xs"
                            />
                            <button
                                type="submit"
                                disabled={copilotLoading}
                                className="rounded-xl bg-indigo-600 px-4 py-2 text-xs font-bold text-white hover:bg-indigo-700 disabled:opacity-50 cursor-pointer"
                            >
                                {copilotLoading ? '...' : t.copilotAsk}
                            </button>
                        </form>
                        {copilotReply && (
                            <div className="mt-3 rounded-xl bg-slate-900 px-3.5 py-2.5 text-xs font-medium text-emerald-300">
                                {copilotReply}
                            </div>
                        )}
                    </div>

                    <div className="rounded-2xl border border-slate-200 bg-white p-5">
                        <div className="flex items-center gap-2 text-sm font-bold text-slate-900">
                            <ScanText className="h-4 w-4 text-emerald-600" />
                            <span>{t.scanBillTitle}</span>
                        </div>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                if (!ocrText.trim()) return;
                                router.post(
                                    '/simple/ocr-bill',
                                    { raw_bill_text: ocrText, create_draft_bill: true },
                                    { onSuccess: () => setOcrText('') }
                                );
                            }}
                            className="mt-3 space-y-2"
                        >
                            <textarea
                                rows={2}
                                value={ocrText}
                                onChange={(e) => setOcrText(e.target.value)}
                                placeholder="Vendor: Apex Packaging&#10;GSTIN: 27ABCDE1234F1Z5&#10;Invoice No: APX-901 Grand Total: Rs. 5900 GST 18%"
                                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"
                            />
                            <button
                                type="submit"
                                className="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white hover:bg-emerald-700 cursor-pointer"
                            >
                                {t.scanBillBtn}
                            </button>
                        </form>
                    </div>
                </div>

                {/* Recent Bills & Entries */}
                <div className="grid gap-6 lg:grid-cols-2">
                    <div className="rounded-2xl border border-slate-200 bg-white p-5">
                        <h3 className="mb-3 text-base font-bold text-slate-900">{t.recentActivity}</h3>
                        <div className="divide-y divide-slate-100">
                            {recentBills.length === 0 && (
                                <p className="py-6 text-center text-sm text-slate-500">No bills yet — click Create Bill above.</p>
                            )}
                            {recentBills.map((b) => {
                                const msg = `Hello ${b.party?.name ?? ''}, Bill ${b.doc_no} (${b.doc_date}) Total: ${fmtINR(b.grand_total_minor)} from ${tenant?.company?.name ?? 'LedgerCraft'}.`;
                                return (
                                    <div key={b.id} className="flex items-center justify-between gap-2 py-3 text-sm">
                                        <div>
                                            <div className="font-semibold text-slate-900">
                                                {b.party?.name ?? 'Customer'} · <span className="font-mono text-xs text-slate-500">{b.doc_no}</span>
                                            </div>
                                            <div className="text-xs text-slate-500">
                                                {b.doc_date} · {b.status}
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <span className="font-bold text-slate-900">{fmtINR(b.grand_total_minor)}</span>
                                            <a
                                                href={`/documents/${b.id}/print`}
                                                target="_blank"
                                                rel="noreferrer"
                                                title="Print Invoice"
                                                className="inline-flex items-center gap-1 rounded-lg border border-slate-300 px-2 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                                            >
                                                <Printer className="h-3.5 w-3.5" />
                                            </a>
                                            <a
                                                href={buildWhatsAppShareUrl(b.party?.phone, msg)}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="inline-flex items-center gap-1 rounded-lg bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-800 hover:bg-emerald-200"
                                            >
                                                <MessageCircle className="h-3.5 w-3.5" />
                                                <span>{t.shareWhatsApp}</span>
                                            </a>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </div>

                    <div className="rounded-2xl border border-slate-200 bg-white p-5">
                        <h3 className="mb-3 text-base font-bold text-slate-900">{t.recentEntriesTitle}</h3>
                        <div className="divide-y divide-slate-100">
                            {recentVouchers.map((v) => (
                                <div key={v.id} className="flex items-center justify-between gap-2 py-3 text-sm">
                                    <div>
                                        <div className="font-semibold text-slate-900">
                                            {v.voucher_no} <span className="text-xs font-normal text-slate-500">({v.voucher_type})</span>
                                        </div>
                                        <div className="text-xs text-slate-500">
                                            {v.voucher_date} · {v.narration || v.status}
                                        </div>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700">
                                            {v.status}
                                        </span>
                                        {v.status === 'POSTED' && companyId > 0 && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    router.post(`/vouchers/${v.id}/reverse`, {
                                                        company_id: companyId,
                                                        reason: 'Reversed from Simple Mode',
                                                    })
                                                }
                                                className="inline-flex items-center gap-1 rounded-lg border border-slate-300 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-rose-50 hover:text-rose-700 cursor-pointer"
                                            >
                                                <RotateCcw className="h-3 w-3" />
                                                <span>{t.reverseBill}</span>
                                            </button>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            </div>
        </AppShell>
    );
}
