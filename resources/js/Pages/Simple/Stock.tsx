import React, { useEffect, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, PlusCircle } from 'lucide-react';
import AppShell, { type SharedProps } from '../../Components/AppShell';
import { getLabels } from '../../i18n/labels';
import { resolveCategoryMeta } from '../../lib/businessCategories';
import { fmtINR } from '../../lib/format';

export default function Stock({
    stockSummary,
    godowns,
}: {
    stockSummary: {
        total_valuation_minor: number;
        items: Array<{
            item_id: number;
            sku: string;
            name: string;
            unit_code: string;
            qty_on_hand: string;
            valuation_minor: number;
            below_reorder: boolean;
        }>;
    };
    godowns: Array<{ id: number; code: string; name: string }>;
}) {
    const { auth, tenant } = usePage().props as unknown as SharedProps;
    const t = getLabels(auth?.user?.locale);
    const categoryMeta = resolveCategoryMeta(tenant?.company?.business_category, tenant?.categories);

    const [mode, setMode] = useState<'NEW_ITEM' | 'ADD_STOCK'>('NEW_ITEM');
    const [form, setForm] = useState({
        item_id: String(stockSummary.items[0]?.item_id ?? ''),
        name: '',
        category: '',
        selling_price: '',
        cost_price: '',
        gst_rate_pct: '18',
        qty: '10',
        godown_id: String(godowns[0]?.id ?? ''),
    });

    useEffect(() => {
        if (!form.item_id && stockSummary.items[0]) {
            setForm((p) => ({ ...p, item_id: String(stockSummary.items[0].item_id) }));
        }
    }, [stockSummary.items, form.item_id]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        router.post('/simple/stock', {
            action_mode: mode,
            item_id: mode === 'ADD_STOCK' ? Number(form.item_id) : null,
            name: form.name,
            category: mode === 'NEW_ITEM' && form.category ? form.category : null,
            selling_price: form.selling_price,
            cost_price: form.cost_price || null,
            gst_rate_pct: Number(form.gst_rate_pct),
            qty: Number(form.qty),
            godown_id: form.godown_id ? Number(form.godown_id) : null,
        });
    };

    return (
        <AppShell title={t.stockCheck}>
            <div className="space-y-5">
                <div className="flex items-center justify-between">
                    <Link
                        href="/simple"
                        className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 hover:text-slate-900"
                    >
                        <ArrowLeft className="h-3.5 w-3.5" />
                        <span>{t.backHome}</span>
                    </Link>
                    <span className="rounded-full bg-violet-50 px-3 py-1 text-xs font-bold text-violet-800">
                        Valuation: {fmtINR(stockSummary.total_valuation_minor)}
                    </span>
                </div>

                <div className="grid gap-6 lg:grid-cols-3">
                    <form onSubmit={submit} className="space-y-4 rounded-2xl border border-slate-200 bg-white p-6">
                        <div className="flex rounded-xl bg-slate-100 p-1 text-xs font-semibold">
                            <button
                                type="button"
                                onClick={() => setMode('NEW_ITEM')}
                                className={`flex-1 rounded-lg py-2 cursor-pointer ${
                                    mode === 'NEW_ITEM' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
                                }`}
                            >
                                + New Item
                            </button>
                            <button
                                type="button"
                                onClick={() => setMode('ADD_STOCK')}
                                className={`flex-1 rounded-lg py-2 cursor-pointer ${
                                    mode === 'ADD_STOCK' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
                                }`}
                            >
                                + Add Stock
                            </button>
                        </div>

                        {mode === 'NEW_ITEM' ? (
                            <>
                                <input
                                    required
                                    placeholder="Item Name (e.g. Basmati Rice 5kg)"
                                    value={form.name}
                                    onChange={(e) => setForm((p) => ({ ...p, name: e.target.value }))}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                                />
                                <div>
                                    <input
                                        list="simple-item-categories"
                                        placeholder={`Item Category (e.g. ${categoryMeta.item_categories[0] ?? 'General'})`}
                                        value={form.category}
                                        onChange={(e) => setForm((p) => ({ ...p, category: e.target.value }))}
                                        className="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                                    />
                                    <datalist id="simple-item-categories">
                                        {categoryMeta.item_categories.map((cat) => (
                                            <option key={cat} value={cat} />
                                        ))}
                                    </datalist>
                                </div>
                                <div className="grid grid-cols-2 gap-2">
                                    <input
                                        type="number"
                                        step="0.01"
                                        required
                                        placeholder="Selling Price ₹"
                                        value={form.selling_price}
                                        onChange={(e) => setForm((p) => ({ ...p, selling_price: e.target.value }))}
                                        className="rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                                    />
                                    <input
                                        type="number"
                                        step="0.01"
                                        placeholder="Cost Price ₹"
                                        value={form.cost_price}
                                        onChange={(e) => setForm((p) => ({ ...p, cost_price: e.target.value }))}
                                        className="rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                                    />
                                </div>
                            </>
                        ) : (
                            <>
                                <select
                                    required
                                    value={form.item_id}
                                    onChange={(e) => setForm((p) => ({ ...p, item_id: e.target.value }))}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                                >
                                    {stockSummary.items.length === 0 && <option value="">Add an item first</option>}
                                    {stockSummary.items.map((it) => (
                                        <option key={it.item_id} value={it.item_id}>
                                            {it.name} (In stock: {Number(it.qty_on_hand)})
                                        </option>
                                    ))}
                                </select>
                                <input
                                    type="number"
                                    step="0.01"
                                    placeholder="Unit Cost Price ₹ (Optional)"
                                    value={form.cost_price}
                                    onChange={(e) => setForm((p) => ({ ...p, cost_price: e.target.value }))}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                                />
                            </>
                        )}

                        {godowns.length > 0 && (
                            <select
                                value={form.godown_id}
                                onChange={(e) => setForm((p) => ({ ...p, godown_id: e.target.value }))}
                                className="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                            >
                                {godowns.map((g) => (
                                    <option key={g.id} value={g.id}>Godown: {g.name}</option>
                                ))}
                            </select>
                        )}

                        <div className="grid grid-cols-2 gap-2">
                            <input
                                type="number"
                                step="0.01"
                                min="0.01"
                                required
                                placeholder="Quantity"
                                value={form.qty}
                                onChange={(e) => setForm((p) => ({ ...p, qty: e.target.value }))}
                                className="rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                            />
                            {mode === 'NEW_ITEM' && (
                                <input
                                    type="number"
                                    min="0"
                                    max="40"
                                    placeholder="GST %"
                                    value={form.gst_rate_pct}
                                    onChange={(e) => setForm((p) => ({ ...p, gst_rate_pct: e.target.value }))}
                                    className="rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                                />
                            )}
                        </div>

                        <button
                            type="submit"
                            disabled={mode === 'ADD_STOCK' && !form.item_id}
                            className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-violet-600 py-3 text-sm font-bold text-white hover:bg-violet-700 disabled:opacity-40 cursor-pointer"
                        >
                            <PlusCircle className="h-4 w-4" />
                            <span>{mode === 'NEW_ITEM' ? 'Add Item & Opening Stock' : 'Add Quantity to Stock'}</span>
                        </button>
                    </form>

                    <div className="rounded-2xl border border-slate-200 bg-white p-6 lg:col-span-2">
                        <h2 className="mb-3 text-base font-bold text-slate-900">Your Stock Items</h2>
                        {stockSummary.items.length === 0 && (
                            <p className="py-8 text-center text-sm text-slate-500">No stock items added yet — add your first item on the left.</p>
                        )}
                        <div className="grid gap-3 sm:grid-cols-2">
                            {stockSummary.items.map((it) => {
                                const qty = Number(it.qty_on_hand);
                                const badgeClass =
                                    qty <= 0
                                        ? 'bg-rose-100 text-rose-800'
                                        : it.below_reorder
                                          ? 'bg-amber-100 text-amber-800'
                                          : 'bg-emerald-100 text-emerald-800';
                                const badgeText = qty <= 0 ? 'Out of Stock' : it.below_reorder ? 'Low Stock' : 'In Stock';

                                return (
                                    <div key={it.item_id} className="rounded-xl border border-slate-200 p-4">
                                        <div className="flex items-start justify-between gap-2">
                                            <div>
                                                <div className="font-bold text-slate-900">{it.name}</div>
                                                <div className="font-mono text-xs text-slate-500">{it.sku} · {it.unit_code}</div>
                                            </div>
                                            <span className={`rounded-full px-2.5 py-0.5 text-[11px] font-bold ${badgeClass}`}>
                                                {badgeText}
                                            </span>
                                        </div>
                                        <div className="mt-3 flex items-center justify-between text-xs text-slate-600">
                                            <span>Qty: <strong className="text-slate-900">{qty}</strong></span>
                                            <span>Value: <strong className="text-slate-900">{fmtINR(it.valuation_minor)}</strong></span>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                </div>
            </div>
        </AppShell>
    );
}
