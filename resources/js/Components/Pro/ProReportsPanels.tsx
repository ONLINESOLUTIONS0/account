import React, { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { fmtINR } from '../../lib/format';
import { ErpBadge, ErpCollapsibleForm, ErpEmptyRow, ErpField, ErpSectionToolbar } from './ErpUi';
import { btnDarkCls, btnEmeraldCls, btnIndigoCls, btnOutlineCls, cardCls, inputCls, selectCls } from './proUi';
import { ProSubTabs } from './ProSubTabs';

export function PnlPanel({
    profitAndLoss,
    comparativePnl,
    cashFlow,
    cashFlowDirect,
    fundsFlow,
}: {
    profitAndLoss: any;
    comparativePnl?: any;
    cashFlow?: any;
    cashFlowDirect?: any;
    fundsFlow?: any;
}) {
    const [tab, setTab] = useState<'pnl' | 'comparative' | 'cashflow' | 'fundsflow'>('pnl');
    if (!profitAndLoss) return null;

    return (
        <div className="space-y-4">
            <ProSubTabs
                active={tab}
                onChange={(k) => setTab(k as any)}
                tabs={[
                    { key: 'pnl', label: 'Trading & Profit & Loss' },
                    { key: 'comparative', label: 'Comparative P&L (YoY)' },
                    { key: 'cashflow', label: 'Cash Flow (Indirect & Direct)' },
                    { key: 'fundsflow', label: 'Funds Flow Statement' },
                ]}
            />

            {tab === 'pnl' && (
                <div className="space-y-4 rounded-2xl border border-slate-200 bg-white p-6">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="text-base font-bold text-slate-900">Trading & Profit & Loss</h2>
                        <div className="flex items-center gap-2">
                            <a href="/pro/reports/export/pnl" className={btnOutlineCls}>Export CSV</a>
                            <span className="rounded-lg bg-emerald-100 px-3 py-1 text-xs font-extrabold text-emerald-800">
                                Net Profit: {fmtINR(profitAndLoss.net_profit_minor ?? 0)}
                            </span>
                        </div>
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
            )}

            {tab === 'comparative' && (
                <div className={cardCls}>
                    <h2 className="mb-3 text-base font-bold text-slate-900">Comparative Profit & Loss</h2>
                    {!comparativePnl ? (
                        <p className="text-xs text-slate-500">Add a second Financial Year under Governance → Branches & FYs to compare YoY performance.</p>
                    ) : (
                        <div className="grid gap-3 sm:grid-cols-3 text-xs">
                            <div className="rounded-xl border border-slate-200 p-4">
                                <div className="text-slate-500">Current FY Net Profit</div>
                                <div className="mt-1 text-lg font-extrabold text-emerald-700">{fmtINR(comparativePnl.period_b?.net_profit_minor ?? comparativePnl.current_net_profit_minor ?? profitAndLoss.net_profit_minor ?? 0)}</div>
                            </div>
                            <div className="rounded-xl border border-slate-200 p-4">
                                <div className="text-slate-500">Comparison FY Net Profit</div>
                                <div className="mt-1 text-lg font-extrabold text-slate-900">{fmtINR(comparativePnl.period_a?.net_profit_minor ?? comparativePnl.previous_net_profit_minor ?? 0)}</div>
                            </div>
                            <div className="rounded-xl border border-slate-200 p-4">
                                <div className="text-slate-500">YoY Variance</div>
                                <div className="mt-1 text-lg font-extrabold text-indigo-700">{fmtINR(comparativePnl.net_profit_diff_minor ?? comparativePnl.net_profit_variance_minor ?? 0)}</div>
                            </div>
                        </div>
                    )}
                </div>
            )}

            {tab === 'cashflow' && (
                <div className="grid gap-4 lg:grid-cols-2 text-xs">
                    <div className={`${cardCls} space-y-2`}>
                        <h2 className="text-sm font-bold text-slate-900">AS-3 Indirect Cash Flow Statement</h2>
                        <div className="flex justify-between"><span>Operating Activities</span><span className="font-mono font-bold">{fmtINR(cashFlow?.operating_cash_flow_minor ?? cashFlow?.net_operating_minor ?? 0)}</span></div>
                        <div className="flex justify-between"><span>Investing Activities</span><span className="font-mono font-bold">{fmtINR(cashFlow?.investing_cash_flow_minor ?? cashFlow?.net_investing_minor ?? 0)}</span></div>
                        <div className="flex justify-between"><span>Financing Activities</span><span className="font-mono font-bold">{fmtINR(cashFlow?.financing_cash_flow_minor ?? cashFlow?.net_financing_minor ?? 0)}</span></div>
                        <div className="border-t pt-1.5 flex justify-between font-bold text-emerald-700"><span>Net Cash Change</span><span className="font-mono">{fmtINR(cashFlow?.net_cash_change_minor ?? cashFlow?.net_change_in_cash_minor ?? 0)}</span></div>
                    </div>
                    <div className={`${cardCls} space-y-2`}>
                        <h2 className="text-sm font-bold text-slate-900">Direct Cash Flow Summary</h2>
                        <div className="flex justify-between"><span>Cash Receipts Inflow</span><span className="font-mono font-bold text-emerald-700">{fmtINR(cashFlowDirect?.total_cash_receipts_minor ?? 0)}</span></div>
                        <div className="flex justify-between"><span>Cash Payments Outflow</span><span className="font-mono font-bold text-rose-700">{fmtINR(cashFlowDirect?.total_cash_payments_minor ?? 0)}</span></div>
                        <div className="border-t pt-1.5 flex justify-between font-bold"><span>Net Direct Cash Flow</span><span className="font-mono">{fmtINR(cashFlowDirect?.net_direct_cash_flow_minor ?? 0)}</span></div>
                    </div>
                </div>
            )}

            {tab === 'fundsflow' && (
                <div className={`${cardCls} space-y-2 text-xs`}>
                    <h2 className="text-sm font-bold text-slate-900">Funds Flow Statement</h2>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <div className="rounded-xl bg-emerald-50 p-3">
                            <div className="text-slate-600">Sources of Funds</div>
                            <div className="mt-1 text-lg font-extrabold text-emerald-800">{fmtINR(fundsFlow?.sources_of_funds_minor ?? 0)}</div>
                        </div>
                        <div className="rounded-xl bg-rose-50 p-3">
                            <div className="text-slate-600">Application of Funds</div>
                            <div className="mt-1 text-lg font-extrabold text-rose-800">{fmtINR(fundsFlow?.applications_of_funds_minor ?? fundsFlow?.application_of_funds_minor ?? 0)}</div>
                        </div>
                        <div className="rounded-xl bg-indigo-50 p-3">
                            <div className="text-slate-600">Net Working Capital Delta</div>
                            <div className="mt-1 text-lg font-extrabold text-indigo-800">{fmtINR(fundsFlow?.net_working_capital_change_minor ?? 0)}</div>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}

export function BalanceSheetPanel({ balanceSheet }: { balanceSheet: any }) {
    if (!balanceSheet) return null;
    return (
        <div className="space-y-4 rounded-2xl border border-slate-200 bg-white p-6">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-base font-bold text-slate-900">Balance Sheet</h2>
                <div className="flex items-center gap-2">
                    <a href="/pro/reports/export/bs" className={btnOutlineCls}>Export CSV</a>
                    <span className="rounded-lg bg-slate-900 px-3 py-1 text-xs font-bold text-white">
                        {balanceSheet.is_balanced ? 'Balanced' : 'Check Difference'} · {fmtINR(balanceSheet.total_assets_minor ?? 0)}
                    </span>
                </div>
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
    const [tab, setTab] = useState<'ledgers' | 'groups'>('ledgers');
    const [coaSearch, setCoaSearch] = useState('');
    const [form, setForm] = useState({
        group_id: String(groups[0]?.id ?? ''),
        code: '',
        name: '',
    });
    const [grpForm, setGrpForm] = useState({
        parent_group_id: String(groups[0]?.id ?? ''),
        code: '',
        name: '',
        affects_gross_profit: false,
    });
    const [openingModal, setOpeningModal] = useState<any | null>(null);
    const [openingForm, setOpeningForm] = useState({ amount: '0', balance_type: 'DR' });
    const [ledgerModal, setLedgerModal] = useState<{ title: string; data: any } | null>(null);
    const [groupDrill, setGroupDrill] = useState<{ title: string; data: any } | null>(null);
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

    const openGroupDrill = async (g: any) => {
        const res = await fetch(`/pro/reports/group/${encodeURIComponent(g.code)}`, { headers: { Accept: 'application/json' } });
        if (res.ok) {
            const json = await res.json();
            setGroupDrill({ title: `${g.code} · ${g.name}`, data: json.data });
        }
    };

    const filteredAccounts = useMemo(() => {
        const q = coaSearch.trim().toLowerCase();
        if (!q) return accounts;
        return accounts.filter((a) => `${a.code} ${a.name} ${a.group?.name ?? ''}`.toLowerCase().includes(q));
    }, [accounts, coaSearch]);

    return (
        <div className="space-y-4">
            <ProSubTabs
                active={tab}
                onChange={(k) => setTab(k as 'ledgers' | 'groups')}
                tabs={[
                    { key: 'ledgers', label: 'Ledgers & Opening Balances', badge: accounts.length },
                    { key: 'groups', label: 'Account Groups & Drill-Down', badge: groups.length },
                ]}
            />

            {tab === 'ledgers' && (
                <div className="space-y-4">
                    {companyId > 0 && (
                        <ErpCollapsibleForm
                            title="Create New General Ledger Account"
                            subtitle="Assign under Tally root group with custom code"
                            buttonLabel="Add Ledger"
                        >
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    router.post(
                                        '/accounts',
                                        { company_id: companyId, group_id: Number(form.group_id || groups[0]?.id), code: form.code, name: form.name },
                                        { preserveScroll: true, onSuccess: () => setForm((p) => ({ ...p, code: '', name: '' })) }
                                    );
                                }}
                                className="grid gap-3 sm:grid-cols-4 items-end"
                            >
                                <ErpField label="Account Group" required>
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
                                </ErpField>
                                <ErpField label="Ledger Code" required>
                                    <input
                                        required
                                        placeholder="e.g. EXP-901"
                                        value={form.code}
                                        onChange={(e) => setForm((p) => ({ ...p, code: e.target.value }))}
                                        className={inputCls}
                                    />
                                </ErpField>
                                <ErpField label="Ledger Name" required>
                                    <input
                                        required
                                        placeholder="e.g. Advertising & Print"
                                        value={form.name}
                                        onChange={(e) => setForm((p) => ({ ...p, name: e.target.value }))}
                                        className={inputCls}
                                    />
                                </ErpField>
                                <button type="submit" className={btnEmeraldCls}>
                                    + Create Ledger
                                </button>
                            </form>
                        </ErpCollapsibleForm>
                    )}

                    <ErpSectionToolbar
                        title="Chart of Accounts"
                        subtitle="All active ledger heads mapped to Schedule III groups"
                        count={filteredAccounts.length}
                        search={coaSearch}
                        onSearchChange={setCoaSearch}
                        searchPlaceholder="Search ledger code, name, group..."
                    />

                    <div className={cardCls}>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead className="border-b border-slate-200 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                    <tr>
                                        <th className="py-2 pr-3">Code</th>
                                        <th className="py-2 pr-3">Ledger Name</th>
                                        <th className="py-2 pr-3">Group</th>
                                        <th className="py-2 pr-3">Normal</th>
                                        <th className="py-2 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {filteredAccounts.map((a) => (
                                        <tr key={a.id} className="hover:bg-slate-50/70">
                                            <td className="py-2 pr-3 font-mono font-semibold text-slate-700">{a.code}</td>
                                            <td className="py-2 pr-3 font-medium text-slate-900">{a.name}</td>
                                            <td className="py-2 pr-3 text-slate-500">{a.group?.name ?? '—'}</td>
                                            <td className="py-2 pr-3"><ErpBadge tone={a.normal_balance === 'DR' ? 'indigo' : 'amber'}>{a.normal_balance}</ErpBadge></td>
                                            <td className="py-2 text-right">
                                                <div className="inline-flex gap-1.5">
                                                    <button
                                                        type="button"
                                                        onClick={() => {
                                                            setOpeningModal(a);
                                                            setOpeningForm({ amount: '0', balance_type: a.normal_balance || 'DR' });
                                                        }}
                                                        className="rounded-md bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-800 hover:bg-amber-100 cursor-pointer"
                                                    >
                                                        Opening Bal
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => openStatement(a)}
                                                        className="rounded-md bg-slate-100 px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-200 cursor-pointer"
                                                    >
                                                        {loadingId === a.id ? 'Loading...' : 'Statement'}
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                    {filteredAccounts.length === 0 && (
                                        <ErpEmptyRow colSpan={5} message="No ledgers match your search." />
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {tab === 'groups' && (
                <div className="space-y-4">
                    {companyId > 0 && (
                        <ErpCollapsibleForm
                            title="Create Sub-Group under Tally Group"
                            subtitle="Extend chart hierarchy for departmental or tax reporting"
                            buttonLabel="Add Group"
                        >
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    router.post('/accounts/groups', {
                                        company_id: companyId,
                                        ...grpForm,
                                        parent_group_id: Number(grpForm.parent_group_id || groups[0]?.id),
                                    }, { preserveScroll: true, onSuccess: () => setGrpForm((p) => ({ ...p, code: '', name: '' })) });
                                }}
                                className="grid gap-3 sm:grid-cols-5 items-end"
                            >
                                <ErpField label="Parent Group" required>
                                    <select value={grpForm.parent_group_id || String(groups[0]?.id ?? '')} onChange={(e) => setGrpForm((p) => ({ ...p, parent_group_id: e.target.value }))} className={selectCls}>
                                        {groups.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                                    </select>
                                </ErpField>
                                <ErpField label="Group Code" required>
                                    <input required placeholder="SUB-EXP" value={grpForm.code} onChange={(e) => setGrpForm((p) => ({ ...p, code: e.target.value.toUpperCase() }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Group Name" required>
                                    <input required placeholder="Sub-Group Name" value={grpForm.name} onChange={(e) => setGrpForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <label className="flex h-9 items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 text-xs font-medium text-slate-700">
                                    <input type="checkbox" checked={grpForm.affects_gross_profit} onChange={(e) => setGrpForm((p) => ({ ...p, affects_gross_profit: e.target.checked }))} />
                                    <span>Affects Gross Profit</span>
                                </label>
                                <button type="submit" className={btnIndigoCls}>+ Create Group</button>
                            </form>
                        </ErpCollapsibleForm>
                    )}

                    <div className={cardCls}>
                        <h2 className="mb-3 text-base font-bold text-slate-900">Tally Account Groups ({groups.length})</h2>
                        <div className="divide-y divide-slate-100 text-xs">
                            {groups.map((g) => (
                                <div key={g.id} className="flex items-center justify-between py-2">
                                    <div>
                                        <span className="font-mono font-bold">{g.code}</span> · {g.name}{' '}
                                        <ErpBadge>{g.root_type}</ErpBadge>
                                    </div>
                                    <button type="button" onClick={() => openGroupDrill(g)} className={btnOutlineCls}>
                                        Group Drill-Down
                                    </button>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {openingModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(`/accounts/${openingModal.id}/opening-balance`, openingForm, {
                                preserveScroll: true,
                                onSuccess: () => setOpeningModal(null),
                            });
                        }}
                        className="w-full max-w-sm rounded-2xl bg-white p-5 space-y-3 shadow-2xl"
                    >
                        <h3 className="text-sm font-bold text-slate-900">Set Opening Balance · {openingModal.code} · {openingModal.name}</h3>
                        <div className="grid grid-cols-2 gap-2.5">
                            <ErpField label="Amount (₹)" required>
                                <input type="number" step="0.01" required value={openingForm.amount} onChange={(e) => setOpeningForm((p) => ({ ...p, amount: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Balance Type">
                                <select value={openingForm.balance_type} onChange={(e) => setOpeningForm((p) => ({ ...p, balance_type: e.target.value }))} className={selectCls}>
                                    <option value="DR">DR (Debit)</option>
                                    <option value="CR">CR (Credit)</option>
                                </select>
                            </ErpField>
                        </div>
                        <div className="flex justify-end gap-2 pt-1">
                            <button type="button" onClick={() => setOpeningModal(null)} className={btnOutlineCls}>Cancel</button>
                            <button type="submit" className={btnDarkCls}>Save Opening</button>
                        </div>
                    </form>
                </div>
            )}

            {groupDrill && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <div className="max-h-[80vh] w-full max-w-xl overflow-auto rounded-2xl bg-white p-5 space-y-3 text-xs">
                        <div className="flex items-center justify-between border-b pb-2">
                            <h3 className="text-sm font-bold">Group Drill-Down: {groupDrill.title}</h3>
                            <button type="button" onClick={() => setGroupDrill(null)} className="rounded bg-slate-100 px-3 py-1 cursor-pointer">Close</button>
                        </div>
                        {(groupDrill.data?.accounts ?? groupDrill.data?.ledgers ?? []).map((row: any, i: number) => (
                            <div key={i} className="flex justify-between py-1 border-b border-slate-100">
                                <span>{row.code} · {row.name}</span>
                                <span className="font-mono font-bold">{fmtINR(row.closing_signed_minor ?? row.closing_balance_minor ?? row.balance_minor ?? 0)}</span>
                            </div>
                        ))}
                    </div>
                </div>
            )}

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

export function BudgetsPanel({
    companyId = 0,
    accounts = [],
    costCentres = [],
    budgets = [],
    budgetVariances = [],
}: {
    companyId?: number;
    accounts?: any[];
    costCentres?: any[];
    budgets?: any[];
    budgetVariances?: any[];
}) {
    const [ccForm, setCcForm] = useState({ code: '', name: '', category: 'DEPARTMENT' });
    const [budgetForm, setBudgetForm] = useState({
        code: '',
        name: '',
        period_type: 'ANNUAL',
        account_id: String(accounts[0]?.id ?? ''),
        cost_centre_id: '',
        amount: '100000',
    });

    return (
        <div className="space-y-4">
            <div className="grid gap-4 lg:grid-cols-2">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.post('/accounts/cost-centres', { company_id: companyId, ...ccForm }, {
                            preserveScroll: true,
                            onSuccess: () => setCcForm({ code: '', name: '', category: 'DEPARTMENT' }),
                        });
                    }}
                    className={`${cardCls} space-y-3`}
                >
                    <h2 className="text-sm font-bold text-slate-900">Cost Centres &amp; Departments ({costCentres.length})</h2>
                    <div className="grid grid-cols-3 gap-2.5">
                        <ErpField label="Code" required>
                            <input required placeholder="CC-MKT" value={ccForm.code} onChange={(e) => setCcForm((p) => ({ ...p, code: e.target.value.toUpperCase() }))} className={inputCls} />
                        </ErpField>
                        <ErpField label="Name" required>
                            <input required placeholder="Marketing" value={ccForm.name} onChange={(e) => setCcForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <ErpField label="Category">
                            <input placeholder="DEPARTMENT" value={ccForm.category} onChange={(e) => setCcForm((p) => ({ ...p, category: e.target.value }))} className={inputCls} />
                        </ErpField>
                    </div>
                    <button type="submit" className={btnDarkCls}>+ Add Cost Centre</button>
                    <div className="divide-y divide-slate-100 text-xs">
                        {costCentres.map((cc) => (
                            <div key={cc.id} className="flex justify-between py-1.5">
                                <span className="font-mono font-bold">{cc.code} · {cc.name}</span>
                                <span className="text-slate-500">{cc.category}</span>
                            </div>
                        ))}
                    </div>
                </form>

                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.post('/budgets', {
                            company_id: companyId,
                            ...budgetForm,
                            account_id: Number(budgetForm.account_id || accounts[0]?.id),
                            cost_centre_id: budgetForm.cost_centre_id ? Number(budgetForm.cost_centre_id) : null,
                        }, { preserveScroll: true, onSuccess: () => setBudgetForm((p) => ({ ...p, code: '', name: '' })) });
                    }}
                    className={`${cardCls} space-y-3`}
                >
                    <h2 className="text-sm font-bold text-slate-900">Create Ledger / Cost-Centre Budget ({budgets.length})</h2>
                    <div className="grid grid-cols-2 gap-2.5">
                        <ErpField label="Budget Code" required>
                            <input required placeholder="BUD-26" value={budgetForm.code} onChange={(e) => setBudgetForm((p) => ({ ...p, code: e.target.value.toUpperCase() }))} className={inputCls} />
                        </ErpField>
                        <ErpField label="Budget Name" required>
                            <input required placeholder="FY26 Travel Cap" value={budgetForm.name} onChange={(e) => setBudgetForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <ErpField label="Period">
                            <select value={budgetForm.period_type} onChange={(e) => setBudgetForm((p) => ({ ...p, period_type: e.target.value }))} className={selectCls}>
                                <option value="ANNUAL">ANNUAL</option>
                                <option value="QUARTERLY">QUARTERLY</option>
                                <option value="MONTHLY">MONTHLY</option>
                            </select>
                        </ErpField>
                        <ErpField label="Target Ledger" required>
                            <select value={budgetForm.account_id} onChange={(e) => setBudgetForm((p) => ({ ...p, account_id: e.target.value }))} className={selectCls}>
                                {accounts.map((a) => <option key={a.id} value={a.id}>{a.code} · {a.name}</option>)}
                            </select>
                        </ErpField>
                        <ErpField label="Cost Centre">
                            <select value={budgetForm.cost_centre_id} onChange={(e) => setBudgetForm((p) => ({ ...p, cost_centre_id: e.target.value }))} className={selectCls}>
                                <option value="">All Cost Centres</option>
                                {costCentres.map((cc) => <option key={cc.id} value={cc.id}>{cc.code} · {cc.name}</option>)}
                            </select>
                        </ErpField>
                        <ErpField label="Budget Limit (₹)" required>
                            <input type="number" step="0.01" required value={budgetForm.amount} onChange={(e) => setBudgetForm((p) => ({ ...p, amount: e.target.value }))} className={inputCls} />
                        </ErpField>
                    </div>
                    <button type="submit" disabled={accounts.length === 0} className={btnEmeraldCls}>+ Create Budget</button>
                </form>
            </div>

            <div className={cardCls}>
                <h2 className="mb-3 text-base font-bold text-slate-900">Budget vs Actual Variance ({budgetVariances.length})</h2>
                <div className="space-y-3 text-xs">
                    {budgetVariances.length === 0 && <p className="py-4 text-center text-slate-500">No budgets configured for active FY yet.</p>}
                    {budgetVariances.map((bv, idx) => {
                        const bLines = bv.lines ?? [];
                        const totalBudgetMinor = bv.total_budget_minor ?? bLines.reduce((acc: number, l: any) => acc + Number(l.budgeted_minor ?? 0), 0);
                        const totalActualMinor = bv.total_actual_minor ?? bLines.reduce((acc: number, l: any) => acc + Number(l.actual_minor ?? 0), 0);
                        return (
                            <div key={idx} className="rounded-xl border border-slate-200 p-3 space-y-1.5">
                                <div className="flex justify-between font-bold text-slate-900">
                                    <span>{bv.budget?.code} · {bv.budget?.name} ({bv.budget?.period_type})</span>
                                    <span className="font-mono">
                                        Budget: {fmtINR(totalBudgetMinor)} · Actual: {fmtINR(totalActualMinor)}
                                    </span>
                                </div>
                                {bLines.map((bl: any, li: number) => (
                                    <div key={li} className="flex justify-between text-[11px] text-slate-600 pl-2 border-l-2 border-slate-200">
                                        <span>{bl.account_code} · {bl.account_name}</span>
                                        <span className="font-mono">
                                            {fmtINR(bl.actual_minor)} / {fmtINR(bl.budgeted_minor)} ({bl.utilization_pct}%)
                                        </span>
                                    </div>
                                ))}
                            </div>
                        );
                    })}
                </div>
            </div>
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
