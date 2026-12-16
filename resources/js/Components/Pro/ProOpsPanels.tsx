import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { fmtINR } from '../../lib/format';
import { btnAmberCls, btnDarkCls, btnEmeraldCls, btnIndigoCls, cardCls, inputCls, selectCls, todayOrFyStart } from './proUi';

const CONVERSION_TARGETS: Record<string, string[]> = {
    QUOTE: ['SALES_ORDER', 'TAX_INVOICE'],
    SALES_ORDER: ['DELIVERY_CHALLAN', 'TAX_INVOICE'],
    DELIVERY_CHALLAN: ['TAX_INVOICE'],
    TAX_INVOICE: ['CREDIT_NOTE'],
    PURCHASE_REQ: ['PURCHASE_ORDER'],
    PURCHASE_ORDER: ['GRN', 'PURCHASE_BILL'],
    GRN: ['PURCHASE_BILL'],
    PURCHASE_BILL: ['DEBIT_NOTE'],
};

export function PartiesPanel({ companyId = 0, parties }: { companyId?: number; parties: any[] }) {
    const [form, setForm] = useState({
        party_type: 'CUSTOMER',
        code: '',
        name: '',
        gstin: '',
        credit_limit: '',
        credit_days: '30',
        credit_control_mode: 'WARN',
        is_msme: false,
        msme_type: 'MICRO',
        udyam_number: '',
    });

    return (
        <div className="space-y-4">
            {companyId > 0 && (
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.post('/parties', { company_id: companyId, ...form }, {
                            preserveScroll: true,
                            onSuccess: () => setForm((p) => ({ ...p, code: '', name: '', gstin: '', udyam_number: '' })),
                        });
                    }}
                    className={`${cardCls} space-y-2.5`}
                >
                    <h2 className="text-sm font-bold text-slate-900">Create Customer / Vendor & Auto-Create Sub-Ledger</h2>
                    <div className="grid gap-2 sm:grid-cols-6">
                        <select value={form.party_type} onChange={(e) => setForm((p) => ({ ...p, party_type: e.target.value }))} className={selectCls}>
                            <option value="CUSTOMER">Customer</option>
                            <option value="VENDOR">Vendor</option>
                            <option value="BOTH">Both</option>
                        </select>
                        <input required placeholder="Code (CUST-02)" value={form.code} onChange={(e) => setForm((p) => ({ ...p, code: e.target.value }))} className={inputCls} />
                        <input required placeholder="Legal / Trade Name" value={form.name} onChange={(e) => setForm((p) => ({ ...p, name: e.target.value }))} className={`${inputCls} sm:col-span-2`} />
                        <input placeholder="GSTIN (Optional)" value={form.gstin} onChange={(e) => setForm((p) => ({ ...p, gstin: e.target.value }))} className={inputCls} />
                        <input placeholder="Credit Limit ₹" value={form.credit_limit} onChange={(e) => setForm((p) => ({ ...p, credit_limit: e.target.value }))} className={inputCls} />
                    </div>
                    <div className="flex flex-wrap items-center gap-3 text-xs">
                        <input placeholder="Credit Days" value={form.credit_days} onChange={(e) => setForm((p) => ({ ...p, credit_days: e.target.value }))} className={`${inputCls} !w-24`} />
                        <select value={form.credit_control_mode} onChange={(e) => setForm((p) => ({ ...p, credit_control_mode: e.target.value }))} className={`${selectCls} !w-36`}>
                            <option value="WARN">Warn Over-Limit</option>
                            <option value="BLOCK">Block Over-Limit</option>
                            <option value="REQUIRE_APPROVAL">Require Approval</option>
                            <option value="NONE">None</option>
                        </select>
                        <label className="flex items-center gap-1.5">
                            <input type="checkbox" checked={form.is_msme} onChange={(e) => setForm((p) => ({ ...p, is_msme: e.target.checked }))} />
                            <span>MSME 43B(h)</span>
                        </label>
                        {form.is_msme && (
                            <>
                                <select value={form.msme_type} onChange={(e) => setForm((p) => ({ ...p, msme_type: e.target.value }))} className={`${selectCls} !w-28`}>
                                    <option value="MICRO">Micro</option>
                                    <option value="SMALL">Small</option>
                                    <option value="MEDIUM">Medium</option>
                                </select>
                                <input placeholder="Udyam Number" value={form.udyam_number} onChange={(e) => setForm((p) => ({ ...p, udyam_number: e.target.value }))} className={`${inputCls} !w-40`} />
                            </>
                        )}
                        <button type="submit" className={btnEmeraldCls}>+ Create Party</button>
                    </div>
                </form>
            )}

            <div className={cardCls}>
                <h2 className="mb-3 text-base font-bold text-slate-900">Parties, Credit Control & MSME ({parties.length})</h2>
                <div className="overflow-auto">
                    <table className="w-full text-left text-xs">
                        <thead className="border-b text-slate-500">
                            <tr>
                                <th className="py-2">Code</th>
                                <th>Name</th>
                                <th>Type</th>
                                <th>GSTIN</th>
                                <th>Credit Limit</th>
                                <th>MSME</th>
                                <th className="text-right">Portal Access</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {parties.map((p) => (
                                <tr key={p.id}>
                                    <td className="py-1.5 font-mono">{p.code}</td>
                                    <td className="font-semibold">{p.name}</td>
                                    <td>{p.party_type}</td>
                                    <td className="font-mono">{p.gstin ?? 'URP'}</td>
                                    <td className="font-mono">{fmtINR(p.credit_limit_minor ?? 0)} ({p.credit_control_mode})</td>
                                    <td>{p.is_msme ? p.msme_type : '—'}</td>
                                    <td className="text-right">
                                        {companyId > 0 && (
                                            <button
                                                type="button"
                                                onClick={() => router.post(`/parties/${p.id}/portal-token`, { company_id: companyId }, { preserveScroll: true })}
                                                className="rounded bg-indigo-50 px-2 py-0.5 font-semibold text-indigo-700 cursor-pointer"
                                            >
                                                Portal Token
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
}

export function DocumentsPanel({
    companyId,
    branchId = 0,
    fyId = 0,
    fyStart,
    documents,
    parties = [],
    accounts = [],
    items = [],
}: {
    companyId: number;
    branchId?: number;
    fyId?: number;
    fyStart?: string;
    documents: any[];
    parties?: any[];
    accounts?: any[];
    items?: any[];
}) {
    const defaultDate = todayOrFyStart(fyStart);
    const cashBankAccounts = accounts.filter((a) => ['CASH', 'BANK', 'BANK_OD'].includes(a.account_subtype));

    const [docForm, setDocForm] = useState({
        doc_type: 'TAX_INVOICE',
        party_id: String(parties[0]?.id ?? ''),
        doc_date: defaultDate,
        post_immediately: true,
    });
    const [lines, setLines] = useState([
        { description: items[0]?.name ?? 'Consulting / Goods', quantity: '1', unit_price: '1000', gst_rate_pct: '18', hsn_sac: items[0]?.hsn_sac ?? '' },
    ]);
    const [settleForm, setSettleForm] = useState({
        direction: 'RECEIPT',
        party_id: String(parties[0]?.id ?? ''),
        account_id: String((cashBankAccounts[0] ?? accounts[0])?.id ?? ''),
        amount: '',
        settlement_date: defaultDate,
    });
    const [ewbDoc, setEwbDoc] = useState<any | null>(null);
    const [ewbForm, setEwbForm] = useState({ vehicle_no: 'MH12AB1234', distance_km: '120', transport_mode: 'ROAD' });
    const [printHtml, setPrintHtml] = useState<string | null>(null);

    const applyCatalogItem = (idx: number, itemId: string) => {
        const it = items.find((x) => String(x.id) === itemId);
        if (!it) return;
        setLines((prev) =>
            prev.map((l, i) =>
                i === idx
                    ? {
                          ...l,
                          description: it.name,
                          unit_price: ((it.selling_price_minor ?? 0) / 100).toFixed(2),
                          gst_rate_pct: String((it.gst_rate_bps ?? 1800) / 100),
                          hsn_sac: it.hsn_sac ?? '',
                      }
                    : l
            )
        );
    };

    const openPrint = async (docId: number) => {
        const res = await fetch(`/documents/${docId}/print`, { headers: { Accept: 'application/json' } });
        if (res.ok) {
            const json = await res.json();
            setPrintHtml(json?.data?.html ?? null);
        }
    };

    return (
        <div className="space-y-4">
            <div className="grid gap-4 lg:grid-cols-2">
                {/* Create Pipeline Document */}
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.post(
                            '/documents',
                            {
                                company_id: companyId,
                                branch_id: branchId,
                                financial_year_id: fyId,
                                party_id: Number(docForm.party_id || parties[0]?.id),
                                doc_type: docForm.doc_type,
                                doc_date: docForm.doc_date,
                                post_immediately: docForm.post_immediately,
                                lines,
                            },
                            { preserveScroll: true }
                        );
                    }}
                    className={`${cardCls} space-y-2.5`}
                >
                    <h2 className="text-sm font-bold text-slate-900">Create Quote, Order, Invoice, Bill or Note</h2>
                    <div className="grid grid-cols-3 gap-2">
                        <select value={docForm.doc_type} onChange={(e) => setDocForm((p) => ({ ...p, doc_type: e.target.value }))} className={selectCls}>
                            <option value="QUOTE">Quote</option>
                            <option value="SALES_ORDER">Sales Order</option>
                            <option value="DELIVERY_CHALLAN">Delivery Challan</option>
                            <option value="TAX_INVOICE">Tax Invoice</option>
                            <option value="EXPORT_INVOICE">Export Invoice</option>
                            <option value="BILL_OF_SUPPLY">Bill of Supply</option>
                            <option value="CREDIT_NOTE">Credit Note</option>
                            <option value="PURCHASE_REQ">Purchase Req</option>
                            <option value="PURCHASE_ORDER">Purchase Order</option>
                            <option value="GRN">GRN</option>
                            <option value="PURCHASE_BILL">Purchase Bill</option>
                            <option value="DEBIT_NOTE">Debit Note</option>
                        </select>
                        <select value={docForm.party_id || String(parties[0]?.id ?? '')} onChange={(e) => setDocForm((p) => ({ ...p, party_id: e.target.value }))} className={selectCls}>
                            {parties.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                        </select>
                        <input type="date" required value={docForm.doc_date} onChange={(e) => setDocForm((p) => ({ ...p, doc_date: e.target.value }))} className={inputCls} />
                    </div>
                    {lines.map((l, idx) => (
                        <div key={idx} className="grid grid-cols-12 gap-1.5">
                            <select onChange={(e) => applyCatalogItem(idx, e.target.value)} className={`${selectCls} col-span-3`} defaultValue="">
                                <option value="">Item...</option>
                                {items.map((it) => <option key={it.id} value={it.id}>{it.name}</option>)}
                            </select>
                            <input required placeholder="Description" value={l.description} onChange={(e) => setLines((p) => p.map((r, i) => (i === idx ? { ...r, description: e.target.value } : r)))} className={`${inputCls} col-span-4`} />
                            <input required placeholder="Qty" value={l.quantity} onChange={(e) => setLines((p) => p.map((r, i) => (i === idx ? { ...r, quantity: e.target.value } : r)))} className={`${inputCls} col-span-1`} />
                            <input required placeholder="Rate" value={l.unit_price} onChange={(e) => setLines((p) => p.map((r, i) => (i === idx ? { ...r, unit_price: e.target.value } : r)))} className={`${inputCls} col-span-2`} />
                            <input required placeholder="GST%" value={l.gst_rate_pct} onChange={(e) => setLines((p) => p.map((r, i) => (i === idx ? { ...r, gst_rate_pct: e.target.value } : r)))} className={`${inputCls} col-span-2`} />
                        </div>
                    ))}
                    <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div className="flex items-center gap-3">
                            <button
                                type="button"
                                onClick={() => setLines((p) => [...p, { description: '', quantity: '1', unit_price: '0', gst_rate_pct: '18', hsn_sac: '' }])}
                                className="rounded bg-slate-100 px-2.5 py-1 font-semibold text-slate-700 cursor-pointer"
                            >
                                + Add Line
                            </button>
                            <label className="flex items-center gap-1">
                                <input type="checkbox" checked={docForm.post_immediately} onChange={(e) => setDocForm((p) => ({ ...p, post_immediately: e.target.checked }))} />
                                <span>Post to GL Immediately</span>
                            </label>
                        </div>
                        <button type="submit" disabled={parties.length === 0} className={`${btnEmeraldCls} disabled:opacity-40`}>
                            Save Document
                        </button>
                    </div>
                </form>

                {/* Bill-by-Bill FIFO Settlement */}
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.post(
                            '/settlements',
                            {
                                company_id: companyId,
                                branch_id: branchId,
                                financial_year_id: fyId,
                                direction: settleForm.direction,
                                party_id: Number(settleForm.party_id || parties[0]?.id),
                                account_id: Number(settleForm.account_id || cashBankAccounts[0]?.id || accounts[0]?.id),
                                amount: settleForm.amount,
                                settlement_date: settleForm.settlement_date,
                            },
                            { preserveScroll: true, onSuccess: () => setSettleForm((p) => ({ ...p, amount: '' })) }
                        );
                    }}
                    className={`${cardCls} space-y-2.5`}
                >
                    <h2 className="text-sm font-bold text-slate-900">Bill-by-Bill FIFO Settlement (Receipt / Payment)</h2>
                    <div className="grid grid-cols-2 gap-2">
                        <select value={settleForm.direction} onChange={(e) => setSettleForm((p) => ({ ...p, direction: e.target.value }))} className={selectCls}>
                            <option value="RECEIPT">Customer Receipt</option>
                            <option value="PAYMENT">Vendor Payment</option>
                        </select>
                        <select value={settleForm.party_id || String(parties[0]?.id ?? '')} onChange={(e) => setSettleForm((p) => ({ ...p, party_id: e.target.value }))} className={selectCls}>
                            {parties.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                        </select>
                        <select value={settleForm.account_id} onChange={(e) => setSettleForm((p) => ({ ...p, account_id: e.target.value }))} className={selectCls}>
                            {(cashBankAccounts.length ? cashBankAccounts : accounts).map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}
                        </select>
                        <input required placeholder="Amount ₹" value={settleForm.amount} onChange={(e) => setSettleForm((p) => ({ ...p, amount: e.target.value }))} className={inputCls} />
                        <input type="date" required value={settleForm.settlement_date} onChange={(e) => setSettleForm((p) => ({ ...p, settlement_date: e.target.value }))} className={inputCls} />
                        <button type="submit" disabled={parties.length === 0} className={btnIndigoCls}>
                            Auto-Settle FIFO
                        </button>
                    </div>
                </form>
            </div>

            <div className={cardCls}>
                <h2 className="mb-3 text-base font-bold text-slate-900">Commercial Pipelines & Invoices ({documents.length})</h2>
                <div className="overflow-auto">
                    <table className="w-full text-left text-xs">
                        <thead className="border-b text-slate-500">
                            <tr>
                                <th className="py-2">Doc No</th>
                                <th>Type</th>
                                <th>Party</th>
                                <th>Date</th>
                                <th className="text-right">Total</th>
                                <th className="text-right">Unpaid</th>
                                <th>Status</th>
                                <th className="text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {documents.map((d) => {
                                const nextTypes = CONVERSION_TARGETS[d.doc_type] ?? [];
                                return (
                                    <tr key={d.id}>
                                        <td className="py-1.5 font-mono font-semibold">{d.doc_no}</td>
                                        <td>{d.doc_type}</td>
                                        <td>{d.party?.name ?? '—'}</td>
                                        <td>{d.doc_date}</td>
                                        <td className="text-right font-mono">{fmtINR(d.grand_total_minor)}</td>
                                        <td className="text-right font-mono text-amber-700">
                                            {fmtINR(Math.max(0, (d.grand_total_minor ?? 0) - (d.settled_minor ?? 0)))}
                                        </td>
                                        <td>{d.status}</td>
                                        <td className="text-right">
                                            <div className="inline-flex flex-wrap justify-end gap-1">
                                                {d.status === 'DRAFT' && (
                                                    <button
                                                        type="button"
                                                        onClick={() => router.post(`/documents/${d.id}/post`, { company_id: companyId }, { preserveScroll: true })}
                                                        className="rounded bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-800 cursor-pointer"
                                                    >
                                                        Post
                                                    </button>
                                                )}
                                                {nextTypes.map((tgt) => (
                                                    <button
                                                        key={tgt}
                                                        type="button"
                                                        onClick={() =>
                                                            router.post(`/documents/${d.id}/convert`, {
                                                                company_id: companyId,
                                                                target_doc_type: tgt,
                                                                doc_date: defaultDate,
                                                            }, { preserveScroll: true })
                                                        }
                                                        className="rounded bg-slate-100 px-1.5 py-0.5 font-semibold text-slate-700 cursor-pointer"
                                                    >
                                                        → {tgt.replace('_', ' ')}
                                                    </button>
                                                ))}
                                                {['TAX_INVOICE', 'EXPORT_INVOICE', 'CREDIT_NOTE', 'DEBIT_NOTE'].includes(d.doc_type) && d.status !== 'DRAFT' && (
                                                    <>
                                                        <button
                                                            type="button"
                                                            onClick={() => router.post(`/documents/${d.id}/einvoice`, { company_id: companyId }, { preserveScroll: true })}
                                                            className="rounded bg-indigo-50 px-2 py-0.5 font-semibold text-indigo-700 cursor-pointer"
                                                        >
                                                            IRN
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => setEwbDoc(d)}
                                                            className="rounded bg-sky-50 px-2 py-0.5 font-semibold text-sky-700 cursor-pointer"
                                                        >
                                                            EWB
                                                        </button>
                                                    </>
                                                )}
                                                {d.doc_type === 'PURCHASE_BILL' && (
                                                    <button
                                                        type="button"
                                                        onClick={() => router.post('/pro/intelligence/three-way-match', { company_id: companyId, document_id: d.id }, { preserveScroll: true })}
                                                        className="rounded bg-amber-50 px-2 py-0.5 font-semibold text-amber-800 cursor-pointer"
                                                    >
                                                        3-Way Match
                                                    </button>
                                                )}
                                                <button
                                                    type="button"
                                                    onClick={() => openPrint(d.id)}
                                                    className="rounded bg-slate-900 px-2 py-0.5 font-semibold text-white cursor-pointer"
                                                >
                                                    Print
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            </div>

            {ewbDoc && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(`/documents/${ewbDoc.id}/ewaybill`, { company_id: companyId, ...ewbForm }, { preserveScroll: true, onSuccess: () => setEwbDoc(null) });
                        }}
                        className="w-full max-w-sm rounded-2xl bg-white p-5 space-y-3"
                    >
                        <h3 className="text-sm font-bold">Generate E-Way Bill: {ewbDoc.doc_no}</h3>
                        <input required placeholder="Vehicle No" value={ewbForm.vehicle_no} onChange={(e) => setEwbForm((p) => ({ ...p, vehicle_no: e.target.value }))} className={inputCls} />
                        <input type="number" required placeholder="Distance (km)" value={ewbForm.distance_km} onChange={(e) => setEwbForm((p) => ({ ...p, distance_km: e.target.value }))} className={inputCls} />
                        <select value={ewbForm.transport_mode} onChange={(e) => setEwbForm((p) => ({ ...p, transport_mode: e.target.value }))} className={selectCls}>
                            <option value="ROAD">ROAD</option>
                            <option value="RAIL">RAIL</option>
                            <option value="AIR">AIR</option>
                            <option value="SHIP">SHIP</option>
                        </select>
                        <div className="flex justify-end gap-2">
                            <button type="button" onClick={() => setEwbDoc(null)} className="rounded bg-slate-100 px-3 py-1.5 text-xs cursor-pointer">Cancel</button>
                            <button type="submit" className={btnIndigoCls}>Generate EWB</button>
                        </div>
                    </form>
                </div>
            )}

            {printHtml && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <div className="w-full max-w-3xl rounded-2xl bg-white p-4 space-y-3">
                        <div className="flex items-center justify-between border-b pb-2">
                            <span className="text-sm font-bold">Print Studio Document Preview</span>
                            <div className="flex gap-2">
                                <button type="button" onClick={() => window.print()} className={btnDarkCls}>Print</button>
                                <button type="button" onClick={() => setPrintHtml(null)} className="rounded bg-slate-100 px-3 py-1 text-xs cursor-pointer">Close</button>
                            </div>
                        </div>
                        <iframe srcDoc={printHtml} className="h-96 w-full rounded border" title="Document Print Preview" />
                    </div>
                </div>
            )}
        </div>
    );
}

export function AgingPanel({ arAging, apAging, msmeCompliance }: { arAging: any; apAging: any; msmeCompliance: any }) {
    const renderBuckets = (summary: any) => (
        <div className="mt-2 grid grid-cols-5 gap-1.5 text-[11px]">
            <div className="rounded bg-slate-50 p-1.5"><div className="text-slate-400">Not Due</div><div className="font-mono font-bold">{fmtINR(summary?.not_due_minor ?? 0)}</div></div>
            <div className="rounded bg-slate-50 p-1.5"><div className="text-slate-400">0-30d</div><div className="font-mono font-bold">{fmtINR(summary?.['0_30_minor'] ?? 0)}</div></div>
            <div className="rounded bg-slate-50 p-1.5"><div className="text-slate-400">31-60d</div><div className="font-mono font-bold">{fmtINR(summary?.['31_60_minor'] ?? 0)}</div></div>
            <div className="rounded bg-slate-50 p-1.5"><div className="text-slate-400">61-90d</div><div className="font-mono font-bold">{fmtINR(summary?.['61_90_minor'] ?? 0)}</div></div>
            <div className="rounded bg-slate-50 p-1.5"><div className="text-slate-400">90+d</div><div className="font-mono font-bold">{fmtINR(summary?.['90_plus_minor'] ?? 0)}</div></div>
        </div>
    );

    return (
        <div className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2">
                <div className={cardCls}>
                    <div className="text-xs text-slate-500">AR Outstanding (Customers)</div>
                    <div className="mt-1 text-xl font-extrabold text-emerald-700">{fmtINR(arAging?.total_outstanding_minor ?? 0)}</div>
                    {renderBuckets(arAging?.summary)}
                </div>
                <div className={cardCls}>
                    <div className="text-xs text-slate-500">AP Outstanding (Suppliers)</div>
                    <div className="mt-1 text-xl font-extrabold text-rose-700">{fmtINR(apAging?.total_outstanding_minor ?? 0)}</div>
                    {renderBuckets(apAging?.summary)}
                </div>
            </div>

            <div className={cardCls}>
                <div className="mb-3 flex items-center justify-between">
                    <h2 className="text-sm font-bold text-slate-900">MSME Section 43B(h) 45-Day Compliance Tracker</h2>
                    <span className="rounded bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-800">
                        Overdue Exposure: {fmtINR(msmeCompliance?.total_msme_overdue_minor ?? 0)}
                    </span>
                </div>
                <table className="w-full text-left text-xs">
                    <thead className="border-b text-slate-500">
                        <tr>
                            <th className="py-1.5">Bill No</th>
                            <th>Supplier</th>
                            <th>MSME / Udyam</th>
                            <th>45-Day Deadline</th>
                            <th className="text-right">Unpaid</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {(msmeCompliance?.bills ?? []).length === 0 && (
                            <tr><td colSpan={6} className="py-4 text-center text-slate-500">No MSME payables pending.</td></tr>
                        )}
                        {(msmeCompliance?.bills ?? []).map((b: any) => (
                            <tr key={b.document_id}>
                                <td className="py-1.5 font-mono font-semibold">{b.doc_no}</td>
                                <td>{b.party_name}</td>
                                <td>{b.msme_type} · {b.udyam_number ?? 'N/A'}</td>
                                <td>{b.statutory_deadline} ({b.days_remaining}d left)</td>
                                <td className="text-right font-mono font-bold">{fmtINR(b.unpaid_minor)}</td>
                                <td>{b.compliance_status}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                <div className={cardCls}>
                    <h3 className="mb-2 text-sm font-bold text-slate-900">Open Customer Bills ({arAging?.bills?.length ?? 0})</h3>
                    <div className="max-h-48 overflow-auto divide-y divide-slate-100 text-xs">
                        {(arAging?.bills ?? []).map((b: any) => (
                            <div key={b.document_id} className="flex justify-between py-1.5">
                                <span><strong>{b.doc_no}</strong> · {b.party_name} ({b.days_overdue}d)</span>
                                <span className="font-mono font-bold text-emerald-700">{fmtINR(b.unpaid_minor)}</span>
                            </div>
                        ))}
                    </div>
                </div>
                <div className={cardCls}>
                    <h3 className="mb-2 text-sm font-bold text-slate-900">Open Supplier Bills ({apAging?.bills?.length ?? 0})</h3>
                    <div className="max-h-48 overflow-auto divide-y divide-slate-100 text-xs">
                        {(apAging?.bills ?? []).map((b: any) => (
                            <div key={b.document_id} className="flex justify-between py-1.5">
                                <span><strong>{b.doc_no}</strong> · {b.party_name} ({b.days_overdue}d)</span>
                                <span className="font-mono font-bold text-rose-700">{fmtINR(b.unpaid_minor)}</span>
                            </div>
                        ))}
                    </div>
                </div>
            </div>
        </div>
    );
}

export function InventoryPanel({
    companyId = 0,
    branchId = 0,
    fyStart,
    items,
    units = [],
    godowns = [],
    stockSummary,
    stockAgeing,
    reorderAlerts,
    expiryAlerts = [],
}: {
    companyId?: number;
    branchId?: number;
    fyStart?: string;
    items: any[];
    units?: any[];
    godowns?: any[];
    stockSummary: any;
    stockAgeing?: any;
    reorderAlerts: any[];
    expiryAlerts?: any[];
}) {
    const defaultDate = todayOrFyStart(fyStart);
    const [itemForm, setItemForm] = useState({
        sku: '',
        name: '',
        base_unit_id: String(units[0]?.id ?? ''),
        valuation_method: 'FIFO',
        selling_price: '',
        gst_rate_pct: '18',
        reorder_level_qty: '5',
    });
    const [transferForm, setTransferForm] = useState({
        item_id: String(items[0]?.id ?? ''),
        from_godown_id: String(godowns[0]?.id ?? ''),
        to_godown_id: String(godowns[1]?.id ?? godowns[0]?.id ?? ''),
        qty: '1',
        transfer_date: defaultDate,
    });

    return (
        <div className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 text-xs">
                <div className={cardCls}>
                    <div className="text-slate-500">Closing Stock Valuation</div>
                    <div className="mt-1 text-lg font-extrabold text-indigo-700">{fmtINR(stockSummary?.total_valuation_minor ?? 0)}</div>
                </div>
                <div className={cardCls}>
                    <div className="text-slate-500">Godowns & SKUs</div>
                    <div className="mt-1 text-lg font-extrabold text-slate-900">{godowns.length} Godowns · {items.length} SKUs</div>
                </div>
                <div className={cardCls}>
                    <div className="text-slate-500">Reorder / Expiry Alerts</div>
                    <div className="mt-1 text-lg font-extrabold text-amber-700">{reorderAlerts.length} Low · {expiryAlerts.length} Expiring</div>
                </div>
                <div className={cardCls}>
                    <div className="text-slate-500">Stock Ageing (0-30d / 90+d)</div>
                    <div className="mt-1 font-mono font-bold text-slate-900">
                        {fmtINR(stockAgeing?.summary?.['0_30_minor'] ?? 0)} / {fmtINR(stockAgeing?.summary?.['90_plus_minor'] ?? 0)}
                    </div>
                </div>
            </div>

            {companyId > 0 && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/items', { company_id: companyId, ...itemForm, base_unit_id: Number(itemForm.base_unit_id || units[0]?.id) }, {
                                preserveScroll: true,
                                onSuccess: () => setItemForm((p) => ({ ...p, sku: '', name: '', selling_price: '' })),
                            });
                        }}
                        className={`${cardCls} space-y-2`}
                    >
                        <h2 className="text-sm font-bold text-slate-900">Create Inventory Item Master</h2>
                        <div className="grid grid-cols-3 gap-2">
                            <input required placeholder="SKU" value={itemForm.sku} onChange={(e) => setItemForm((p) => ({ ...p, sku: e.target.value }))} className={inputCls} />
                            <input required placeholder="Item Name" value={itemForm.name} onChange={(e) => setItemForm((p) => ({ ...p, name: e.target.value }))} className={`${inputCls} col-span-2`} />
                            <select value={itemForm.base_unit_id || String(units[0]?.id ?? '')} onChange={(e) => setItemForm((p) => ({ ...p, base_unit_id: e.target.value }))} className={selectCls}>
                                {units.map((u) => <option key={u.id} value={u.id}>{u.code}</option>)}
                            </select>
                            <select value={itemForm.valuation_method} onChange={(e) => setItemForm((p) => ({ ...p, valuation_method: e.target.value }))} className={selectCls}>
                                <option value="FIFO">FIFO</option>
                                <option value="AVCO">AVCO</option>
                                <option value="LIFO">LIFO</option>
                            </select>
                            <input required placeholder="Selling Price ₹" value={itemForm.selling_price} onChange={(e) => setItemForm((p) => ({ ...p, selling_price: e.target.value }))} className={inputCls} />
                        </div>
                        <button type="submit" disabled={units.length === 0} className={btnEmeraldCls}>+ Create Item</button>
                    </form>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/stock/transfer', {
                                company_id: companyId,
                                branch_id: branchId,
                                ...transferForm,
                                item_id: Number(transferForm.item_id || items[0]?.id),
                                from_godown_id: Number(transferForm.from_godown_id || godowns[0]?.id),
                                to_godown_id: Number(transferForm.to_godown_id || godowns[1]?.id || godowns[0]?.id),
                            }, { preserveScroll: true });
                        }}
                        className={`${cardCls} space-y-2`}
                    >
                        <h2 className="text-sm font-bold text-slate-900">Inter-Godown Stock Transfer</h2>
                        <div className="grid grid-cols-3 gap-2">
                            <select value={transferForm.item_id || String(items[0]?.id ?? '')} onChange={(e) => setTransferForm((p) => ({ ...p, item_id: e.target.value }))} className={selectCls}>
                                {items.map((it) => <option key={it.id} value={it.id}>{it.sku} · {it.name}</option>)}
                            </select>
                            <select value={transferForm.from_godown_id || String(godowns[0]?.id ?? '')} onChange={(e) => setTransferForm((p) => ({ ...p, from_godown_id: e.target.value }))} className={selectCls}>
                                {godowns.map((g) => <option key={g.id} value={g.id}>From: {g.name}</option>)}
                            </select>
                            <select value={transferForm.to_godown_id || String(godowns[1]?.id ?? godowns[0]?.id ?? '')} onChange={(e) => setTransferForm((p) => ({ ...p, to_godown_id: e.target.value }))} className={selectCls}>
                                {godowns.map((g) => <option key={g.id} value={g.id}>To: {g.name}</option>)}
                            </select>
                        </div>
                        <div className="grid grid-cols-3 gap-2">
                            <input required placeholder="Qty" value={transferForm.qty} onChange={(e) => setTransferForm((p) => ({ ...p, qty: e.target.value }))} className={inputCls} />
                            <input type="date" required value={transferForm.transfer_date} onChange={(e) => setTransferForm((p) => ({ ...p, transfer_date: e.target.value }))} className={inputCls} />
                            <button type="submit" disabled={items.length === 0 || godowns.length < 2} className={`${btnDarkCls} disabled:opacity-40`}>Transfer</button>
                        </div>
                    </form>
                </div>
            )}

            <div className="rounded-2xl border border-slate-200 bg-white p-6 space-y-3">
                <h2 className="text-base font-bold text-slate-900">Inventory & Valuation ({items.length} SKUs)</h2>
                <table className="w-full text-left text-xs">
                    <thead className="border-b text-slate-500">
                        <tr>
                            <th className="py-2">SKU</th>
                            <th>Item</th>
                            <th>Unit</th>
                            <th>Method</th>
                            <th className="text-right">Qty</th>
                            <th className="text-right">Value</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {(stockSummary?.items ?? []).map((it: any) => (
                            <tr key={it.item_id}>
                                <td className="py-1.5 font-mono">{it.sku}</td>
                                <td className="font-semibold">
                                    {it.name}
                                    {it.below_reorder && (
                                        <span className="ml-1.5 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-800">LOW</span>
                                    )}
                                </td>
                                <td className="font-mono">{it.unit_code ?? 'PCS'}</td>
                                <td>{it.valuation_method}</td>
                                <td className="text-right font-mono">{Number(it.qty_on_hand)}</td>
                                <td className="text-right font-mono">{fmtINR(it.valuation_minor)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

export function TaxPanel({
    companyId = 0,
    branchId = 0,
    fyId = 0,
    fyStart,
    fyEnd,
    taxFilters,
    gstr1,
    gstr3b,
    gstr2bEntries = [],
    einvoices,
    ewayBills = [],
    form26q,
    clause44,
    tdsSections = [],
    parties = [],
    bankAccounts = [],
}: {
    companyId?: number;
    branchId?: number;
    fyId?: number;
    fyStart?: string;
    fyEnd?: string;
    taxFilters?: { return_period: string; quarter: string; from_date: string; to_date: string };
    gstr1: any;
    gstr3b: any;
    gstr2bEntries?: any[];
    einvoices: any[];
    ewayBills?: any[];
    form26q: any;
    clause44: any;
    tdsSections?: any[];
    parties?: any[];
    bankAccounts?: any[];
}) {
    const outTaxableMinor = gstr3b?.sup_details?.['3_1_a_outward_taxable']?.txval_minor ?? 0;
    const netCashPayableMinor = gstr3b?.net_tax_summary?.net_cash_payable_minor ?? 0;
    const eligibleItcMinor = gstr3b?.net_tax_summary?.eligible_itc_total_minor ?? 0;

    const [filters, setFilters] = useState({
        return_period: taxFilters?.return_period ?? '042026',
        quarter: taxFilters?.quarter ?? 'Q1',
        from_date: taxFilters?.from_date ?? fyStart ?? '2026-04-01',
        to_date: taxFilters?.to_date ?? fyEnd ?? '2027-03-31',
    });
    const [gstr2bJson, setGstr2bJson] = useState('[{"supplier_gstin":"27AAACS1111A1Z1","invoice_no":"BILL-1","invoice_date":"2026-04-10","invoice_value_minor":118000,"taxable_minor":100000,"cgst_minor":9000,"sgst_minor":9000}]');
    const [tdsForm, setTdsForm] = useState({
        party_id: String(parties[0]?.id ?? ''),
        section_code: tdsSections[0]?.section_code ?? '194J',
        gross_amount: '50000',
        deduction_date: filters.from_date,
    });
    const [challanForm, setChallanForm] = useState({
        challan_no: 'ITNS-281-01',
        bsr_code: '0510002',
        payment_date: filters.from_date,
        section_code: tdsSections[0]?.section_code ?? '194J',
        bank_account_id: String(bankAccounts[0]?.id ?? ''),
    });

    const unpaidTdsIds = (form26q?.deductees ?? []).filter((d: any) => d.status === 'DEDUCTED').map((d: any) => d.id);

    return (
        <div className="space-y-4">
            {/* Period & Quarter Filters + JSON Exports */}
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    router.get('/pro/tax', filters);
                }}
                className={`${cardCls} flex flex-wrap items-end justify-between gap-2 text-xs`}
            >
                <div className="flex flex-wrap gap-2">
                    <div>
                        <label className="mb-1 block text-[11px] font-semibold text-slate-500">Return Period (MMYYYY)</label>
                        <input value={filters.return_period} onChange={(e) => setFilters((p) => ({ ...p, return_period: e.target.value }))} className={`${inputCls} !w-28 font-mono`} />
                    </div>
                    <div>
                        <label className="mb-1 block text-[11px] font-semibold text-slate-500">TDS Quarter</label>
                        <select value={filters.quarter} onChange={(e) => setFilters((p) => ({ ...p, quarter: e.target.value }))} className={`${selectCls} !w-24`}>
                            <option value="Q1">Q1</option>
                            <option value="Q2">Q2</option>
                            <option value="Q3">Q3</option>
                            <option value="Q4">Q4</option>
                        </select>
                    </div>
                    <div>
                        <label className="mb-1 block text-[11px] font-semibold text-slate-500">From Date</label>
                        <input type="date" value={filters.from_date} onChange={(e) => setFilters((p) => ({ ...p, from_date: e.target.value }))} className={`${inputCls} !w-36`} />
                    </div>
                    <div>
                        <label className="mb-1 block text-[11px] font-semibold text-slate-500">To Date</label>
                        <input type="date" value={filters.to_date} onChange={(e) => setFilters((p) => ({ ...p, to_date: e.target.value }))} className={`${inputCls} !w-36`} />
                    </div>
                    <button type="submit" className={`${btnDarkCls} self-end`}>Apply Period</button>
                </div>
                <div className="flex gap-2">
                    <a
                        href={`/tax/export/gstr1?return_period=${filters.return_period}&from_date=${filters.from_date}&to_date=${filters.to_date}`}
                        className="rounded-lg border border-slate-300 px-2.5 py-1.5 font-semibold text-slate-700"
                    >
                        Export GSTR-1 JSON
                    </a>
                    <a
                        href={`/tax/export/gstr3b?return_period=${filters.return_period}&from_date=${filters.from_date}&to_date=${filters.to_date}`}
                        className="rounded-lg border border-slate-300 px-2.5 py-1.5 font-semibold text-slate-700"
                    >
                        Export GSTR-3B JSON
                    </a>
                </div>
            </form>

            {/* Summary Cards */}
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 text-xs">
                <div className={cardCls}>
                    <div className="font-bold text-slate-900">GSTR-1 Outward ({filters.return_period})</div>
                    <div className="mt-2">B2B Buyers: <strong>{gstr1?.b2b?.length ?? 0}</strong></div>
                    <div>B2CS Buckets: <strong>{gstr1?.b2cs?.length ?? 0}</strong></div>
                    <div>HSN Rows: <strong>{gstr1?.hsn?.data?.length ?? 0}</strong></div>
                </div>
                <div className={cardCls}>
                    <div className="font-bold text-slate-900">GSTR-3B Liability ({filters.return_period})</div>
                    <div className="mt-2">Outward Taxable: <strong>{fmtINR(outTaxableMinor)}</strong></div>
                    <div>Eligible ITC: <strong>{fmtINR(eligibleItcMinor)}</strong></div>
                    <div>Net Payable: <strong>{fmtINR(netCashPayableMinor)}</strong></div>
                </div>
                <div className={cardCls}>
                    <div className="font-bold text-slate-900">e-Invoice, e-Way, TDS {filters.quarter} & Clause 44</div>
                    <div className="mt-2">IRNs: <strong>{einvoices.length}</strong> · EWB: <strong>{ewayBills.length}</strong></div>
                    <div>TDS Deducted: <strong>{fmtINR(form26q?.total_tds_deducted_minor ?? 0)}</strong></div>
                    <div>Clause 44 Total: <strong>{fmtINR(clause44?.total_expenditure_minor ?? 0)}</strong></div>
                </div>
            </div>

            {/* GSTR-2B Import/Reconcile + TDS Deduct/Challan */}
            {companyId > 0 && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <div className={`${cardCls} space-y-2.5`}>
                        <div className="flex items-center justify-between">
                            <h2 className="text-sm font-bold text-slate-900">GSTR-2B Import & ITC Reconciliation ({gstr2bEntries.length})</h2>
                            <button
                                type="button"
                                onClick={() => router.post('/tax/gstr2b/reconcile', { company_id: companyId, branch_id: branchId, ...filters }, { preserveScroll: true })}
                                className={btnIndigoCls}
                            >
                                Reconcile 2B
                            </button>
                        </div>
                        <textarea rows={2} value={gstr2bJson} onChange={(e) => setGstr2bJson(e.target.value)} className={`${inputCls} font-mono`} />
                        <button
                            type="button"
                            onClick={() => router.post('/tax/gstr2b/import', { company_id: companyId, branch_id: branchId, return_period: filters.return_period, entries_json: gstr2bJson }, { preserveScroll: true })}
                            className={btnEmeraldCls}
                        >
                            Import GSTR-2B JSON
                        </button>
                        <div className="max-h-32 overflow-auto divide-y divide-slate-100 text-xs">
                            {gstr2bEntries.map((g: any) => (
                                <div key={g.id} className="flex justify-between py-1">
                                    <span>{g.invoice_no} ({g.supplier_gstin})</span>
                                    <span className="font-mono font-semibold">{g.recon_status}</span>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className={`${cardCls} space-y-2.5`}>
                        <h2 className="text-sm font-bold text-slate-900">TDS Deduction & ITNS 281 Challan ({filters.quarter})</h2>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/tax/tds/deduct', {
                                    company_id: companyId,
                                    branch_id: branchId,
                                    financial_year_id: fyId,
                                    ...tdsForm,
                                    party_id: Number(tdsForm.party_id || parties[0]?.id),
                                }, { preserveScroll: true });
                            }}
                            className="grid grid-cols-4 gap-1.5"
                        >
                            <select value={tdsForm.party_id || String(parties[0]?.id ?? '')} onChange={(e) => setTdsForm((p) => ({ ...p, party_id: e.target.value }))} className={selectCls}>
                                {parties.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                            </select>
                            <input required placeholder="Sec (194J)" value={tdsForm.section_code} onChange={(e) => setTdsForm((p) => ({ ...p, section_code: e.target.value }))} className={inputCls} />
                            <input required placeholder="Gross ₹" value={tdsForm.gross_amount} onChange={(e) => setTdsForm((p) => ({ ...p, gross_amount: e.target.value }))} className={inputCls} />
                            <button type="submit" className={btnDarkCls}>Deduct TDS</button>
                        </form>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/tax/tds/challan', {
                                    company_id: companyId,
                                    branch_id: branchId,
                                    financial_year_id: fyId,
                                    ...challanForm,
                                    bank_account_id: Number(challanForm.bank_account_id || bankAccounts[0]?.id),
                                    tds_entry_ids: unpaidTdsIds,
                                }, { preserveScroll: true });
                            }}
                            className="grid grid-cols-4 gap-1.5 border-t border-slate-200 pt-2"
                        >
                            <input required placeholder="Challan No" value={challanForm.challan_no} onChange={(e) => setChallanForm((p) => ({ ...p, challan_no: e.target.value }))} className={inputCls} />
                            <input required placeholder="BSR" value={challanForm.bsr_code} onChange={(e) => setChallanForm((p) => ({ ...p, bsr_code: e.target.value }))} className={inputCls} />
                            <select value={challanForm.bank_account_id} onChange={(e) => setChallanForm((p) => ({ ...p, bank_account_id: e.target.value }))} className={selectCls}>
                                {bankAccounts.map((b) => <option key={b.id} value={b.id}>{b.bank_name}</option>)}
                            </select>
                            <button type="submit" disabled={unpaidTdsIds.length === 0 || bankAccounts.length === 0} className={`${btnAmberCls} disabled:opacity-40`}>
                                Pay 281 ({unpaidTdsIds.length})
                            </button>
                        </form>
                        <div className="max-h-32 overflow-auto divide-y divide-slate-100 text-xs">
                            {(form26q?.deductees ?? []).map((d: any) => (
                                <div key={d.id} className="flex justify-between py-1">
                                    <span>{d.section_code} · {d.deductee_name}</span>
                                    <span className="font-mono">{fmtINR(d.tax_minor)} ({d.status})</span>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
