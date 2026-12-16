import React, { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { Play, Plus } from 'lucide-react';
import { fmtINR } from '../../lib/format';
import { ErpBadge, ErpCollapsibleForm, ErpEmptyRow, ErpField, ErpSectionToolbar } from './ErpUi';
import { btnAmberCls, btnDarkCls, btnEmeraldCls, btnIndigoCls, btnOutlineCls, cardCls, inputCls, selectCls, todayOrFyStart } from './proUi';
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
    const [bomSearch, setBomSearch] = useState('');
    const [activeDrawer, setActiveDrawer] = useState<'none' | 'bom' | 'produce'>('none');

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

    const filteredBoms = useMemo(() => {
        const q = bomSearch.trim().toLowerCase();
        if (!q) return boms;
        return boms.filter((b) => `${b.code} ${b.name} ${b.finished_item?.name ?? ''}`.toLowerCase().includes(q));
    }, [boms, bomSearch]);

    return (
        <div className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 text-xs">
                <div className={cardCls}>
                    <div className="font-medium text-slate-500">Bills of Material (BOMs)</div>
                    <div className="mt-1 text-xl font-extrabold text-emerald-700">{boms.length}</div>
                </div>
                <div className={cardCls}>
                    <div className="font-medium text-slate-500">Job Work Challans</div>
                    <div className="mt-1 text-xl font-extrabold text-indigo-700">{jobWorkOrders.length}</div>
                </div>
                <div className={cardCls}>
                    <div className="font-medium text-slate-500">Work Centres</div>
                    <div className="mt-1 text-xl font-extrabold text-slate-900">{workCentres.length}</div>
                </div>
                <div className={cardCls}>
                    <div className="font-medium text-slate-500">MRP Runs</div>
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
                    <ErpSectionToolbar
                        title="Bills of Material & Production"
                        subtitle="Define product recipes and execute stock-consuming production runs"
                        count={filteredBoms.length}
                        search={bomSearch}
                        onSearchChange={setBomSearch}
                        searchPlaceholder="Search BOM code, product..."
                        actions={
                            <>
                                <button
                                    type="button"
                                    onClick={() => setActiveDrawer((d) => (d === 'bom' ? 'none' : 'bom'))}
                                    className={activeDrawer === 'bom' ? btnOutlineCls : btnEmeraldCls}
                                >
                                    <Plus className="h-3.5 w-3.5" /> {activeDrawer === 'bom' ? 'Hide BOM Form' : 'New BOM'}
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setActiveDrawer((d) => (d === 'produce' ? 'none' : 'produce'))}
                                    className={activeDrawer === 'produce' ? btnOutlineCls : btnDarkCls}
                                >
                                    <Play className="h-3.5 w-3.5" /> {activeDrawer === 'produce' ? 'Hide Run Form' : 'Execute Batch'}
                                </button>
                            </>
                        }
                    />

                    {activeDrawer === 'bom' && (
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/manufacturing/boms', { company_id: companyId, ...bomForm }, {
                                    preserveScroll: true,
                                    onSuccess: () => setActiveDrawer('none'),
                                });
                            }}
                            className={`${cardCls} space-y-4`}
                        >
                            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
                                <div>
                                    <h3 className="text-sm font-bold text-slate-900">Define Bill of Material (BOM)</h3>
                                    <p className="text-xs text-slate-500">Map finished goods output to required raw material quantity</p>
                                </div>
                            </div>
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <ErpField label="BOM Code" required>
                                    <input required placeholder="e.g. BOM-01" value={bomForm.code} onChange={(e) => setBomForm((p) => ({ ...p, code: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="BOM Name" required>
                                    <input required placeholder="e.g. Standard Assembly" value={bomForm.name} onChange={(e) => setBomForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Finished Product (FG)" required>
                                    <select value={bomForm.finished_item_id} onChange={(e) => setBomForm((p) => ({ ...p, finished_item_id: e.target.value }))} className={selectCls}>
                                        <option value="">Select finished item...</option>
                                        {items.map((it) => <option key={it.id} value={it.id}>{it.sku} · {it.name}</option>)}
                                    </select>
                                </ErpField>
                                <ErpField label="Output Qty" required>
                                    <input type="number" step="0.01" required placeholder="1" value={bomForm.output_qty} onChange={(e) => setBomForm((p) => ({ ...p, output_qty: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Raw Material (Component)" required>
                                    <select value={bomForm.component_item_id} onChange={(e) => setBomForm((p) => ({ ...p, component_item_id: e.target.value }))} className={selectCls}>
                                        <option value="">Select raw material...</option>
                                        {items.map((it) => <option key={it.id} value={it.id}>{it.sku} · {it.name}</option>)}
                                    </select>
                                </ErpField>
                                <ErpField label="Component Qty Needed" required>
                                    <input type="number" step="0.01" required placeholder="2" value={bomForm.component_qty} onChange={(e) => setBomForm((p) => ({ ...p, component_qty: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Overhead Cost (₹)">
                                    <input type="number" step="0.01" placeholder="0" value={bomForm.overhead_cost} onChange={(e) => setBomForm((p) => ({ ...p, overhead_cost: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <div className="flex items-end">
                                    <button type="submit" disabled={items.length < 2} className={`${btnEmeraldCls} w-full`}>
                                        Save BOM Recipe
                                    </button>
                                </div>
                            </div>
                            {items.length < 2 && (
                                <p className="text-[11px] text-amber-700">Add at least 2 inventory items (Finished Goods + Raw Material) before saving a BOM.</p>
                            )}
                        </form>
                    )}

                    {activeDrawer === 'produce' && (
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
                                }, { preserveScroll: true, onSuccess: () => setActiveDrawer('none') });
                            }}
                            className={`${cardCls} space-y-4`}
                        >
                            <div className="border-b border-slate-100 pb-3">
                                <h3 className="text-sm font-bold text-slate-900">Execute Production Batch Run</h3>
                                <p className="text-xs text-slate-500">Consumes raw material stock and posts finished goods inward valuation</p>
                            </div>
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                                <ErpField label="Select BOM" required className="lg:col-span-2">
                                    <select value={prodForm.bom_id || String(boms[0]?.id ?? '')} onChange={(e) => setProdForm((p) => ({ ...p, bom_id: e.target.value }))} className={selectCls}>
                                        {boms.length === 0 && <option value="">Create a BOM first</option>}
                                        {boms.map((b) => <option key={b.id} value={b.id}>{b.code} · {b.name}</option>)}
                                    </select>
                                </ErpField>
                                <ErpField label="Raw Material Godown" required>
                                    <select value={prodForm.raw_godown_id} onChange={(e) => setProdForm((p) => ({ ...p, raw_godown_id: e.target.value }))} className={selectCls}>
                                        {godowns.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                                    </select>
                                </ErpField>
                                <ErpField label="Finished Goods Godown" required>
                                    <select value={prodForm.finished_godown_id} onChange={(e) => setProdForm((p) => ({ ...p, finished_godown_id: e.target.value }))} className={selectCls}>
                                        {godowns.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                                    </select>
                                </ErpField>
                                <ErpField label="Batches Multiplier" required>
                                    <input type="number" step="0.01" required placeholder="1" value={prodForm.batches_multiplier} onChange={(e) => setProdForm((p) => ({ ...p, batches_multiplier: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Production Date" required>
                                    <input type="date" required value={prodForm.production_date} onChange={(e) => setProdForm((p) => ({ ...p, production_date: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <div className="flex items-end lg:col-span-4">
                                    <button type="submit" disabled={boms.length === 0 || godowns.length === 0} className={btnDarkCls}>
                                        Post Production &amp; Stock Consumption
                                    </button>
                                </div>
                            </div>
                        </form>
                    )}

                    <div className={cardCls}>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead className="border-b border-slate-200 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                    <tr>
                                        <th className="py-2 pr-3">BOM Code</th>
                                        <th className="py-2 pr-3">Name</th>
                                        <th className="py-2 pr-3">Finished Product</th>
                                        <th className="py-2 pr-3 text-right">Output Qty</th>
                                        <th className="py-2 text-right">Components</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {filteredBoms.map((b) => (
                                        <tr key={b.id} className="hover:bg-slate-50/70">
                                            <td className="py-2.5 pr-3 font-mono font-bold text-slate-900">{b.code}</td>
                                            <td className="py-2.5 pr-3 font-medium text-slate-800">{b.name}</td>
                                            <td className="py-2.5 pr-3 text-slate-600">{b.finished_item?.name ?? `Item #${b.finished_item_id}`}</td>
                                            <td className="py-2.5 pr-3 text-right font-mono">{Number(b.output_qty)}</td>
                                            <td className="py-2.5 text-right"><ErpBadge tone="indigo">{b.components?.length ?? 0} RM</ErpBadge></td>
                                        </tr>
                                    ))}
                                    {filteredBoms.length === 0 && (
                                        <ErpEmptyRow colSpan={5} message="No BOMs defined yet. Click 'New BOM' above to create one." />
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {tab === 'jobwork' && (
                <div className="space-y-4">
                    <ErpCollapsibleForm
                        title="Issue Raw Material for Job Work"
                        subtitle="Generate GST Section 143 subcontracting challan"
                        buttonLabel="Issue Job Work Challan"
                        badge="Sec 143 GST"
                    >
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/manufacturing/job-work/issue', { company_id: companyId, ...jwIssue }, { preserveScroll: true });
                            }}
                            className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                        >
                            <ErpField label="Job Worker Party" required>
                                <select value={jwIssue.party_id} onChange={(e) => setJwIssue((p) => ({ ...p, party_id: e.target.value }))} className={selectCls}>
                                    {parties.map((pt) => <option key={pt.id} value={pt.id}>{pt.name}</option>)}
                                </select>
                            </ErpField>
                            <ErpField label="Source Godown" required>
                                <select value={jwIssue.godown_id} onChange={(e) => setJwIssue((p) => ({ ...p, godown_id: e.target.value }))} className={selectCls}>
                                    {godowns.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                                </select>
                            </ErpField>
                            <ErpField label="Challan No" required>
                                <input required placeholder="JW-001" value={jwIssue.challan_no} onChange={(e) => setJwIssue((p) => ({ ...p, challan_no: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Challan Date" required>
                                <input type="date" required value={jwIssue.challan_date} onChange={(e) => setJwIssue((p) => ({ ...p, challan_date: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Issued Raw Material" required>
                                <select value={jwIssue.material_item_id} onChange={(e) => setJwIssue((p) => ({ ...p, material_item_id: e.target.value }))} className={selectCls}>
                                    {items.map((it) => <option key={it.id} value={it.id}>{it.sku} · {it.name}</option>)}
                                </select>
                            </ErpField>
                            <ErpField label="Issued RM Qty" required>
                                <input type="number" step="0.01" required value={jwIssue.material_qty} onChange={(e) => setJwIssue((p) => ({ ...p, material_qty: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Expected Finished Item" required>
                                <select value={jwIssue.finished_item_id} onChange={(e) => setJwIssue((p) => ({ ...p, finished_item_id: e.target.value }))} className={selectCls}>
                                    {items.map((it) => <option key={it.id} value={it.id}>{it.sku} · {it.name}</option>)}
                                </select>
                            </ErpField>
                            <ErpField label="Expected FG Qty" required>
                                <input type="number" step="0.01" required value={jwIssue.expected_finished_qty} onChange={(e) => setJwIssue((p) => ({ ...p, expected_finished_qty: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <div className="sm:col-span-2 lg:col-span-4 flex justify-end">
                                <button type="submit" disabled={parties.length === 0 || godowns.length === 0 || items.length === 0} className={btnAmberCls}>
                                    Issue Job Work Challan
                                </button>
                            </div>
                        </form>
                    </ErpCollapsibleForm>

                    <div className={cardCls}>
                        <h3 className="mb-3 text-sm font-bold text-slate-900">Job Work Orders ({jobWorkOrders.length})</h3>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead className="border-b border-slate-200 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                    <tr>
                                        <th className="py-2 pr-3">Challan #</th>
                                        <th className="py-2 pr-3">Date</th>
                                        <th className="py-2 pr-3">Status</th>
                                        <th className="py-2 pr-3 text-right">Expected FG</th>
                                        <th className="py-2 pr-3 text-right">Received FG</th>
                                        <th className="py-2 text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {jobWorkOrders.map((jw) => (
                                        <tr key={jw.id} className="hover:bg-slate-50/70">
                                            <td className="py-2.5 pr-3 font-mono font-bold text-slate-900">{jw.challan_no}</td>
                                            <td className="py-2.5 pr-3 text-slate-600">{jw.challan_date}</td>
                                            <td className="py-2.5 pr-3">
                                                <ErpBadge tone={jw.status === 'CLOSED' ? 'emerald' : 'amber'}>{jw.status}</ErpBadge>
                                            </td>
                                            <td className="py-2.5 pr-3 text-right font-mono">{Number(jw.expected_finished_qty)}</td>
                                            <td className="py-2.5 pr-3 text-right font-mono">{Number(jw.received_finished_qty ?? 0)}</td>
                                            <td className="py-2.5 text-right">
                                                {jw.status !== 'CLOSED' && (
                                                    <button
                                                        type="button"
                                                        onClick={() => {
                                                            const rem = Math.max(0, Number(jw.expected_finished_qty) - Number(jw.received_finished_qty ?? 0));
                                                            setJwReceive({ id: jw.id, challan_no: jw.challan_no, remaining: String(rem || jw.expected_finished_qty) });
                                                            setJwReceiveForm((p) => ({ ...p, received_finished_qty: String(rem || jw.expected_finished_qty) }));
                                                        }}
                                                        className="rounded-md bg-emerald-100 px-2.5 py-1 text-[11px] font-bold text-emerald-800 hover:bg-emerald-200 cursor-pointer"
                                                    >
                                                        Receive FG
                                                    </button>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                    {jobWorkOrders.length === 0 && (
                                        <ErpEmptyRow colSpan={6} message="No job work orders issued yet." />
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {tab === 'mrp' && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <div className={`${cardCls} space-y-4`}>
                        <div className="border-b border-slate-100 pb-2.5">
                            <h2 className="text-sm font-bold text-slate-900">Manufacturing Work Centres ({workCentres.length})</h2>
                            <p className="text-xs text-slate-500">Track hourly machine/line routing rates & capacity</p>
                        </div>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/pro/erp/work-centres', { company_id: companyId, ...wcForm }, { preserveScroll: true });
                            }}
                            className="grid grid-cols-2 gap-3"
                        >
                            <ErpField label="Work Centre Code" required>
                                <input required placeholder="WC-01" value={wcForm.code} onChange={(e) => setWcForm((p) => ({ ...p, code: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Work Centre Name" required>
                                <input required placeholder="Assembly Line A" value={wcForm.name} onChange={(e) => setWcForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Hourly Rate (₹)">
                                <input type="number" step="0.01" value={wcForm.hourly_cost} onChange={(e) => setWcForm((p) => ({ ...p, hourly_cost: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Daily Capacity (Hrs)">
                                <input type="number" step="0.5" value={wcForm.daily_capacity_hours} onChange={(e) => setWcForm((p) => ({ ...p, daily_capacity_hours: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <button type="submit" className={`${btnIndigoCls} col-span-2`}>+ Add Work Centre</button>
                        </form>
                        <div className="divide-y divide-slate-100 text-xs">
                            {workCentres.map((wc) => (
                                <div key={wc.id} className="flex justify-between py-2">
                                    <span className="font-semibold text-slate-800"><span className="font-mono">{wc.code}</span> · {wc.name}</span>
                                    <span className="font-mono text-slate-500">{fmtINR(wc.hourly_cost_minor ?? 0)}/hr ({wc.daily_capacity_hours ?? 8}h/d)</span>
                                </div>
                            ))}
                            {workCentres.length === 0 && <div className="py-4 text-center text-slate-400">No work centres configured yet.</div>}
                        </div>
                    </div>

                    <div className={`${cardCls} space-y-4`}>
                        <div className="border-b border-slate-100 pb-2.5">
                            <h2 className="text-sm font-bold text-slate-900">MRP Demand Netting ({mrpRuns.length})</h2>
                            <p className="text-xs text-slate-500">Calculate component shortages against current stock</p>
                        </div>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/pro/erp/mrp', mrpForm, { preserveScroll: true });
                            }}
                            className="grid grid-cols-3 gap-3"
                        >
                            <ErpField label="Target Product" required className="col-span-2">
                                <select value={mrpForm.item_id} onChange={(e) => setMrpForm((p) => ({ ...p, item_id: e.target.value }))} className={selectCls}>
                                    {items.map((it) => <option key={it.id} value={it.id}>{it.sku} · {it.name}</option>)}
                                </select>
                            </ErpField>
                            <ErpField label="Demand Qty" required>
                                <input type="number" required value={mrpForm.qty} onChange={(e) => setMrpForm((p) => ({ ...p, qty: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <button type="submit" disabled={items.length === 0} className={`${btnDarkCls} col-span-3`}>Run MRP Shortage Check</button>
                        </form>
                        <div className="divide-y divide-slate-100 text-xs">
                            {mrpRuns.map((r) => (
                                <div key={r.id} className="flex justify-between py-2">
                                    <span className="font-mono font-bold text-slate-900">{r.run_no}</span>
                                    <span className="text-slate-600">
                                        {r.run_date} · Shortages: <strong>{Array.isArray(r.net_requirements_json) ? r.net_requirements_json.length : 0}</strong>
                                    </span>
                                </div>
                            ))}
                            {mrpRuns.length === 0 && <div className="py-4 text-center text-slate-400">No MRP runs executed yet.</div>}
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
                        className="w-full max-w-sm rounded-2xl bg-white p-5 space-y-3 shadow-2xl"
                    >
                        <h3 className="text-sm font-bold text-slate-900">Receive Finished Goods · {jwReceive.challan_no}</h3>
                        <ErpField label="Received Qty" required>
                            <input type="number" step="0.01" required value={jwReceiveForm.received_finished_qty} onChange={(e) => setJwReceiveForm((p) => ({ ...p, received_finished_qty: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <ErpField label="Receipt Date" required>
                            <input type="date" required value={jwReceiveForm.receipt_date} onChange={(e) => setJwReceiveForm((p) => ({ ...p, receipt_date: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <ErpField label="Labor Charge (₹)">
                            <input type="number" step="0.01" value={jwReceiveForm.labor_charge} onChange={(e) => setJwReceiveForm((p) => ({ ...p, labor_charge: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <div className="flex justify-end gap-2 pt-1">
                            <button type="button" onClick={() => setJwReceive(null)} className={btnOutlineCls}>Cancel</button>
                            <button type="submit" className={btnEmeraldCls}>Post Receipt</button>
                        </div>
                    </form>
                </div>
            )}
        </div>
    );
}
