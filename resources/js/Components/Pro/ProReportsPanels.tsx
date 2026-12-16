import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { fmtINR } from '../../lib/format';
import { btnDarkCls, btnEmeraldCls, cardCls, inputCls, selectCls } from './proUi';

export function PnlPanel({ profitAndLoss }: { profitAndLoss: any }) {
    if (!profitAndLoss) return null;
    return (
        <div className="space-y-4 rounded-2xl border border-slate-200 bg-white p-6">
            <div className="flex items-center justify-between">
                <h2 className="text-base font-bold text-slate-900">Trading & Profit & Loss</h2>
                <span className="rounded-lg bg-emerald-100 px-3 py-1 text-xs font-extrabold text-emerald-800">
                    Net Profit: {fmtINR(profitAndLoss.net_profit_minor ?? 0)}
                </span>
            </div>
            <div className="grid gap-4 sm:grid-cols-2 text-xs">
                <div className="rounded-xl border border-slate-200 p-4 space-y-1.5">
                    <div className="font-bold text-slate-700">Trading Account</div>
                    {(profitAndLoss.trading?.direct_incomes ?? []).map((r: any, i: number) => (
                        <div key={`di-${i}`} className="flex justify-between text-emerald-700">
                            <span>+ {r.name}</span>
                            <span className="font-mono">{fmtINR(r.amount_minor)}</span>
                        </div>
                    ))}
                    {(profitAndLoss.trading?.direct_expenses ?? []).map((r: any, i: number) => (
                        <div key={`de-${i}`} className="flex justify-between text-rose-700">
                            <span>- {r.name}</span>
                            <span className="font-mono">{fmtINR(r.amount_minor)}</span>
                        </div>
                    ))}
                    {(profitAndLoss.trading?.closing_stock_minor ?? 0) > 0 && (
                        <div className="flex justify-between text-slate-600">
                            <span>+ Closing Stock</span>
                            <span className="font-mono">{fmtINR(profitAndLoss.trading.closing_stock_minor)}</span>
                        </div>
                    )}
                    <div className="border-t pt-1 font-bold flex justify-between">
                        <span>Gross Profit</span>
                        <span>{fmtINR(profitAndLoss.trading?.gross_profit_minor ?? 0)}</span>
                    </div>
                </div>
                <div className="rounded-xl border border-slate-200 p-4 space-y-1.5">
                    <div className="font-bold text-slate-700">Indirect Income & Expenses</div>
                    {(profitAndLoss.indirect?.indirect_incomes ?? []).map((r: any, i: number) => (
                        <div key={`ii-${i}`} className="flex justify-between text-emerald-700">
                            <span>+ {r.name}</span>
                            <span className="font-mono">{fmtINR(r.amount_minor)}</span>
                        </div>
                    ))}
                    {(profitAndLoss.indirect?.indirect_expenses ?? []).map((r: any, i: number) => (
                        <div key={`ie-${i}`} className="flex justify-between text-rose-700">
                            <span>- {r.name}</span>
                            <span className="font-mono">{fmtINR(r.amount_minor)}</span>
                        </div>
                    ))}
                </div>
            </div>
        </div>
    );
}

export function BalanceSheetPanel({ balanceSheet }: { balanceSheet: any }) {
    if (!balanceSheet) return null;
    return (
        <div className="space-y-4 rounded-2xl border border-slate-200 bg-white p-6">
            <div className="flex items-center justify-between">
                <h2 className="text-base font-bold text-slate-900">Balance Sheet</h2>
                <span className="rounded-lg bg-slate-900 px-3 py-1 text-xs font-bold text-white">
                    {balanceSheet.is_balanced ? 'Balanced' : 'Check Difference'} · {fmtINR(balanceSheet.total_assets_minor ?? 0)}
                </span>
            </div>
            <div className="grid gap-4 sm:grid-cols-2 text-xs">
                <div className="rounded-xl border border-slate-200 p-4 space-y-1.5">
                    <div className="font-bold text-slate-700">Liabilities & Equity</div>
                    {[...(balanceSheet.equity ?? []), ...(balanceSheet.liabilities ?? [])].map((r: any, i: number) => (
                        <div key={i} className="flex justify-between">
                            <span>{r.name}</span>
                            <span className="font-mono">{fmtINR(r.amount_minor)}</span>
                        </div>
                    ))}
                </div>
                <div className="rounded-xl border border-slate-200 p-4 space-y-1.5">
                    <div className="font-bold text-slate-700">Assets</div>
                    {(balanceSheet.assets ?? []).map((r: any, i: number) => (
                        <div key={i} className="flex justify-between">
                            <span>{r.name}</span>
                            <span className="font-mono">{fmtINR(r.amount_minor)}</span>
                        </div>
                    ))}
                </div>
            </div>
        </div>
    );
}

export function CoaPanel({
    companyId = 0,
    financialYearId = 0,
    accounts,
    groups,
}: {
    companyId?: number;
    financialYearId?: number;
    accounts: any[];
    groups: any[];
}) {
    const [form, setForm] = useState({
        group_id: String(groups[0]?.id ?? ''),
        code: '',
        name: '',
    });
    const [ledgerModal, setLedgerModal] = useState<{ title: string; data: any } | null>(null);
    const [loadingId, setLoadingId] = useState<number | null>(null);

    const openStatement = async (account: any) => {
        setLoadingId(account.id);
        try {
            const res = await fetch(`/pro/reports/ledger/${account.id}?financial_year_id=${financialYearId}`, {
                headers: { Accept: 'application/json' },
            });
            if (res.ok) {
                const json = await res.json();
                setLedgerModal({ title: `${account.code} · ${account.name}`, data: json.data });
            }
        } finally {
            setLoadingId(null);
        }
    };

    return (
        <div className="space-y-4">
            {companyId > 0 && (
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.post(
                            '/accounts',
                            { company_id: companyId, group_id: Number(form.group_id || groups[0]?.id), code: form.code, name: form.name },
                            { preserveScroll: true, onSuccess: () => setForm((p) => ({ ...p, code: '', name: '' })) }
                        );
                    }}
                    className={`${cardCls} grid gap-2 sm:grid-cols-4`}
                >
                    <select
                        value={form.group_id || String(groups[0]?.id ?? '')}
                        onChange={(e) => setForm((p) => ({ ...p, group_id: e.target.value }))}
                        className={selectCls}
                    >
                        {groups.map((g) => (
                            <option key={g.id} value={g.id}>
                                {g.name} ({g.root_type})
                            </option>
                        ))}
                    </select>
                    <input
                        required
                        placeholder="Ledger Code (e.g. EXP-901)"
                        value={form.code}
                        onChange={(e) => setForm((p) => ({ ...p, code: e.target.value }))}
                        className={inputCls}
                    />
                    <input
                        required
                        placeholder="Ledger Name"
                        value={form.name}
                        onChange={(e) => setForm((p) => ({ ...p, name: e.target.value }))}
                        className={inputCls}
                    />
                    <button type="submit" className={btnEmeraldCls}>
                        + Create Ledger
                    </button>
                </form>
            )}

            <div className="rounded-2xl border border-slate-200 bg-white p-6">
                <h2 className="mb-3 text-base font-bold text-slate-900">
                    Chart of Accounts ({accounts.length} Ledgers · {groups.length} Tally Groups)
                </h2>
                <table className="w-full text-left text-xs">
                    <thead className="border-b text-slate-500">
                        <tr>
                            <th className="py-2">Code</th>
                            <th>Ledger Name</th>
                            <th>Group</th>
                            <th>Normal</th>
                            <th className="text-right">Drill-Down</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {accounts.map((a) => (
                            <tr key={a.id}>
                                <td className="py-1.5 font-mono font-semibold">{a.code}</td>
                                <td>{a.name}</td>
                                <td className="text-slate-500">{a.group?.name ?? '—'}</td>
                                <td>{a.normal_balance}</td>
                                <td className="text-right">
                                    <button
                                        type="button"
                                        onClick={() => openStatement(a)}
                                        className="rounded bg-slate-100 px-2 py-0.5 font-semibold text-slate-700 hover:bg-slate-200 cursor-pointer"
                                    >
                                        {loadingId === a.id ? 'Loading...' : 'Statement'}
                                    </button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            {ledgerModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <div className="max-h-[82vh] w-full max-w-3xl overflow-auto rounded-2xl bg-white p-5 space-y-3">
                        <div className="flex items-center justify-between border-b pb-2">
                            <div>
                                <h3 className="text-sm font-bold">Ledger Statement: {ledgerModal.title}</h3>
                                <div className="text-xs text-slate-500">
                                    Opening: {fmtINR(ledgerModal.data?.opening_balance_minor ?? 0)} {ledgerModal.data?.opening_balance_type} ·
                                    Closing: {fmtINR(ledgerModal.data?.closing_balance_minor ?? 0)} {ledgerModal.data?.closing_balance_type}
                                </div>
                            </div>
                            <div className="flex gap-2">
                                <button type="button" onClick={() => window.print()} className={btnDarkCls}>Print</button>
                                <button type="button" onClick={() => setLedgerModal(null)} className="rounded bg-slate-100 px-3 py-1 text-xs cursor-pointer">Close</button>
                            </div>
                        </div>
                        <table className="w-full text-left text-xs">
                            <thead className="border-b text-slate-500">
                                <tr>
                                    <th className="py-1.5">Date</th>
                                    <th>Voucher</th>
                                    <th>Narration</th>
                                    <th className="text-right">Dr</th>
                                    <th className="text-right">Cr</th>
                                    <th className="text-right">Balance</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {(ledgerModal.data?.entries ?? []).length === 0 && (
                                    <tr><td colSpan={6} className="py-4 text-center text-slate-500">No entries in selected FY.</td></tr>
                                )}
                                {(ledgerModal.data?.entries ?? []).map((e: any, idx: number) => (
                                    <tr key={idx}>
                                        <td className="py-1.5 font-mono">{e.voucher_date}</td>
                                        <td className="font-mono font-semibold">{e.voucher_no}</td>
                                        <td>{e.narration}</td>
                                        <td className="text-right font-mono">{e.dr_minor > 0 ? fmtINR(e.dr_minor) : '—'}</td>
                                        <td className="text-right font-mono">{e.cr_minor > 0 ? fmtINR(e.cr_minor) : '—'}</td>
                                        <td className="text-right font-mono font-semibold">{fmtINR(e.running_balance_minor)} {e.running_balance_type}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}
        </div>
    );
}

export function AuditPanel({
    auditVerification,
    auditLogs,
    auditDiffs,
}: {
    auditVerification: any;
    auditLogs: any[];
    auditDiffs: any[];
}) {
    return (
        <div className="space-y-4 rounded-2xl border border-slate-200 bg-white p-6">
            <div className="flex items-center justify-between">
                <h2 className="text-base font-bold text-slate-900">MCA Rule 11(g) Hash-Chained Audit Log</h2>
                <span className="rounded-lg bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-800">
                    {auditVerification?.valid ? `SHA-256 Chain Valid (${auditVerification.count})` : 'Verify Chain'}
                </span>
            </div>
            <div className="divide-y divide-slate-100 text-xs">
                {auditDiffs.map((d: any) => (
                    <div key={d.id} className="py-2">
                        <div className="flex justify-between font-semibold">
                            <span>{d.entity_type} #{d.entity_id} · {d.action}</span>
                            <span className="text-slate-500">{d.actor} · {d.created_at}</span>
                        </div>
                        <div className="font-mono text-[10px] text-slate-400">{d.entry_hash}</div>
                        {(d.changes ?? []).slice(0, 3).map((c: any) => (
                            <div key={c.field} className="text-[11px] text-slate-600">
                                {c.field}: {String(c.before ?? 'null')} → {String(c.after ?? 'null')}
                            </div>
                        ))}
                    </div>
                ))}
                {auditDiffs.length === 0 &&
                    auditLogs.map((l: any) => (
                        <div key={l.id} className="py-2 flex justify-between">
                            <span>{l.entity_type} #{l.entity_id} · {l.action}</span>
                            <span className="text-slate-500">{l.actor}</span>
                        </div>
                    ))}
            </div>
        </div>
    );
}
