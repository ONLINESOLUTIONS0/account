import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { fmtINR } from '../../lib/format';

export function DistributionPanel({
    godowns,
    items,
    warehouseBins,
    tradeSchemes,
    salesRoutes,
}: {
    godowns: any[];
    items: any[];
    warehouseBins: any[];
    tradeSchemes: any[];
    salesRoutes: any[];
}) {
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
    const [routeForm, setRouteForm] = useState({
        route_code: 'RT-MON',
        name: 'Central Market Beat',
        salesman_name: 'Vikram Singh',
        beat_day: 'MONDAY',
    });

    return (
        <div className="space-y-4">
            <div className="grid gap-4 lg:grid-cols-3">
                {/* Warehouse Rack / Bin */}
                <div className="rounded-2xl border border-slate-200 bg-white p-5">
                    <h2 className="text-sm font-bold text-slate-900">Warehouse Rack & Bin (FEFO) · {warehouseBins.length}</h2>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/pro/distribution/bins', binForm);
                        }}
                        className="mt-3 grid grid-cols-2 gap-2"
                    >
                        <select
                            value={binForm.godown_id}
                            onChange={(e) => setBinForm((p) => ({ ...p, godown_id: e.target.value }))}
                            className="col-span-2 rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                        >
                            {godowns.map((g) => (
                                <option key={g.id} value={g.id}>
                                    {g.name} ({g.code})
                                </option>
                            ))}
                        </select>
                        <input
                            required
                            placeholder="Rack (R1)"
                            value={binForm.rack_code}
                            onChange={(e) => setBinForm((p) => ({ ...p, rack_code: e.target.value }))}
                            className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                        />
                        <input
                            required
                            placeholder="Bin (B1)"
                            value={binForm.bin_code}
                            onChange={(e) => setBinForm((p) => ({ ...p, bin_code: e.target.value }))}
                            className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                        />
                        <button type="submit" className="col-span-2 rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-bold text-white cursor-pointer">
                            Add Rack / Bin
                        </button>
                    </form>
                    <div className="mt-3 max-h-36 overflow-auto divide-y divide-slate-100 text-xs">
                        {warehouseBins.map((b) => (
                            <div key={b.id} className="flex justify-between py-1">
                                <span className="font-mono font-semibold">
                                    {b.rack_code}-{b.bin_code}
                                </span>
                                <span className="text-slate-500">Cap: {b.capacity_qty}</span>
                            </div>
                        ))}
                    </div>
                </div>

                {/* Buy-X-Get-Y & Slab Trade Schemes */}
                <div className="rounded-2xl border border-slate-200 bg-white p-5">
                    <h2 className="text-sm font-bold text-slate-900">Trade Schemes (BXGY / Slab) · {tradeSchemes.length}</h2>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/pro/distribution/schemes', schemeForm);
                        }}
                        className="mt-3 grid grid-cols-2 gap-2"
                    >
                        <input
                            required
                            placeholder="Code"
                            value={schemeForm.code}
                            onChange={(e) => setSchemeForm((p) => ({ ...p, code: e.target.value }))}
                            className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                        />
                        <select
                            value={schemeForm.scheme_type}
                            onChange={(e) => setSchemeForm((p) => ({ ...p, scheme_type: e.target.value }))}
                            className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                        >
                            <option value="BUY_X_GET_Y">Buy X Get Y</option>
                            <option value="SLAB_DISCOUNT">Slab Discount %</option>
                        </select>
                        <input
                            required
                            placeholder="Scheme Name"
                            value={schemeForm.name}
                            onChange={(e) => setSchemeForm((p) => ({ ...p, name: e.target.value }))}
                            className="col-span-2 rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                        />
                        <input
                            type="number"
                            required
                            placeholder="Min Qty"
                            value={schemeForm.min_qty}
                            onChange={(e) => setSchemeForm((p) => ({ ...p, min_qty: e.target.value }))}
                            className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                        />
                        <input
                            type="number"
                            placeholder="Free Qty"
                            value={schemeForm.free_qty}
                            onChange={(e) => setSchemeForm((p) => ({ ...p, free_qty: e.target.value }))}
                            className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                        />
                        <button type="submit" className="col-span-2 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white cursor-pointer">
                            Create Trade Scheme
                        </button>
                    </form>
                    <div className="mt-3 max-h-36 overflow-auto divide-y divide-slate-100 text-xs">
                        {tradeSchemes.map((s) => (
                            <div key={s.id} className="flex justify-between py-1">
                                <span className="font-semibold">
                                    {s.code} · {s.name}
                                </span>
                                <span className="text-slate-500">{s.scheme_type}</span>
                            </div>
                        ))}
                    </div>
                </div>

                {/* Salesman Beat Routes */}
                <div className="rounded-2xl border border-slate-200 bg-white p-5">
                    <h2 className="text-sm font-bold text-slate-900">Salesman Beat Routes · {salesRoutes.length}</h2>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/pro/distribution/routes', routeForm);
                        }}
                        className="mt-3 grid grid-cols-2 gap-2"
                    >
                        <input
                            required
                            placeholder="Route Code"
                            value={routeForm.route_code}
                            onChange={(e) => setRouteForm((p) => ({ ...p, route_code: e.target.value }))}
                            className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                        />
                        <input
                            required
                            placeholder="Beat Day"
                            value={routeForm.beat_day}
                            onChange={(e) => setRouteForm((p) => ({ ...p, beat_day: e.target.value }))}
                            className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                        />
                        <input
                            required
                            placeholder="Route Name"
                            value={routeForm.name}
                            onChange={(e) => setRouteForm((p) => ({ ...p, name: e.target.value }))}
                            className="col-span-2 rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                        />
                        <input
                            required
                            placeholder="Salesman"
                            value={routeForm.salesman_name}
                            onChange={(e) => setRouteForm((p) => ({ ...p, salesman_name: e.target.value }))}
                            className="col-span-2 rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                        />
                        <button type="submit" className="col-span-2 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-bold text-white cursor-pointer">
                            Save Beat Route
                        </button>
                    </form>
                    <div className="mt-3 max-h-36 overflow-auto divide-y divide-slate-100 text-xs">
                        {salesRoutes.map((r) => (
                            <div key={r.id} className="flex justify-between py-1">
                                <span className="font-semibold">
                                    {r.route_code} · {r.route_name}
                                </span>
                                <span className="text-slate-500">
                                    {r.salesman_name} ({r.beat_day})
                                </span>
                            </div>
                        ))}
                    </div>
                </div>
            </div>
        </div>
    );
}

export function IntelligencePanel({
    aiOcrDocuments,
    aiAnomalyAlerts,
    cashForecast,
    imsActions,
    aaConsents,
    outboundMessages,
}: {
    aiOcrDocuments: any[];
    aiAnomalyAlerts: any[];
    cashForecast: any;
    imsActions: any[];
    aaConsents: any[];
    outboundMessages: any[];
}) {
    const weeks = cashForecast?.weeks ?? [];

    return (
        <div className="space-y-4">
            <div className="grid gap-4 lg:grid-cols-2">
                {/* Continuous-Close Anomaly Scanner */}
                <div className="rounded-2xl border border-slate-200 bg-white p-5">
                    <div className="flex items-center justify-between">
                        <h2 className="text-sm font-bold text-slate-900">
                            Continuous-Close Anomaly Alerts ({aiAnomalyAlerts.length})
                        </h2>
                        <button
                            type="button"
                            onClick={() => router.post('/pro/intelligence/scan-anomalies', {})}
                            className="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-bold text-white cursor-pointer"
                        >
                            Run Anomaly Scan
                        </button>
                    </div>
                    <div className="mt-3 max-h-56 overflow-auto divide-y divide-slate-100 text-xs">
                        {aiAnomalyAlerts.length === 0 && (
                            <p className="py-4 text-center text-slate-500">No active exceptions detected.</p>
                        )}
                        {aiAnomalyAlerts.map((a) => (
                            <div key={a.id} className="py-2">
                                <div className="flex items-center justify-between">
                                    <span className="font-semibold text-slate-900">{a.title}</span>
                                    <span className="rounded bg-rose-50 px-1.5 py-0.5 text-[10px] font-bold text-rose-700">
                                        {a.severity} · {a.category}
                                    </span>
                                </div>
                                <p className="mt-0.5 text-slate-600">{a.explanation}</p>
                            </div>
                        ))}
                    </div>
                </div>

                {/* GSTN IMS Inbox */}
                <div className="rounded-2xl border border-slate-200 bg-white p-5">
                    <h2 className="text-sm font-bold text-slate-900">
                        GSTN IMS Inbox & 14th Cutoff Shield ({imsActions.length})
                    </h2>
                    <div className="mt-3 max-h-56 overflow-auto divide-y divide-slate-100 text-xs">
                        {imsActions.length === 0 && (
                            <p className="py-4 text-center text-slate-500">No supplier IMS items synced yet.</p>
                        )}
                        {imsActions.map((ims) => (
                            <div key={ims.id} className="flex items-center justify-between gap-2 py-2">
                                <div>
                                    <div className="font-semibold text-slate-900">
                                        {ims.invoice_no} · {ims.supplier_gstin}
                                    </div>
                                    <div className="text-slate-500">
                                        Tax: {fmtINR(ims.tax_minor)} · Cutoff: {ims.cutoff_date} · {ims.action_status}
                                    </div>
                                </div>
                                <div className="flex gap-1">
                                    <button
                                        type="button"
                                        onClick={() =>
                                            router.post('/pro/ims/decide', {
                                                ims_action_id: ims.id,
                                                decision: 'ACCEPTED',
                                            })
                                        }
                                        className="rounded bg-emerald-100 px-2 py-1 font-semibold text-emerald-800 cursor-pointer"
                                    >
                                        Accept
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() =>
                                            router.post('/pro/ims/decide', {
                                                ims_action_id: ims.id,
                                                decision: 'REJECTED',
                                            })
                                        }
                                        className="rounded bg-rose-100 px-2 py-1 font-semibold text-rose-800 cursor-pointer"
                                    >
                                        Reject
                                    </button>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            </div>

            {/* 13-Week Predictive Treasury Cash Flow */}
            <div className="rounded-2xl border border-slate-200 bg-white p-5">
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
                                    <td>
                                        {w.week_start} → {w.week_end}
                                    </td>
                                    <td className="text-right text-emerald-700">{fmtINR(w.projected_inflow_minor ?? 0)}</td>
                                    <td className="text-right text-rose-700">{fmtINR(w.projected_outflow_minor ?? 0)}</td>
                                    <td className="text-right font-bold">{fmtINR(w.net_cash_minor ?? 0)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <div className="mt-3 flex flex-wrap gap-4 text-xs text-slate-600">
                    <span>AI OCR Bills: {aiOcrDocuments.length}</span>
                    <span>RBI AA Consents: {aaConsents.length}</span>
                    <span>WhatsApp/SMS Dispatches: {outboundMessages.length}</span>
                </div>
            </div>
        </div>
    );
}

export function ConsolidationPanel({
    accounts,
    items,
    companyGroups,
    consolidatedReport,
    revenueSchedules,
    landedCostVouchers,
    mrpRuns,
}: {
    accounts: any[];
    items: any[];
    companyGroups: any[];
    consolidatedReport: any;
    revenueSchedules: any[];
    landedCostVouchers: any[];
    mrpRuns: any[];
}) {
    const glAccounts = accounts.filter((a) => !['SUNDRY_DR', 'SUNDRY_CR'].includes(a.group?.code ?? ''));
    const ledgerOptions = glAccounts.length > 0 ? glAccounts : accounts;
    const defaultDefId = String((ledgerOptions.find((a) => a.group?.root_type === 'LIABILITY') ?? ledgerOptions[0])?.id ?? '');
    const defaultRecId = String((ledgerOptions.find((a) => a.group?.root_type === 'INCOME') ?? ledgerOptions[1] ?? ledgerOptions[0])?.id ?? '');

    const [groupForm, setGroupForm] = useState({ code: 'GRP1', name: 'Apex Holdings Group', reporting_currency: 'INR' });
    const [indAsForm, setIndAsForm] = useState({
        schedule_type: 'DEFERRED_REVENUE',
        contract_ref: 'AMC-2026-01',
        deferred_account_id: defaultDefId,
        recognition_account_id: defaultRecId,
        total_amount: '12000',
        periods_count: '12',
        start_date: '2026-04-01',
    });
    const [mrpForm, setMrpForm] = useState({
        run_date: '2026-04-15',
        item_id: String(items[0]?.id ?? ''),
        qty: '25',
    });

    return (
        <div className="space-y-4">
            <div className="grid gap-4 lg:grid-cols-2">
                {/* Multi-Company Consolidation & Intercompany Elimination */}
                <div className="rounded-2xl border border-slate-200 bg-white p-5">
                    <h2 className="text-sm font-bold text-slate-900">
                        Multi-Company Consolidation Groups ({companyGroups.length})
                    </h2>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/pro/consolidation/groups', groupForm);
                        }}
                        className="mt-3 grid grid-cols-3 gap-2"
                    >
                        <input
                            required
                            placeholder="Group Code"
                            value={groupForm.code}
                            onChange={(e) => setGroupForm((p) => ({ ...p, code: e.target.value }))}
                            className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                        />
                        <input
                            required
                            placeholder="Group Name"
                            value={groupForm.name}
                            onChange={(e) => setGroupForm((p) => ({ ...p, name: e.target.value }))}
                            className="col-span-2 rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                        />
                        <button type="submit" className="col-span-3 rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-bold text-white cursor-pointer">
                            Create Consolidation Group
                        </button>
                    </form>
                    {consolidatedReport && (
                        <div className="mt-3 rounded-xl bg-slate-50 p-3 text-xs space-y-1">
                            <div className="font-bold text-slate-900">
                                {consolidatedReport.group?.name} · Entities: {consolidatedReport.entities?.length ?? 0}
                            </div>
                            <div>
                                Consolidated Revenue:{' '}
                                <span className="font-mono font-bold">
                                    {fmtINR(consolidatedReport.consolidated_pnl?.consolidated_revenue_minor ?? 0)}
                                </span>{' '}
                                (Eliminated IC: {fmtINR(consolidatedReport.intercompany_eliminated_minor ?? 0)})
                            </div>
                            <div>
                                Consolidated Assets:{' '}
                                <span className="font-mono font-bold">
                                    {fmtINR(consolidatedReport.consolidated_balance_sheet?.consolidated_assets_minor ?? 0)}
                                </span>
                            </div>
                        </div>
                    )}
                </div>

                {/* Ind AS 115 Deferred Revenue & Prepaid Schedules */}
                <div className="rounded-2xl border border-slate-200 bg-white p-5">
                    <h2 className="text-sm font-bold text-slate-900">
                        Ind AS 115 Revenue & Prepaid Schedules ({revenueSchedules.length})
                    </h2>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/pro/erp/indas115', indAsForm);
                        }}
                        className="mt-3 grid grid-cols-2 gap-2"
                    >
                        <input
                            required
                            placeholder="Contract Ref"
                            value={indAsForm.contract_ref}
                            onChange={(e) => setIndAsForm((p) => ({ ...p, contract_ref: e.target.value }))}
                            className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                        />
                        <input
                            required
                            placeholder="Total Amount"
                            value={indAsForm.total_amount}
                            onChange={(e) => setIndAsForm((p) => ({ ...p, total_amount: e.target.value }))}
                            className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                        />
                        <select
                            value={indAsForm.deferred_account_id}
                            onChange={(e) => setIndAsForm((p) => ({ ...p, deferred_account_id: e.target.value }))}
                            className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                        >
                            {ledgerOptions.map((a) => (
                                <option key={a.id} value={a.id}>
                                    Def: {a.code} {a.name}
                                </option>
                            ))}
                        </select>
                        <select
                            value={indAsForm.recognition_account_id}
                            onChange={(e) => setIndAsForm((p) => ({ ...p, recognition_account_id: e.target.value }))}
                            className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                        >
                            {ledgerOptions.map((a) => (
                                <option key={a.id} value={a.id}>
                                    Rec: {a.code} {a.name}
                                </option>
                            ))}
                        </select>
                        <button type="submit" className="col-span-2 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white cursor-pointer">
                            Create Ind AS 115 Schedule
                        </button>
                    </form>
                    <div className="mt-2 divide-y divide-slate-100 text-xs">
                        {revenueSchedules.map((s) => (
                            <div key={s.id} className="flex items-center justify-between py-1.5">
                                <span>
                                    {s.contract_ref} ({fmtINR(s.total_amount_minor)} / {s.periods_count}m)
                                </span>
                                <button
                                    type="button"
                                    onClick={() => router.post(`/pro/erp/indas115/${s.id}/recognize`, {})}
                                    className="rounded bg-indigo-50 px-2 py-0.5 font-semibold text-indigo-700 cursor-pointer"
                                >
                                    Recognize Due
                                </button>
                            </div>
                        ))}
                    </div>
                </div>
            </div>

            {/* Multi-Level BOM MRP Netting & Landed Cost */}
            <div className="rounded-2xl border border-slate-200 bg-white p-5">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="text-sm font-bold text-slate-900">
                        Multi-Level MRP Netting ({mrpRuns.length}) · Landed Cost Capitalizations ({landedCostVouchers.length})
                    </h2>
                </div>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.post('/pro/erp/mrp', mrpForm);
                    }}
                    className="mt-3 grid gap-2 sm:grid-cols-4"
                >
                    <select
                        value={mrpForm.item_id}
                        onChange={(e) => setMrpForm((p) => ({ ...p, item_id: e.target.value }))}
                        className="sm:col-span-2 rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                    >
                        {items.map((it) => (
                            <option key={it.id} value={it.id}>
                                {it.sku} · {it.name}
                            </option>
                        ))}
                    </select>
                    <input
                        type="number"
                        required
                        placeholder="Demand Qty"
                        value={mrpForm.qty}
                        onChange={(e) => setMrpForm((p) => ({ ...p, qty: e.target.value }))}
                        className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                    />
                    <button type="submit" className="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-bold text-white cursor-pointer">
                        Run MRP Explosion
                    </button>
                </form>
                <div className="mt-3 divide-y divide-slate-100 text-xs">
                    {mrpRuns.map((r) => (
                        <div key={r.id} className="flex justify-between py-1.5">
                            <span className="font-mono font-semibold">{r.run_no}</span>
                            <span>{r.run_date}</span>
                            <span className="text-slate-600">
                                Net Shortages: {Array.isArray(r.net_requirements_json) ? r.net_requirements_json.length : 0} items
                            </span>
                        </div>
                    ))}
                </div>
            </div>
        </div>
    );
}
