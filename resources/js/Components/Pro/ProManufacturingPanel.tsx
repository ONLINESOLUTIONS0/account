import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { fmtINR } from '../../lib/format';
import { btnAmberCls, btnDarkCls, btnEmeraldCls, btnIndigoCls, cardCls, inputCls, selectCls, todayOrFyStart } from './proUi';
import { ProSubTabs } from './ProSubTabs';

export function ProManufacturingPanel({
    companyId,
    fyStart,
    items = [],
    godowns = [],
    parties = [],
    boms = [],
    jobWorkOrders = [],
    workCentres = [],
    mrpRuns = [],
}: {
    companyId: number;
    fyStart?: string;
    items?: any[];
    godowns?: any[];
    parties?: any[];
    boms?: any[];
    jobWorkOrders?: any[];
    workCentres?: any[];
    mrpRuns?: any[];
}) {
    const defaultDate = todayOrFyStart(fyStart);
    const [tab, setTab] = useState<'boms' | 'jobwork' | 'mrp'>('boms');

    const [bomForm, setBomForm] = useState({
        finished_item_id: String(items[0]?.id ?? ''),
        component_item_id: String(items[1]?.id ?? items[0]?.id ?? ''),
        code: 'BOM-01',
        name: 'Standard Assembly BOM',
        output_qty: '1',
        component_qty: '2',
        overhead_cost: '0',
    });

    const [prodForm, setProdForm] = useState({
        bom_id: String(boms[0]?.id ?? ''),
        raw_godown_id: String(godowns[0]?.id ?? ''),
        finished_godown_id: String(godowns[0]?.id ?? ''),
        batches_multiplier: '1',
        production_date: defaultDate,
    });

    const [jwIssue, setJwIssue] = useState({
        party_id: String(parties[0]?.id ?? ''),
        godown_id: String(godowns[0]?.id ?? ''),
        finished_item_id: String(items[0]?.id ?? ''),
        expected_finished_qty: '10',
        material_item_id: String(items[1]?.id ?? items[0]?.id ?? ''),
        material_qty: '20',
        challan_no: 'JW-001',
        challan_date: defaultDate,
        labor_charge: '500',
    });

    const [jwReceive, setJwReceive] = useState<{ id: number; challan_no: string; remaining: string } | null>(null);
    const [jwReceiveForm, setJwReceiveForm] = useState({
        received_finished_qty: '10',
        receipt_date: defaultDate,
        labor_charge: '500',
    });

    const [wcForm, setWcForm] = useState({
        code: 'WC-01',
        name: 'Assembly Line A',
        hourly_cost: '250',
        daily_capacity_hours: '8',
    });

    const [mrpForm, setMrpForm] = useState({
        run_date: defaultDate,
        item_id: String(items[0]?.id ?? ''),
        qty: '25',
    });

    return (
        <div className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 text-xs">
                <div className={cardCls}>
                    <div className="text-slate-500">Bills of Material (BOMs)</div>
                    <div className="mt-1 text-xl font-extrabold text-emerald-700">{boms.length}</div>
                </div>
                <div className={cardCls}>
                    <div className="text-slate-500">Job Work Challans</div>
                    <div className="mt-1 text-xl font-extrabold text-indigo-700">{jobWorkOrders.length}</div>
                </div>
                <div className={cardCls}>
                    <div className="text-slate-500">Work Centres</div>
                    <div className="mt-1 text-xl font-extrabold text-slate-900">{workCentres.length}</div>
                </div>
                <div className={cardCls}>
                    <div className="text-slate-500">MRP Runs</div>
                    <div className="mt-1 text-xl font-extrabold text-amber-700">{mrpRuns.length}</div>
                </div>
            </div>

            <ProSubTabs
                active={tab}
                onChange={(k) => setTab(k as 'boms' | 'jobwork' | 'mrp')}
                tabs={[
                    { key: 'boms', label: 'BOMs & Production Runs', badge: boms.length },
                    { key: 'jobwork', label: 'Job Work (Subcontract)', badge: jobWorkOrders.length },
                    { key: 'mrp', label: 'Work Centres & MRP', badge: workCentres.length },
                ]}
            />

            {tab === 'boms' && (
                <div className="space-y-4">
                    <div className="grid gap-4 lg:grid-cols-2">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/manufacturing/boms', { company_id: companyId, ...bomForm }, { preserveScroll: true });
                            }}
                            className={`${cardCls} space-y-2.5`}
                        >
                            <h2 className="text-sm font-bold text-slate-900">Define Bill of Material (BOM)</h2>
                            <div className="grid grid-cols-2 gap-2">
                                <input required placeholder="BOM Code" value={bomForm.code} onChange={(e) => setBomForm((p) => ({ ...p, code: e.target.value }))} className={inputCls} />
                                <input required placeholder="BOM Name" value={bomForm.name} onChange={(e) => setBomForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                                <select value={bomForm.finished_item_id} onChange={(e) => setBomForm((p) => ({ ...p, finished_item_id: e.target.value }))} className={selectCls}>
                                    <option value="">Finished Product...</option>
                                    {items.map((it) => <option key={it.id} value={it.id}>FG: {it.sku} · {it.name}</option>)}
                                </select>
                                <input required placeholder="Output Qty" value={bomForm.output_qty} onChange={(e) => setBomForm((p) => ({ ...p, output_qty: e.target.value }))} className={inputCls} />
                                <select value={bomForm.component_item_id} onChange={(e) => setBomForm((p) => ({ ...p, component_item_id: e.target.value }))} className={selectCls}>
                                    <option value="">Raw Material...</option>
                                    {items.map((it) => <option key={it.id} value={it.id}>RM: {it.sku} · {it.name}</option>)}
                                </select>
                                <input required placeholder="Component Qty" value={bomForm.component_qty} onChange={(e) => setBomForm((p) => ({ ...p, component_qty: e.target.value }))} className={inputCls} />
                                <input placeholder="Overhead ₹" value={bomForm.overhead_cost} onChange={(e) => setBomForm((p) => ({ ...p, overhead_cost: e.target.value }))} className={inputCls} />
                                <button type="submit" disabled={items.length < 2} className={`${btnEmeraldCls} disabled:opacity-40`}>Save BOM</button>
                            </div>
                        </form>

                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                const targetBomId = Number(prodForm.bom_id || boms[0]?.id);
                                if (!targetBomId) return;
                                router.post(`/manufacturing/boms/${targetBomId}/produce`, {
                                    company_id: companyId,
                                    raw_godown_id: Number(prodForm.raw_godown_id || godowns[0]?.id),
                                    finished_godown_id: Number(prodForm.finished_godown_id || godowns[0]?.id),
                                    batches_multiplier: prodForm.batches_multiplier,
                                    production_date: prodForm.production_date,
                                }, { preserveScroll: true });
                            }}
                            className={`${cardCls} space-y-2.5`}
                        >
                            <h2 className="text-sm font-bold text-slate-900">Execute Production Batch Run</h2>
                            <div className="grid grid-cols-2 gap-2">
                                <select value={prodForm.bom_id || String(boms[0]?.id ?? '')} onChange={(e) => setProdForm((p) => ({ ...p, bom_id: e.target.value }))} className={`${selectCls} col-span-2`}>
                                    {boms.length === 0 && <option value="">Create a BOM first</option>}
                                    {boms.map((b) => <option key={b.id} value={b.id}>{b.code} · {b.name}</option>)}
                                </select>
                                <select value={prodForm.raw_godown_id} onChange={(e) => setProdForm((p) => ({ ...p, raw_godown_id: e.target.value }))} className={selectCls}>
                                    {godowns.map((g) => <option key={g.id} value={g.id}>RM From: {g.name}</option>)}
                                </select>
                                <select value={prodForm.finished_godown_id} onChange={(e) => setProdForm((p) => ({ ...p, finished_godown_id: e.target.value }))} className={selectCls}>
                                    {godowns.map((g) => <option key={g.id} value={g.id}>FG To: {g.name}</option>)}
                                </select>
                                <input required placeholder="Batches Multiplier" value={prodForm.batches_multiplier} onChange={(e) => setProdForm((p) => ({ ...p, batches_multiplier: e.target.value }))} className={inputCls} />
                                <input type="date" required value={prodForm.production_date} onChange={(e) => setProdForm((p) => ({ ...p, production_date: e.target.value }))} className={inputCls} />
                            </div>
                            <button type="submit" disabled={boms.length === 0 || godowns.length === 0} className={`${btnDarkCls} w-full disabled:opacity-40`}>Post Production & Stock Consumption</button>
                        </form>
                    </div>

                    <div className={cardCls}>
                        <h3 className="mb-2 text-sm font-bold text-slate-900">Active BOMs ({boms.length})</h3>
                        <div className="divide-y divide-slate-100 text-xs">
                            {boms.length === 0 && <p className="py-4 text-center text-slate-500">No BOMs defined yet.</p>}
                            {boms.map((b) => (
                                <div key={b.id} className="flex justify-between py-2">
                                    <span><strong className="font-mono">{b.code}</strong> · {b.name} → {b.finished_item?.name ?? `Item #${b.finished_item_id}`}</span>
                                    <span className="font-mono text-slate-600">Out: {Number(b.output_qty)} · Components: {b.components?.length ?? 0}</span>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {tab === 'jobwork' && (
                <div className="space-y-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/manufacturing/job-work/issue', { company_id: companyId, ...jwIssue }, { preserveScroll: true });
                        }}
                        className={`${cardCls} space-y-2.5`}
                    >
                        <h2 className="text-sm font-bold text-slate-900">Issue Raw Material for Job Work (Sec 143 GST Challan)</h2>
                        <div className="grid gap-2 sm:grid-cols-3">
                            <select value={jwIssue.party_id} onChange={(e) => setJwIssue((p) => ({ ...p, party_id: e.target.value }))} className={selectCls}>
                                {parties.map((pt) => <option key={pt.id} value={pt.id}>Job Worker: {pt.name}</option>)}
                            </select>
                            <select value={jwIssue.godown_id} onChange={(e) => setJwIssue((p) => ({ ...p, godown_id: e.target.value }))} className={selectCls}>
                                {godowns.map((g) => <option key={g.id} value={g.id}>Godown: {g.name}</option>)}
                            </select>
                            <input required placeholder="Challan No" value={jwIssue.challan_no} onChange={(e) => setJwIssue((p) => ({ ...p, challan_no: e.target.value }))} className={inputCls} />
                            <select value={jwIssue.material_item_id} onChange={(e) => setJwIssue((p) => ({ ...p, material_item_id: e.target.value }))} className={selectCls}>
                                {items.map((it) => <option key={it.id} value={it.id}>Issue RM: {it.sku} · {it.name}</option>)}
                            </select>
                            <input required placeholder="RM Issue Qty" value={jwIssue.material_qty} onChange={(e) => setJwIssue((p) => ({ ...p, material_qty: e.target.value }))} className={inputCls} />
                            <input type="date" required value={jwIssue.challan_date} onChange={(e) => setJwIssue((p) => ({ ...p, challan_date: e.target.value }))} className={inputCls} />
                            <select value={jwIssue.finished_item_id} onChange={(e) => setJwIssue((p) => ({ ...p, finished_item_id: e.target.value }))} className={selectCls}>
                                {items.map((it) => <option key={it.id} value={it.id}>Expected FG: {it.sku} · {it.name}</option>)}
                            </select>
                            <input required placeholder="Expected FG Qty" value={jwIssue.expected_finished_qty} onChange={(e) => setJwIssue((p) => ({ ...p, expected_finished_qty: e.target.value }))} className={inputCls} />
                            <button type="submit" disabled={parties.length === 0 || godowns.length === 0 || items.length === 0} className={`${btnAmberCls} disabled:opacity-40`}>Issue Job Work</button>
                        </div>
                    </form>

                    <div className={cardCls}>
                        <h3 className="mb-2 text-sm font-bold text-slate-900">Job Work Orders ({jobWorkOrders.length})</h3>
                        <div className="divide-y divide-slate-100 text-xs">
                            {jobWorkOrders.length === 0 && <p className="py-4 text-center text-slate-500">No job work orders yet.</p>}
                            {jobWorkOrders.map((jw) => (
                                <div key={jw.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                    <div>
                                        <span className="font-mono font-bold">{jw.challan_no}</span> · Date: {jw.challan_date} · Status: <strong>{jw.status}</strong>
                                        <div className="text-slate-500">Expected FG: {Number(jw.expected_finished_qty)} · Received: {Number(jw.received_finished_qty ?? 0)}</div>
                                    </div>
                                    {jw.status !== 'CLOSED' && (
                                        <button
                                            type="button"
                                            onClick={() => {
                                                const rem = Math.max(0, Number(jw.expected_finished_qty) - Number(jw.received_finished_qty ?? 0));
                                                setJwReceive({ id: jw.id, challan_no: jw.challan_no, remaining: String(rem || jw.expected_finished_qty) });
                                                setJwReceiveForm((p) => ({ ...p, received_finished_qty: String(rem || jw.expected_finished_qty) }));
                                            }}
                                            className="rounded bg-emerald-100 px-2.5 py-1 font-bold text-emerald-800 cursor-pointer"
                                        >
                                            Receive FG
                                        </button>
                                    )}
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {tab === 'mrp' && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <div className={`${cardCls} space-y-3`}>
                        <h2 className="text-sm font-bold text-slate-900">Manufacturing Work Centres ({workCentres.length})</h2>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/pro/erp/work-centres', { company_id: companyId, ...wcForm }, { preserveScroll: true });
                            }}
                            className="grid grid-cols-2 gap-2"
                        >
                            <input required placeholder="Code (WC-01)" value={wcForm.code} onChange={(e) => setWcForm((p) => ({ ...p, code: e.target.value }))} className={inputCls} />
                            <input required placeholder="Work Centre Name" value={wcForm.name} onChange={(e) => setWcForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                            <input placeholder="Hourly Cost ₹" value={wcForm.hourly_cost} onChange={(e) => setWcForm((p) => ({ ...p, hourly_cost: e.target.value }))} className={inputCls} />
                            <input placeholder="Daily Hours" value={wcForm.daily_capacity_hours} onChange={(e) => setWcForm((p) => ({ ...p, daily_capacity_hours: e.target.value }))} className={inputCls} />
                            <button type="submit" className={`${btnIndigoCls} col-span-2`}>+ Add Work Centre</button>
                        </form>
                        <div className="divide-y divide-slate-100 text-xs">
                            {workCentres.map((wc) => (
                                <div key={wc.id} className="flex justify-between py-1.5">
                                    <span className="font-semibold">{wc.code} · {wc.name}</span>
                                    <span className="font-mono text-slate-500">{fmtINR(wc.hourly_cost_minor ?? 0)}/hr ({wc.daily_capacity_hours ?? 8}h/d)</span>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className={`${cardCls} space-y-3`}>
                        <h2 className="text-sm font-bold text-slate-900">MRP Demand Netting ({mrpRuns.length})</h2>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/pro/erp/mrp', mrpForm, { preserveScroll: true });
                            }}
                            className="grid grid-cols-3 gap-2"
                        >
                            <select value={mrpForm.item_id} onChange={(e) => setMrpForm((p) => ({ ...p, item_id: e.target.value }))} className={`${selectCls} col-span-2`}>
                                {items.map((it) => <option key={it.id} value={it.id}>{it.sku} · {it.name}</option>)}
                            </select>
                            <input type="number" required placeholder="Demand" value={mrpForm.qty} onChange={(e) => setMrpForm((p) => ({ ...p, qty: e.target.value }))} className={inputCls} />
                            <button type="submit" disabled={items.length === 0} className={`${btnDarkCls} col-span-3`}>Run MRP</button>
                        </form>
                        <div className="divide-y divide-slate-100 text-xs">
                            {mrpRuns.map((r) => (
                                <div key={r.id} className="flex justify-between py-1.5">
                                    <span className="font-mono font-bold">{r.run_no}</span>
                                    <span>{r.run_date} · Shortages: {Array.isArray(r.net_requirements_json) ? r.net_requirements_json.length : 0}</span>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {jwReceive && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(`/manufacturing/job-work/${jwReceive.id}/receive`, { company_id: companyId, ...jwReceiveForm }, {
                                preserveScroll: true,
                                onSuccess: () => setJwReceive(null),
                            });
                        }}
                        className="w-full max-w-sm rounded-2xl bg-white p-5 space-y-3"
                    >
                        <h3 className="text-sm font-bold">Receive Finished Goods · {jwReceive.challan_no}</h3>
                        <input required placeholder="Received Qty" value={jwReceiveForm.received_finished_qty} onChange={(e) => setJwReceiveForm((p) => ({ ...p, received_finished_qty: e.target.value }))} className={inputCls} />
                        <input type="date" required value={jwReceiveForm.receipt_date} onChange={(e) => setJwReceiveForm((p) => ({ ...p, receipt_date: e.target.value }))} className={inputCls} />
                        <input placeholder="Labor Charge ₹" value={jwReceiveForm.labor_charge} onChange={(e) => setJwReceiveForm((p) => ({ ...p, labor_charge: e.target.value }))} className={inputCls} />
                        <div className="flex justify-end gap-2">
                            <button type="button" onClick={() => setJwReceive(null)} className="rounded bg-slate-100 px-3 py-1.5 text-xs cursor-pointer">Cancel</button>
                            <button type="submit" className={btnEmeraldCls}>Post Receipt</button>
                        </div>
                    </form>
                </div>
            )}
        </div>
    );
}
