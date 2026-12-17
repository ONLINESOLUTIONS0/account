import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { fmtINR } from '../../lib/format';
import { ErpBadge, ErpField } from './ErpUi';
import { btnAmberCls, btnDarkCls, btnEmeraldCls, btnIndigoCls, btnOutlineCls, cardCls, inputCls, selectCls, todayOrFyStart } from './proUi';
import { ProSubTabs } from './ProSubTabs';

export function RecurringPanel({
    companyId = 0,
    fyStart,
    recurringTemplates = [],
    parties = [],
    accounts = [],
}: {
    companyId?: number;
    fyStart?: string;
    recurringTemplates?: any[];
    parties?: any[];
    accounts?: any[];
}) {
    const defaultDate = todayOrFyStart(fyStart);
    const [form, setForm] = useState({
        template_type: 'TAX_INVOICE',
        code: '',
        name: '',
        frequency: 'MONTHLY',
        start_date: defaultDate,
        party_id: String(parties[0]?.id ?? ''),
        dr_account_id: String(accounts[0]?.id ?? ''),
        cr_account_id: String((accounts[1] ?? accounts[0])?.id ?? ''),
        amount: '5000',
        description: '',
    });

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-slate-200 bg-white p-4">
                <div>
                    <h2 className="text-base font-bold text-slate-900">Recurring Invoices & Automated Journals ({recurringTemplates.length})</h2>
                    <p className="text-xs text-slate-500">Automate monthly AMC bills, rent journals, or subscriptions cleanly.</p>
                </div>
                <button
                    type="button"
                    onClick={() => router.post('/recurring-templates/process', { run_date: defaultDate }, { preserveScroll: true })}
                    className={btnIndigoCls}
                >
                    Process Due Templates Now
                </button>
            </div>

            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    router.post('/recurring-templates', {
                        company_id: companyId,
                        ...form,
                        party_id: form.party_id ? Number(form.party_id) : null,
                        dr_account_id: form.dr_account_id ? Number(form.dr_account_id) : null,
                        cr_account_id: form.cr_account_id ? Number(form.cr_account_id) : null,
                    }, { preserveScroll: true, onSuccess: () => setForm((p) => ({ ...p, code: '', name: '', description: '' })) });
                }}
                className={`${cardCls} space-y-2.5`}
            >
                <h3 className="text-sm font-bold text-slate-900">+ New Recurring Schedule</h3>
                <div className="grid gap-2 sm:grid-cols-4">
                    <select value={form.template_type} onChange={(e) => setForm((p) => ({ ...p, template_type: e.target.value }))} className={selectCls}>
                        <option value="TAX_INVOICE">Tax Invoice</option>
                        <option value="JOURNAL">Journal</option>
                        <option value="PAYMENT">Payment</option>
                        <option value="RECEIPT">Receipt</option>
                    </select>
                    <input required placeholder="Code (REC-AMC1)" value={form.code} onChange={(e) => setForm((p) => ({ ...p, code: e.target.value.toUpperCase() }))} className={inputCls} />
                    <input required placeholder="Schedule Name" value={form.name} onChange={(e) => setForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                    <select value={form.frequency} onChange={(e) => setForm((p) => ({ ...p, frequency: e.target.value }))} className={selectCls}>
                        <option value="DAILY">DAILY</option>
                        <option value="WEEKLY">WEEKLY</option>
                        <option value="MONTHLY">MONTHLY</option>
                        <option value="QUARTERLY">QUARTERLY</option>
                        <option value="YEARLY">YEARLY</option>
                    </select>
                    <input type="date" required value={form.start_date} onChange={(e) => setForm((p) => ({ ...p, start_date: e.target.value }))} className={inputCls} />
                    <input required placeholder="Amount ₹" value={form.amount} onChange={(e) => setForm((p) => ({ ...p, amount: e.target.value }))} className={inputCls} />
                    {form.template_type === 'TAX_INVOICE' ? (
                        <select value={form.party_id || String(parties[0]?.id ?? '')} onChange={(e) => setForm((p) => ({ ...p, party_id: e.target.value }))} className={`${selectCls} sm:col-span-2`}>
                            {parties.map((pt) => <option key={pt.id} value={pt.id}>Party: {pt.name}</option>)}
                        </select>
                    ) : (
                        <>
                            <select value={form.dr_account_id} onChange={(e) => setForm((p) => ({ ...p, dr_account_id: e.target.value }))} className={selectCls}>
                                {accounts.map((a) => <option key={a.id} value={a.id}>Dr: {a.name}</option>)}
                            </select>
                            <select value={form.cr_account_id} onChange={(e) => setForm((p) => ({ ...p, cr_account_id: e.target.value }))} className={selectCls}>
                                {accounts.map((a) => <option key={a.id} value={a.id}>Cr: {a.name}</option>)}
                            </select>
                        </>
                    )}
                    <input placeholder="Narration / Description" value={form.description} onChange={(e) => setForm((p) => ({ ...p, description: e.target.value }))} className={`${inputCls} sm:col-span-4`} />
                </div>
                <button type="submit" className={btnEmeraldCls}>Save Recurring Template</button>
            </form>

            <div className={cardCls}>
                <div className="divide-y divide-slate-100 text-xs">
                    {recurringTemplates.length === 0 && <p className="py-4 text-center text-slate-500">No recurring templates created yet.</p>}
                    {recurringTemplates.map((tpl: any) => (
                        <div key={tpl.id} className="flex justify-between py-2">
                            <div>
                                <span className="font-mono font-bold">{tpl.code}</span> · {tpl.name}{' '}
                                <span className="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold">{tpl.template_type} · {tpl.frequency}</span>
                            </div>
                            <span className="font-mono text-slate-500">Next Run: {tpl.next_run_date} · {tpl.is_active ? 'ACTIVE' : 'ENDED'}</span>
                        </div>
                    ))}
                </div>
            </div>
        </div>
    );
}

export function DistributionPanel({
    companyId = 0,
    godowns,
    items,
    parties = [],
    warehouseBins,
    tradeSchemes,
    salesRoutes,
    stockLots = [],
}: {
    companyId?: number;
    godowns: any[];
    items: any[];
    parties?: any[];
    warehouseBins: any[];
    tradeSchemes: any[];
    salesRoutes: any[];
    stockLots?: any[];
}) {
    const [tab, setTab] = useState<'bins' | 'schemes' | 'routes'>('bins');
    const [binForm, setBinForm] = useState({
        godown_id: String(godowns[0]?.id ?? ''),
        rack_code: 'R1',
        bin_code: 'B1',
        capacity_qty: '100',
    });
    const [schemeForm, setSchemeForm] = useState({
        code: 'SCH10',
        name: 'Buy 10 Get 1 Free',
        scheme_type: 'BUY_X_GET_Y',
        min_qty: '10',
        free_qty: '1',
        discount_pct: '0',
        item_id: String(items[0]?.id ?? ''),
    });
    const [evalForm, setEvalForm] = useState({
        item_id: String(items[0]?.id ?? ''),
        order_qty: '10',
        unit_price: '100',
        as_of_date: todayOrFyStart(),
    });
    const [evalResult, setEvalResult] = useState<any | null>(null);
    const [claimForm, setClaimForm] = useState({
        scheme_id: String(tradeSchemes[0]?.id ?? ''),
        claim_amount: '500',
        claim_date: todayOrFyStart(),
        party_id: String(parties[0]?.id ?? ''),
    });
    const [routeForm, setRouteForm] = useState({
        route_code: 'RT-MON',
        name: 'Central Market Beat',
        salesman_name: 'Vikram Singh',
        beat_day: 'MONDAY',
    });
    const [assignForm, setAssignForm] = useState({
        lot_id: String(stockLots[0]?.id ?? ''),
        bin_id: String(warehouseBins[0]?.id ?? ''),
    });
    const [fefoForm, setFefoForm] = useState({
        godown_id: String(godowns[0]?.id ?? ''),
        item_id: String(items[0]?.id ?? ''),
        qty: '5',
    });
    const [fefoResult, setFefoResult] = useState<any | null>(null);
    const [visitForm, setVisitForm] = useState({
        sales_route_id: String(salesRoutes[0]?.id ?? ''),
        party_id: String(parties[0]?.id ?? ''),
        visit_date: todayOrFyStart(),
        order_amount: '0',
        collection_amount: '0',
    });

    const suggestFefo = async (e: React.FormEvent) => {
        e.preventDefault();
        const res = await fetch('/pro/distribution/fefo-pick', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent((document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? ''),
            },
            body: JSON.stringify({
                company_id: companyId,
                godown_id: Number(fefoForm.godown_id || godowns[0]?.id),
                item_id: Number(fefoForm.item_id || items[0]?.id),
                qty: fefoForm.qty,
            }),
        });
        if (res.ok) {
            const json = await res.json();
            setFefoResult(json.data);
        }
    };

    const runSchemeEval = async (e: React.FormEvent) => {
        e.preventDefault();
        const res = await fetch('/pro/distribution/schemes/evaluate', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent((document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? ''),
            },
            body: JSON.stringify({
                item_id: Number(evalForm.item_id || items[0]?.id),
                order_qty: evalForm.order_qty,
                unit_price: evalForm.unit_price,
                as_of_date: evalForm.as_of_date,
            }),
        });
        if (res.ok) {
            const json = await res.json();
            setEvalResult(json.data);
        }
    };

    return (
        <div className="space-y-4">
            <ProSubTabs
                active={tab}
                onChange={(k) => setTab(k as any)}
                tabs={[
                    { key: 'bins', label: 'Warehouse Racks, Bins & FEFO', badge: warehouseBins.length },
                    { key: 'schemes', label: 'Trade Schemes, Evaluator & Claims', badge: tradeSchemes.length },
                    { key: 'routes', label: 'Salesman Beat Routes & Visits', badge: salesRoutes.length },
                ]}
            />

            {tab === 'bins' && (
                <div className="grid gap-4 lg:grid-cols-3">
                    <div className={cardCls}>
                        <h2 className="text-sm font-bold text-slate-900">Warehouse Rack & Bin (FEFO) · {warehouseBins.length}</h2>
                        <form onSubmit={(e) => { e.preventDefault(); router.post('/pro/distribution/bins', binForm); }} className="mt-3 grid grid-cols-2 gap-2">
                            <select value={binForm.godown_id} onChange={(e) => setBinForm((p) => ({ ...p, godown_id: e.target.value }))} className={`${selectCls} col-span-2`}>
                                {godowns.map((g) => <option key={g.id} value={g.id}>{g.name} ({g.code})</option>)}
                            </select>
                            <input required placeholder="Rack (R1)" value={binForm.rack_code} onChange={(e) => setBinForm((p) => ({ ...p, rack_code: e.target.value }))} className={inputCls} />
                            <input required placeholder="Bin (B1)" value={binForm.bin_code} onChange={(e) => setBinForm((p) => ({ ...p, bin_code: e.target.value }))} className={inputCls} />
                            <button type="submit" className={`${btnDarkCls} col-span-2`}>Add Rack / Bin</button>
                        </form>
                        <div className="mt-3 max-h-36 overflow-auto divide-y divide-slate-100 text-xs">
                            {warehouseBins.map((b) => (
                                <div key={b.id} className="flex justify-between py-1">
                                    <span className="font-mono font-semibold">{b.rack_code}-{b.bin_code}</span>
                                    <span className="text-slate-500">Cap: {b.capacity_qty}</span>
                                </div>
                            ))}
                        </div>
                    </div>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/pro/distribution/assign-lot', {
                                lot_id: Number(assignForm.lot_id || stockLots[0]?.id),
                                bin_id: Number(assignForm.bin_id || warehouseBins[0]?.id),
                            }, { preserveScroll: true });
                        }}
                        className={`${cardCls} space-y-2`}
                    >
                        <h3 className="text-sm font-bold text-slate-900">Assign Stock Lot to Rack/Bin</h3>
                        <select value={assignForm.lot_id || String(stockLots[0]?.id ?? '')} onChange={(e) => setAssignForm((p) => ({ ...p, lot_id: e.target.value }))} className={selectCls}>
                            {stockLots.length === 0 && <option value="">No open stock lots</option>}
                            {stockLots.map((l) => <option key={l.id} value={l.id}>Lot #{l.id} · Qty {Number(l.remaining_qty)}</option>)}
                        </select>
                        <select value={assignForm.bin_id || String(warehouseBins[0]?.id ?? '')} onChange={(e) => setAssignForm((p) => ({ ...p, bin_id: e.target.value }))} className={selectCls}>
                            {warehouseBins.map((b) => <option key={b.id} value={b.id}>{b.rack_code}-{b.bin_code}</option>)}
                        </select>
                        <button type="submit" disabled={stockLots.length === 0 || warehouseBins.length === 0} className={`${btnDarkCls} w-full disabled:opacity-40`}>Assign Lot Bin</button>
                    </form>

                    <div className={`${cardCls} space-y-2`}>
                        <h3 className="text-sm font-bold text-slate-900">FEFO Pick Plan</h3>
                        <form onSubmit={suggestFefo} className="grid grid-cols-3 gap-1.5">
                            <select value={fefoForm.godown_id} onChange={(e) => setFefoForm((p) => ({ ...p, godown_id: e.target.value }))} className={selectCls}>
                                {godowns.map((g) => <option key={g.id} value={g.id}>{g.code}</option>)}
                            </select>
                            <select value={fefoForm.item_id} onChange={(e) => setFefoForm((p) => ({ ...p, item_id: e.target.value }))} className={selectCls}>
                                {items.map((it) => <option key={it.id} value={it.id}>{it.sku}</option>)}
                            </select>
                            <input required placeholder="Qty" value={fefoForm.qty} onChange={(e) => setFefoForm((p) => ({ ...p, qty: e.target.value }))} className={inputCls} />
                            <button type="submit" className={`${btnIndigoCls} col-span-3`}>Suggest FEFO Pick</button>
                        </form>
                        {fefoResult && (
                            <div className="rounded bg-slate-50 p-2 text-[11px]">
                                Allocated {fefoResult.allocated_qty} across {fefoResult.picks?.length ?? 0} bin(s):{' '}
                                {(fefoResult.picks ?? []).map((p: any) => `${p.rack_code}-${p.bin_code} (${Number(p.pick_qty)})`).join(', ')}
                            </div>
                        )}
                    </div>
                </div>
            )}

            {tab === 'schemes' && (
                <div className="grid gap-4 lg:grid-cols-3">
                    <div className={cardCls}>
                        <h2 className="text-sm font-bold text-slate-900">Trade Schemes (BXGY / Slab) · {tradeSchemes.length}</h2>
                        <form onSubmit={(e) => { e.preventDefault(); router.post('/pro/distribution/schemes', schemeForm); }} className="mt-3 grid grid-cols-2 gap-2">
                            <input required placeholder="Code" value={schemeForm.code} onChange={(e) => setSchemeForm((p) => ({ ...p, code: e.target.value }))} className={inputCls} />
                            <select value={schemeForm.scheme_type} onChange={(e) => setSchemeForm((p) => ({ ...p, scheme_type: e.target.value }))} className={selectCls}>
                                <option value="BUY_X_GET_Y">Buy X Get Y</option>
                                <option value="SLAB_DISCOUNT">Slab Discount %</option>
                                <option value="RATE_DIFF_CLAIM">Rate Diff Claim</option>
                            </select>
                            <input required placeholder="Scheme Name" value={schemeForm.name} onChange={(e) => setSchemeForm((p) => ({ ...p, name: e.target.value }))} className={`${inputCls} col-span-2`} />
                            <input type="number" required placeholder="Min Qty" value={schemeForm.min_qty} onChange={(e) => setSchemeForm((p) => ({ ...p, min_qty: e.target.value }))} className={inputCls} />
                            <input type="number" placeholder="Free Qty" value={schemeForm.free_qty} onChange={(e) => setSchemeForm((p) => ({ ...p, free_qty: e.target.value }))} className={inputCls} />
                            <input type="number" step="0.1" placeholder="Discount %" value={schemeForm.discount_pct} onChange={(e) => setSchemeForm((p) => ({ ...p, discount_pct: e.target.value }))} className={inputCls} />
                            <select value={schemeForm.item_id} onChange={(e) => setSchemeForm((p) => ({ ...p, item_id: e.target.value }))} className={selectCls}>
                                <option value="">All Items</option>
                                {items.map((it) => <option key={it.id} value={it.id}>{it.sku} · {it.name}</option>)}
                            </select>
                            <button type="submit" className={`${btnEmeraldCls} col-span-2`}>Create Trade Scheme</button>
                        </form>
                        <div className="mt-3 max-h-36 overflow-auto divide-y divide-slate-100 text-xs">
                            {tradeSchemes.map((s) => (
                                <div key={s.id} className="flex justify-between py-1">
                                    <span className="font-semibold">{s.code} · {s.name}</span>
                                    <span className="text-slate-500">{s.scheme_type}</span>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className={`${cardCls} space-y-2.5`}>
                        <h2 className="text-sm font-bold text-slate-900">Live Scheme Calculator</h2>
                        <form onSubmit={runSchemeEval} className="grid grid-cols-2 gap-2">
                            <select value={evalForm.item_id} onChange={(e) => setEvalForm((p) => ({ ...p, item_id: e.target.value }))} className={`${selectCls} col-span-2`}>
                                {items.map((it) => <option key={it.id} value={it.id}>{it.sku} · {it.name}</option>)}
                            </select>
                            <input required placeholder="Order Qty" value={evalForm.order_qty} onChange={(e) => setEvalForm((p) => ({ ...p, order_qty: e.target.value }))} className={inputCls} />
                            <input required placeholder="Unit Price ₹" value={evalForm.unit_price} onChange={(e) => setEvalForm((p) => ({ ...p, unit_price: e.target.value }))} className={inputCls} />
                            <button type="submit" disabled={items.length === 0} className={`${btnIndigoCls} col-span-2`}>Evaluate Discount & Free Qty</button>
                        </form>
                        {evalResult && (
                            <div className="rounded bg-emerald-50 p-2.5 text-xs text-emerald-900">
                                Free Qty: <strong>{evalResult.free_qty ?? 0}</strong> · Discount: <strong>{fmtINR(evalResult.discount_minor ?? 0)}</strong>
                            </div>
                        )}
                    </div>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/pro/distribution/schemes/claim', {
                                ...claimForm,
                                scheme_id: Number(claimForm.scheme_id || tradeSchemes[0]?.id),
                                party_id: claimForm.party_id ? Number(claimForm.party_id) : null,
                            }, { preserveScroll: true });
                        }}
                        className={`${cardCls} space-y-2.5`}
                    >
                        <h2 className="text-sm font-bold text-slate-900">Record Principal / Rate-Diff Claim</h2>
                        <select value={claimForm.scheme_id || String(tradeSchemes[0]?.id ?? '')} onChange={(e) => setClaimForm((p) => ({ ...p, scheme_id: e.target.value }))} className={selectCls}>
                            {tradeSchemes.length === 0 && <option value="">Create scheme first</option>}
                            {tradeSchemes.map((s) => <option key={s.id} value={s.id}>{s.code} · {s.name}</option>)}
                        </select>
                        <input required placeholder="Claim Amount ₹" value={claimForm.claim_amount} onChange={(e) => setClaimForm((p) => ({ ...p, claim_amount: e.target.value }))} className={inputCls} />
                        <input type="date" required value={claimForm.claim_date} onChange={(e) => setClaimForm((p) => ({ ...p, claim_date: e.target.value }))} className={inputCls} />
                        <button type="submit" disabled={tradeSchemes.length === 0} className={`${btnAmberCls} w-full disabled:opacity-40`}>Submit Scheme Claim</button>
                    </form>
                </div>
            )}

            {tab === 'routes' && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <div className={cardCls}>
                        <h2 className="text-sm font-bold text-slate-900">Salesman Beat Routes · {salesRoutes.length}</h2>
                        <form onSubmit={(e) => { e.preventDefault(); router.post('/pro/distribution/routes', routeForm); }} className="mt-3 grid grid-cols-2 gap-2">
                            <input required placeholder="Route Code" value={routeForm.route_code} onChange={(e) => setRouteForm((p) => ({ ...p, route_code: e.target.value }))} className={inputCls} />
                            <input required placeholder="Beat Day" value={routeForm.beat_day} onChange={(e) => setRouteForm((p) => ({ ...p, beat_day: e.target.value }))} className={inputCls} />
                            <input required placeholder="Route Name" value={routeForm.name} onChange={(e) => setRouteForm((p) => ({ ...p, name: e.target.value }))} className={`${inputCls} col-span-2`} />
                            <input required placeholder="Salesman" value={routeForm.salesman_name} onChange={(e) => setRouteForm((p) => ({ ...p, salesman_name: e.target.value }))} className={`${inputCls} col-span-2`} />
                            <button type="submit" className={`${btnIndigoCls} col-span-2`}>Save Beat Route</button>
                        </form>
                        <div className="mt-3 max-h-40 overflow-auto divide-y divide-slate-100 text-xs">
                            {salesRoutes.map((r) => (
                                <div key={r.id} className="flex justify-between py-1">
                                    <span className="font-semibold">{r.route_code} · {r.route_name}</span>
                                    <span className="text-slate-500">{r.salesman_name} ({r.beat_day})</span>
                                </div>
                            ))}
                        </div>
                    </div>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/pro/distribution/visits', {
                                ...visitForm,
                                sales_route_id: Number(visitForm.sales_route_id || salesRoutes[0]?.id),
                                party_id: Number(visitForm.party_id || parties[0]?.id),
                            }, { preserveScroll: true });
                        }}
                        className={`${cardCls} space-y-2.5`}
                    >
                        <h3 className="text-sm font-bold text-slate-900">Record Salesman Beat Visit</h3>
                        <div className="grid grid-cols-2 gap-1.5">
                            <select value={visitForm.sales_route_id || String(salesRoutes[0]?.id ?? '')} onChange={(e) => setVisitForm((p) => ({ ...p, sales_route_id: e.target.value }))} className={selectCls}>
                                {salesRoutes.map((r) => <option key={r.id} value={r.id}>{r.route_code}</option>)}
                            </select>
                            <select value={visitForm.party_id || String(parties[0]?.id ?? '')} onChange={(e) => setVisitForm((p) => ({ ...p, party_id: e.target.value }))} className={selectCls}>
                                {parties.map((pt) => <option key={pt.id} value={pt.id}>{pt.name}</option>)}
                            </select>
                            <input placeholder="Order ₹" value={visitForm.order_amount} onChange={(e) => setVisitForm((p) => ({ ...p, order_amount: e.target.value }))} className={inputCls} />
                            <input placeholder="Collection ₹" value={visitForm.collection_amount} onChange={(e) => setVisitForm((p) => ({ ...p, collection_amount: e.target.value }))} className={inputCls} />
                        </div>
                        <button type="submit" disabled={salesRoutes.length === 0 || parties.length === 0} className={`${btnEmeraldCls} w-full disabled:opacity-40`}>Log Visit</button>
                    </form>
                </div>
            )}
        </div>
    );
}

export function IntelligencePanel({
    companyId = 0,
    aiOcrDocuments,
    aiAnomalyAlerts,
    cashForecast,
    imsActions,
    imsRiskAlerts = [],
    dpiSyncLogs = [],
    aaConsents,
    outboundMessages,
    bankAccounts = [],
    purchaseBills = [],
}: {
    companyId?: number;
    aiOcrDocuments: any[];
    aiAnomalyAlerts: any[];
    cashForecast: any;
    imsActions: any[];
    imsRiskAlerts?: any[];
    dpiSyncLogs?: any[];
    aaConsents: any[];
    outboundMessages: any[];
    bankAccounts?: any[];
    purchaseBills?: any[];
}) {
    const weeks = cashForecast?.weeks ?? [];
    const [tab, setTab] = useState<'anomalies' | 'ai_tools' | 'aa_ims'>('anomalies');
    const [ocrText, setOcrText] = useState('');
    const [billIdForMatch, setBillIdForMatch] = useState(String(purchaseBills[0]?.id ?? ''));
    const [copilotQ, setCopilotQ] = useState('');
    const [copilotAns, setCopilotAns] = useState<string | null>(null);
    const [aaForm, setAaForm] = useState({
        bank_account_id: String(bankAccounts[0]?.id ?? ''),
        fip_id: 'HDFC-FIP',
        date_from: todayOrFyStart(),
        date_to: todayOrFyStart(),
    });
    const [aaTxnRow, setAaTxnRow] = useState({
        txn_date: todayOrFyStart(),
        amount: '500',
        type: 'CREDIT',
        narration: 'NEFT CUSTOMER',
        reference: 'UTR991',
    });
    const [showAaJson, setShowAaJson] = useState(false);
    const [aaFetchTxns, setAaFetchTxns] = useState('[{"txn_date":"2026-04-12","amount_minor":50000,"type":"CREDIT","narration":"NEFT CUSTOMER","reference":"UTR991"}]');
    const [imsRow, setImsRow] = useState({
        supplier_gstin: '27AAACS1111A1Z1',
        invoice_no: 'IMS-101',
        invoice_date: todayOrFyStart(),
        taxable_amount: '1000',
        tax_amount: '180',
    });
    const [showImsJson, setShowImsJson] = useState(false);
    const [imsSyncJson, setImsSyncJson] = useState('[{"supplier_gstin":"27AAACS1111A1Z1","invoice_no":"IMS-101","invoice_date":"2026-04-12","taxable_minor":100000,"tax_minor":18000}]');
    const [msgForm, setMsgForm] = useState({ channel: 'WHATSAPP', recipient: '', template_code: 'INVOICE_REMINDER', message_text: '' });

    const buildAaPayloadJson = () =>
        showAaJson
            ? aaFetchTxns
            : JSON.stringify([
                  {
                      txn_date: aaTxnRow.txn_date,
                      amount_minor: Math.round((Number(aaTxnRow.amount) || 0) * 100),
                      type: aaTxnRow.type,
                      narration: aaTxnRow.narration,
                      reference: aaTxnRow.reference,
                  },
              ]);

    const buildImsPayloadJson = () =>
        showImsJson
            ? imsSyncJson
            : JSON.stringify([
                  {
                      supplier_gstin: imsRow.supplier_gstin.trim().toUpperCase(),
                      invoice_no: imsRow.invoice_no.trim(),
                      invoice_date: imsRow.invoice_date,
                      taxable_minor: Math.round((Number(imsRow.taxable_amount) || 0) * 100),
                      tax_minor: Math.round((Number(imsRow.tax_amount) || 0) * 100),
                  },
              ]);

    const askCopilot = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!copilotQ.trim()) return;
        const res = await fetch('/simple/copilot', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent((document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? ''),
            },
            body: JSON.stringify({ question: copilotQ }),
        });
        if (res.ok) {
            const json = await res.json();
            setCopilotAns(json?.data?.answer ?? '');
        }
    };

    return (
        <div className="space-y-4">
            <ProSubTabs
                active={tab}
                onChange={(k) => setTab(k as any)}
                tabs={[
                    { key: 'anomalies', label: 'Anomaly Alerts & 13-Wk Cash', badge: aiAnomalyAlerts.length },
                    { key: 'ai_tools', label: 'OCR, 3-Way Match & Copilot', badge: aiOcrDocuments.length },
                    { key: 'aa_ims', label: 'RBI AA Fetch, IMS Shield & Comms', badge: aaConsents.length + imsActions.length },
                ]}
            />

            {tab === 'anomalies' && (
                <div className="space-y-4">
                    <div className={cardCls}>
                        <div className="flex items-center justify-between">
                            <h2 className="text-sm font-bold text-slate-900">Continuous-Close Anomaly Alerts ({aiAnomalyAlerts.length})</h2>
                            <button type="button" onClick={() => router.post('/pro/intelligence/scan-anomalies', {})} className={btnDarkCls}>
                                Run Anomaly Scan
                            </button>
                        </div>
                        <div className="mt-3 max-h-48 overflow-auto divide-y divide-slate-100 text-xs">
                            {aiAnomalyAlerts.length === 0 && <p className="py-4 text-center text-slate-500">No active exceptions detected.</p>}
                            {aiAnomalyAlerts.map((a) => (
                                <div key={a.id} className="py-2">
                                    <div className="flex items-center justify-between">
                                        <span className="font-semibold text-slate-900">{a.title}</span>
                                        <span className="rounded bg-rose-50 px-1.5 py-0.5 text-[10px] font-bold text-rose-700">{a.severity} · {a.category}</span>
                                    </div>
                                    <p className="mt-0.5 text-slate-600">{a.explanation}</p>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className={cardCls}>
                        <h2 className="mb-3 text-sm font-bold text-slate-900">13-Week Behavioral Cash Flow Forecast</h2>
                        <div className="overflow-auto">
                            <table className="w-full text-left text-xs">
                                <thead className="border-b text-slate-500">
                                    <tr>
                                        <th className="py-1.5">Week</th>
                                        <th>Period</th>
                                        <th className="text-right">Expected Inflow</th>
                                        <th className="text-right">Expected Outflow</th>
                                        <th className="text-right">Net / Closing Cash</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 font-mono">
                                    {weeks.map((w: any) => (
                                        <tr key={w.week_no}>
                                            <td className="py-1">W{w.week_no}</td>
                                            <td>{w.week_start} → {w.week_end}</td>
                                            <td className="text-right text-emerald-700">{fmtINR(w.projected_inflow_minor ?? 0)}</td>
                                            <td className="text-right text-rose-700">{fmtINR(w.projected_outflow_minor ?? 0)}</td>
                                            <td className="text-right font-bold">{fmtINR(w.net_cash_minor ?? 0)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {tab === 'ai_tools' && (
                <div className="grid gap-4 lg:grid-cols-3">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/simple/ocr-bill', { raw_bill_text: ocrText, create_draft_bill: true }, { preserveScroll: true, onSuccess: () => setOcrText('') });
                        }}
                        className={`${cardCls} space-y-2`}
                    >
                        <h3 className="text-sm font-bold text-slate-900">Vendor Bill OCR Extractor ({aiOcrDocuments.length})</h3>
                        <textarea rows={3} required placeholder="Paste bill/OCR text..." value={ocrText} onChange={(e) => setOcrText(e.target.value)} className={inputCls} />
                        <button type="submit" className={`${btnEmeraldCls} w-full`}>Extract & Create Draft Bill</button>
                    </form>

                    <div className={`${cardCls} space-y-2`}>
                        <h3 className="text-sm font-bold text-slate-900">AI 3-Way PO-GRN-Bill Match</h3>
                        <select value={billIdForMatch || String(purchaseBills[0]?.id ?? '')} onChange={(e) => setBillIdForMatch(e.target.value)} className={selectCls}>
                            {purchaseBills.length === 0 && <option value="">No Purchase Bills</option>}
                            {purchaseBills.map((b) => <option key={b.id} value={b.id}>{b.doc_no} · {fmtINR(b.grand_total_minor)}</option>)}
                        </select>
                        <button
                            type="button"
                            disabled={purchaseBills.length === 0}
                            onClick={() => router.post('/pro/intelligence/three-way-match', { company_id: companyId, document_id: Number(billIdForMatch || purchaseBills[0]?.id) }, { preserveScroll: true })}
                            className={`${btnIndigoCls} w-full disabled:opacity-40`}
                        >
                            Verify 3-Way Match
                        </button>
                    </div>

                    <div className={`${cardCls} space-y-2`}>
                        <h3 className="text-sm font-bold text-slate-900">Pro CFO NL Copilot</h3>
                        <form onSubmit={askCopilot} className="flex gap-1.5">
                            <input required placeholder="Ask profit, receivables, stock..." value={copilotQ} onChange={(e) => setCopilotQ(e.target.value)} className={inputCls} />
                            <button type="submit" className={btnDarkCls}>Ask</button>
                        </form>
                        {copilotAns && <div className="rounded-lg bg-slate-900 p-2.5 text-xs text-emerald-300">{copilotAns}</div>}
                    </div>
                </div>
            )}

            {tab === 'aa_ims' && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <div className={`${cardCls} space-y-3`}>
                        <div className="flex items-center justify-between">
                            <h3 className="text-sm font-bold text-slate-900">RBI Account Aggregator Consents &amp; Fetch ({aaConsents.length})</h3>
                            <button type="button" onClick={() => setShowAaJson((v) => !v)} className={btnOutlineCls}>
                                {showAaJson ? 'Structured Entry' : 'Bulk JSON'}
                            </button>
                        </div>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/pro/intelligence/aa-consent', { ...aaForm, bank_account_id: Number(aaForm.bank_account_id || bankAccounts[0]?.id) }, { preserveScroll: true });
                            }}
                            className="grid grid-cols-2 gap-2.5"
                        >
                            <ErpField label="Bank Account" required>
                                <select value={aaForm.bank_account_id || String(bankAccounts[0]?.id ?? '')} onChange={(e) => setAaForm((p) => ({ ...p, bank_account_id: e.target.value }))} className={selectCls}>
                                    {bankAccounts.map((b) => <option key={b.id} value={b.id}>{b.bank_name}</option>)}
                                </select>
                            </ErpField>
                            <ErpField label="FIP ID" required>
                                <input required placeholder="HDFC-FIP" value={aaForm.fip_id} onChange={(e) => setAaForm((p) => ({ ...p, fip_id: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="From Date" required>
                                <input type="date" required value={aaForm.date_from} onChange={(e) => setAaForm((p) => ({ ...p, date_from: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="To Date" required>
                                <input type="date" required value={aaForm.date_to} onChange={(e) => setAaForm((p) => ({ ...p, date_to: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <button type="submit" disabled={bankAccounts.length === 0} className={`${btnDarkCls} col-span-2`}>Create AA Consent</button>
                        </form>
                        {showAaJson ? (
                            <ErpField label="AA Transactions JSON Payload">
                                <textarea rows={2} value={aaFetchTxns} onChange={(e) => setAaFetchTxns(e.target.value)} className={`${inputCls} font-mono`} />
                            </ErpField>
                        ) : (
                            <div className="grid grid-cols-2 gap-2 rounded-lg border border-slate-200 bg-slate-50/70 p-2.5">
                                <ErpField label="Sample Feed Txn Date">
                                    <input type="date" value={aaTxnRow.txn_date} onChange={(e) => setAaTxnRow((p) => ({ ...p, txn_date: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Amount (₹)">
                                    <input type="number" step="0.01" value={aaTxnRow.amount} onChange={(e) => setAaTxnRow((p) => ({ ...p, amount: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Type">
                                    <select value={aaTxnRow.type} onChange={(e) => setAaTxnRow((p) => ({ ...p, type: e.target.value }))} className={selectCls}>
                                        <option value="CREDIT">CREDIT</option>
                                        <option value="DEBIT">DEBIT</option>
                                    </select>
                                </ErpField>
                                <ErpField label="Reference / Narration">
                                    <input value={aaTxnRow.narration} onChange={(e) => setAaTxnRow((p) => ({ ...p, narration: e.target.value }))} className={inputCls} />
                                </ErpField>
                            </div>
                        )}
                        <div className="max-h-36 overflow-auto divide-y divide-slate-100 text-xs">
                            {aaConsents.map((c) => (
                                <div key={c.id} className="flex items-center justify-between py-1.5">
                                    <span><strong>{c.fip_id}</strong> · <ErpBadge tone={c.status === 'ACTIVE' ? 'emerald' : 'amber'}>{c.status}</ErpBadge></span>
                                    <div className="flex gap-1">
                                        {c.status === 'PENDING' && (
                                            <button type="button" onClick={() => router.post(`/pro/intelligence/aa-consent/${c.id}/activate`, {}, { preserveScroll: true })} className="rounded bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-800 cursor-pointer">
                                                Activate
                                            </button>
                                        )}
                                        {c.status === 'ACTIVE' && (
                                            <button type="button" onClick={() => router.post(`/pro/intelligence/aa-consent/${c.id}/fetch`, { transactions_json: buildAaPayloadJson() }, { preserveScroll: true })} className="rounded bg-indigo-100 px-2 py-0.5 font-semibold text-indigo-800 cursor-pointer">
                                                Fetch Feed &amp; BRS
                                            </button>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className={`${cardCls} space-y-3`}>
                        <div className="flex items-center justify-between">
                            <h3 className="text-sm font-bold text-slate-900">
                                IMS Cutoff Shield ({imsRiskAlerts.length} Risk · {dpiSyncLogs.length} DPI) &amp; Messaging
                            </h3>
                            <button type="button" onClick={() => setShowImsJson((v) => !v)} className={btnOutlineCls}>
                                {showImsJson ? 'Structured Entry' : 'Bulk JSON'}
                            </button>
                        </div>
                        {showImsJson ? (
                            <div className="flex gap-1.5 items-end">
                                <ErpField label="IMS Supplies JSON" className="flex-1">
                                    <input value={imsSyncJson} onChange={(e) => setImsSyncJson(e.target.value)} className={`${inputCls} font-mono`} />
                                </ErpField>
                                <button type="button" onClick={() => router.post('/pro/ims/sync', { supplies_json: buildImsPayloadJson() }, { preserveScroll: true })} className={`${btnIndigoCls} whitespace-nowrap`}>
                                    Sync IMS
                                </button>
                            </div>
                        ) : (
                            <div className="grid grid-cols-2 gap-2 items-end">
                                <ErpField label="Supplier GSTIN">
                                    <input value={imsRow.supplier_gstin} onChange={(e) => setImsRow((p) => ({ ...p, supplier_gstin: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Invoice No">
                                    <input value={imsRow.invoice_no} onChange={(e) => setImsRow((p) => ({ ...p, invoice_no: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Taxable / Tax (₹)">
                                    <div className="grid grid-cols-2 gap-1.5">
                                        <input type="number" step="0.01" value={imsRow.taxable_amount} onChange={(e) => setImsRow((p) => ({ ...p, taxable_amount: e.target.value }))} className={inputCls} />
                                        <input type="number" step="0.01" value={imsRow.tax_amount} onChange={(e) => setImsRow((p) => ({ ...p, tax_amount: e.target.value }))} className={inputCls} />
                                    </div>
                                </ErpField>
                                <button type="button" onClick={() => router.post('/pro/ims/sync', { supplies_json: buildImsPayloadJson() }, { preserveScroll: true })} className={btnIndigoCls}>
                                    Sync IMS
                                </button>
                            </div>
                        )}
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/pro/intelligence/send-message', msgForm, { preserveScroll: true, onSuccess: () => setMsgForm((p) => ({ ...p, recipient: '', message_text: '' })) });
                            }}
                            className="grid grid-cols-3 gap-2 border-t border-slate-100 pt-3 items-end"
                        >
                            <ErpField label="Channel">
                                <select value={msgForm.channel} onChange={(e) => setMsgForm((p) => ({ ...p, channel: e.target.value }))} className={selectCls}>
                                    <option value="WHATSAPP">WhatsApp</option>
                                    <option value="EMAIL">Email</option>
                                    <option value="SMS">SMS</option>
                                </select>
                            </ErpField>
                            <ErpField label="Phone / Email" required className="col-span-2">
                                <input required placeholder="+91... or mail@..." value={msgForm.recipient} onChange={(e) => setMsgForm((p) => ({ ...p, recipient: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Message Text" required className="col-span-2">
                                <input required placeholder="Reminder / dispatch note..." value={msgForm.message_text} onChange={(e) => setMsgForm((p) => ({ ...p, message_text: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <button type="submit" className={btnEmeraldCls}>Send</button>
                        </form>
                        <div className="max-h-28 overflow-auto divide-y divide-slate-100 text-xs">
                            {outboundMessages.map((m) => (
                                <div key={m.id} className="flex justify-between py-1">
                                    <span>{m.channel} &rarr; {m.recipient}</span>
                                    <span className="font-mono text-slate-500">{m.status}</span>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}

export function ConsolidationPanel({
    companyId = 0,
    branchId = 0,
    fyId = 0,
    accounts,
    items,
    allCompanies = [],
    stockLots = [],
    companyGroups,
    selectedGroupId,
    consolidatedReport,
    revenueSchedules,
    landedCostVouchers,
    workCentres = [],
    mrpRuns,
}: {
    companyId?: number;
    branchId?: number;
    fyId?: number;
    accounts: any[];
    items: any[];
    allCompanies?: any[];
    stockLots?: any[];
    companyGroups: any[];
    selectedGroupId?: number | null;
    consolidatedReport: any;
    revenueSchedules: any[];
    landedCostVouchers: any[];
    workCentres?: any[];
    mrpRuns: any[];
}) {
    const glAccounts = accounts.filter((a) => !['SUNDRY_DR', 'SUNDRY_CR'].includes(a.group?.code ?? ''));
    const ledgerOptions = glAccounts.length > 0 ? glAccounts : accounts;
    const defaultDefId = String((ledgerOptions.find((a) => a.group?.root_type === 'LIABILITY') ?? ledgerOptions[0])?.id ?? '');
    const defaultRecId = String((ledgerOptions.find((a) => a.group?.root_type === 'INCOME') ?? ledgerOptions[1] ?? ledgerOptions[0])?.id ?? '');
    const activeGroupId = selectedGroupId ?? companyGroups[0]?.id ?? '';
    const [tab, setTab] = useState<'groups' | 'indas_landed' | 'mrp'>('groups');

    const [groupForm, setGroupForm] = useState({ code: 'GRP1', name: 'Apex Holdings Group', reporting_currency: 'INR' });
    const [memberForm, setMemberForm] = useState({ company_id: String(allCompanies[1]?.id ?? allCompanies[0]?.id ?? companyId), role: 'SUBSIDIARY', ownership_bps: '10000' });
    const [icForm, setIcForm] = useState({
        seller_company_id: String(allCompanies[0]?.id ?? companyId),
        buyer_company_id: String(allCompanies[1]?.id ?? allCompanies[0]?.id ?? companyId),
        amount: '10000',
        txn_date: todayOrFyStart(),
        narration: 'Intercompany Supply',
    });
    const [indAsForm, setIndAsForm] = useState({
        schedule_type: 'DEFERRED_REVENUE',
        contract_ref: 'AMC-2026-01',
        deferred_account_id: defaultDefId,
        recognition_account_id: defaultRecId,
        total_amount: '12000',
        periods_count: '12',
        start_date: '2026-04-01',
    });
    const [lcForm, setLcForm] = useState({
        cost_date: todayOrFyStart(),
        clearing_account_id: String((ledgerOptions.find((a) => a.group?.root_type === 'EXPENSE') ?? ledgerOptions[0])?.id ?? ''),
        total_charge: '5000',
        lot_id: String(stockLots[0]?.id ?? ''),
        basis: 'VALUE',
    });
    const [wcForm, setWcForm] = useState({ code: 'WC-01', name: 'Assembly Line', hourly_cost: '250', daily_capacity_hours: '8' });
    const [mrpForm, setMrpForm] = useState({
        run_date: '2026-04-15',
        item_id: String(items[0]?.id ?? ''),
        qty: '25',
    });

    return (
        <div className="space-y-4">
            <ProSubTabs
                active={tab}
                onChange={(k) => setTab(k as any)}
                tabs={[
                    { key: 'groups', label: 'Group Consolidation & IC Eliminations', badge: companyGroups.length },
                    { key: 'indas_landed', label: 'Ind AS 115 & Landed Cost', badge: revenueSchedules.length + landedCostVouchers.length },
                    { key: 'mrp', label: 'Work Centres & Multi-Level MRP', badge: mrpRuns.length },
                ]}
            />

            {tab === 'groups' && (
                <div className={`${cardCls} space-y-3`}>
                    <div className="flex items-center justify-between gap-2">
                        <h2 className="text-sm font-bold text-slate-900">Consolidation Groups ({companyGroups.length})</h2>
                        {companyGroups.length > 0 && (
                            <select value={activeGroupId} onChange={(e) => router.get('/pro/consolidation', { group_id: e.target.value })} className={`${selectCls} !w-44`}>
                                {companyGroups.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                            </select>
                        )}
                    </div>
                    <form onSubmit={(e) => { e.preventDefault(); router.post('/pro/consolidation/groups', groupForm); }} className="grid grid-cols-3 gap-2">
                        <input required placeholder="Group Code" value={groupForm.code} onChange={(e) => setGroupForm((p) => ({ ...p, code: e.target.value }))} className={inputCls} />
                        <input required placeholder="Group Name" value={groupForm.name} onChange={(e) => setGroupForm((p) => ({ ...p, name: e.target.value }))} className={`${inputCls} col-span-2`} />
                        <button type="submit" className={`${btnDarkCls} col-span-3`}>Create Consolidation Group</button>
                    </form>

                    {activeGroupId && allCompanies.length > 0 && (
                        <>
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    router.post('/pro/consolidation/members', {
                                        group_id: Number(activeGroupId),
                                        member_company_id: Number(memberForm.company_id),
                                        role: memberForm.role,
                                        ownership_bps: memberForm.ownership_bps,
                                    }, { preserveScroll: true });
                                }}
                                className="grid grid-cols-3 gap-1.5 border-t border-slate-200 pt-2"
                            >
                                <select value={memberForm.company_id} onChange={(e) => setMemberForm((p) => ({ ...p, company_id: e.target.value }))} className={selectCls}>
                                    {allCompanies.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                                </select>
                                <select value={memberForm.role} onChange={(e) => setMemberForm((p) => ({ ...p, role: e.target.value }))} className={selectCls}>
                                    <option value="SUBSIDIARY">Subsidiary</option>
                                    <option value="PARENT">Parent</option>
                                </select>
                                <button type="submit" className={btnEmeraldCls}>+ Add Entity</button>
                            </form>

                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    router.post('/pro/consolidation/intercompany', {
                                        group_id: Number(activeGroupId),
                                        seller_company_id: Number(icForm.seller_company_id),
                                        buyer_company_id: Number(icForm.buyer_company_id),
                                        amount: icForm.amount,
                                        txn_date: icForm.txn_date,
                                        narration: icForm.narration,
                                    }, { preserveScroll: true });
                                }}
                                className="grid grid-cols-3 gap-1.5 border-t border-slate-200 pt-2"
                            >
                                <select value={icForm.seller_company_id} onChange={(e) => setIcForm((p) => ({ ...p, seller_company_id: e.target.value }))} className={selectCls}>
                                    {allCompanies.map((c) => <option key={c.id} value={c.id}>Sell: {c.code}</option>)}
                                </select>
                                <select value={icForm.buyer_company_id} onChange={(e) => setIcForm((p) => ({ ...p, buyer_company_id: e.target.value }))} className={selectCls}>
                                    {allCompanies.map((c) => <option key={c.id} value={c.id}>Buy: {c.code}</option>)}
                                </select>
                                <input required placeholder="Amt ₹" value={icForm.amount} onChange={(e) => setIcForm((p) => ({ ...p, amount: e.target.value }))} className={inputCls} />
                                <input type="date" required value={icForm.txn_date} onChange={(e) => setIcForm((p) => ({ ...p, txn_date: e.target.value }))} className={inputCls} />
                                <input placeholder="IC Narration" value={icForm.narration} onChange={(e) => setIcForm((p) => ({ ...p, narration: e.target.value }))} className={inputCls} />
                                <button type="submit" className={btnAmberCls}>Post IC Mirror</button>
                            </form>
                        </>
                    )}

                    {consolidatedReport && (
                        <div className="rounded-xl bg-slate-50 p-3 text-xs space-y-1">
                            <div className="font-bold text-slate-900">{consolidatedReport.group?.name} · Entities: {consolidatedReport.entities?.length ?? 0}</div>
                            <div>
                                Consolidated Revenue: <span className="font-mono font-bold">{fmtINR(consolidatedReport.consolidated_pnl?.consolidated_revenue_minor ?? 0)}</span> (Eliminated IC: {fmtINR(consolidatedReport.intercompany_eliminated_minor ?? 0)})
                            </div>
                            <div>Consolidated Assets: <span className="font-mono font-bold">{fmtINR(consolidatedReport.consolidated_balance_sheet?.consolidated_assets_minor ?? 0)}</span></div>
                        </div>
                    )}
                </div>
            )}

            {tab === 'indas_landed' && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <div className={cardCls}>
                        <h2 className="text-sm font-bold text-slate-900">Ind AS 115 Revenue & Prepaid Schedules ({revenueSchedules.length})</h2>
                        <form onSubmit={(e) => { e.preventDefault(); router.post('/pro/erp/indas115', indAsForm); }} className="mt-3 grid grid-cols-2 gap-2">
                            <input required placeholder="Contract Ref" value={indAsForm.contract_ref} onChange={(e) => setIndAsForm((p) => ({ ...p, contract_ref: e.target.value }))} className={inputCls} />
                            <input required placeholder="Total Amount" value={indAsForm.total_amount} onChange={(e) => setIndAsForm((p) => ({ ...p, total_amount: e.target.value }))} className={inputCls} />
                            <input type="number" min="1" required placeholder="Periods (Months)" value={indAsForm.periods_count} onChange={(e) => setIndAsForm((p) => ({ ...p, periods_count: e.target.value }))} className={inputCls} />
                            <input type="date" required value={indAsForm.start_date} onChange={(e) => setIndAsForm((p) => ({ ...p, start_date: e.target.value }))} className={inputCls} />
                            <select value={indAsForm.deferred_account_id} onChange={(e) => setIndAsForm((p) => ({ ...p, deferred_account_id: e.target.value }))} className={selectCls}>
                                {ledgerOptions.map((a) => <option key={a.id} value={a.id}>Def: {a.code} {a.name}</option>)}
                            </select>
                            <select value={indAsForm.recognition_account_id} onChange={(e) => setIndAsForm((p) => ({ ...p, recognition_account_id: e.target.value }))} className={selectCls}>
                                {ledgerOptions.map((a) => <option key={a.id} value={a.id}>Rec: {a.code} {a.name}</option>)}
                            </select>
                            <button type="submit" className={`${btnEmeraldCls} col-span-2`}>Create Ind AS 115 Schedule</button>
                        </form>
                        <div className="mt-2 divide-y divide-slate-100 text-xs">
                            {revenueSchedules.map((s) => (
                                <div key={s.id} className="flex items-center justify-between py-1.5">
                                    <span>{s.contract_ref} ({fmtINR(s.total_amount_minor)} / {s.periods_count}m)</span>
                                    <button type="button" onClick={() => router.post(`/pro/erp/indas115/${s.id}/recognize`, {})} className="rounded bg-indigo-50 px-2 py-0.5 font-semibold text-indigo-700 cursor-pointer">
                                        Recognize Due
                                    </button>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className={`${cardCls} space-y-2.5`}>
                        <h2 className="text-sm font-bold text-slate-900">Landed Cost Capitalization ({landedCostVouchers.length})</h2>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/pro/erp/landed-cost', {
                                    company_id: companyId,
                                    branch_id: branchId,
                                    financial_year_id: fyId,
                                    ...lcForm,
                                    clearing_account_id: Number(lcForm.clearing_account_id),
                                    lot_ids: lcForm.lot_id ? [Number(lcForm.lot_id)] : [],
                                }, { preserveScroll: true });
                            }}
                            className="grid grid-cols-2 gap-2"
                        >
                            <select value={lcForm.lot_id || String(stockLots[0]?.id ?? '')} onChange={(e) => setLcForm((p) => ({ ...p, lot_id: e.target.value }))} className={selectCls}>
                                {stockLots.length === 0 && <option value="">No stock lots</option>}
                                {stockLots.map((l) => <option key={l.id} value={l.id}>Lot #{l.id} (Qty {Number(l.remaining_qty)})</option>)}
                            </select>
                            <select value={lcForm.basis} onChange={(e) => setLcForm((p) => ({ ...p, basis: e.target.value }))} className={selectCls}>
                                <option value="VALUE">By Value</option>
                                <option value="QUANTITY">By Quantity</option>
                            </select>
                            <input type="date" required value={lcForm.cost_date} onChange={(e) => setLcForm((p) => ({ ...p, cost_date: e.target.value }))} className={inputCls} />
                            <input required placeholder="Freight/Customs ₹" value={lcForm.total_charge} onChange={(e) => setLcForm((p) => ({ ...p, total_charge: e.target.value }))} className={inputCls} />
                            <button type="submit" disabled={stockLots.length === 0} className={`${btnDarkCls} col-span-2 disabled:opacity-40`}>Capitalize Landed Cost</button>
                        </form>
                        <div className="max-h-36 overflow-auto divide-y divide-slate-100 text-xs">
                            {landedCostVouchers.map((v) => (
                                <div key={v.id} className="flex justify-between py-1">
                                    <span className="font-mono font-semibold">{v.voucher_no} ({v.allocation_basis})</span>
                                    <span className="font-mono">{fmtINR(v.total_charge_minor)}</span>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {tab === 'mrp' && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <div className={`${cardCls} space-y-2.5`}>
                        <h2 className="text-sm font-bold text-slate-900">Work Centres ({workCentres.length})</h2>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/pro/erp/work-centres', { company_id: companyId, ...wcForm }, { preserveScroll: true });
                            }}
                            className="grid grid-cols-2 gap-2"
                        >
                            <input required placeholder="Code (WC-01)" value={wcForm.code} onChange={(e) => setWcForm((p) => ({ ...p, code: e.target.value }))} className={inputCls} />
                            <input required placeholder="Name" value={wcForm.name} onChange={(e) => setWcForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                            <input placeholder="Hourly Cost ₹" value={wcForm.hourly_cost} onChange={(e) => setWcForm((p) => ({ ...p, hourly_cost: e.target.value }))} className={inputCls} />
                            <button type="submit" className={btnIndigoCls}>Add Work Centre</button>
                        </form>
                        <div className="divide-y divide-slate-100 text-xs">
                            {workCentres.map((wc) => (
                                <div key={wc.id} className="flex justify-between py-1">
                                    <span className="font-semibold">{wc.code} · {wc.name}</span>
                                    <span className="font-mono text-slate-500">{fmtINR(wc.hourly_cost_minor ?? 0)}/hr</span>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className={cardCls}>
                        <h2 className="text-sm font-bold text-slate-900">Multi-Level BOM MRP Netting ({mrpRuns.length})</h2>
                        <form onSubmit={(e) => { e.preventDefault(); router.post('/pro/erp/mrp', mrpForm); }} className="mt-3 grid gap-2 sm:grid-cols-5">
                            <select value={mrpForm.item_id} onChange={(e) => setMrpForm((p) => ({ ...p, item_id: e.target.value }))} className={`${selectCls} sm:col-span-2`}>
                                {items.map((it) => <option key={it.id} value={it.id}>{it.sku} · {it.name}</option>)}
                            </select>
                            <input type="number" required placeholder="Demand Qty" value={mrpForm.qty} onChange={(e) => setMrpForm((p) => ({ ...p, qty: e.target.value }))} className={inputCls} />
                            <input type="date" required value={mrpForm.run_date} onChange={(e) => setMrpForm((p) => ({ ...p, run_date: e.target.value }))} className={inputCls} />
                            <button type="submit" className={btnDarkCls}>Run MRP</button>
                        </form>
                        <div className="mt-3 divide-y divide-slate-100 text-xs">
                            {mrpRuns.map((r) => (
                                <div key={r.id} className="flex justify-between py-1.5">
                                    <span className="font-mono font-semibold">{r.run_no}</span>
                                    <span>{r.run_date}</span>
                                    <span className="text-slate-600">Net Shortages: {Array.isArray(r.net_requirements_json) ? r.net_requirements_json.length : 0} items</span>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
