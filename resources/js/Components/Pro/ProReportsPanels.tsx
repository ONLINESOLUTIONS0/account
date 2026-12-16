import React from 'react';
import { fmtINR } from '../../lib/format';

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

export function CoaPanel({ accounts, groups }: { accounts: any[]; groups: any[] }) {
    return (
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
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {accounts.map((a) => (
                        <tr key={a.id}>
                            <td className="py-1.5 font-mono font-semibold">{a.code}</td>
                            <td>{a.name}</td>
                            <td className="text-slate-500">{a.group?.name ?? '—'}</td>
                            <td>{a.normal_balance}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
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
