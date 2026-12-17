import React, { useMemo, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { fmtINR } from '../../lib/format';
import { ErpBadge, ErpCollapsibleForm, ErpEmptyRow, ErpField, ErpSectionToolbar } from './ErpUi';
import { btnAmberCls, btnDarkCls, btnEmeraldCls, btnIndigoCls, btnOutlineCls, btnRoseCls, cardCls, inputCls, selectCls, todayOrFyStart } from './proUi';
import { ProSubTabs } from './ProSubTabs';

const CONVERSION_TARGETS: Record<string, string[]> = {
    QUOTE: ['SALES_ORDER', 'TAX_INVOICE'],
    SALES_ORDER: ['DELIVERY_CHALLAN', 'TAX_INVOICE'],
    DELIVERY_CHALLAN: ['TAX_INVOICE'],
    TAX_INVOICE: ['CREDIT_NOTE'],
    EXPORT_INVOICE: ['CREDIT_NOTE'],
    BILL_OF_SUPPLY: ['CREDIT_NOTE'],
    PURCHASE_REQ: ['PURCHASE_ORDER'],
    PURCHASE_ORDER: ['GRN', 'PURCHASE_BILL'],
    GRN: ['PURCHASE_BILL'],
    PURCHASE_BILL: ['DEBIT_NOTE'],
};

const POSTABLE_DOC_TYPES = ['TAX_INVOICE', 'EXPORT_INVOICE', 'BILL_OF_SUPPLY', 'PURCHASE_BILL', 'CREDIT_NOTE', 'DEBIT_NOTE'];

export function PartiesPanel({
    companyId = 0,
    fyStart,
    parties,
}: {
    companyId?: number;
    fyStart?: string;
    parties: any[];
}) {
    const defaultDate = todayOrFyStart(fyStart);
    const page = usePage().props as { flash?: { success?: string | null } };
    const portalMatch = String(page.flash?.success ?? '').match(/Portal token issued:\s*(\S+)/i);
    const portalToken = portalMatch ? portalMatch[1] : null;

    const [partySearch, setPartySearch] = useState('');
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
    const [interestModal, setInterestModal] = useState<any | null>(null);
    const [interestForm, setInterestForm] = useState({ as_of_date: defaultDate, post_to_ledger: true });

    const filteredParties = useMemo(() => {
        const q = partySearch.trim().toLowerCase();
        if (!q) return parties;
        return parties.filter((p) => `${p.code} ${p.name} ${p.gstin ?? ''} ${p.party_type}`.toLowerCase().includes(q));
    }, [parties, partySearch]);

    return (
        <div className="space-y-4">
            {portalToken && (
                <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-3 text-xs text-indigo-900">
                    <div>
                        <span className="font-bold">Self-Service Portal Link Ready:</span>{' '}
                        <span className="font-mono">/portal/{portalToken}</span>
                    </div>
                    <a
                        href={`/portal/${portalToken}`}
                        target="_blank"
                        rel="noreferrer"
                        className="rounded-lg bg-indigo-600 px-3 py-1.5 font-bold text-white hover:bg-indigo-700"
                    >
                        Open Customer Portal ↗
                    </a>
                </div>
            )}

            {companyId > 0 && (
                <ErpCollapsibleForm
                    title="Create Customer / Vendor & Sub-Ledger"
                    subtitle="Auto-provisions subsidiary ledger, GSTIN profile, credit limit & MSME 43B(h) classification"
                    buttonLabel="Add Party"
                >
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/parties', { company_id: companyId, ...form }, {
                                preserveScroll: true,
                                onSuccess: () => setForm((p) => ({ ...p, code: '', name: '', gstin: '', udyam_number: '' })),
                            });
                        }}
                        className="space-y-3"
                    >
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
                            <ErpField label="Party Type" required>
                                <select value={form.party_type} onChange={(e) => setForm((p) => ({ ...p, party_type: e.target.value }))} className={selectCls}>
                                    <option value="CUSTOMER">Customer</option>
                                    <option value="VENDOR">Vendor</option>
                                    <option value="BOTH">Both</option>
                                </select>
                            </ErpField>
                            <ErpField label="Party Code" required>
                                <input required placeholder="CUST-02" value={form.code} onChange={(e) => setForm((p) => ({ ...p, code: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Legal / Trade Name" required className="lg:col-span-2">
                                <input required placeholder="Acme Enterprises Pvt Ltd" value={form.name} onChange={(e) => setForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="GSTIN">
                                <input placeholder="Optional 15-char GSTIN" value={form.gstin} onChange={(e) => setForm((p) => ({ ...p, gstin: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Credit Limit (₹)">
                                <input type="number" step="0.01" placeholder="100000" value={form.credit_limit} onChange={(e) => setForm((p) => ({ ...p, credit_limit: e.target.value }))} className={inputCls} />
                            </ErpField>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-6 items-end">
                            <ErpField label="Credit Days">
                                <input type="number" value={form.credit_days} onChange={(e) => setForm((p) => ({ ...p, credit_days: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Credit Policy">
                                <select value={form.credit_control_mode} onChange={(e) => setForm((p) => ({ ...p, credit_control_mode: e.target.value }))} className={selectCls}>
                                    <option value="WARN">Warn Over-Limit</option>
                                    <option value="BLOCK">Block Over-Limit</option>
                                    <option value="REQUIRE_APPROVAL">Require Approval</option>
                                    <option value="NONE">None</option>
                                </select>
                            </ErpField>
                            <label className="flex h-9 items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 text-xs font-medium text-slate-700 cursor-pointer">
                                <input type="checkbox" checked={form.is_msme} onChange={(e) => setForm((p) => ({ ...p, is_msme: e.target.checked }))} />
                                <span>MSME 43B(h)</span>
                            </label>
                            {form.is_msme && (
                                <>
                                    <ErpField label="MSME Tier">
                                        <select value={form.msme_type} onChange={(e) => setForm((p) => ({ ...p, msme_type: e.target.value }))} className={selectCls}>
                                            <option value="MICRO">Micro</option>
                                            <option value="SMALL">Small</option>
                                            <option value="MEDIUM">Medium</option>
                                        </select>
                                    </ErpField>
                                    <ErpField label="Udyam Number">
                                        <input placeholder="UDYAM-MH-01-..." value={form.udyam_number} onChange={(e) => setForm((p) => ({ ...p, udyam_number: e.target.value }))} className={inputCls} />
                                    </ErpField>
                                </>
                            )}
                            <div className={form.is_msme ? '' : 'lg:col-span-3 flex justify-end'}>
                                <button type="submit" className={btnEmeraldCls}>+ Create Party</button>
                            </div>
                        </div>
                    </form>
                </ErpCollapsibleForm>
            )}

            <ErpSectionToolbar
                title="Parties, Credit Control & MSME"
                subtitle="Search customer and vendor ledgers, compute overdue interest, or issue self-service portal links"
                count={filteredParties.length}
                search={partySearch}
                onSearchChange={setPartySearch}
                searchPlaceholder="Search code, name, GSTIN..."
            />

            <div className={cardCls}>
                <div className="overflow-auto">
                    <table className="w-full text-left text-xs">
                        <thead className="border-b border-slate-200 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th className="py-2 pr-3">Code</th>
                                <th className="py-2 pr-3">Name</th>
                                <th className="py-2 pr-3">Type</th>
                                <th className="py-2 pr-3">GSTIN</th>
                                <th className="py-2 pr-3">Credit Limit</th>
                                <th className="py-2 pr-3">MSME</th>
                                <th className="py-2 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {filteredParties.map((p) => (
                                <tr key={p.id} className="hover:bg-slate-50/70">
                                    <td className="py-2 pr-3 font-mono font-semibold text-slate-700">{p.code}</td>
                                    <td className="py-2 pr-3 font-semibold text-slate-900">{p.name}</td>
                                    <td className="py-2 pr-3">
                                        <ErpBadge tone={p.party_type === 'CUSTOMER' ? 'indigo' : p.party_type === 'VENDOR' ? 'amber' : 'slate'}>
                                            {p.party_type}
                                        </ErpBadge>
                                    </td>
                                    <td className="py-2 pr-3 font-mono text-slate-600">{p.gstin ?? 'URP'}</td>
                                    <td className="py-2 pr-3 font-mono">{fmtINR(p.credit_limit_minor ?? 0)} ({p.credit_control_mode})</td>
                                    <td className="py-2 pr-3">{p.is_msme ? <ErpBadge tone="emerald">{p.msme_type}</ErpBadge> : '—'}</td>
                                    <td className="py-2 text-right">
                                        {companyId > 0 && (
                                            <div className="inline-flex gap-1.5">
                                                <button
                                                    type="button"
                                                    onClick={() => setInterestModal(p)}
                                                    className="rounded-md bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-800 hover:bg-amber-100 cursor-pointer"
                                                >
                                                    Interest
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => router.post(`/parties/${p.id}/portal-token`, { company_id: companyId }, { preserveScroll: true })}
                                                    className="rounded-md bg-indigo-50 px-2.5 py-1 text-[11px] font-semibold text-indigo-700 hover:bg-indigo-100 cursor-pointer"
                                                >
                                                    Portal Link
                                                </button>
                                            </div>
                                        )}
                                    </td>
                                </tr>
                            ))}
                            {filteredParties.length === 0 && (
                                <ErpEmptyRow colSpan={7} message="No parties match your search." />
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            {interestModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(`/parties/${interestModal.id}/interest`, interestForm, {
                                preserveScroll: true,
                                onSuccess: () => setInterestModal(null),
                            });
                        }}
                        className="w-full max-w-sm rounded-2xl bg-white p-5 space-y-3 shadow-2xl"
                    >
                        <h3 className="text-sm font-bold text-slate-900">Overdue Interest · {interestModal.name}</h3>
                        <ErpField label="Calculate As Of Date" required>
                            <input
                                type="date"
                                required
                                value={interestForm.as_of_date}
                                onChange={(e) => setInterestForm((p) => ({ ...p, as_of_date: e.target.value }))}
                                className={inputCls}
                            />
                        </ErpField>
                        <label className="flex items-center gap-2 text-xs text-slate-700">
                            <input
                                type="checkbox"
                                checked={interestForm.post_to_ledger}
                                onChange={(e) => setInterestForm((p) => ({ ...p, post_to_ledger: e.target.checked }))}
                            />
                            <span>Post Interest Journal Voucher automatically</span>
                        </label>
                        <div className="flex justify-end gap-2 pt-1">
                            <button type="button" onClick={() => setInterestModal(null)} className={btnOutlineCls}>Cancel</button>
                            <button type="submit" className={btnAmberCls}>Calculate Interest</button>
                        </div>
                    </form>
                </div>
            )}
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
    assetCategories = [],
    bankAccounts = [],
}: {
    companyId: number;
    branchId?: number;
    fyId?: number;
    fyStart?: string;
    documents: any[];
    parties?: any[];
    accounts?: any[];
    items?: any[];
    assetCategories?: any[];
    bankAccounts?: any[];
}) {
    const defaultDate = todayOrFyStart(fyStart);
    const cashBankAccounts = accounts.filter((a) => ['CASH', 'BANK', 'BANK_OD'].includes(a.account_subtype));
    const [tab, setTab] = useState<'list' | 'create'>('list');
    const [docSearch, setDocSearch] = useState('');
    const [docTypeFilter, setDocTypeFilter] = useState('ALL');
    const printIframeRef = useRef<HTMLIFrameElement>(null);

    const [docForm, setDocForm] = useState({
        doc_type: 'TAX_INVOICE',
        party_id: String(parties[0]?.id ?? ''),
        doc_date: defaultDate,
        currency: 'INR',
        exchange_rate: '86.50',
        notes: '',
        credit_override: false,
        post_immediately: true,
    });
    const [lines, setLines] = useState<Array<{ item_id: string; godown_id: string; description: string; quantity: string; unit_price: string; gst_rate_pct: string; hsn_sac: string }>>([
        { item_id: '', godown_id: '', description: items[0]?.name ?? 'Consulting / Goods', quantity: '1', unit_price: '1000', gst_rate_pct: '18', hsn_sac: items[0]?.hsn_sac ?? '' },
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
    const [capDoc, setCapDoc] = useState<any | null>(null);
    const [capForm, setCapForm] = useState({
        category_id: String(assetCategories[0]?.id ?? ''),
        asset_code: 'FA-BILL-01',
        asset_name: '',
        put_to_use_date: defaultDate,
    });
    const [fxDoc, setFxDoc] = useState<any | null>(null);
    const [fxSettleForm, setFxSettleForm] = useState({
        bank_account_id: String(bankAccounts[0]?.id ?? ''),
        foreign_amount: '100',
        settlement_date: defaultDate,
        settlement_rate: '86.50',
        reference_no: '',
    });
    const [editDoc, setEditDoc] = useState<any | null>(null);
    const [editForm, setEditForm] = useState<{
        doc_date: string;
        notes: string;
        lines: Array<{ item_id: string; description: string; hsn_sac: string; quantity: string; unit_price: string; gst_rate_pct: string }>;
    }>({ doc_date: defaultDate, notes: '', lines: [] });
    const [convertModal, setConvertModal] = useState<{
        doc: any;
        target_doc_type: string;
        doc_date: string;
        post_immediately: boolean;
        line_quantities: Record<number, string>;
    } | null>(null);
    const [printHtml, setPrintHtml] = useState<string | null>(null);

    const applyCatalogItem = (idx: number, itemId: string) => {
        if (!itemId) {
            setLines((prev) => prev.map((l, i) => (i === idx ? { ...l, item_id: '' } : l)));
            return;
        }
        const it = items.find((x) => String(x.id) === itemId);
        if (!it) return;
        setLines((prev) =>
            prev.map((l, i) =>
                i === idx
                    ? {
                          ...l,
                          item_id: itemId,
                          description: it.name,
                          unit_price: ((it.selling_price_minor ?? 0) / 100).toFixed(2),
                          gst_rate_pct: String((it.gst_rate_bps ?? 1800) / 100),
                          hsn_sac: it.hsn_sac ?? '',
                      }
                    : l
            )
        );
    };

    const openEditModal = (d: any) => {
        setEditDoc(d);
        setEditForm({
            doc_date: d.doc_date ?? defaultDate,
            notes: d.notes ?? '',
            lines: (d.lines ?? []).map((l: any) => ({
                item_id: l.item_id ? String(l.item_id) : '',
                description: l.description ?? '',
                hsn_sac: l.hsn_sac ?? '',
                quantity: String(Number(l.quantity ?? 1)),
                unit_price: ((l.unit_price_minor ?? 0) / 100).toFixed(2),
                gst_rate_pct: String((l.gst_rate_bps ?? 1800) / 100),
            })),
        });
    };

    const openConvertModal = (d: any, targetDocType: string) => {
        const qtys: Record<number, string> = {};
        for (const l of d.lines ?? []) {
            const rem = Math.max(0, Number(l.quantity ?? 0) - Number(l.converted_quantity ?? 0));
            if (rem > 0) {
                qtys[l.id] = String(rem);
            }
        }
        setConvertModal({
            doc: d,
            target_doc_type: targetDocType,
            doc_date: defaultDate,
            post_immediately: POSTABLE_DOC_TYPES.includes(targetDocType),
            line_quantities: qtys,
        });
    };

    const openPrint = async (docId: number) => {
        const res = await fetch(`/documents/${docId}/print`, { headers: { Accept: 'application/json' } });
        if (res.ok) {
            const json = await res.json();
            setPrintHtml(json?.data?.html ?? null);
        }
    };

    const docTotals = useMemo(() => {
        let taxable = 0;
        let gst = 0;
        for (const l of lines) {
            const q = Number(l.quantity) || 0;
            const rate = Number(l.unit_price) || 0;
            const taxPct = Number(l.gst_rate_pct) || 0;
            const lineTaxable = q * rate;
            taxable += lineTaxable;
            gst += (lineTaxable * taxPct) / 100;
        }
        return { taxable, gst, grand: taxable + gst };
    }, [lines]);

    const filteredDocuments = useMemo(() => {
        const q = docSearch.trim().toLowerCase();
        return documents.filter((d) => {
            if (docTypeFilter !== 'ALL' && d.doc_type !== docTypeFilter) return false;
            if (!q) return true;
            return `${d.doc_no} ${d.doc_type} ${d.party?.name ?? ''} ${d.status}`.toLowerCase().includes(q);
        });
    }, [documents, docSearch, docTypeFilter]);

    return (
        <div className="space-y-4">
            <ProSubTabs
                active={tab}
                onChange={(k) => setTab(k as 'list' | 'create')}
                tabs={[
                    { key: 'list', label: 'Document Register & Actions', badge: documents.length },
                    { key: 'create', label: '+ Create Doc & FIFO Settlement' },
                ]}
            />

            {tab === 'create' && (
                <div className="grid gap-5 xl:grid-cols-12 items-start">
                    <form
                        id="pro-doc-create-form"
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
                                    currency: docForm.currency || 'INR',
                                    exchange_rate: docForm.currency !== 'INR' && docForm.exchange_rate ? docForm.exchange_rate : undefined,
                                    notes: docForm.notes || undefined,
                                    credit_override: docForm.credit_override,
                                    post_immediately: docForm.post_immediately,
                                    lines: lines.map((l) => ({
                                        ...l,
                                        item_id: l.item_id ? Number(l.item_id) : undefined,
                                        godown_id: l.godown_id ? Number(l.godown_id) : undefined,
                                    })),
                                },
                                { preserveScroll: true, onSuccess: () => setTab('list') }
                            );
                        }}
                        className={`${cardCls} xl:col-span-8 space-y-4`}
                    >
                        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                            <div>
                                <h2 className="text-sm font-bold text-slate-900">Invoice &amp; Commercial Billing Studio</h2>
                                <p className="text-xs text-slate-500">Create Tax Invoices, Quotes, Sales Orders, Purchase Bills &amp; Notes with live GST breakup</p>
                            </div>
                            <ErpBadge tone="indigo">{docForm.doc_type.replace('_', ' ')}</ErpBadge>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-3">
                            <ErpField label="Document Type" required>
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
                            </ErpField>
                            <ErpField label="Customer / Vendor" required>
                                <select value={docForm.party_id || String(parties[0]?.id ?? '')} onChange={(e) => setDocForm((p) => ({ ...p, party_id: e.target.value }))} className={selectCls}>
                                    {parties.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                                </select>
                            </ErpField>
                            <ErpField label="Document Date" required>
                                <input type="date" required value={docForm.doc_date} onChange={(e) => setDocForm((p) => ({ ...p, doc_date: e.target.value }))} className={inputCls} />
                            </ErpField>
                        </div>

                        <div className="overflow-x-auto rounded-xl border border-slate-200">
                            <div className="hidden min-w-[680px] grid-cols-12 gap-2 bg-slate-50 px-3 py-2 text-[10px] font-bold uppercase tracking-wide text-slate-500 sm:grid">
                                <div className="col-span-3">Catalog Item</div>
                                <div className="col-span-3">Description</div>
                                <div className="col-span-1">HSN</div>
                                <div className="col-span-1 text-right">Qty</div>
                                <div className="col-span-2 text-right">Rate ₹</div>
                                <div className="col-span-1 text-right">GST%</div>
                                <div className="col-span-1 text-right">Total</div>
                            </div>
                            <div className="divide-y divide-slate-100 p-2 space-y-2">
                                {lines.map((l, idx) => {
                                    const rowTaxable = (Number(l.quantity) || 0) * (Number(l.unit_price) || 0);
                                    const rowTotal = rowTaxable * (1 + (Number(l.gst_rate_pct) || 0) / 100);
                                    return (
                                        <div key={idx} className="grid grid-cols-2 gap-1.5 pt-1 first:pt-0 sm:min-w-[680px] sm:grid-cols-12 sm:items-center">
                                            <select aria-label="Catalog Item" value={l.item_id ?? ''} onChange={(e) => applyCatalogItem(idx, e.target.value)} className={`${selectCls} col-span-2 sm:col-span-3`}>
                                                <option value="">Custom item...</option>
                                                {items.map((it) => <option key={it.id} value={it.id}>{it.name}</option>)}
                                            </select>
                                            <input required aria-label="Description" placeholder="Description" value={l.description} onChange={(e) => setLines((p) => p.map((r, i) => (i === idx ? { ...r, description: e.target.value } : r)))} className={`${inputCls} col-span-2 sm:col-span-3`} />
                                            <input aria-label="HSN" placeholder="HSN" value={l.hsn_sac} onChange={(e) => setLines((p) => p.map((r, i) => (i === idx ? { ...r, hsn_sac: e.target.value } : r)))} className={`${inputCls} sm:col-span-1`} />
                                            <input required aria-label="Qty" type="number" step="0.01" placeholder="Qty" value={l.quantity} onChange={(e) => setLines((p) => p.map((r, i) => (i === idx ? { ...r, quantity: e.target.value } : r)))} className={`${inputCls} text-right font-mono sm:col-span-1`} />
                                            <input required aria-label="Rate" type="number" step="0.01" placeholder="Rate" value={l.unit_price} onChange={(e) => setLines((p) => p.map((r, i) => (i === idx ? { ...r, unit_price: e.target.value } : r)))} className={`${inputCls} text-right font-mono sm:col-span-2`} />
                                            <div className="flex items-center gap-1 sm:col-span-1">
                                                <input required aria-label="GST Percent" type="number" step="0.1" placeholder="18" value={l.gst_rate_pct} onChange={(e) => setLines((p) => p.map((r, i) => (i === idx ? { ...r, gst_rate_pct: e.target.value } : r)))} className={`${inputCls} px-1.5 text-right font-mono`} />
                                            </div>
                                            <div className="flex items-center justify-end gap-1.5 sm:col-span-1">
                                                <span className="font-mono text-[11px] font-bold tabular-nums text-slate-800">₹{rowTotal.toFixed(0)}</span>
                                                <button
                                                    type="button"
                                                    disabled={lines.length <= 1}
                                                    onClick={() => lines.length > 1 && setLines((p) => p.filter((_, i) => i !== idx))}
                                                    className="text-slate-400 hover:text-rose-600 disabled:opacity-30 cursor-pointer"
                                                    title="Remove item line"
                                                >
                                                    <Trash2 className="h-3.5 w-3.5" />
                                                </button>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-4 text-xs">
                            <ErpField label="Currency">
                                <input maxLength={3} value={docForm.currency} onChange={(e) => setDocForm((p) => ({ ...p, currency: e.target.value.toUpperCase() }))} className={`${inputCls} font-mono uppercase`} />
                            </ErpField>
                            {docForm.currency !== 'INR' && (
                                <ErpField label="FX Rate to INR">
                                    <input type="number" step="0.0001" value={docForm.exchange_rate} onChange={(e) => setDocForm((p) => ({ ...p, exchange_rate: e.target.value }))} className={inputCls} />
                                </ErpField>
                            )}
                            <ErpField label="Reference / Internal Notes" className={docForm.currency !== 'INR' ? 'sm:col-span-2' : 'sm:col-span-3'}>
                                <input placeholder="PO #, dispatch note, or terms" value={docForm.notes} onChange={(e) => setDocForm((p) => ({ ...p, notes: e.target.value }))} className={inputCls} />
                            </ErpField>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                            <button
                                type="button"
                                onClick={() => setLines((p) => [...p, { item_id: '', godown_id: '', description: '', quantity: '1', unit_price: '0', gst_rate_pct: '18', hsn_sac: '' }])}
                                className={btnOutlineCls}
                            >
                                <Plus className="h-3.5 w-3.5" /> Add Line Item
                            </button>
                            <div className="flex flex-wrap gap-2">
                                <label className="flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50/60 px-3 py-1.5 font-medium text-amber-900 cursor-pointer">
                                    <input type="checkbox" checked={docForm.credit_override} onChange={(e) => setDocForm((p) => ({ ...p, credit_override: e.target.checked }))} />
                                    <span>Credit Limit Override</span>
                                </label>
                                <label className="flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 font-medium text-slate-700 cursor-pointer">
                                    <input type="checkbox" checked={docForm.post_immediately} onChange={(e) => setDocForm((p) => ({ ...p, post_immediately: e.target.checked }))} />
                                    <span>Post to General Ledger Immediately</span>
                                </label>
                            </div>
                        </div>
                    </form>

                    <div className="xl:col-span-4 space-y-4">
                        <div className="rounded-xl bg-slate-900 p-5 text-white shadow-sm space-y-3">
                            <div className="text-xs font-bold uppercase tracking-wider text-slate-400">Live Document Summary</div>
                            <div className="space-y-1.5 text-xs">
                                <div className="flex justify-between text-slate-300">
                                    <span>Taxable Subtotal</span>
                                    <span className="font-mono tabular-nums">₹{docTotals.taxable.toFixed(2)}</span>
                                </div>
                                <div className="flex justify-between text-slate-300">
                                    <span>Estimated GST</span>
                                    <span className="font-mono tabular-nums">₹{docTotals.gst.toFixed(2)}</span>
                                </div>
                                <div className="flex justify-between border-t border-white/10 pt-2 text-base font-extrabold text-emerald-400">
                                    <span>Grand Total</span>
                                    <span className="font-mono tabular-nums">₹{docTotals.grand.toFixed(2)}</span>
                                </div>
                            </div>
                            <button
                                type="submit"
                                form="pro-doc-create-form"
                                disabled={parties.length === 0}
                                className="w-full rounded-xl bg-emerald-500 py-2.5 text-xs font-extrabold text-slate-950 transition hover:bg-emerald-400 disabled:opacity-40 cursor-pointer"
                            >
                                Save Document
                            </button>
                        </div>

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
                            className={`${cardCls} space-y-3`}
                        >
                            <h2 className="text-sm font-bold text-slate-900">Quick Bill-by-Bill FIFO Settlement</h2>
                            <div className="grid grid-cols-2 gap-2.5">
                                <ErpField label="Direction" required>
                                    <select value={settleForm.direction} onChange={(e) => setSettleForm((p) => ({ ...p, direction: e.target.value }))} className={selectCls}>
                                        <option value="RECEIPT">Customer Receipt</option>
                                        <option value="PAYMENT">Vendor Payment</option>
                                    </select>
                                </ErpField>
                                <ErpField label="Party" required>
                                    <select value={settleForm.party_id || String(parties[0]?.id ?? '')} onChange={(e) => setSettleForm((p) => ({ ...p, party_id: e.target.value }))} className={selectCls}>
                                        {parties.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                                    </select>
                                </ErpField>
                                <ErpField label="Cash / Bank" required>
                                    <select value={settleForm.account_id} onChange={(e) => setSettleForm((p) => ({ ...p, account_id: e.target.value }))} className={selectCls}>
                                        {(cashBankAccounts.length ? cashBankAccounts : accounts).map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}
                                    </select>
                                </ErpField>
                                <ErpField label="Amount (₹)" required>
                                    <input type="number" step="0.01" required placeholder="0.00" value={settleForm.amount} onChange={(e) => setSettleForm((p) => ({ ...p, amount: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Date" required>
                                    <input type="date" required value={settleForm.settlement_date} onChange={(e) => setSettleForm((p) => ({ ...p, settlement_date: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <div className="flex items-end">
                                    <button type="submit" disabled={parties.length === 0} className={`${btnIndigoCls} w-full`}>
                                        Auto-Settle FIFO
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {tab === 'list' && (
                <div className="space-y-4">
                    <ErpSectionToolbar
                        title="Commercial Pipelines & Invoices"
                        subtitle="Quotes, sales orders, tax invoices, GRNs, purchase bills & compliance actions"
                        count={filteredDocuments.length}
                        search={docSearch}
                        onSearchChange={setDocSearch}
                        searchPlaceholder="Search doc #, party..."
                        actions={
                            <>
                                <select
                                    aria-label="Filter documents by type"
                                    value={docTypeFilter}
                                    onChange={(e) => setDocTypeFilter(e.target.value)}
                                    className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700"
                                >
                                    <option value="ALL">All Doc Types</option>
                                    {['QUOTE', 'SALES_ORDER', 'DELIVERY_CHALLAN', 'TAX_INVOICE', 'EXPORT_INVOICE', 'BILL_OF_SUPPLY', 'PURCHASE_ORDER', 'GRN', 'PURCHASE_BILL', 'CREDIT_NOTE', 'DEBIT_NOTE'].map((t) => (
                                        <option key={t} value={t}>{t.replace(/_/g, ' ')}</option>
                                    ))}
                                </select>
                                <button type="button" onClick={() => setTab('create')} className={btnEmeraldCls}>
                                    <Plus className="h-3.5 w-3.5" /> New Document
                                </button>
                            </>
                        }
                    />
                    <div className={cardCls}>
                        <div className="overflow-auto">
                            <table className="w-full text-left text-xs">
                                <thead className="border-b border-slate-200 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                    <tr>
                                        <th className="py-2 pr-3">Doc No</th>
                                        <th className="py-2 pr-3">Type</th>
                                        <th className="py-2 pr-3">Party</th>
                                        <th className="py-2 pr-3">Date</th>
                                        <th className="py-2 pr-3 text-right">Total</th>
                                        <th className="py-2 pr-3 text-right">Unpaid</th>
                                        <th className="py-2 pr-3">Status</th>
                                        <th className="py-2 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {filteredDocuments.map((d) => {
                                    const nextTypes = ['CONVERTED', 'CANCELLED'].includes(d.status) ? [] : (CONVERSION_TARGETS[d.doc_type] ?? []);
                                    const statusTone = d.status === 'POSTED' || d.status === 'PAID'
                                        ? 'emerald'
                                        : d.status === 'CONVERTED'
                                            ? 'indigo'
                                            : d.status === 'CANCELLED'
                                                ? 'rose'
                                                : 'amber';
                                    return (
                                        <tr key={d.id} className="hover:bg-slate-50/70">
                                            <td className="py-2 pr-3 font-mono font-semibold whitespace-nowrap">{d.doc_no}</td>
                                            <td className="py-2 pr-3 whitespace-nowrap">{d.doc_type}</td>
                                            <td className="py-2 pr-3">{d.party?.name ?? '—'}</td>
                                            <td className="py-2 pr-3 whitespace-nowrap">{d.doc_date}</td>
                                            <td className="py-2 pr-3 text-right font-mono tabular-nums">{fmtINR(d.grand_total_minor)}</td>
                                            <td className="py-2 pr-3 text-right font-mono tabular-nums text-amber-700">
                                                {fmtINR(Math.max(0, (d.grand_total_minor ?? 0) - (d.settled_minor ?? 0)))}
                                            </td>
                                            <td className="py-2 pr-3 whitespace-nowrap"><ErpBadge tone={statusTone}>{d.status}</ErpBadge></td>
                                            <td className="py-2 text-right">
                                                <div className="inline-flex flex-wrap justify-end gap-1">
                                                    {d.status === 'DRAFT' && POSTABLE_DOC_TYPES.includes(d.doc_type) && (
                                                        <button
                                                            type="button"
                                                            onClick={() => router.post(`/documents/${d.id}/post`, { company_id: companyId }, { preserveScroll: true })}
                                                            className="rounded bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-800 cursor-pointer"
                                                        >
                                                            Post
                                                        </button>
                                                    )}
                                                    {d.status === 'PENDING_APPROVAL' && (
                                                        <button
                                                            type="button"
                                                            onClick={() => router.post(`/documents/${d.id}/post`, { company_id: companyId, credit_override: true }, { preserveScroll: true })}
                                                            className="rounded bg-amber-100 px-2 py-0.5 font-semibold text-amber-800 cursor-pointer"
                                                        >
                                                            Override &amp; Post
                                                        </button>
                                                    )}
                                                    {['DRAFT', 'OPEN', 'PENDING_APPROVAL'].includes(d.status) && (
                                                        <>
                                                            <button
                                                                type="button"
                                                                onClick={() => openEditModal(d)}
                                                                className="rounded bg-sky-100 px-2 py-0.5 font-semibold text-sky-800 cursor-pointer"
                                                            >
                                                                Edit
                                                            </button>
                                                            <button
                                                                type="button"
                                                                onClick={() => router.post(`/documents/${d.id}/cancel`, { reason: 'Cancelled in Pro Desk' }, { preserveScroll: true })}
                                                                className="rounded bg-rose-50 px-2 py-0.5 font-semibold text-rose-700 cursor-pointer"
                                                            >
                                                                Cancel
                                                            </button>
                                                        </>
                                                    )}
                                                    {nextTypes.map((tgt) => (
                                                        <button
                                                            key={tgt}
                                                            type="button"
                                                            onClick={() => openConvertModal(d, tgt)}
                                                            className="rounded bg-slate-100 px-1.5 py-0.5 font-semibold text-slate-700 cursor-pointer"
                                                        >
                                                            → {tgt.replace(/_/g, ' ')}
                                                        </button>
                                                    ))}
                                                    {['TAX_INVOICE', 'EXPORT_INVOICE', 'CREDIT_NOTE', 'DEBIT_NOTE'].includes(d.doc_type) && !['DRAFT', 'CANCELLED', 'PENDING_APPROVAL'].includes(d.status) && (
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
                                                                onClick={() => router.post(`/documents/${d.id}/dpi-einvoice`, {}, { preserveScroll: true })}
                                                                className="rounded bg-violet-50 px-2 py-0.5 font-semibold text-violet-700 cursor-pointer"
                                                            >
                                                                DPI IRN
                                                            </button>
                                                            <button
                                                                type="button"
                                                                onClick={() => router.post(`/documents/${d.id}/einvoice/cancel`, { reason: 'Cancelled in Pro Desk' }, { preserveScroll: true })}
                                                                className="rounded bg-rose-50 px-2 py-0.5 font-semibold text-rose-700 cursor-pointer"
                                                            >
                                                                Cancel IRN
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
                                                        <>
                                                            <button
                                                                type="button"
                                                                onClick={() => router.post('/pro/intelligence/three-way-match', { company_id: companyId, document_id: d.id }, { preserveScroll: true })}
                                                                className="rounded bg-amber-50 px-2 py-0.5 font-semibold text-amber-800 cursor-pointer"
                                                            >
                                                                3-Way Match
                                                            </button>
                                                            <button
                                                                type="button"
                                                                onClick={() => {
                                                                    setCapDoc(d);
                                                                    setCapForm({
                                                                        category_id: String(assetCategories[0]?.id ?? ''),
                                                                        asset_code: `FA-${d.id}`,
                                                                        asset_name: d.doc_no,
                                                                        put_to_use_date: defaultDate,
                                                                    });
                                                                }}
                                                                className="rounded bg-emerald-50 px-2 py-0.5 font-semibold text-emerald-800 cursor-pointer"
                                                            >
                                                                Capitalize FA
                                                            </button>
                                                        </>
                                                    )}
                                                    {d.currency && d.currency !== 'INR' && ['POSTED', 'PARTIALLY_PAID'].includes(d.status) && bankAccounts.length > 0 && (
                                                        <button
                                                            type="button"
                                                            onClick={() => {
                                                                setFxDoc(d);
                                                                setFxSettleForm((p) => ({
                                                                    ...p,
                                                                    bank_account_id: String(bankAccounts[0]?.id ?? ''),
                                                                    foreign_amount: ((d.grand_total_minor ?? 0) / 100).toFixed(2),
                                                                }));
                                                            }}
                                                            className="rounded bg-teal-50 px-2 py-0.5 font-semibold text-teal-800 cursor-pointer"
                                                        >
                                                            FX Settle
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
                                {filteredDocuments.length === 0 && (
                                    <ErpEmptyRow colSpan={8} message="No commercial documents match your filter." />
                                )}
                            </tbody>
                        </table>
                        </div>
                    </div>
                </div>
            )}

            {ewbDoc && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(`/documents/${ewbDoc.id}/ewaybill`, { company_id: companyId, ...ewbForm }, { preserveScroll: true, onSuccess: () => setEwbDoc(null) });
                        }}
                        className="w-full max-w-sm rounded-2xl bg-white p-5 space-y-3 shadow-2xl"
                    >
                        <h3 className="text-sm font-bold text-slate-900">Generate E-Way Bill · {ewbDoc.doc_no}</h3>
                        <ErpField label="Vehicle Number" required>
                            <input required placeholder="MH12AB1234" value={ewbForm.vehicle_no} onChange={(e) => setEwbForm((p) => ({ ...p, vehicle_no: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <ErpField label="Distance (Km)" required>
                            <input type="number" required placeholder="120" value={ewbForm.distance_km} onChange={(e) => setEwbForm((p) => ({ ...p, distance_km: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <ErpField label="Transport Mode" required>
                            <select value={ewbForm.transport_mode} onChange={(e) => setEwbForm((p) => ({ ...p, transport_mode: e.target.value }))} className={selectCls}>
                                <option value="ROAD">ROAD</option>
                                <option value="RAIL">RAIL</option>
                                <option value="AIR">AIR</option>
                                <option value="SHIP">SHIP</option>
                            </select>
                        </ErpField>
                        <div className="flex justify-end gap-2 pt-1">
                            <button type="button" onClick={() => setEwbDoc(null)} className={btnOutlineCls}>Cancel</button>
                            <button type="submit" className={btnIndigoCls}>Generate EWB</button>
                        </div>
                    </form>
                </div>
            )}

            {capDoc && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(`/documents/${capDoc.id}/capitalize-asset`, capForm, {
                                preserveScroll: true,
                                onSuccess: () => setCapDoc(null),
                            });
                        }}
                        className="w-full max-w-sm rounded-2xl bg-white p-5 space-y-3 shadow-2xl"
                    >
                        <h3 className="text-sm font-bold text-slate-900">Capitalize Purchase Bill · {capDoc.doc_no}</h3>
                        <ErpField label="Asset Category" required>
                            <select required value={capForm.category_id} onChange={(e) => setCapForm((p) => ({ ...p, category_id: e.target.value }))} className={selectCls}>
                                {assetCategories.length === 0 && <option value="">Seed asset categories first</option>}
                                {assetCategories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </select>
                        </ErpField>
                        <ErpField label="Asset Code" required>
                            <input required placeholder="FA-001" value={capForm.asset_code} onChange={(e) => setCapForm((p) => ({ ...p, asset_code: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <ErpField label="Asset Name" required>
                            <input required placeholder="Asset Name" value={capForm.asset_name} onChange={(e) => setCapForm((p) => ({ ...p, asset_name: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <ErpField label="Put to Use Date" required>
                            <input type="date" value={capForm.put_to_use_date} onChange={(e) => setCapForm((p) => ({ ...p, put_to_use_date: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <div className="flex justify-end gap-2 pt-1">
                            <button type="button" onClick={() => setCapDoc(null)} className={btnOutlineCls}>Cancel</button>
                            <button type="submit" disabled={assetCategories.length === 0} className={btnEmeraldCls}>Capitalize</button>
                        </div>
                    </form>
                </div>
            )}

            {fxDoc && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(`/documents/${fxDoc.id}/fx-settle`, fxSettleForm, {
                                preserveScroll: true,
                                onSuccess: () => setFxDoc(null),
                            });
                        }}
                        className="w-full max-w-sm rounded-2xl bg-white p-5 space-y-3 shadow-2xl"
                    >
                        <h3 className="text-sm font-bold text-slate-900">AS-11 FX Settlement · {fxDoc.doc_no}</h3>
                        <ErpField label="Bank Account" required>
                            <select required value={fxSettleForm.bank_account_id} onChange={(e) => setFxSettleForm((p) => ({ ...p, bank_account_id: e.target.value }))} className={selectCls}>
                                {bankAccounts.map((b) => <option key={b.id} value={b.id}>{b.bank_name}</option>)}
                            </select>
                        </ErpField>
                        <ErpField label="Foreign Currency Amount" required>
                            <input required placeholder="100.00" value={fxSettleForm.foreign_amount} onChange={(e) => setFxSettleForm((p) => ({ ...p, foreign_amount: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <ErpField label="Settlement Exchange Rate (INR)">
                            <input placeholder="86.50" value={fxSettleForm.settlement_rate} onChange={(e) => setFxSettleForm((p) => ({ ...p, settlement_rate: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <ErpField label="Settlement Date" required>
                            <input type="date" required value={fxSettleForm.settlement_date} onChange={(e) => setFxSettleForm((p) => ({ ...p, settlement_date: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <div className="flex justify-end gap-2 pt-1">
                            <button type="button" onClick={() => setFxDoc(null)} className={btnOutlineCls}>Cancel</button>
                            <button type="submit" className={btnDarkCls}>Settle FX</button>
                        </div>
                    </form>
                </div>
            )}

            {editDoc && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(`/documents/${editDoc.id}/update`, {
                                doc_date: editForm.doc_date,
                                notes: editForm.notes,
                                lines: editForm.lines.map((l) => ({
                                    ...l,
                                    item_id: l.item_id ? Number(l.item_id) : undefined,
                                })),
                            }, { preserveScroll: true, onSuccess: () => setEditDoc(null) });
                        }}
                        className="w-full max-w-2xl rounded-2xl bg-white p-5 space-y-3 shadow-2xl max-h-[90vh] overflow-y-auto"
                    >
                        <h3 className="text-sm font-bold text-slate-900">Edit Draft · {editDoc.doc_no} ({editDoc.doc_type})</h3>
                        <div className="grid grid-cols-2 gap-2.5">
                            <ErpField label="Document Date" required>
                                <input type="date" required value={editForm.doc_date} onChange={(e) => setEditForm((p) => ({ ...p, doc_date: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Notes">
                                <input value={editForm.notes} onChange={(e) => setEditForm((p) => ({ ...p, notes: e.target.value }))} className={inputCls} />
                            </ErpField>
                        </div>
                        <div className="space-y-2 border-t pt-2">
                            {editForm.lines.map((l, idx) => (
                                <div key={idx} className="grid grid-cols-6 gap-1.5 items-center">
                                    <input required placeholder="Description" value={l.description} onChange={(e) => setEditForm((p) => ({ ...p, lines: p.lines.map((r, i) => (i === idx ? { ...r, description: e.target.value } : r)) }))} className={`${inputCls} col-span-2`} />
                                    <input placeholder="HSN" value={l.hsn_sac} onChange={(e) => setEditForm((p) => ({ ...p, lines: p.lines.map((r, i) => (i === idx ? { ...r, hsn_sac: e.target.value } : r)) }))} className={inputCls} />
                                    <input required type="number" step="0.01" value={l.quantity} onChange={(e) => setEditForm((p) => ({ ...p, lines: p.lines.map((r, i) => (i === idx ? { ...r, quantity: e.target.value } : r)) }))} className={inputCls} />
                                    <input required type="number" step="0.01" value={l.unit_price} onChange={(e) => setEditForm((p) => ({ ...p, lines: p.lines.map((r, i) => (i === idx ? { ...r, unit_price: e.target.value } : r)) }))} className={inputCls} />
                                    <div className="flex gap-1 items-center">
                                        <input required type="number" step="0.1" value={l.gst_rate_pct} onChange={(e) => setEditForm((p) => ({ ...p, lines: p.lines.map((r, i) => (i === idx ? { ...r, gst_rate_pct: e.target.value } : r)) }))} className={inputCls} />
                                        {editForm.lines.length > 1 && (
                                            <button type="button" onClick={() => setEditForm((p) => ({ ...p, lines: p.lines.filter((_, i) => i !== idx) }))} className="text-rose-600 cursor-pointer"><Trash2 className="h-3.5 w-3.5" /></button>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                        <div className="flex justify-end gap-2 pt-2">
                            <button type="button" onClick={() => setEditDoc(null)} className={btnOutlineCls}>Cancel</button>
                            <button type="submit" className={btnIndigoCls}>Update Draft</button>
                        </div>
                    </form>
                </div>
            )}

            {convertModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(`/documents/${convertModal.doc.id}/convert`, {
                                company_id: companyId,
                                target_doc_type: convertModal.target_doc_type,
                                doc_date: convertModal.doc_date,
                                post_immediately: convertModal.post_immediately,
                                line_quantities: convertModal.line_quantities,
                            }, { preserveScroll: true, onSuccess: () => setConvertModal(null) });
                        }}
                        className="w-full max-w-md rounded-2xl bg-white p-5 space-y-3 shadow-2xl"
                    >
                        <h3 className="text-sm font-bold text-slate-900">Convert {convertModal.doc.doc_no} → {convertModal.target_doc_type.replace(/_/g, ' ')}</h3>
                        <ErpField label="New Document Date" required>
                            <input type="date" required value={convertModal.doc_date} onChange={(e) => setConvertModal((p) => p ? { ...p, doc_date: e.target.value } : p)} className={inputCls} />
                        </ErpField>
                        {(convertModal.doc.lines ?? []).length > 0 && (
                            <div className="space-y-1.5 max-h-48 overflow-auto border rounded-lg p-2 text-xs">
                                <div className="font-semibold text-slate-600">Quantities to Convert (Partial or Full):</div>
                                {(convertModal.doc.lines ?? []).map((l: any) => {
                                    const rem = Math.max(0, Number(l.quantity ?? 0) - Number(l.converted_quantity ?? 0));
                                    return (
                                        <div key={l.id} className="flex items-center justify-between gap-2">
                                            <span className="truncate flex-1">{l.description} (rem: {rem})</span>
                                            <input
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                max={rem}
                                                disabled={rem <= 0}
                                                value={convertModal.line_quantities[l.id] ?? '0'}
                                                onChange={(e) => setConvertModal((p) => p ? { ...p, line_quantities: { ...p.line_quantities, [l.id]: e.target.value } } : p)}
                                                className={`${inputCls} !w-24 text-right font-mono`}
                                            />
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                        {POSTABLE_DOC_TYPES.includes(convertModal.target_doc_type) && (
                            <label className="flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer">
                                <input type="checkbox" checked={convertModal.post_immediately} onChange={(e) => setConvertModal((p) => p ? { ...p, post_immediately: e.target.checked } : p)} />
                                <span>Post converted document to GL immediately</span>
                            </label>
                        )}
                        <div className="flex justify-end gap-2 pt-1">
                            <button type="button" onClick={() => setConvertModal(null)} className={btnOutlineCls}>Cancel</button>
                            <button type="submit" className={btnEmeraldCls}>Convert Document</button>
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
                                <button type="button" onClick={() => printIframeRef.current?.contentWindow?.print()} className={btnDarkCls}>Print</button>
                                <button type="button" onClick={() => setPrintHtml(null)} className="rounded bg-slate-100 px-3 py-1 text-xs cursor-pointer">Close</button>
                            </div>
                        </div>
                        <iframe ref={printIframeRef} srcDoc={printHtml} className="h-96 w-full rounded border" title="Document Print Preview" />
                    </div>
                </div>
            )}
        </div>
    );
}

export function AgingPanel({
    arAging,
    apAging,
    msmeCompliance,
    salesmanSummary = [],
}: {
    arAging: any;
    apAging: any;
    msmeCompliance: any;
    salesmanSummary?: any[];
}) {
    const renderBuckets = (summary: any) => (
        <div className="mt-2 grid grid-cols-2 gap-1.5 text-[11px] sm:grid-cols-5">
            <div className="rounded bg-slate-50 p-1.5"><div className="text-slate-400">Not Due</div><div className="font-mono font-bold">{fmtINR(summary?.not_due_minor ?? 0)}</div></div>
            <div className="rounded bg-slate-50 p-1.5"><div className="text-slate-400">0-30d</div><div className="font-mono font-bold">{fmtINR(summary?.['0_30_minor'] ?? 0)}</div></div>
            <div className="rounded bg-slate-50 p-1.5"><div className="text-slate-400">31-60d</div><div className="font-mono font-bold">{fmtINR(summary?.['31_60_minor'] ?? 0)}</div></div>
            <div className="rounded bg-slate-50 p-1.5"><div className="text-slate-400">61-90d</div><div className="font-mono font-bold">{fmtINR(summary?.['61_90_minor'] ?? 0)}</div></div>
            <div className="rounded bg-slate-50 p-1.5"><div className="text-slate-400">90+d</div><div className="font-mono font-bold">{fmtINR(summary?.['90_plus_minor'] ?? 0)}</div></div>
        </div>
    );

    const salesmanRows = Array.isArray(salesmanSummary)
        ? salesmanSummary
        : (salesmanSummary as any)?.salesmen ?? (salesmanSummary as any)?.routes ?? [];

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="text-xs font-semibold text-slate-500">Live Receivable &amp; Payable Bill-by-Bill Aging + MSME 43B(h)</span>
                <div className="flex gap-2">
                    <a href="/pro/reports/export/aging?party_type=CUSTOMER" className={btnOutlineCls}>Export AR CSV</a>
                    <a href="/pro/reports/export/aging?party_type=VENDOR" className={btnOutlineCls}>Export AP CSV</a>
                </div>
            </div>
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
                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 className="text-sm font-bold text-slate-900">MSME Section 43B(h) 45-Day Compliance Tracker</h2>
                    <span className="rounded bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-800">
                        Overdue Exposure: {fmtINR(msmeCompliance?.total_msme_overdue_minor ?? 0)}
                    </span>
                </div>
                <div className="overflow-x-auto">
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
            </div>

            {salesmanRows.length > 0 && (
                <div className={cardCls}>
                    <h3 className="mb-2 text-sm font-bold text-slate-900">Salesman Collection & Receivable Summary ({salesmanRows.length})</h3>
                    <div className="divide-y divide-slate-100 text-xs">
                        {salesmanRows.map((s: any, i: number) => (
                            <div key={i} className="flex justify-between py-1.5">
                                <span className="font-semibold">{s.salesman_code ?? s.salesman_name ?? s.route_name ?? s.salesman}</span>
                                <span className="font-mono">
                                    Billed: {fmtINR(s.total_billed_minor ?? s.billed_minor ?? 0)} · Due: {fmtINR(s.outstanding_minor ?? Math.max(0, (s.total_billed_minor ?? s.billed_minor ?? 0) - (s.total_collected_minor ?? 0)))}
                                </span>
                            </div>
                        ))}
                    </div>
                </div>
            )}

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
    unitConversions = [],
    godowns = [],
    priceLists = [],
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
    unitConversions?: any[];
    godowns?: any[];
    priceLists?: any[];
    stockSummary: any;
    stockAgeing?: any;
    reorderAlerts: any[];
    expiryAlerts?: any[];
}) {
    const defaultDate = todayOrFyStart(fyStart);
    const [tab, setTab] = useState<'stock' | 'movements' | 'masters'>('stock');
    const [itemSearch, setItemSearch] = useState('');

    const [itemForm, setItemForm] = useState({
        sku: '',
        name: '',
        category: '',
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
    const [inwardForm, setInwardForm] = useState({
        godown_id: String(godowns[0]?.id ?? ''),
        item_id: String(items[0]?.id ?? ''),
        qty: '10',
        unit_cost: '100',
        movement_date: defaultDate,
        movement_type: 'OPENING',
        batch_no: '',
        expiry_date: '',
    });
    const [pvForm, setPvForm] = useState({
        godown_id: String(godowns[0]?.id ?? ''),
        item_id: String(items[0]?.id ?? ''),
        counted_qty: '10',
        count_date: defaultDate,
        post_stock_journal: true,
    });
    const [unitForm, setUnitForm] = useState({ code: '', name: '', decimal_places: '2' });
    const [convForm, setConvForm] = useState({
        from_unit_id: String(units[0]?.id ?? ''),
        to_unit_id: String(units[1]?.id ?? units[0]?.id ?? ''),
        item_id: '',
        factor: '12',
    });
    const [godownForm, setGodownForm] = useState({ code: '', name: '', address: '', is_default: false });
    const [plForm, setPlForm] = useState({
        code: '',
        name: '',
        tier: 'WHOLESALE',
        item_id: String(items[0]?.id ?? ''),
        unit_price: '100',
        min_qty: '1',
        discount_pct: '0',
    });

    const filteredStockItems = useMemo(() => {
        const list = stockSummary?.items ?? [];
        const q = itemSearch.trim().toLowerCase();
        if (!q) return list;
        return list.filter((it: any) => `${it.sku} ${it.name} ${it.unit_code ?? ''}`.toLowerCase().includes(q));
    }, [stockSummary, itemSearch]);

    return (
        <div className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 text-xs">
                <div className={cardCls}>
                    <div className="font-medium text-slate-500">Closing Stock Valuation</div>
                    <div className="mt-1 text-lg font-extrabold text-indigo-700">{fmtINR(stockSummary?.total_valuation_minor ?? 0)}</div>
                </div>
                <div className={cardCls}>
                    <div className="font-medium text-slate-500">Godowns &amp; SKUs</div>
                    <div className="mt-1 text-lg font-extrabold text-slate-900">{godowns.length} Godowns · {items.length} SKUs</div>
                </div>
                <div className={cardCls}>
                    <div className="font-medium text-slate-500">Reorder / Expiry Alerts</div>
                    <div className="mt-1 text-lg font-extrabold text-amber-700">{reorderAlerts.length} Low · {expiryAlerts.length} Expiring</div>
                </div>
                <div className={cardCls}>
                    <div className="font-medium text-slate-500">Stock Ageing (0-30d / 90+d)</div>
                    <div className="mt-1 font-mono font-bold text-slate-900">
                        {fmtINR(stockAgeing?.summary?.['0_30_minor'] ?? 0)} / {fmtINR(stockAgeing?.summary?.['90_plus_minor'] ?? 0)}
                    </div>
                </div>
            </div>

            <ProSubTabs
                active={tab}
                onChange={(k) => setTab(k as any)}
                tabs={[
                    { key: 'stock', label: 'Items & Valuation', badge: items.length },
                    { key: 'movements', label: 'Stock Inward, Transfer & Cycle Count' },
                    { key: 'masters', label: 'Units, Godowns & Price Lists', badge: priceLists.length },
                ]}
            />

            {tab === 'stock' && (
                <div className="space-y-4">
                    {companyId > 0 && (
                        <ErpCollapsibleForm
                            title="Create Inventory Item Master"
                            subtitle="Add a new SKU with base UoM, FIFO/AVCO costing & GST selling rate"
                            buttonLabel="Add Item"
                        >
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    router.post('/items', { company_id: companyId, ...itemForm, base_unit_id: Number(itemForm.base_unit_id || units[0]?.id) }, {
                                        preserveScroll: true,
                                        onSuccess: () => setItemForm((p) => ({ ...p, sku: '', name: '', category: '', selling_price: '' })),
                                    });
                                }}
                                className="space-y-3"
                            >
                                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                    <ErpField label="SKU Code" required>
                                        <input required placeholder="SKU-101" value={itemForm.sku} onChange={(e) => setItemForm((p) => ({ ...p, sku: e.target.value }))} className={inputCls} />
                                    </ErpField>
                                    <ErpField label="Item Name" required className="lg:col-span-2">
                                        <input required placeholder="e.g. Premium Honey 500g" value={itemForm.name} onChange={(e) => setItemForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                                    </ErpField>
                                    <ErpField label="Item Category">
                                        <input placeholder="e.g. Beverages / Tablets / Wear" value={itemForm.category} onChange={(e) => setItemForm((p) => ({ ...p, category: e.target.value }))} className={inputCls} />
                                    </ErpField>
                                    <ErpField label="Base Unit" required>
                                        <select value={itemForm.base_unit_id || String(units[0]?.id ?? '')} onChange={(e) => setItemForm((p) => ({ ...p, base_unit_id: e.target.value }))} className={selectCls}>
                                            {units.map((u) => <option key={u.id} value={u.id}>{u.code} · {u.name}</option>)}
                                        </select>
                                    </ErpField>
                                    <ErpField label="Costing Method" required>
                                        <select value={itemForm.valuation_method} onChange={(e) => setItemForm((p) => ({ ...p, valuation_method: e.target.value }))} className={selectCls}>
                                            <option value="FIFO">FIFO</option>
                                            <option value="AVCO">AVCO</option>
                                            <option value="LIFO">LIFO</option>
                                        </select>
                                    </ErpField>
                                    <ErpField label="Selling Price (₹)" required>
                                        <input type="number" step="0.01" required placeholder="0.00" value={itemForm.selling_price} onChange={(e) => setItemForm((p) => ({ ...p, selling_price: e.target.value }))} className={inputCls} />
                                    </ErpField>
                                    <ErpField label="GST Rate (%)">
                                        <input type="number" step="0.1" value={itemForm.gst_rate_pct} onChange={(e) => setItemForm((p) => ({ ...p, gst_rate_pct: e.target.value }))} className={inputCls} />
                                    </ErpField>
                                    <ErpField label="Reorder Alert Qty">
                                        <input type="number" step="0.01" value={itemForm.reorder_level_qty} onChange={(e) => setItemForm((p) => ({ ...p, reorder_level_qty: e.target.value }))} className={inputCls} />
                                    </ErpField>
                                </div>
                                <div className="flex justify-end">
                                    <button type="submit" disabled={units.length === 0} className={btnEmeraldCls}>+ Create Item</button>
                                </div>
                            </form>
                        </ErpCollapsibleForm>
                    )}

                    <ErpSectionToolbar
                        title="Inventory & Valuation"
                        subtitle="Real-time closing quantities and cost valuation across all godowns"
                        count={filteredStockItems.length}
                        search={itemSearch}
                        onSearchChange={setItemSearch}
                        searchPlaceholder="Search SKU, item name..."
                        actions={<a href="/pro/reports/export/stock" className={btnOutlineCls}>Export CSV</a>}
                    />

                    <div className={cardCls}>
                        <div className="overflow-auto">
                            <table className="w-full text-left text-xs">
                                <thead className="border-b border-slate-200 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                    <tr>
                                        <th className="py-2 pr-3">SKU</th>
                                        <th className="py-2 pr-3">Item</th>
                                        <th className="py-2 pr-3">Unit</th>
                                        <th className="py-2 pr-3">Method</th>
                                        <th className="py-2 pr-3 text-right">Qty</th>
                                        <th className="py-2 text-right">Value</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {filteredStockItems.map((it: any) => (
                                        <tr key={it.item_id} className="hover:bg-slate-50/70">
                                            <td className="py-2 pr-3 font-mono text-slate-600">{it.sku}</td>
                                            <td className="py-2 pr-3 font-semibold text-slate-900">
                                                {it.name}
                                                {it.below_reorder && (
                                                    <span className="ml-2"><ErpBadge tone="amber">LOW</ErpBadge></span>
                                                )}
                                            </td>
                                            <td className="py-2 pr-3 font-mono">{it.unit_code ?? 'PCS'}</td>
                                            <td className="py-2 pr-3">{it.valuation_method}</td>
                                            <td className="py-2 pr-3 text-right font-mono">{Number(it.qty_on_hand)}</td>
                                            <td className="py-2 text-right font-mono font-semibold">{fmtINR(it.valuation_minor)}</td>
                                        </tr>
                                    ))}
                                    {filteredStockItems.length === 0 && (
                                        <ErpEmptyRow colSpan={6} message="No stock items match your search." />
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {tab === 'movements' && (
                <div className="grid gap-4 lg:grid-cols-3">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/stock/inward', {
                                ...inwardForm,
                                godown_id: Number(inwardForm.godown_id || godowns[0]?.id),
                                item_id: Number(inwardForm.item_id || items[0]?.id),
                            }, { preserveScroll: true });
                        }}
                        className={`${cardCls} space-y-3`}
                    >
                        <h2 className="text-sm font-bold text-slate-900">Record Opening / Inward Stock</h2>
                        <ErpField label="Godown" required>
                            <select value={inwardForm.godown_id} onChange={(e) => setInwardForm((p) => ({ ...p, godown_id: e.target.value }))} className={selectCls}>
                                {godowns.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                            </select>
                        </ErpField>
                        <ErpField label="Inventory Item" required>
                            <select value={inwardForm.item_id} onChange={(e) => setInwardForm((p) => ({ ...p, item_id: e.target.value }))} className={selectCls}>
                                {items.map((it) => <option key={it.id} value={it.id}>{it.sku} · {it.name}</option>)}
                            </select>
                        </ErpField>
                        <div className="grid grid-cols-2 gap-2.5">
                            <ErpField label="Quantity" required>
                                <input type="number" step="0.01" required value={inwardForm.qty} onChange={(e) => setInwardForm((p) => ({ ...p, qty: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Unit Cost (₹)" required>
                                <input type="number" step="0.01" required value={inwardForm.unit_cost} onChange={(e) => setInwardForm((p) => ({ ...p, unit_cost: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Movement Type">
                                <select value={inwardForm.movement_type} onChange={(e) => setInwardForm((p) => ({ ...p, movement_type: e.target.value }))} className={selectCls}>
                                    <option value="OPENING">Opening Stock</option>
                                    <option value="PURCHASE_IN">Purchase In</option>
                                    <option value="ADJUSTMENT_IN">Adjustment In</option>
                                </select>
                            </ErpField>
                            <ErpField label="Date" required>
                                <input type="date" required value={inwardForm.movement_date} onChange={(e) => setInwardForm((p) => ({ ...p, movement_date: e.target.value }))} className={inputCls} />
                            </ErpField>
                        </div>
                        <div className="grid grid-cols-2 gap-2.5">
                            <ErpField label="Batch / Lot No">
                                <input placeholder="Optional batch code" value={inwardForm.batch_no} onChange={(e) => setInwardForm((p) => ({ ...p, batch_no: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Batch Expiry Date">
                                <input type="date" value={inwardForm.expiry_date} onChange={(e) => setInwardForm((p) => ({ ...p, expiry_date: e.target.value }))} className={inputCls} />
                            </ErpField>
                        </div>
                        <button type="submit" disabled={items.length === 0 || godowns.length === 0} className={`${btnEmeraldCls} w-full`}>Record Stock Inward</button>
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
                        className={`${cardCls} space-y-3`}
                    >
                        <h2 className="text-sm font-bold text-slate-900">Inter-Godown Stock Transfer</h2>
                        <ErpField label="Item to Transfer" required>
                            <select value={transferForm.item_id || String(items[0]?.id ?? '')} onChange={(e) => setTransferForm((p) => ({ ...p, item_id: e.target.value }))} className={selectCls}>
                                {items.map((it) => <option key={it.id} value={it.id}>{it.sku} · {it.name}</option>)}
                            </select>
                        </ErpField>
                        <ErpField label="From Godown" required>
                            <select value={transferForm.from_godown_id || String(godowns[0]?.id ?? '')} onChange={(e) => setTransferForm((p) => ({ ...p, from_godown_id: e.target.value }))} className={selectCls}>
                                {godowns.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                            </select>
                        </ErpField>
                        <ErpField label="To Godown" required>
                            <select value={transferForm.to_godown_id || String(godowns[1]?.id ?? godowns[0]?.id ?? '')} onChange={(e) => setTransferForm((p) => ({ ...p, to_godown_id: e.target.value }))} className={selectCls}>
                                {godowns.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                            </select>
                        </ErpField>
                        <div className="grid grid-cols-2 gap-2.5">
                            <ErpField label="Quantity" required>
                                <input type="number" step="0.01" required value={transferForm.qty} onChange={(e) => setTransferForm((p) => ({ ...p, qty: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Transfer Date" required>
                                <input type="date" required value={transferForm.transfer_date} onChange={(e) => setTransferForm((p) => ({ ...p, transfer_date: e.target.value }))} className={inputCls} />
                            </ErpField>
                        </div>
                        <button type="submit" disabled={items.length === 0 || godowns.length < 2} className={`${btnDarkCls} w-full`}>Transfer Stock</button>
                    </form>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/stock/physical-verification', {
                                ...pvForm,
                                godown_id: Number(pvForm.godown_id || godowns[0]?.id),
                                item_id: Number(pvForm.item_id || items[0]?.id),
                            }, { preserveScroll: true });
                        }}
                        className={`${cardCls} space-y-3`}
                    >
                        <h2 className="text-sm font-bold text-slate-900">Physical Stock Cycle Count</h2>
                        <ErpField label="Godown" required>
                            <select value={pvForm.godown_id} onChange={(e) => setPvForm((p) => ({ ...p, godown_id: e.target.value }))} className={selectCls}>
                                {godowns.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                            </select>
                        </ErpField>
                        <ErpField label="Item" required>
                            <select value={pvForm.item_id} onChange={(e) => setPvForm((p) => ({ ...p, item_id: e.target.value }))} className={selectCls}>
                                {items.map((it) => <option key={it.id} value={it.id}>{it.sku} · {it.name}</option>)}
                            </select>
                        </ErpField>
                        <div className="grid grid-cols-2 gap-2.5">
                            <ErpField label="Physical Count Qty" required>
                                <input type="number" step="0.01" required value={pvForm.counted_qty} onChange={(e) => setPvForm((p) => ({ ...p, counted_qty: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Count Date" required>
                                <input type="date" required value={pvForm.count_date} onChange={(e) => setPvForm((p) => ({ ...p, count_date: e.target.value }))} className={inputCls} />
                            </ErpField>
                        </div>
                        <label className="flex items-center gap-2 text-xs font-medium text-slate-700">
                            <input type="checkbox" checked={pvForm.post_stock_journal} onChange={(e) => setPvForm((p) => ({ ...p, post_stock_journal: e.target.checked }))} />
                            <span>Auto-post Stock Variance Journal</span>
                        </label>
                        <button type="submit" disabled={items.length === 0 || godowns.length === 0} className={`${btnIndigoCls} w-full`}>Submit Verification</button>
                    </form>
                </div>
            )}

            {tab === 'masters' && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <div className={`${cardCls} space-y-4`}>
                        <h2 className="text-sm font-bold text-slate-900">Units ({units.length}) &amp; Conversions ({unitConversions.length})</h2>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/inventory/units', unitForm, { preserveScroll: true, onSuccess: () => setUnitForm({ code: '', name: '', decimal_places: '2' }) });
                            }}
                            className="grid grid-cols-4 gap-2 items-end"
                        >
                            <ErpField label="Unit Code" required>
                                <input required placeholder="BOX" value={unitForm.code} onChange={(e) => setUnitForm((p) => ({ ...p, code: e.target.value.toUpperCase() }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Unit Name" required>
                                <input required placeholder="Carton Box" value={unitForm.name} onChange={(e) => setUnitForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Decimals">
                                <input type="number" min="0" max="6" value={unitForm.decimal_places} onChange={(e) => setUnitForm((p) => ({ ...p, decimal_places: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <button type="submit" className={btnDarkCls}>Add Unit</button>
                        </form>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/inventory/unit-conversions', {
                                    ...convForm,
                                    item_id: convForm.item_id ? Number(convForm.item_id) : null,
                                }, { preserveScroll: true });
                            }}
                            className="grid grid-cols-4 gap-2 border-t border-slate-100 pt-3 items-end"
                        >
                            <ErpField label="From Unit">
                                <select value={convForm.from_unit_id} onChange={(e) => setConvForm((p) => ({ ...p, from_unit_id: e.target.value }))} className={selectCls}>
                                    {units.map((u) => <option key={u.id} value={u.id}>{u.code}</option>)}
                                </select>
                            </ErpField>
                            <ErpField label="To Unit">
                                <select value={convForm.to_unit_id} onChange={(e) => setConvForm((p) => ({ ...p, to_unit_id: e.target.value }))} className={selectCls}>
                                    {units.map((u) => <option key={u.id} value={u.id}>{u.code}</option>)}
                                </select>
                            </ErpField>
                            <ErpField label="Factor">
                                <input required placeholder="12" value={convForm.factor} onChange={(e) => setConvForm((p) => ({ ...p, factor: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <button type="submit" disabled={units.length < 2} className={btnIndigoCls}>Link Ratio</button>
                            <ErpField label="Scope to Item (Optional)" className="col-span-4">
                                <select value={convForm.item_id} onChange={(e) => setConvForm((p) => ({ ...p, item_id: e.target.value }))} className={selectCls}>
                                    <option value="">Global (all items)</option>
                                    {items.map((it) => <option key={it.id} value={it.id}>{it.sku} · {it.name}</option>)}
                                </select>
                            </ErpField>
                        </form>
                    </div>

                    <div className={`${cardCls} space-y-4`}>
                        <h2 className="text-sm font-bold text-slate-900">Godowns ({godowns.length}) &amp; Price Lists ({priceLists.length})</h2>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/inventory/godowns', godownForm, { preserveScroll: true, onSuccess: () => setGodownForm({ code: '', name: '', address: '', is_default: false }) });
                            }}
                            className="grid grid-cols-4 gap-2 items-end"
                        >
                            <ErpField label="Godown Code" required>
                                <input required placeholder="GDN-2" value={godownForm.code} onChange={(e) => setGodownForm((p) => ({ ...p, code: e.target.value.toUpperCase() }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Godown Name" required>
                                <input required placeholder="Bhiwandi Hub" value={godownForm.name} onChange={(e) => setGodownForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Address">
                                <input placeholder="City / Warehouse" value={godownForm.address} onChange={(e) => setGodownForm((p) => ({ ...p, address: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <button type="submit" className={btnDarkCls}>Add Godown</button>
                            <label className="col-span-4 flex items-center gap-1.5 text-xs text-slate-600 cursor-pointer">
                                <input type="checkbox" checked={godownForm.is_default} onChange={(e) => setGodownForm((p) => ({ ...p, is_default: e.target.checked }))} />
                                <span>Set as default company godown</span>
                            </label>
                        </form>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/inventory/price-lists', { ...plForm, item_id: Number(plForm.item_id || items[0]?.id) }, { preserveScroll: true });
                            }}
                            className="grid grid-cols-4 gap-2 border-t border-slate-100 pt-3 items-end"
                        >
                            <ErpField label="Code" required>
                                <input required placeholder="PL-W" value={plForm.code} onChange={(e) => setPlForm((p) => ({ ...p, code: e.target.value.toUpperCase() }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="List Name" required>
                                <input required placeholder="Wholesale" value={plForm.name} onChange={(e) => setPlForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Customer Tier">
                                <select value={plForm.tier} onChange={(e) => setPlForm((p) => ({ ...p, tier: e.target.value }))} className={selectCls}>
                                    <option value="RETAIL">RETAIL</option>
                                    <option value="WHOLESALE">WHOLESALE</option>
                                    <option value="DEALER">DEALER</option>
                                    <option value="CUSTOM">CUSTOM</option>
                                </select>
                            </ErpField>
                            <ErpField label="Tier Rate (₹)" required>
                                <input type="number" step="0.01" required value={plForm.unit_price} onChange={(e) => setPlForm((p) => ({ ...p, unit_price: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Item" className="col-span-2">
                                <select value={plForm.item_id} onChange={(e) => setPlForm((p) => ({ ...p, item_id: e.target.value }))} className={selectCls}>
                                    {items.map((it) => <option key={it.id} value={it.id}>{it.sku} · {it.name}</option>)}
                                </select>
                            </ErpField>
                            <ErpField label="Min Qty">
                                <input type="number" step="0.01" value={plForm.min_qty} onChange={(e) => setPlForm((p) => ({ ...p, min_qty: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Disc %">
                                <input type="number" step="0.1" value={plForm.discount_pct} onChange={(e) => setPlForm((p) => ({ ...p, discount_pct: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <button type="submit" disabled={items.length === 0} className={`${btnEmeraldCls} col-span-4`}>Save Price Tier</button>
                        </form>
                    </div>
                </div>
            )}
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
    tdsLowerCerts = [],
    gstRateSlabs = [],
    compositionTax,
    imsActions = [],
    imsRiskAlerts = [],
    dpiSyncLogs = [],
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
    tdsLowerCerts?: any[];
    gstRateSlabs?: any[];
    compositionTax?: any;
    imsActions?: any[];
    imsRiskAlerts?: any[];
    dpiSyncLogs?: any[];
    parties?: any[];
    bankAccounts?: any[];
}) {
    const outTaxableMinor = gstr3b?.sup_details?.['3_1_a_outward_taxable']?.txval_minor ?? 0;
    const netCashPayableMinor = gstr3b?.net_tax_summary?.net_cash_payable_minor ?? 0;
    const eligibleItcMinor = gstr3b?.net_tax_summary?.eligible_itc_total_minor ?? 0;

    const [tab, setTab] = useState<'gst' | 'slabs' | 'tds' | 'ims'>('gst');
    const [filters, setFilters] = useState({
        return_period: taxFilters?.return_period ?? '042026',
        quarter: taxFilters?.quarter ?? 'Q1',
        from_date: taxFilters?.from_date ?? fyStart ?? '2026-04-01',
        to_date: taxFilters?.to_date ?? fyEnd ?? '2027-03-31',
    });
    const [gstr2bRow, setGstr2bRow] = useState({
        supplier_gstin: '27AAACS1111A1Z1',
        invoice_no: 'BILL-1',
        invoice_date: taxFilters?.from_date ?? fyStart ?? '2026-04-10',
        taxable_amount: '1000',
        cgst_amount: '90',
        sgst_amount: '90',
    });
    const [showGstr2bJson, setShowGstr2bJson] = useState(false);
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
    const [slabForm, setSlabForm] = useState({
        hsn_sac: '',
        description: '',
        gst_rate_pct: '18',
        effective_from: filters.from_date,
    });
    const [lowerCertForm, setLowerCertForm] = useState({
        party_id: String(parties[0]?.id ?? ''),
        section_code: tdsSections[0]?.section_code ?? '194J',
        certificate_no: '',
        approved_rate_pct: '1.5',
        limit_amount: '500000',
    });
    const [imsRow, setImsRow] = useState({
        supplier_gstin: '27AAACS1111A1Z1',
        invoice_no: 'IMS-101',
        invoice_date: taxFilters?.from_date ?? fyStart ?? '2026-04-12',
        taxable_amount: '1000',
        tax_amount: '180',
    });
    const [showImsJson, setShowImsJson] = useState(false);
    const [imsJson, setImsJson] = useState('[{"supplier_gstin":"27AAACS1111A1Z1","invoice_no":"IMS-101","invoice_date":"2026-04-12","taxable_minor":100000,"tax_minor":18000}]');

    const unpaidTdsIds = (form26q?.deductees ?? []).filter((d: any) => d.status === 'DEDUCTED').map((d: any) => d.id);
    const [selectedTdsIds, setSelectedTdsIds] = useState<number[]>(unpaidTdsIds);
    const [ewbPartBModal, setEwbPartBModal] = useState<any | null>(null);
    const [ewbPartBForm, setEwbPartBForm] = useState({ vehicle_no: '', transport_mode: 'ROAD', reason: 'Vehicle changed in transit' });
    const [ewbCancelModal, setEwbCancelModal] = useState<any | null>(null);
    const [ewbCancelReason, setEwbCancelReason] = useState('Order cancelled');
    const activeTdsIds = selectedTdsIds.filter((id) => unpaidTdsIds.includes(id));
    const effectiveTdsIds = activeTdsIds.length > 0 ? activeTdsIds : unpaidTdsIds;

    const submitGstr2b = (e: React.FormEvent) => {
        e.preventDefault();
        const taxableMinor = Math.round((Number(gstr2bRow.taxable_amount) || 0) * 100);
        const cgstMinor = Math.round((Number(gstr2bRow.cgst_amount) || 0) * 100);
        const sgstMinor = Math.round((Number(gstr2bRow.sgst_amount) || 0) * 100);
        const payloadJson = showGstr2bJson
            ? gstr2bJson
            : JSON.stringify([
                  {
                      supplier_gstin: gstr2bRow.supplier_gstin.trim().toUpperCase(),
                      invoice_no: gstr2bRow.invoice_no.trim(),
                      invoice_date: gstr2bRow.invoice_date,
                      invoice_value_minor: taxableMinor + cgstMinor + sgstMinor,
                      taxable_minor: taxableMinor,
                      cgst_minor: cgstMinor,
                      sgst_minor: sgstMinor,
                  },
              ]);
        router.post('/tax/gstr2b/import', {
            company_id: companyId,
            branch_id: branchId,
            return_period: filters.return_period,
            entries_json: payloadJson,
        }, { preserveScroll: true });
    };

    const submitIms = (e: React.FormEvent) => {
        e.preventDefault();
        const payloadJson = showImsJson
            ? imsJson
            : JSON.stringify([
                  {
                      supplier_gstin: imsRow.supplier_gstin.trim().toUpperCase(),
                      invoice_no: imsRow.invoice_no.trim(),
                      invoice_date: imsRow.invoice_date,
                      taxable_minor: Math.round((Number(imsRow.taxable_amount) || 0) * 100),
                      tax_minor: Math.round((Number(imsRow.tax_amount) || 0) * 100),
                  },
              ]);
        router.post('/pro/ims/sync', { supplies_json: payloadJson }, { preserveScroll: true });
    };

    return (
        <div className="space-y-4">
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    router.get('/pro/tax', filters);
                }}
                className={`${cardCls} flex flex-wrap items-end justify-between gap-3 text-xs`}
            >
                <div className="flex flex-wrap items-end gap-2.5">
                    <ErpField label="Return Period (MMYYYY)">
                        <input value={filters.return_period} onChange={(e) => setFilters((p) => ({ ...p, return_period: e.target.value }))} className={`${inputCls} !w-28 font-mono`} />
                    </ErpField>
                    <ErpField label="TDS Quarter">
                        <select value={filters.quarter} onChange={(e) => setFilters((p) => ({ ...p, quarter: e.target.value }))} className={`${selectCls} !w-24`}>
                            <option value="Q1">Q1</option>
                            <option value="Q2">Q2</option>
                            <option value="Q3">Q3</option>
                            <option value="Q4">Q4</option>
                        </select>
                    </ErpField>
                    <ErpField label="From Date">
                        <input type="date" value={filters.from_date} onChange={(e) => setFilters((p) => ({ ...p, from_date: e.target.value }))} className={`${inputCls} !w-36`} />
                    </ErpField>
                    <ErpField label="To Date">
                        <input type="date" value={filters.to_date} onChange={(e) => setFilters((p) => ({ ...p, to_date: e.target.value }))} className={`${inputCls} !w-36`} />
                    </ErpField>
                    <button type="submit" className={btnDarkCls}>Apply Period</button>
                </div>
                <div className="flex flex-wrap gap-2">
                    <a
                        href={`/tax/export/gstr1?return_period=${filters.return_period}&from_date=${filters.from_date}&to_date=${filters.to_date}`}
                        className={btnOutlineCls}
                    >
                        Export GSTR-1 JSON
                    </a>
                    <a
                        href={`/tax/export/gstr3b?return_period=${filters.return_period}&from_date=${filters.from_date}&to_date=${filters.to_date}`}
                        className={btnOutlineCls}
                    >
                        Export GSTR-3B JSON
                    </a>
                </div>
            </form>

            <ProSubTabs
                active={tab}
                onChange={(k) => setTab(k as any)}
                tabs={[
                    { key: 'gst', label: 'GSTR-1/3B/2B & Composition' },
                    { key: 'slabs', label: 'HSN Rate Slabs & e-Invoice/EWB', badge: gstRateSlabs.length },
                    { key: 'tds', label: 'TDS 26Q, 281 & Form 13', badge: tdsLowerCerts.length },
                    { key: 'ims', label: 'GSTN IMS & DPI Gateway', badge: imsActions.length },
                ]}
            />

            {tab === 'gst' && (
                <div className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 text-xs">
                        <div className={cardCls}>
                            <div className="font-bold text-slate-900">GSTR-1 Outward ({filters.return_period})</div>
                            <div className="mt-2 space-y-1">
                                <div>B2B Buyers: <strong>{gstr1?.b2b?.length ?? 0}</strong></div>
                                <div>B2CS Buckets: <strong>{gstr1?.b2cs?.length ?? 0}</strong></div>
                                <div>HSN Rows: <strong>{gstr1?.hsn?.data?.length ?? 0}</strong></div>
                            </div>
                        </div>
                        <div className={cardCls}>
                            <div className="font-bold text-slate-900">GSTR-3B Liability ({filters.return_period})</div>
                            <div className="mt-2 space-y-1">
                                <div>Outward Taxable: <strong>{fmtINR(outTaxableMinor)}</strong></div>
                                <div>Eligible ITC: <strong>{fmtINR(eligibleItcMinor)}</strong></div>
                                <div>Net Payable: <strong>{fmtINR(netCashPayableMinor)}</strong></div>
                            </div>
                        </div>
                        <div className={cardCls}>
                            <div className="font-bold text-slate-900">Composition Scheme Estimator (CMP-08)</div>
                            <div className="mt-2 space-y-1">
                                <div>Turnover: <strong>{fmtINR(compositionTax?.turnover_minor ?? outTaxableMinor)}</strong></div>
                                <div>Tax Payable: <strong>{fmtINR(compositionTax?.total_composition_tax_minor ?? compositionTax?.tax_payable_minor ?? compositionTax?.total_tax_minor ?? 0)}</strong></div>
                                <div className="text-slate-500">Rate: {((compositionTax?.rate_bps ?? 100) / 100).toFixed(2)}%</div>
                            </div>
                        </div>
                    </div>

                    {((gstr1?.b2b?.length ?? 0) > 0 || (gstr1?.b2cs?.length ?? 0) > 0 || (gstr1?.hsn?.data?.length ?? 0) > 0) && (
                        <div className={`${cardCls} space-y-3 text-xs`}>
                            <h2 className="text-sm font-bold text-slate-900">GSTR-1 Table Breakdown ({filters.return_period})</h2>
                            <div className="grid gap-4 lg:grid-cols-2">
                                <div>
                                    <div className="mb-1 font-semibold text-slate-700">B2B Buyers ({gstr1?.b2b?.length ?? 0}) &amp; B2CS ({gstr1?.b2cs?.length ?? 0})</div>
                                    <div className="max-h-36 overflow-auto divide-y divide-slate-100">
                                        {(gstr1?.b2b ?? []).map((b: any, i: number) => (
                                            <div key={`b2b-${i}`} className="flex justify-between py-1">
                                                <span className="font-mono">{b.ctin} ({b.inv?.length ?? 0} inv)</span>
                                                <span className="font-mono">{fmtINR((b.inv ?? []).reduce((s: number, iv: any) => s + Math.round(Number(iv.val ?? 0) * 100), 0))}</span>
                                            </div>
                                        ))}
                                        {(gstr1?.b2cs ?? []).map((b: any, i: number) => (
                                            <div key={`b2cs-${i}`} className="flex justify-between py-1 text-slate-600">
                                                <span>B2CS POS {b.pos} ({b.rt}%)</span>
                                                <span className="font-mono">Taxable ₹{Number(b.txval ?? 0).toFixed(2)}</span>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                                <div>
                                    <div className="mb-1 font-semibold text-slate-700">HSN Summary ({gstr1?.hsn?.data?.length ?? 0})</div>
                                    <div className="max-h-36 overflow-auto divide-y divide-slate-100">
                                        {(gstr1?.hsn?.data ?? []).map((h: any, i: number) => (
                                            <div key={`hsn-${i}`} className="flex justify-between py-1">
                                                <span className="font-mono">{h.hsn_sc} (Qty {h.qty})</span>
                                                <span className="font-mono">Taxable ₹{Number(h.txval ?? 0).toFixed(2)}</span>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            </div>
                        </div>
                    )}

                    {companyId > 0 && (
                        <div className={`${cardCls} space-y-4`}>
                            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                                <div>
                                    <h2 className="text-sm font-bold text-slate-900">GSTR-2B Import &amp; ITC Reconciliation ({gstr2bEntries.length})</h2>
                                    <p className="text-xs text-slate-500">Add a supplier GSTR-2B entry cleanly or switch to bulk JSON paste</p>
                                </div>
                                <div className="flex items-center gap-2">
                                    <button type="button" onClick={() => setShowGstr2bJson((v) => !v)} className={btnOutlineCls}>
                                        {showGstr2bJson ? 'Structured Entry' : 'Bulk JSON Mode'}
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => router.post('/tax/gstr2b/reconcile', { company_id: companyId, branch_id: branchId, ...filters }, { preserveScroll: true })}
                                        className={btnIndigoCls}
                                    >
                                        Reconcile 2B
                                    </button>
                                </div>
                            </div>
                            <form onSubmit={submitGstr2b} className="space-y-3">
                                {showGstr2bJson ? (
                                    <ErpField label="Bulk GSTR-2B Entries (JSON Array)">
                                        <textarea rows={3} value={gstr2bJson} onChange={(e) => setGstr2bJson(e.target.value)} className={`${inputCls} font-mono`} />
                                    </ErpField>
                                ) : (
                                    <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                                        <ErpField label="Supplier GSTIN" required>
                                            <input required value={gstr2bRow.supplier_gstin} onChange={(e) => setGstr2bRow((p) => ({ ...p, supplier_gstin: e.target.value }))} className={inputCls} />
                                        </ErpField>
                                        <ErpField label="Invoice No" required>
                                            <input required value={gstr2bRow.invoice_no} onChange={(e) => setGstr2bRow((p) => ({ ...p, invoice_no: e.target.value }))} className={inputCls} />
                                        </ErpField>
                                        <ErpField label="Invoice Date" required>
                                            <input type="date" required value={gstr2bRow.invoice_date} onChange={(e) => setGstr2bRow((p) => ({ ...p, invoice_date: e.target.value }))} className={inputCls} />
                                        </ErpField>
                                        <ErpField label="Taxable (₹)" required>
                                            <input type="number" step="0.01" required value={gstr2bRow.taxable_amount} onChange={(e) => setGstr2bRow((p) => ({ ...p, taxable_amount: e.target.value }))} className={inputCls} />
                                        </ErpField>
                                        <ErpField label="CGST (₹)">
                                            <input type="number" step="0.01" value={gstr2bRow.cgst_amount} onChange={(e) => setGstr2bRow((p) => ({ ...p, cgst_amount: e.target.value }))} className={inputCls} />
                                        </ErpField>
                                        <ErpField label="SGST (₹)">
                                            <input type="number" step="0.01" value={gstr2bRow.sgst_amount} onChange={(e) => setGstr2bRow((p) => ({ ...p, sgst_amount: e.target.value }))} className={inputCls} />
                                        </ErpField>
                                    </div>
                                )}
                                <button type="submit" className={btnEmeraldCls}>
                                    {showGstr2bJson ? 'Import Bulk GSTR-2B' : 'Import 2B Entry'}
                                </button>
                            </form>
                            <div className="max-h-44 overflow-auto divide-y divide-slate-100 text-xs">
                                {gstr2bEntries.map((g: any) => (
                                    <div key={g.id} className="flex flex-wrap items-center justify-between gap-2 py-1.5">
                                        <span><strong>{g.invoice_no}</strong> ({g.supplier_gstin}) · {fmtINR(g.taxable_minor ?? 0)}</span>
                                        <div className="flex items-center gap-1.5">
                                            <ErpBadge tone={g.recon_status === 'MATCHED' ? 'emerald' : 'amber'}>{g.recon_status}</ErpBadge>
                                            <button
                                                type="button"
                                                onClick={() => router.post(`/tax/gstr2b/${g.id}/toggle-itc`, {}, { preserveScroll: true })}
                                                className={`rounded px-2 py-0.5 font-semibold cursor-pointer ${g.itc_eligible ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'}`}
                                            >
                                                {g.itc_eligible ? 'ITC Eligible' : 'Ineligible'}
                                            </button>
                                        </div>
                                    </div>
                                ))}
                                {gstr2bEntries.length === 0 && <p className="py-4 text-center text-slate-400">No GSTR-2B records imported for this period.</p>}
                            </div>
                        </div>
                    )}
                </div>
            )}

            {tab === 'slabs' && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <div className={`${cardCls} space-y-3`}>
                        <h2 className="text-sm font-bold text-slate-900">HSN / SAC GST Rate Slabs ({gstRateSlabs.length})</h2>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/tax/rate-slabs', slabForm, {
                                    preserveScroll: true,
                                    onSuccess: () => setSlabForm((p) => ({ ...p, hsn_sac: '', description: '' })),
                                });
                            }}
                            className="grid grid-cols-2 gap-2.5"
                        >
                            <ErpField label="HSN / SAC Code" required>
                                <input required placeholder="998314" value={slabForm.hsn_sac} onChange={(e) => setSlabForm((p) => ({ ...p, hsn_sac: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="GST Rate (%)" required>
                                <input type="number" step="0.1" required placeholder="18" value={slabForm.gst_rate_pct} onChange={(e) => setSlabForm((p) => ({ ...p, gst_rate_pct: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Description" required>
                                <input required placeholder="IT Consulting" value={slabForm.description} onChange={(e) => setSlabForm((p) => ({ ...p, description: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Effective From" required>
                                <input type="date" required value={slabForm.effective_from} onChange={(e) => setSlabForm((p) => ({ ...p, effective_from: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <button type="submit" className={`${btnEmeraldCls} col-span-2`}>Save Rate Slab</button>
                        </form>
                        <div className="max-h-44 overflow-auto divide-y divide-slate-100 text-xs">
                            {gstRateSlabs.map((s) => (
                                <div key={s.id} className="flex justify-between py-1.5">
                                    <span className="font-mono font-bold">{s.hsn_sac} · {s.description}</span>
                                    <span>{((s.gst_rate_bps ?? 0) / 100).toFixed(1)}%</span>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className={`${cardCls} space-y-2.5`}>
                        <h2 className="text-sm font-bold text-slate-900">e-Invoice IRNs ({einvoices.length}) &amp; E-Way Bills ({ewayBills.length})</h2>
                        <div className="max-h-56 overflow-auto divide-y divide-slate-100 text-xs">
                            {einvoices.length === 0 && ewayBills.length === 0 && <p className="py-4 text-center text-slate-500">Generate IRN or EWB from Documents tab.</p>}
                            {einvoices.map((ir) => (
                                <div key={ir.id} className="flex items-center justify-between py-1.5">
                                    <div>
                                        <div className="font-mono font-bold">{ir.irn ?? `IRN #${ir.id}`}</div>
                                        <div className="text-slate-500">Doc #{ir.document_id} · {ir.status}</div>
                                    </div>
                                    {ir.status !== 'CANCELLED' && ir.document_id && (
                                        <button
                                            type="button"
                                            onClick={() => router.post(`/documents/${ir.document_id}/einvoice/cancel`, { reason: 'Cancelled in Tax Panel' }, { preserveScroll: true })}
                                            className="rounded bg-rose-50 px-2 py-0.5 font-semibold text-rose-700 cursor-pointer"
                                        >
                                            Cancel IRN
                                        </button>
                                    )}
                                </div>
                            ))}
                            {ewayBills.map((ewb) => (
                                <div key={`ewb-${ewb.id}`} className="flex flex-wrap items-center justify-between gap-2 py-1.5">
                                    <div>
                                        <span className="font-mono font-semibold">EWB {ewb.ewb_no} · {ewb.vehicle_no}</span>
                                        <span className="ml-2 text-slate-500">{ewb.distance_km} km · {ewb.status}</span>
                                    </div>
                                    {ewb.status !== 'CANCELLED' && (
                                        <div className="flex gap-1">
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setEwbPartBModal(ewb);
                                                    setEwbPartBForm({ vehicle_no: ewb.vehicle_no ?? '', transport_mode: ewb.transport_mode ?? 'ROAD', reason: 'Part-B Vehicle Update' });
                                                }}
                                                className="rounded bg-sky-50 px-2 py-0.5 font-semibold text-sky-700 cursor-pointer"
                                            >
                                                Part-B
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setEwbCancelModal(ewb);
                                                    setEwbCancelReason('Order cancelled');
                                                }}
                                                className="rounded bg-rose-50 px-2 py-0.5 font-semibold text-rose-700 cursor-pointer"
                                            >
                                                Cancel EWB
                                            </button>
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {ewbPartBModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(`/eway-bills/${ewbPartBModal.id}/part-b`, ewbPartBForm, { preserveScroll: true, onSuccess: () => setEwbPartBModal(null) });
                        }}
                        className="w-full max-w-sm rounded-2xl bg-white p-5 space-y-3 shadow-2xl"
                    >
                        <h3 className="text-sm font-bold text-slate-900">Update EWB Part-B · {ewbPartBModal.ewb_no}</h3>
                        <ErpField label="New Vehicle No" required>
                            <input required value={ewbPartBForm.vehicle_no} onChange={(e) => setEwbPartBForm((p) => ({ ...p, vehicle_no: e.target.value.toUpperCase() }))} className={inputCls} />
                        </ErpField>
                        <ErpField label="Transport Mode">
                            <select value={ewbPartBForm.transport_mode} onChange={(e) => setEwbPartBForm((p) => ({ ...p, transport_mode: e.target.value }))} className={selectCls}>
                                <option value="ROAD">ROAD</option>
                                <option value="RAIL">RAIL</option>
                                <option value="AIR">AIR</option>
                                <option value="SHIP">SHIP</option>
                            </select>
                        </ErpField>
                        <ErpField label="Reason">
                            <input value={ewbPartBForm.reason} onChange={(e) => setEwbPartBForm((p) => ({ ...p, reason: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <div className="flex justify-end gap-2">
                            <button type="button" onClick={() => setEwbPartBModal(null)} className={btnOutlineCls}>Cancel</button>
                            <button type="submit" className={btnIndigoCls}>Save Part-B</button>
                        </div>
                    </form>
                </div>
            )}

            {ewbCancelModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(`/eway-bills/${ewbCancelModal.id}/cancel`, { reason: ewbCancelReason }, { preserveScroll: true, onSuccess: () => setEwbCancelModal(null) });
                        }}
                        className="w-full max-w-sm rounded-2xl bg-white p-5 space-y-3 shadow-2xl"
                    >
                        <h3 className="text-sm font-bold text-slate-900">Cancel E-Way Bill · {ewbCancelModal.ewb_no}</h3>
                        <ErpField label="Cancellation Reason" required>
                            <input required value={ewbCancelReason} onChange={(e) => setEwbCancelReason(e.target.value)} className={inputCls} />
                        </ErpField>
                        <div className="flex justify-end gap-2">
                            <button type="button" onClick={() => setEwbCancelModal(null)} className={btnOutlineCls}>Back</button>
                            <button type="submit" className={btnRoseCls}>Confirm Cancel</button>
                        </div>
                    </form>
                </div>
            )}

            {tab === 'tds' && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <div className={`${cardCls} space-y-3`}>
                        <div className="flex items-center justify-between">
                            <h2 className="text-sm font-bold text-slate-900">TDS Deduction &amp; ITNS 281 Challan ({filters.quarter})</h2>
                            <a href={`/pro/reports/export/form26q?quarter=${filters.quarter}`} className={btnOutlineCls}>Export 26Q CSV</a>
                        </div>
                        <div className="text-xs text-slate-600">
                            Form 26Q Deducted: <strong>{fmtINR(form26q?.total_tds_deducted_minor ?? 0)}</strong> · Clause 44 Expense: <strong>{fmtINR(clause44?.total_expenditure_minor ?? 0)}</strong>
                        </div>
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
                            className="grid grid-cols-5 gap-2 items-end"
                        >
                            <ErpField label="Deductee Party">
                                <select value={tdsForm.party_id || String(parties[0]?.id ?? '')} onChange={(e) => setTdsForm((p) => ({ ...p, party_id: e.target.value }))} className={selectCls}>
                                    {parties.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                                </select>
                            </ErpField>
                            <ErpField label="Section">
                                <input required placeholder="194J" value={tdsForm.section_code} onChange={(e) => setTdsForm((p) => ({ ...p, section_code: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Gross (₹)">
                                <input type="number" step="0.01" required value={tdsForm.gross_amount} onChange={(e) => setTdsForm((p) => ({ ...p, gross_amount: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Date">
                                <input type="date" required value={tdsForm.deduction_date} onChange={(e) => setTdsForm((p) => ({ ...p, deduction_date: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <button type="submit" disabled={parties.length === 0} className={btnDarkCls}>Deduct TDS</button>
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
                                    tds_entry_ids: effectiveTdsIds,
                                }, { preserveScroll: true });
                            }}
                            className="grid grid-cols-3 gap-2 border-t border-slate-100 pt-3 items-end"
                        >
                            <ErpField label="Challan No">
                                <input required value={challanForm.challan_no} onChange={(e) => setChallanForm((p) => ({ ...p, challan_no: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="BSR Code">
                                <input required value={challanForm.bsr_code} onChange={(e) => setChallanForm((p) => ({ ...p, bsr_code: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Section Code">
                                <input required value={challanForm.section_code} onChange={(e) => setChallanForm((p) => ({ ...p, section_code: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Payment Date">
                                <input type="date" required value={challanForm.payment_date} onChange={(e) => setChallanForm((p) => ({ ...p, payment_date: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Bank Account">
                                <select value={challanForm.bank_account_id} onChange={(e) => setChallanForm((p) => ({ ...p, bank_account_id: e.target.value }))} className={selectCls}>
                                    {bankAccounts.map((b) => <option key={b.id} value={b.id}>{b.bank_name}</option>)}
                                </select>
                            </ErpField>
                            <button type="submit" disabled={effectiveTdsIds.length === 0 || bankAccounts.length === 0} className={btnAmberCls}>
                                Pay 281 ({effectiveTdsIds.length})
                            </button>
                        </form>
                        <div className="max-h-36 overflow-auto divide-y divide-slate-100 text-xs">
                            {(form26q?.deductees ?? []).map((d: any) => {
                                const isDeducted = d.status === 'DEDUCTED';
                                const checked = isDeducted && effectiveTdsIds.includes(d.id);
                                return (
                                    <label key={d.id} className="flex items-center justify-between py-1 cursor-pointer">
                                        <span className="flex items-center gap-1.5">
                                            {isDeducted && (
                                                <input
                                                    type="checkbox"
                                                    checked={checked}
                                                    onChange={() =>
                                                        setSelectedTdsIds((prev) =>
                                                            prev.includes(d.id) ? prev.filter((id) => id !== d.id) : [...prev, d.id]
                                                        )
                                                    }
                                                />
                                            )}
                                            <span>{d.section_code} · {d.deductee_name} ({d.deduction_date})</span>
                                        </span>
                                        <span className="font-mono">{fmtINR(d.tax_minor)} ({d.status})</span>
                                    </label>
                                );
                            })}
                        </div>
                    </div>

                    <div className={`${cardCls} space-y-3`}>
                        <h2 className="text-sm font-bold text-slate-900">Form 13 Lower / Nil TDS Certificates ({tdsLowerCerts.length})</h2>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/tax/tds/lower-certificates', {
                                    ...lowerCertForm,
                                    party_id: Number(lowerCertForm.party_id || parties[0]?.id),
                                }, { preserveScroll: true, onSuccess: () => setLowerCertForm((p) => ({ ...p, certificate_no: '' })) });
                            }}
                            className="grid grid-cols-2 gap-2.5"
                        >
                            <ErpField label="Party" required>
                                <select value={lowerCertForm.party_id || String(parties[0]?.id ?? '')} onChange={(e) => setLowerCertForm((p) => ({ ...p, party_id: e.target.value }))} className={selectCls}>
                                    {parties.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                                </select>
                            </ErpField>
                            <ErpField label="TDS Section" required>
                                <input required placeholder="194J" value={lowerCertForm.section_code} onChange={(e) => setLowerCertForm((p) => ({ ...p, section_code: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Certificate No" required>
                                <input required placeholder="F13-2026-001" value={lowerCertForm.certificate_no} onChange={(e) => setLowerCertForm((p) => ({ ...p, certificate_no: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Approved Rate (%)" required>
                                <input required placeholder="1.5" value={lowerCertForm.approved_rate_pct} onChange={(e) => setLowerCertForm((p) => ({ ...p, approved_rate_pct: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Limit Amount (₹)">
                                <input placeholder="500000" value={lowerCertForm.limit_amount} onChange={(e) => setLowerCertForm((p) => ({ ...p, limit_amount: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <div className="flex items-end">
                                <button type="submit" disabled={parties.length === 0} className={`${btnEmeraldCls} w-full`}>Save Form 13 Cert</button>
                            </div>
                        </form>
                        <div className="max-h-36 overflow-auto divide-y divide-slate-100 text-xs">
                            {tdsLowerCerts.map((c) => (
                                <div key={c.id} className="flex justify-between py-1">
                                    <span className="font-mono font-semibold">{c.certificate_no} ({c.section_code})</span>
                                    <span>{((c.approved_rate_bps ?? 0) / 100).toFixed(2)}% · Limit {fmtINR(c.limit_minor ?? 0)}</span>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {tab === 'ims' && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <div className={`${cardCls} space-y-3`}>
                        <div className="flex items-center justify-between">
                            <h2 className="text-sm font-bold text-slate-900">Sync GSTN IMS Supplier Supplies ({imsActions.length})</h2>
                            <button type="button" onClick={() => setShowImsJson((v) => !v)} className={btnOutlineCls}>
                                {showImsJson ? 'Structured Entry' : 'Bulk JSON'}
                            </button>
                        </div>
                        <form onSubmit={submitIms} className="space-y-3">
                            {showImsJson ? (
                                <ErpField label="IMS Supplies JSON">
                                    <textarea rows={2} value={imsJson} onChange={(e) => setImsJson(e.target.value)} className={`${inputCls} font-mono`} />
                                </ErpField>
                            ) : (
                                <div className="grid grid-cols-2 gap-2.5">
                                    <ErpField label="Supplier GSTIN" required>
                                        <input required value={imsRow.supplier_gstin} onChange={(e) => setImsRow((p) => ({ ...p, supplier_gstin: e.target.value }))} className={inputCls} />
                                    </ErpField>
                                    <ErpField label="Invoice No" required>
                                        <input required value={imsRow.invoice_no} onChange={(e) => setImsRow((p) => ({ ...p, invoice_no: e.target.value }))} className={inputCls} />
                                    </ErpField>
                                    <ErpField label="Invoice Date" required>
                                        <input type="date" required value={imsRow.invoice_date} onChange={(e) => setImsRow((p) => ({ ...p, invoice_date: e.target.value }))} className={inputCls} />
                                    </ErpField>
                                    <ErpField label="Taxable / Tax (₹)" required>
                                        <div className="grid grid-cols-2 gap-1.5">
                                            <input type="number" step="0.01" required placeholder="Taxable" value={imsRow.taxable_amount} onChange={(e) => setImsRow((p) => ({ ...p, taxable_amount: e.target.value }))} className={inputCls} />
                                            <input type="number" step="0.01" required placeholder="Tax" value={imsRow.tax_amount} onChange={(e) => setImsRow((p) => ({ ...p, tax_amount: e.target.value }))} className={inputCls} />
                                        </div>
                                    </ErpField>
                                </div>
                            )}
                            <button type="submit" className={btnIndigoCls}>Sync IMS Feed</button>
                        </form>
                        <div className="max-h-44 overflow-auto divide-y divide-slate-100 text-xs">
                            {imsActions.map((ims) => (
                                <div key={ims.id} className="flex items-center justify-between py-1.5">
                                    <div>
                                        <div className="font-semibold">{ims.invoice_no} · {ims.supplier_gstin}</div>
                                        <div className="text-slate-500">Tax {fmtINR(ims.tax_minor)} · {ims.action_status}</div>
                                    </div>
                                    <div className="flex gap-1">
                                        <button type="button" onClick={() => router.post('/pro/ims/decide', { ims_action_id: ims.id, decision: 'ACCEPTED' }, { preserveScroll: true })} className="rounded bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-800 cursor-pointer">Accept</button>
                                        <button type="button" onClick={() => router.post('/pro/ims/decide', { ims_action_id: ims.id, decision: 'REJECTED' }, { preserveScroll: true })} className="rounded bg-rose-100 px-2 py-0.5 font-semibold text-rose-800 cursor-pointer">Reject</button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className={`${cardCls} space-y-2.5`}>
                        <h2 className="text-sm font-bold text-slate-900">
                            14th Cutoff Shield Alerts ({imsRiskAlerts.length}) &amp; DPI Logs ({dpiSyncLogs.length})
                        </h2>
                        <div className="max-h-44 overflow-auto divide-y divide-slate-100 text-xs">
                            {imsRiskAlerts.map((al: any, i: number) => (
                                <div key={`r-${i}`} className="py-1.5 text-amber-800">
                                    ⚠ <strong>{al.invoice_no}</strong> · Risk {fmtINR(al.tax_minor ?? 0)} ({al.urgency ?? 'CUTOFF'})
                                </div>
                            ))}
                            {dpiSyncLogs.map((dl: any) => (
                                <div key={`dpi-${dl.id}`} className="flex justify-between py-1.5">
                                    <span className="font-mono">{dl.gateway_channel ?? 'IRP'} · {dl.operation}</span>
                                    <span className="font-semibold">{dl.status}</span>
                                </div>
                            ))}
                            {imsRiskAlerts.length === 0 && dpiSyncLogs.length === 0 && (
                                <p className="py-4 text-center text-slate-500">No pending cutoff risks or DPI gateway logs.</p>
                            )}
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
