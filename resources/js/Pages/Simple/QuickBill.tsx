import React, { useEffect, useMemo, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, MessageCircle, Plus, Trash2, UserPlus } from 'lucide-react';
import AppShell, { type SharedProps } from '../../Components/AppShell';
import { getLabels } from '../../i18n/labels';
import { buildWhatsAppShareUrl, fmtINR } from '../../lib/format';

interface Customer {
    id: number;
    code: string;
    name: string;
    phone: string | null;
    gstin: string | null;
}

interface CatalogItem {
    id: number;
    sku: string;
    name: string;
    gst_rate_bps: number;
    selling_price_minor: number;
}

interface BillLine {
    item_id: string;
    description: string;
    quantity: string;
    unit_price: string;
    gst_rate_pct: string;
}

export default function QuickBill({
    customers,
    items,
    recentInvoices,
    defaultDate,
}: {
    customers: Customer[];
    items: CatalogItem[];
    recentInvoices: Array<{
        id: number;
        doc_no: string;
        doc_date: string;
        grand_total_minor: number;
        status: string;
        party?: { name: string; phone?: string | null };
    }>;
    defaultDate: string;
}) {
    const { auth, tenant, flash } = usePage().props as unknown as SharedProps;
    const t = getLabels(auth?.user?.locale);
    const upiMatch = String(flash?.success ?? '').match(/Pay Link:\s*(\S+)/i);
    const payLinkUrl = upiMatch ? upiMatch[1] : null;

    const [partyId, setPartyId] = useState(String(customers[0]?.id ?? ''));
    const [docDate, setDocDate] = useState(defaultDate);
    const [includeUpi, setIncludeUpi] = useState(true);
    const [lines, setLines] = useState<BillLine[]>([
        {
            item_id: items[0] ? String(items[0].id) : '',
            description: items[0]?.name ?? 'Goods / Service',
            quantity: '1',
            unit_price: items[0] ? (items[0].selling_price_minor / 100).toFixed(2) : '500.00',
            gst_rate_pct: items[0] ? String(items[0].gst_rate_bps / 100) : '18',
        },
    ]);

    const [showNewCustomer, setShowNewCustomer] = useState(false);
    const [newCust, setNewCust] = useState({ name: '', phone: '', gstin: '' });

    useEffect(() => {
        if (!partyId && customers[0]) {
            setPartyId(String(customers[0].id));
        }
    }, [customers, partyId]);

    const totals = useMemo(() => {
        let taxable = 0;
        let gst = 0;
        for (const l of lines) {
            const q = Number(l.quantity) || 0;
            const p = Number(l.unit_price) || 0;
            const g = Number(l.gst_rate_pct) || 0;
            const lineTaxable = q * p;
            taxable += lineTaxable;
            gst += (lineTaxable * g) / 100;
        }
        return { taxable, gst, grand: taxable + gst };
    }, [lines]);

    const onSelectCatalogItem = (idx: number, itemId: string) => {
        const found = items.find((i) => String(i.id) === itemId);
        setLines((prev) =>
            prev.map((l, i) => {
                if (i !== idx) return l;
                if (!found) return { ...l, item_id: '' };
                return {
                    ...l,
                    item_id: itemId,
                    description: found.name,
                    unit_price: (found.selling_price_minor / 100).toFixed(2),
                    gst_rate_pct: String(found.gst_rate_bps / 100),
                };
            })
        );
    };

    const submitBill = (e: React.FormEvent) => {
        e.preventDefault();
        router.post('/simple/bill', {
            party_id: Number(partyId),
            doc_date: docDate,
            lines: lines.map((l) => ({
                item_id: l.item_id,
                description: l.description,
                quantity: l.quantity,
                unit_price: l.unit_price,
                gst_rate_pct: l.gst_rate_pct,
            })),
            include_upi_link: includeUpi,
        });
    };

    const submitQuickCustomer = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            '/simple/parties',
            { party_type: 'CUSTOMER', ...newCust },
            {
                onSuccess: () => {
                    setShowNewCustomer(false);
                    setNewCust({ name: '', phone: '', gstin: '' });
                },
            }
        );
    };

    return (
        <AppShell title={t.createBill}>
            <div className="space-y-5">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <Link
                        href="/simple"
                        className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 hover:text-slate-900"
                    >
                        <ArrowLeft className="h-3.5 w-3.5" />
                        <span>{t.backHome}</span>
                    </Link>
                    <span className="rounded-full bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-700">
                        GST &amp; Inventory Auto-Posted
                    </span>
                </div>

                <div className="grid gap-5 xl:grid-cols-12 items-start">
                    <form onSubmit={submitBill} className="space-y-5 rounded-xl border border-slate-200 bg-white p-5 shadow-xs xl:col-span-8">
                        {/* Step 1: Customer */}
                        <div className="space-y-2">
                            <div className="flex items-center justify-between">
                                <label className="text-sm font-bold text-slate-800">1. Select Customer</label>
                                <button
                                    type="button"
                                    onClick={() => setShowNewCustomer((v) => !v)}
                                    className="inline-flex items-center gap-1 rounded-lg bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-800 hover:bg-emerald-100 cursor-pointer"
                                >
                                    <UserPlus className="h-3.5 w-3.5" />
                                    <span>+ New Customer</span>
                                </button>
                            </div>

                            <div className="grid gap-3 sm:grid-cols-3">
                                <select
                                    required
                                    value={partyId}
                                    onChange={(e) => setPartyId(e.target.value)}
                                    className="rounded-xl border border-slate-300 px-3 py-2.5 text-sm sm:col-span-2"
                                >
                                    {customers.length === 0 && <option value="">Add a customer first</option>}
                                    {customers.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name} {c.phone ? `(${c.phone})` : ''}
                                        </option>
                                    ))}
                                </select>
                                <input
                                    type="date"
                                    required
                                    value={docDate}
                                    onChange={(e) => setDocDate(e.target.value)}
                                    className="rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                                />
                            </div>
                        </div>

                        {/* Step 2: Items */}
                        <div className="space-y-3">
                            <div className="flex items-center justify-between">
                                <label className="text-sm font-bold text-slate-800">2. Items / Services</label>
                                <button
                                    type="button"
                                    onClick={() =>
                                        setLines((p) => [
                                            ...p,
                                            { item_id: '', description: '', quantity: '1', unit_price: '0', gst_rate_pct: '18' },
                                        ])
                                    }
                                    className="inline-flex items-center gap-1 rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-200 cursor-pointer"
                                >
                                    <Plus className="h-3.5 w-3.5" />
                                    <span>Add Line</span>
                                </button>
                            </div>

                            {lines.map((line, idx) => (
                                <div key={idx} className="grid gap-2 rounded-xl border border-slate-200 bg-slate-50 p-3 sm:grid-cols-12">
                                    <select
                                        value={line.item_id}
                                        onChange={(e) => onSelectCatalogItem(idx, e.target.value)}
                                        className="rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs sm:col-span-3"
                                    >
                                        <option value="">Custom Item</option>
                                        {items.map((it) => (
                                            <option key={it.id} value={it.id}>
                                                {it.name}
                                            </option>
                                        ))}
                                    </select>
                                    <input
                                        required
                                        placeholder="Item or service description"
                                        value={line.description}
                                        onChange={(e) =>
                                            setLines((p) => p.map((r, i) => (i === idx ? { ...r, description: e.target.value } : r)))
                                        }
                                        className="rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs sm:col-span-4"
                                    />
                                    <input
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        required
                                        placeholder="Qty"
                                        value={line.quantity}
                                        onChange={(e) =>
                                            setLines((p) => p.map((r, i) => (i === idx ? { ...r, quantity: e.target.value } : r)))
                                        }
                                        className="rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs sm:col-span-2"
                                    />
                                    <input
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        required
                                        placeholder="Rate ₹"
                                        value={line.unit_price}
                                        onChange={(e) =>
                                            setLines((p) => p.map((r, i) => (i === idx ? { ...r, unit_price: e.target.value } : r)))
                                        }
                                        className="rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs sm:col-span-2"
                                    />
                                    <div className="flex items-center gap-1 sm:col-span-1">
                                        <input
                                            type="number"
                                            min="0"
                                            max="40"
                                            value={line.gst_rate_pct}
                                            onChange={(e) =>
                                                setLines((p) =>
                                                    p.map((r, i) => (i === idx ? { ...r, gst_rate_pct: e.target.value } : r))
                                                )
                                            }
                                            title="GST %"
                                            className="w-full rounded-lg border border-slate-300 bg-white px-1.5 py-2 text-xs"
                                        />
                                        {lines.length > 1 && (
                                            <button
                                                type="button"
                                                onClick={() => setLines((p) => p.filter((_, i) => i !== idx))}
                                                className="text-rose-600 cursor-pointer"
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </button>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>

                        {/* Step 3: Total & Save */}
                        <div className="flex flex-wrap items-center justify-between gap-4 rounded-xl bg-slate-900 p-4 text-white">
                            <div className="space-y-0.5 text-xs">
                                <div>Subtotal: ₹{totals.taxable.toFixed(2)} + GST: ₹{totals.gst.toFixed(2)}</div>
                                <div className="text-lg font-extrabold text-emerald-400">
                                    Total: ₹{totals.grand.toFixed(2)}
                                </div>
                            </div>
                            <label className="flex items-center gap-2 text-xs text-slate-200">
                                <input
                                    type="checkbox"
                                    checked={includeUpi}
                                    onChange={(e) => setIncludeUpi(e.target.checked)}
                                />
                                <span>Create UPI Payment Link</span>
                            </label>
                            <button
                                type="submit"
                                disabled={!partyId}
                                className="rounded-xl bg-emerald-500 px-5 py-2.5 text-sm font-bold text-slate-950 hover:bg-emerald-400 disabled:opacity-50 cursor-pointer"
                            >
                                Save & Post Bill
                            </button>
                        </div>
                    </form>

                    <div className="space-y-4 xl:col-span-4">
                        {payLinkUrl && (
                            <div className="rounded-2xl border border-emerald-300 bg-emerald-50 p-4 text-xs space-y-2">
                                <div className="font-bold text-emerald-900">UPI Payment Link Ready</div>
                                <a
                                    href={payLinkUrl}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="block truncate font-mono font-semibold text-emerald-700 underline"
                                >
                                    {payLinkUrl}
                                </a>
                            </div>
                        )}
                        {showNewCustomer && (
                            <form
                                onSubmit={submitQuickCustomer}
                                className="space-y-3 rounded-2xl border-2 border-emerald-300 bg-white p-4"
                            >
                                <h3 className="text-sm font-bold text-slate-900">Quick Add Customer</h3>
                                <input
                                    required
                                    placeholder="Customer Name"
                                    value={newCust.name}
                                    onChange={(e) => setNewCust((p) => ({ ...p, name: e.target.value }))}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                                <input
                                    placeholder="WhatsApp / Mobile Number"
                                    value={newCust.phone}
                                    onChange={(e) => setNewCust((p) => ({ ...p, phone: e.target.value }))}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                                <input
                                    placeholder="GSTIN (Optional)"
                                    value={newCust.gstin}
                                    onChange={(e) => setNewCust((p) => ({ ...p, gstin: e.target.value }))}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                                <button
                                    type="submit"
                                    className="w-full rounded-xl bg-emerald-600 py-2 text-xs font-bold text-white cursor-pointer"
                                >
                                    Save Customer
                                </button>
                            </form>
                        )}

                        <div className="rounded-2xl border border-slate-200 bg-white p-4">
                            <h3 className="mb-3 text-sm font-bold text-slate-900">Recent Bills (Share on WhatsApp)</h3>
                            <div className="divide-y divide-slate-100">
                                {recentInvoices.map((inv) => (
                                    <div key={inv.id} className="flex items-center justify-between py-2.5 text-xs">
                                        <div>
                                            <div className="font-semibold text-slate-800">{inv.doc_no}</div>
                                            <div className="text-slate-500">
                                                {inv.party?.name} · {fmtINR(inv.grand_total_minor)}
                                            </div>
                                        </div>
                                        <a
                                            href={buildWhatsAppShareUrl(
                                                inv.party?.phone,
                                                `Namaste ${inv.party?.name ?? ''}, Bill ${inv.doc_no} of ${fmtINR(inv.grand_total_minor)} from ${tenant?.company?.name ?? 'LedgerCraft'}.`
                                            )}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex items-center gap-1 rounded-lg bg-emerald-100 px-2.5 py-1 font-semibold text-emerald-800"
                                        >
                                            <MessageCircle className="h-3.5 w-3.5" />
                                            <span>Send</span>
                                        </a>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </AppShell>
    );
}
