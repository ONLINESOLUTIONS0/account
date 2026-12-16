import React, { useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import {
    Barcode,
    CheckCircle2,
    CloudOff,
    CloudUpload,
    CreditCard,
    Lock,
    Minus,
    PauseCircle,
    PlayCircle,
    Plus,
    Printer,
    RefreshCw,
    ShoppingCart,
    Smartphone,
    Trash2,
    Wallet,
    Wifi,
    WifiOff,
} from 'lucide-react';
import AppShell from '../../Components/AppShell';
import { fmtINR } from '../../lib/format';
import {
    clearSyncedOfflinePosBills,
    enqueueOfflinePosBill,
    generateIdempotencyKey,
    listPendingOfflinePosBills,
    loadOfflineCatalog,
    saveOfflineCatalog,
    type OfflineCatalogItem,
    type QueuedOfflinePosBill,
} from '../../pwa/offlinePosStore';

interface CartLine {
    item: OfflineCatalogItem;
    qty: number;
}

interface ParkedBill {
    id: string;
    label: string;
    partyId: string;
    cart: CartLine[];
    parkedAt: string;
}

export default function OfflinePos({
    company,
    activeBranch,
    activeFy,
    posSession,
    posInvoices,
    godowns = [],
    catalog,
    parties,
    defaultDate,
}: {
    company: { id: number; name: string };
    activeBranch: { id: number; name: string };
    activeFy: { id: number; code: string };
    posSession: { id: number; counter_code: string; cashier_name: string; expected_cash_minor: number } | null;
    posInvoices: Array<{ id: number; receipt_no: string; offline_bill_no?: string | null; bill_date: string; grand_total_minor: number }>;
    godowns?: Array<{ id: number; code: string; name: string }>;
    catalog: OfflineCatalogItem[];
    parties: Array<{ id: number; name: string }>;
    defaultDate: string;
}) {
    const [items, setItems] = useState<OfflineCatalogItem[]>(catalog);
    const [search, setSearch] = useState('');
    const [stockFilter, setStockFilter] = useState<'ALL' | 'IN_STOCK' | 'LOW'>('ALL');
    const [cart, setCart] = useState<CartLine[]>([]);
    const [parkedBills, setParkedBills] = useState<ParkedBill[]>([]);
    const [partyId, setPartyId] = useState('');
    const [cashInput, setCashInput] = useState('');
    const [upiInput, setUpiInput] = useState('');
    const [browserOnline, setBrowserOnline] = useState(typeof navigator !== 'undefined' ? navigator.onLine : true);
    const [forceOffline, setForceOffline] = useState(false);
    const [pendingBills, setPendingBills] = useState<QueuedOfflinePosBill[]>([]);
    const [statusNote, setStatusNote] = useState<string | null>(null);
    const [closeModalOpen, setCloseModalOpen] = useState(false);
    const [countedCash, setCountedCash] = useState(
        posSession ? (posSession.expected_cash_minor / 100).toFixed(2) : '0.00'
    );
    const [receiptPreview, setReceiptPreview] = useState<{
        billNo: string;
        date: string;
        totalMinor: number;
        lines: Array<{ name: string; qty: string | number; priceMinor: number }>;
    } | null>(null);

    const isOnline = browserOnline && !forceOffline;

    const refreshQueue = async () => {
        try {
            const rows = await listPendingOfflinePosBills();
            setPendingBills(rows);
        } catch {
            // IndexedDB unavailable in restricted mode
        }
    };

    useEffect(() => {
        if (catalog.length > 0) {
            setItems(catalog);
            saveOfflineCatalog(catalog).catch(() => undefined);
        } else {
            loadOfflineCatalog()
                .then((cached) => cached.length > 0 && setItems(cached))
                .catch(() => undefined);
        }
        refreshQueue();

        const onOnline = () => setBrowserOnline(true);
        const onOffline = () => setBrowserOnline(false);
        window.addEventListener('online', onOnline);
        window.addEventListener('offline', onOffline);
        return () => {
            window.removeEventListener('online', onOnline);
            window.removeEventListener('offline', onOffline);
        };
    }, [catalog]);

    const filteredItems = useMemo(() => {
        const q = search.trim().toLowerCase();
        return items.filter((i) => {
            const qty = Number(i.stock_qty);
            if (stockFilter === 'IN_STOCK' && qty <= 0) return false;
            if (stockFilter === 'LOW' && qty > 5) return false;
            if (!q) return true;
            return (
                i.name.toLowerCase().includes(q) ||
                i.sku.toLowerCase().includes(q) ||
                (i.barcode ?? '').toLowerCase().includes(q)
            );
        });
    }, [items, search, stockFilter]);

    const cartTotalMinor = useMemo(
        () => cart.reduce((acc, c) => acc + Math.round(c.item.selling_price_minor * c.qty), 0),
        [cart]
    );

    const cartTaxApproxMinor = useMemo(
        () =>
            cart.reduce((acc, c) => {
                const lineGross = Math.round(c.item.selling_price_minor * c.qty);
                const bps = Number(c.item.gst_rate_bps ?? 0);
                if (bps <= 0) return acc;
                const taxable = Math.round((lineGross * 10000) / (10000 + bps));
                return acc + (lineGross - taxable);
            }, 0),
        [cart]
    );

    const tenderSummary = useMemo(() => {
        const cashMinor = Math.round((Number(cashInput) || 0) * 100);
        const upiMinor = Math.round((Number(upiInput) || 0) * 100);
        const entered = cashMinor + upiMinor;
        const changeMinor = entered > cartTotalMinor ? entered - cartTotalMinor : 0;
        const shortMinor = entered > 0 && entered < cartTotalMinor ? cartTotalMinor - entered : 0;
        return { cashMinor, upiMinor, entered, changeMinor, shortMinor };
    }, [cashInput, upiInput, cartTotalMinor]);

    const addToCart = (item: OfflineCatalogItem) => {
        setCart((prev) => {
            const existing = prev.find((c) => c.item.id === item.id);
            if (existing) {
                return prev.map((c) => (c.item.id === item.id ? { ...c, qty: c.qty + 1 } : c));
            }
            return [...prev, { item, qty: 1 }];
        });
    };

    const parkCurrentBill = () => {
        if (cart.length === 0) return;
        const label = parties.find((p) => String(p.id) === partyId)?.name ?? `Walk-in #${parkedBills.length + 1}`;
        setParkedBills((prev) => [
            {
                id: `${Date.now()}`,
                label,
                partyId,
                cart,
                parkedAt: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }),
            },
            ...prev,
        ]);
        setCart([]);
        setCashInput('');
        setUpiInput('');
        setPartyId('');
        setStatusNote(`Parked bill for "${label}" (${cart.length} items).`);
    };

    const resumeParkedBill = (id: string) => {
        const found = parkedBills.find((b) => b.id === id);
        if (!found) return;
        setCart(found.cart);
        setPartyId(found.partyId);
        setParkedBills((prev) => prev.filter((b) => b.id !== id));
    };

    const onSearchKeyDown = (e: React.KeyboardEvent<HTMLInputElement>) => {
        if (e.key === 'Enter' && search.trim()) {
            e.preventDefault();
            const exact = items.find(
                (i) => i.barcode === search.trim() || i.sku.toLowerCase() === search.trim().toLowerCase()
            );
            if (exact) {
                addToCart(exact);
                setSearch('');
            }
        }
    };

    const syncPending = () => {
        if (!isOnline || pendingBills.length === 0) return;
        const keys = pendingBills.map((b) => b.idempotency_key);
        router.post(
            '/pos/sync-offline',
            {
                company_id: company.id,
                bills: pendingBills.map((b) => ({
                    idempotency_key: b.idempotency_key,
                    offline_bill_no: b.offline_bill_no,
                    pos_session_id: b.pos_session_id,
                    bill_date: b.bill_date,
                    party_id: b.party_id,
                    items: b.items,
                    payments: b.payments,
                })),
            },
            {
                onSuccess: async () => {
                    await clearSyncedOfflinePosBills(keys);
                    await refreshQueue();
                    setStatusNote(`Synced ${keys.length} offline bill(s) cleanly.`);
                },
            }
        );
    };

    const checkout = async () => {
        if (!posSession || cart.length === 0) return;

        const cashMinor = Math.round((Number(cashInput) || 0) * 100);
        const upiMinor = Math.round((Number(upiInput) || 0) * 100);
        const payments: Array<{ method: 'CASH' | 'UPI' | 'CARD'; amount_minor: number }> = [];

        if (cashMinor === 0 && upiMinor === 0) {
            payments.push({ method: 'CASH', amount_minor: cartTotalMinor });
        } else {
            if (cashMinor > 0) payments.push({ method: 'CASH', amount_minor: cashMinor });
            if (upiMinor > 0) payments.push({ method: 'UPI', amount_minor: upiMinor });
        }

        const key = generateIdempotencyKey();
        const billPayload: QueuedOfflinePosBill = {
            idempotency_key: key,
            offline_bill_no: `OFF-${Date.now().toString().slice(-6)}`,
            pos_session_id: posSession.id,
            bill_date: defaultDate,
            party_id: partyId ? Number(partyId) : null,
            items: cart.map((c) => ({
                item_id: c.item.id,
                quantity: String(c.qty),
                unit_price_minor: c.item.selling_price_minor,
                tax_inclusive: true,
            })),
            payments,
            grand_total_minor: cartTotalMinor,
            created_at: new Date().toISOString(),
        };

        const receiptSnapshot = {
            billNo: billPayload.offline_bill_no,
            date: billPayload.bill_date,
            totalMinor: billPayload.grand_total_minor,
            lines: cart.map((c) => ({
                name: c.item.name,
                qty: c.qty,
                priceMinor: c.item.selling_price_minor,
            })),
        };

        if (isOnline) {
            router.post(
                '/pos/sync-offline',
                {
                    company_id: company.id,
                    bills: [
                        {
                            idempotency_key: billPayload.idempotency_key,
                            offline_bill_no: billPayload.offline_bill_no,
                            pos_session_id: billPayload.pos_session_id,
                            bill_date: billPayload.bill_date,
                            party_id: billPayload.party_id,
                            items: billPayload.items,
                            payments: billPayload.payments,
                        },
                    ],
                },
                {
                    onSuccess: () => {
                        setCart([]);
                        setCashInput('');
                        setUpiInput('');
                        setReceiptPreview(receiptSnapshot);
                        setStatusNote('Bill posted online & thermal receipt ready to print.');
                    },
                }
            );
            return;
        }

        await enqueueOfflinePosBill(billPayload);
        await refreshQueue();
        setCart([]);
        setCashInput('');
        setUpiInput('');
        setReceiptPreview(receiptSnapshot);
        setStatusNote(`Saved offline (${billPayload.offline_bill_no}) in IndexedDB — will sync when online.`);
    };

    const setExactTender = (mode: 'CASH' | 'UPI' | 'SPLIT') => {
        const total = (cartTotalMinor / 100).toFixed(2);
        if (mode === 'CASH') {
            setCashInput(total);
            setUpiInput('');
        } else if (mode === 'UPI') {
            setCashInput('');
            setUpiInput(total);
        } else {
            const half = (cartTotalMinor / 200).toFixed(2);
            const rest = ((cartTotalMinor - Math.round(Number(half) * 100)) / 100).toFixed(2);
            setCashInput(half);
            setUpiInput(rest);
        }
    };

    return (
        <AppShell hideSidebar title={`POS Counter ${posSession ? `· ${posSession.counter_code}` : ''}`}>
            <div className="space-y-4">
                {/* Dark Terminal Status Ribbon */}
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-slate-950 px-5 py-3.5 text-white shadow-sm">
                    <div className="flex items-center gap-3">
                        <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-500 text-slate-950">
                            <ShoppingCart className="h-5 w-5" />
                        </div>
                        <div>
                            <div className="flex items-center gap-2">
                                <h1 className="text-base font-extrabold tracking-tight">
                                    Retail Touch POS {posSession ? `· ${posSession.counter_code}` : ''}
                                </h1>
                                <span
                                    className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-bold ${
                                        isOnline ? 'bg-emerald-500/20 text-emerald-300' : 'bg-amber-500/20 text-amber-300'
                                    }`}
                                >
                                    {isOnline ? <Wifi className="h-3 w-3" /> : <WifiOff className="h-3 w-3" />}
                                    <span>{isOnline ? 'Online · Live Sync' : 'Offline Mode · PWA'}</span>
                                </span>
                            </div>
                            <p className="text-[11px] text-slate-400">
                                {company.name} · {activeBranch.name} · Press Enter after barcode scan to add fast
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={() => setForceOffline((v) => !v)}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-white/15 bg-white/10 px-3 py-1.5 text-xs font-semibold text-slate-200 hover:bg-white/20 cursor-pointer"
                        >
                            <CloudOff className="h-3.5 w-3.5" />
                            <span>{forceOffline ? 'Go Online' : 'Offline Mode'}</span>
                        </button>

                        {pendingBills.length > 0 && (
                            <button
                                type="button"
                                onClick={syncPending}
                                disabled={!isOnline}
                                className="inline-flex items-center gap-1.5 rounded-lg bg-indigo-500 px-3 py-1.5 text-xs font-bold text-white hover:bg-indigo-400 disabled:opacity-50 cursor-pointer"
                            >
                                <CloudUpload className="h-3.5 w-3.5" />
                                <span>Sync ({pendingBills.length})</span>
                            </button>
                        )}

                        {posSession ? (
                            <button
                                type="button"
                                onClick={() => {
                                    setCountedCash((posSession.expected_cash_minor / 100).toFixed(2));
                                    setCloseModalOpen(true);
                                }}
                                className="inline-flex items-center gap-1.5 rounded-lg bg-rose-500/20 px-3 py-1.5 text-xs font-bold text-rose-200 ring-1 ring-rose-400/40 hover:bg-rose-500/30 cursor-pointer"
                            >
                                <Lock className="h-3.5 w-3.5" />
                                <span>Close Shift ({posSession.counter_code})</span>
                            </button>
                        ) : (
                            <button
                                type="button"
                                onClick={() =>
                                    router.post('/pos/sessions/open', {
                                        company_id: company.id,
                                        branch_id: activeBranch.id,
                                        financial_year_id: activeFy.id,
                                        godown_id: godowns[0]?.id ?? null,
                                        counter_code: 'CTR-1',
                                        opening_cash: '1000.00',
                                    })
                                }
                                className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-500 px-3.5 py-1.5 text-xs font-bold text-slate-950 hover:bg-emerald-400 cursor-pointer"
                            >
                                <CheckCircle2 className="h-3.5 w-3.5" />
                                <span>Open POS Shift</span>
                            </button>
                        )}
                    </div>
                </div>

                {statusNote && (
                    <div className="rounded-xl border border-sky-200 bg-sky-50 px-4 py-2 text-xs font-semibold text-sky-900">
                        {statusNote}
                    </div>
                )}

                {!posSession && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs font-semibold text-amber-900">
                        <span>No active counter shift open. Open a counter session above or with 1 click to bill customers.</span>
                        <button
                            type="button"
                            onClick={() =>
                                router.post('/pos/sessions/open', {
                                    company_id: company.id,
                                    branch_id: activeBranch.id,
                                    financial_year_id: activeFy.id,
                                    godown_id: godowns[0]?.id ?? null,
                                    counter_code: 'CTR-1',
                                    opening_cash: '1000.00',
                                })
                            }
                            className="rounded-lg bg-amber-600 px-3.5 py-1.5 font-bold text-white hover:bg-amber-700 cursor-pointer"
                        >
                            1-Click Open Counter (CTR-1)
                        </button>
                    </div>
                )}

                {/* Fluid Split-Pane Counter */}
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-12 items-start">
                    {/* Left Catalog & Barcode Grid */}
                    <div className="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs lg:col-span-7 xl:col-span-8">
                        <div className="flex flex-wrap items-center justify-between gap-2.5">
                            <div className="flex flex-1 items-center gap-2.5 rounded-xl border border-slate-300 bg-slate-50/70 px-3.5 py-2.5 focus-within:border-indigo-500 focus-within:bg-white focus-within:ring-2 focus-within:ring-indigo-500/20">
                                <Barcode className="h-4 w-4 shrink-0 text-slate-500" />
                                <input
                                    autoFocus
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    onKeyDown={onSearchKeyDown}
                                    placeholder="Scan barcode or search SKU / product name (Enter adds exact match)..."
                                    className="w-full bg-transparent text-sm text-slate-900 outline-none placeholder:text-slate-400"
                                />
                            </div>
                            <div className="inline-flex rounded-xl bg-slate-100 p-1 text-xs font-semibold">
                                {([
                                    { key: 'ALL', label: `All (${items.length})` },
                                    { key: 'IN_STOCK', label: 'In Stock' },
                                    { key: 'LOW', label: 'Low Stock' },
                                ] as const).map((f) => (
                                    <button
                                        key={f.key}
                                        type="button"
                                        onClick={() => setStockFilter(f.key)}
                                        className={`rounded-lg px-2.5 py-1.5 transition cursor-pointer ${
                                            stockFilter === f.key ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
                                        }`}
                                    >
                                        {f.label}
                                    </button>
                                ))}
                            </div>
                        </div>

                        {parkedBills.length > 0 && (
                            <div className="flex flex-wrap items-center gap-2 rounded-xl border border-amber-200 bg-amber-50/70 px-3 py-2 text-xs">
                                <span className="font-bold text-amber-900">Parked Bills ({parkedBills.length}):</span>
                                {parkedBills.map((pb) => (
                                    <button
                                        key={pb.id}
                                        type="button"
                                        onClick={() => resumeParkedBill(pb.id)}
                                        className="inline-flex items-center gap-1 rounded-lg bg-white px-2.5 py-1 font-semibold text-amber-900 shadow-xs ring-1 ring-amber-200 hover:bg-amber-100 cursor-pointer"
                                    >
                                        <PlayCircle className="h-3.5 w-3.5 text-amber-600" />
                                        <span>{pb.label} ({pb.cart.length}) · {pb.parkedAt}</span>
                                    </button>
                                ))}
                            </div>
                        )}

                        <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3 md:grid-cols-4 2xl:grid-cols-5">
                            {filteredItems.map((it) => {
                                const qty = Number(it.stock_qty);
                                return (
                                    <button
                                        key={it.id}
                                        type="button"
                                        onClick={() => addToCart(it)}
                                        className="group flex flex-col justify-between rounded-xl border border-slate-200 bg-white p-3 text-left transition hover:border-emerald-500 hover:bg-emerald-50/30 hover:shadow-sm active:scale-[0.98] cursor-pointer"
                                    >
                                        <div>
                                            <div className="flex items-start justify-between gap-1">
                                                <span className="font-mono text-[10px] font-semibold text-slate-400">{it.sku}</span>
                                                <span
                                                    className={`rounded px-1.5 py-0.5 text-[10px] font-bold ${
                                                        qty <= 0
                                                            ? 'bg-rose-50 text-rose-700'
                                                            : qty <= 5
                                                            ? 'bg-amber-50 text-amber-800'
                                                            : 'bg-emerald-50 text-emerald-700'
                                                    }`}
                                                >
                                                    {qty} {it.unit}
                                                </span>
                                            </div>
                                            <div className="mt-1.5 line-clamp-2 text-xs font-bold text-slate-900 group-hover:text-emerald-950">
                                                {it.name}
                                            </div>
                                        </div>
                                        <div className="mt-3 flex items-center justify-between border-t border-slate-100 pt-2">
                                            <span className="font-mono text-sm font-extrabold tabular-nums text-emerald-700">
                                                {fmtINR(it.selling_price_minor)}
                                            </span>
                                            <span className="text-[10px] font-medium text-slate-400">
                                                GST {(it.gst_rate_bps / 100).toFixed(0)}%
                                            </span>
                                        </div>
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    {/* Right Sticky Checkout & Receipt Terminal */}
                    <div className="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs lg:sticky lg:top-18 lg:col-span-5 xl:col-span-4">
                        <div className="flex items-center justify-between border-b border-slate-100 pb-3">
                            <div>
                                <h2 className="text-sm font-extrabold text-slate-900">Counter Bill ({cart.length} items)</h2>
                                <p className="text-[11px] text-slate-500">{defaultDate}</p>
                            </div>
                            <div className="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    disabled={cart.length === 0}
                                    onClick={parkCurrentBill}
                                    title="Hold / Park bill to serve next customer"
                                    className="inline-flex items-center gap-1 rounded-lg border border-amber-300 bg-amber-50 px-2 py-1 text-[11px] font-semibold text-amber-800 hover:bg-amber-100 disabled:opacity-40 cursor-pointer"
                                >
                                    <PauseCircle className="h-3.5 w-3.5" /> Hold
                                </button>
                                <button
                                    type="button"
                                    disabled={cart.length === 0}
                                    onClick={() => setCart([])}
                                    title="Clear Cart"
                                    className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2 py-1 text-[11px] font-semibold text-slate-600 hover:bg-rose-50 hover:text-rose-700 disabled:opacity-40 cursor-pointer"
                                >
                                    <Trash2 className="h-3.5 w-3.5" /> Clear
                                </button>
                            </div>
                        </div>

                        <select
                            aria-label="Select Customer"
                            value={partyId}
                            onChange={(e) => setPartyId(e.target.value)}
                            className="w-full rounded-xl border border-slate-300 bg-slate-50/70 px-3 py-2 text-xs font-medium text-slate-800"
                        >
                            <option value="">Walk-in Retail Customer</option>
                            {parties.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.name}
                                </option>
                            ))}
                        </select>

                        <div className="max-h-60 divide-y divide-slate-100 overflow-y-auto">
                            {cart.length === 0 && (
                                <div className="py-8 text-center text-xs text-slate-400">
                                    Tap any product card or scan a barcode to start billing
                                </div>
                            )}
                            {cart.map((c) => (
                                <div key={c.item.id} className="flex items-center justify-between gap-2 py-2.5 text-xs">
                                    <div className="min-w-0 flex-1">
                                        <div className="truncate font-semibold text-slate-900">{c.item.name}</div>
                                        <div className="text-[11px] text-slate-500">
                                            {fmtINR(c.item.selling_price_minor)} &times; {c.qty}
                                        </div>
                                    </div>
                                    <div className="flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setCart((p) =>
                                                    p
                                                        .map((r) => (r.item.id === c.item.id ? { ...r, qty: r.qty - 1 } : r))
                                                        .filter((r) => r.qty > 0)
                                                )
                                            }
                                            className="rounded-md bg-slate-100 p-1 hover:bg-slate-200 cursor-pointer"
                                        >
                                            <Minus className="h-3 w-3" />
                                        </button>
                                        <span className="w-6 text-center font-mono font-bold tabular-nums">{c.qty}</span>
                                        <button
                                            type="button"
                                            onClick={() => addToCart(c.item)}
                                            className="rounded-md bg-slate-100 p-1 hover:bg-slate-200 cursor-pointer"
                                        >
                                            <Plus className="h-3 w-3" />
                                        </button>
                                        <span className="ml-1 w-16 text-right font-mono font-bold tabular-nums text-slate-900">
                                            {fmtINR(Math.round(c.item.selling_price_minor * c.qty))}
                                        </span>
                                    </div>
                                </div>
                            ))}
                        </div>

                        {/* Dark Totals & Payment Card */}
                        <div className="rounded-xl bg-slate-900 p-4 text-white space-y-1.5">
                            <div className="flex justify-between text-[11px] text-slate-400">
                                <span>Incl. GST Tax (Est.)</span>
                                <span className="font-mono tabular-nums">{fmtINR(cartTaxApproxMinor)}</span>
                            </div>
                            <div className="flex items-baseline justify-between">
                                <span className="text-xs font-semibold text-slate-300">PAYABLE TOTAL</span>
                                <span className="font-mono text-2xl font-extrabold tabular-nums text-emerald-400">
                                    {fmtINR(cartTotalMinor)}
                                </span>
                            </div>
                        </div>

                        <div className="space-y-2">
                            <div className="flex items-center gap-1.5 text-[11px] font-semibold">
                                <button type="button" onClick={() => setExactTender('CASH')} className="inline-flex flex-1 items-center justify-center gap-1 rounded-lg border border-slate-300 py-1.5 text-slate-700 hover:bg-slate-50 cursor-pointer">
                                    <Wallet className="h-3 w-3 text-emerald-600" /> Exact Cash
                                </button>
                                <button type="button" onClick={() => setExactTender('UPI')} className="inline-flex flex-1 items-center justify-center gap-1 rounded-lg border border-slate-300 py-1.5 text-slate-700 hover:bg-slate-50 cursor-pointer">
                                    <Smartphone className="h-3 w-3 text-indigo-600" /> Exact UPI
                                </button>
                                <button type="button" onClick={() => setExactTender('SPLIT')} className="inline-flex flex-1 items-center justify-center gap-1 rounded-lg border border-slate-300 py-1.5 text-slate-700 hover:bg-slate-50 cursor-pointer">
                                    <CreditCard className="h-3 w-3 text-amber-600" /> 50/50 Split
                                </button>
                            </div>

                            <div className="grid grid-cols-2 gap-2">
                                <label className="block space-y-1">
                                    <span className="block text-[10px] font-bold uppercase text-slate-500">Cash Tendered (₹)</span>
                                    <input
                                        type="number"
                                        step="0.01"
                                        placeholder="Auto Full"
                                        value={cashInput}
                                        onChange={(e) => setCashInput(e.target.value)}
                                        className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs"
                                    />
                                </label>
                                <label className="block space-y-1">
                                    <span className="block text-[10px] font-bold uppercase text-slate-500">UPI / Card (₹)</span>
                                    <input
                                        type="number"
                                        step="0.01"
                                        placeholder="0.00"
                                        value={upiInput}
                                        onChange={(e) => setUpiInput(e.target.value)}
                                        className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs"
                                    />
                                </label>
                            </div>

                            {tenderSummary.changeMinor > 0 && (
                                <div className="flex justify-between rounded-lg bg-emerald-50 px-3 py-1.5 text-xs font-bold text-emerald-800">
                                    <span>Change to Return</span>
                                    <span className="font-mono">{fmtINR(tenderSummary.changeMinor)}</span>
                                </div>
                            )}
                            {tenderSummary.shortMinor > 0 && (
                                <div className="flex justify-between rounded-lg bg-rose-50 px-3 py-1.5 text-xs font-bold text-rose-700">
                                    <span>Balance Due</span>
                                    <span className="font-mono">{fmtINR(tenderSummary.shortMinor)}</span>
                                </div>
                            )}
                        </div>

                        <button
                            type="button"
                            disabled={!posSession || cart.length === 0}
                            onClick={checkout}
                            className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 py-3 text-sm font-extrabold text-white shadow-sm transition hover:bg-emerald-700 disabled:opacity-40 cursor-pointer"
                        >
                            <Printer className="h-4 w-4" />
                            <span>{isOnline ? 'Complete Sale & Print Bill' : 'Save Offline Receipt'}</span>
                        </button>

                        {pendingBills.length > 0 && (
                            <div className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs">
                                <div className="mb-1 flex items-center justify-between font-bold text-amber-900">
                                    <span>Offline Queue ({pendingBills.length})</span>
                                    <RefreshCw className="h-3.5 w-3.5" />
                                </div>
                                {pendingBills.map((b) => (
                                    <div key={b.idempotency_key} className="flex justify-between text-amber-800">
                                        <span>{b.offline_bill_no}</span>
                                        <span className="font-mono">{fmtINR(b.grand_total_minor)}</span>
                                    </div>
                                ))}
                            </div>
                        )}

                        <div className="border-t border-slate-100 pt-3">
                            <div className="mb-2 text-xs font-bold text-slate-700">Recent Synced Bills</div>
                            <div className="max-h-36 space-y-1.5 overflow-y-auto text-xs">
                                {posInvoices.map((inv) => (
                                    <div key={inv.id} className="flex items-center justify-between text-slate-600">
                                        <span className="font-mono font-medium">{inv.receipt_no}</span>
                                        <div className="flex items-center gap-2">
                                            <span className="font-mono font-bold text-slate-900">{fmtINR(inv.grand_total_minor)}</span>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setReceiptPreview({
                                                        billNo: inv.receipt_no,
                                                        date: inv.bill_date,
                                                        totalMinor: inv.grand_total_minor,
                                                        lines: [],
                                                    })
                                                }
                                                className="rounded bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-700 hover:bg-slate-200 cursor-pointer"
                                            >
                                                Print
                                            </button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {closeModalOpen && posSession && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(
                                `/pos/sessions/${posSession.id}/close`,
                                { counted_cash: countedCash },
                                {
                                    onSuccess: () => setCloseModalOpen(false),
                                }
                            );
                        }}
                        className="w-full max-w-sm rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl space-y-3"
                    >
                        <h3 className="text-sm font-bold text-slate-900">
                            Close POS Shift · {posSession.counter_code}
                        </h3>
                        <div className="rounded-xl bg-slate-50 px-3 py-2 text-xs text-slate-600">
                            Expected Drawer Cash:{' '}
                            <span className="font-bold text-slate-900">{fmtINR(posSession.expected_cash_minor)}</span>
                        </div>
                        <div>
                            <label className="mb-1 block text-xs font-semibold text-slate-600">
                                Counted Cash in Drawer (₹)
                            </label>
                            <input
                                type="number"
                                step="0.01"
                                min="0"
                                required
                                value={countedCash}
                                onChange={(e) => setCountedCash(e.target.value)}
                                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                            />
                        </div>
                        <div className="flex gap-2">
                            <button
                                type="submit"
                                className="flex-1 rounded-xl bg-rose-600 py-2 text-xs font-bold text-white hover:bg-rose-700 cursor-pointer"
                            >
                                Confirm Close Shift
                            </button>
                            <button
                                type="button"
                                onClick={() => setCloseModalOpen(false)}
                                className="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 cursor-pointer"
                            >
                                Cancel
                            </button>
                        </div>
                    </form>
                </div>
            )}

            {receiptPreview && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <div className="w-full max-w-xs rounded-2xl bg-white p-4 font-mono text-xs space-y-2 shadow-2xl">
                        <div className="text-center border-b border-dashed pb-2">
                            <div className="text-sm font-bold">{company.name}</div>
                            <div className="text-[11px] text-slate-500">{activeBranch.name}</div>
                            <div className="mt-1">Receipt: {receiptPreview.billNo}</div>
                            <div className="text-[11px] text-slate-500">Date: {receiptPreview.date}</div>
                        </div>
                        {receiptPreview.lines.length > 0 && (
                            <div className="space-y-1 border-b border-dashed pb-2">
                                {receiptPreview.lines.map((l, idx) => (
                                    <div key={idx} className="flex justify-between">
                                        <span>{l.name} x{l.qty}</span>
                                        <span>{fmtINR(Math.round(l.priceMinor * Number(l.qty)))}</span>
                                    </div>
                                ))}
                            </div>
                        )}
                        <div className="flex justify-between text-sm font-bold">
                            <span>GRAND TOTAL</span>
                            <span>{fmtINR(receiptPreview.totalMinor)}</span>
                        </div>
                        <div className="text-center text-[10px] text-slate-500 pt-1">Thank you! Visit Again</div>
                        <div className="no-print flex gap-2 pt-2 font-sans">
                            <button
                                type="button"
                                onClick={() => window.print()}
                                className="flex-1 rounded-lg bg-slate-900 py-1.5 font-bold text-white cursor-pointer"
                            >
                                Print 80mm Receipt
                            </button>
                            <button
                                type="button"
                                onClick={() => setReceiptPreview(null)}
                                className="rounded-lg bg-slate-100 px-3 py-1.5 font-semibold text-slate-700 cursor-pointer"
                            >
                                Close
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </AppShell>
    );
}
