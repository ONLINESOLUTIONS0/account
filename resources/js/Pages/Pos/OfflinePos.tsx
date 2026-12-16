import React, { useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { Barcode, CloudOff, CloudUpload, Lock, Minus, Plus, Printer, RefreshCw, ShoppingCart, Wifi, WifiOff } from 'lucide-react';
import AppShell from '../../Components/AppShell';
import SimpleNav from '../../Components/SimpleNav';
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
    const [cart, setCart] = useState<CartLine[]>([]);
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
        if (!q) return items;
        return items.filter(
            (i) =>
                i.name.toLowerCase().includes(q) ||
                i.sku.toLowerCase().includes(q) ||
                (i.barcode ?? '').toLowerCase().includes(q)
        );
    }, [items, search]);

    const cartTotalMinor = useMemo(
        () => cart.reduce((acc, c) => acc + Math.round(c.item.selling_price_minor * c.qty), 0),
        [cart]
    );

    const addToCart = (item: OfflineCatalogItem) => {
        setCart((prev) => {
            const existing = prev.find((c) => c.item.id === item.id);
            if (existing) {
                return prev.map((c) => (c.item.id === item.id ? { ...c, qty: c.qty + 1 } : c));
            }
            return [...prev, { item, qty: 1 }];
        });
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

    return (
        <AppShell>
            <div className="space-y-4">
                <SimpleNav />
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4">
                    <div className="flex items-center gap-3">
                        <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-600 text-white">
                            <ShoppingCart className="h-5 w-5" />
                        </div>
                        <div>
                            <h1 className="text-lg font-extrabold text-slate-900">
                                Retail POS Counter {posSession ? `· ${posSession.counter_code}` : ''}
                            </h1>
                            <p className="text-xs text-slate-500">
                                Scan barcode or tap items · Works even without internet (IndexedDB PWA)
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <span
                            className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold ${
                                isOnline ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900'
                            }`}
                        >
                            {isOnline ? <Wifi className="h-3.5 w-3.5" /> : <WifiOff className="h-3.5 w-3.5" />}
                            <span>{isOnline ? 'Online · Live Sync' : 'Offline Mode · Local Queue'}</span>
                        </span>

                        <button
                            type="button"
                            onClick={() => setForceOffline((v) => !v)}
                            className="inline-flex items-center gap-1 rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer"
                        >
                            <CloudOff className="h-3.5 w-3.5" />
                            <span>{forceOffline ? 'Resume Online' : 'Test Offline'}</span>
                        </button>

                        {pendingBills.length > 0 && (
                            <button
                                type="button"
                                onClick={syncPending}
                                disabled={!isOnline}
                                className="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-indigo-700 disabled:opacity-50 cursor-pointer"
                            >
                                <CloudUpload className="h-3.5 w-3.5" />
                                <span>Sync Queue ({pendingBills.length})</span>
                            </button>
                        )}
                        {posSession && (
                            <button
                                type="button"
                                onClick={() => {
                                    setCountedCash((posSession.expected_cash_minor / 100).toFixed(2));
                                    setCloseModalOpen(true);
                                }}
                                className="inline-flex items-center gap-1.5 rounded-lg border border-rose-300 bg-rose-50 px-3 py-1.5 text-xs font-bold text-rose-800 hover:bg-rose-100 cursor-pointer"
                            >
                                <Lock className="h-3.5 w-3.5" />
                                <span>Close Shift ({posSession.counter_code})</span>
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
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm font-semibold text-amber-900">
                        <span>No open POS session found. Open a counter session to start billing.</span>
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
                            className="rounded-xl bg-amber-600 px-4 py-2 text-xs font-bold text-white hover:bg-amber-700 cursor-pointer"
                        >
                            1-Click Open POS Counter
                        </button>
                    </div>
                )}

                <div className="grid gap-4 lg:grid-cols-3">
                    {/* Left: Barcode & Product Catalog */}
                    <div className="space-y-3 rounded-2xl border border-slate-200 bg-white p-4 lg:col-span-2">
                        <div className="flex items-center gap-2 rounded-xl border border-slate-300 px-3 py-2">
                            <Barcode className="h-4 w-4 text-slate-500" />
                            <input
                                autoFocus
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                onKeyDown={onSearchKeyDown}
                                placeholder="Scan barcode or search item / SKU (Press Enter on barcode match)..."
                                className="w-full text-sm outline-none"
                            />
                        </div>

                        <div className="grid gap-2.5 sm:grid-cols-2 md:grid-cols-3">
                            {filteredItems.map((it) => (
                                <button
                                    key={it.id}
                                    type="button"
                                    onClick={() => addToCart(it)}
                                    className="rounded-xl border border-slate-200 p-3 text-left transition hover:border-emerald-500 hover:bg-emerald-50/40 cursor-pointer"
                                >
                                    <div className="font-bold text-slate-900 text-sm">{it.name}</div>
                                    <div className="mt-0.5 font-mono text-[11px] text-slate-500">{it.sku}</div>
                                    <div className="mt-2 flex items-center justify-between text-xs">
                                        <span className="font-extrabold text-emerald-700">
                                            {fmtINR(it.selling_price_minor)}
                                        </span>
                                        <span className="text-slate-500">Qty: {Number(it.stock_qty)}</span>
                                    </div>
                                </button>
                            ))}
                        </div>
                    </div>

                    {/* Right: Cart & Split Tender */}
                    <div className="space-y-4 rounded-2xl border border-slate-200 bg-white p-4">
                        <h2 className="text-base font-bold text-slate-900">Current Counter Bill</h2>

                        <select
                            value={partyId}
                            onChange={(e) => setPartyId(e.target.value)}
                            className="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"
                        >
                            <option value="">Walk-in Retail Customer</option>
                            {parties.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.name}
                                </option>
                            ))}
                        </select>

                        <div className="max-h-56 divide-y divide-slate-100 overflow-y-auto">
                            {cart.length === 0 && (
                                <p className="py-6 text-center text-xs text-slate-500">Tap an item to add to bill</p>
                            )}
                            {cart.map((c) => (
                                <div key={c.item.id} className="flex items-center justify-between py-2 text-xs">
                                    <div>
                                        <div className="font-semibold text-slate-900">{c.item.name}</div>
                                        <div className="text-slate-500">{fmtINR(c.item.selling_price_minor)} each</div>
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
                                            className="rounded bg-slate-100 p-1 cursor-pointer"
                                        >
                                            <Minus className="h-3 w-3" />
                                        </button>
                                        <span className="w-5 text-center font-bold">{c.qty}</span>
                                        <button
                                            type="button"
                                            onClick={() => addToCart(c.item)}
                                            className="rounded bg-slate-100 p-1 cursor-pointer"
                                        >
                                            <Plus className="h-3 w-3" />
                                        </button>
                                    </div>
                                </div>
                            ))}
                        </div>

                        <div className="rounded-xl bg-slate-900 p-3 text-white">
                            <div className="text-xs text-slate-300">Grand Total (Tax Incl.)</div>
                            <div className="text-2xl font-extrabold text-emerald-400">{fmtINR(cartTotalMinor)}</div>
                        </div>

                        <div className="grid grid-cols-2 gap-2">
                            <input
                                type="number"
                                step="0.01"
                                placeholder="Cash ₹ (auto full)"
                                value={cashInput}
                                onChange={(e) => setCashInput(e.target.value)}
                                className="rounded-xl border border-slate-300 px-3 py-2 text-xs"
                            />
                            <input
                                type="number"
                                step="0.01"
                                placeholder="UPI ₹"
                                value={upiInput}
                                onChange={(e) => setUpiInput(e.target.value)}
                                className="rounded-xl border border-slate-300 px-3 py-2 text-xs"
                            />
                        </div>

                        <button
                            type="button"
                            disabled={!posSession || cart.length === 0}
                            onClick={checkout}
                            className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 py-3 text-sm font-bold text-white hover:bg-emerald-700 disabled:opacity-50 cursor-pointer"
                        >
                            <Printer className="h-4 w-4" />
                            <span>{isOnline ? 'Complete & Print Receipt' : 'Save Offline Receipt'}</span>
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
                                        <span>{fmtINR(b.grand_total_minor)}</span>
                                    </div>
                                ))}
                            </div>
                        )}

                        <div className="border-t border-slate-200 pt-3">
                            <div className="mb-2 text-xs font-bold text-slate-700">Recent Synced Receipts</div>
                            <div className="max-h-36 space-y-1 overflow-y-auto text-xs">
                                {posInvoices.map((inv) => (
                                    <div key={inv.id} className="flex items-center justify-between text-slate-600">
                                        <span className="font-mono">{inv.receipt_no}</span>
                                        <div className="flex items-center gap-2">
                                            <span className="font-semibold text-slate-900">{fmtINR(inv.grand_total_minor)}</span>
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
                                                className="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-700 cursor-pointer"
                                            >
                                                Print
                                            </button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                        {posSession && (
                            <button
                                type="button"
                                onClick={() => {
                                    setCountedCash((posSession.expected_cash_minor / 100).toFixed(2));
                                    setCloseModalOpen(true);
                                }}
                                className="inline-flex items-center gap-1.5 rounded-lg border border-rose-300 bg-rose-50 px-3 py-1.5 text-xs font-bold text-rose-800 hover:bg-rose-100 cursor-pointer"
                            >
                                <Lock className="h-3.5 w-3.5" />
                                <span>Close Shift ({posSession.counter_code})</span>
                            </button>
                        )}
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
                        <div className="flex gap-2 pt-2 font-sans">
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
                        {posSession && (
                            <button
                                type="button"
                                onClick={() => {
                                    setCountedCash((posSession.expected_cash_minor / 100).toFixed(2));
                                    setCloseModalOpen(true);
                                }}
                                className="inline-flex items-center gap-1.5 rounded-lg border border-rose-300 bg-rose-50 px-3 py-1.5 text-xs font-bold text-rose-800 hover:bg-rose-100 cursor-pointer"
                            >
                                <Lock className="h-3.5 w-3.5" />
                                <span>Close Shift ({posSession.counter_code})</span>
                            </button>
                        )}
                    </div>
                </div>
            )}
        </AppShell>
    );
}
