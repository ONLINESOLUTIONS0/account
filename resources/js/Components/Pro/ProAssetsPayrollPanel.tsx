import React, { useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { fmtINR } from '../../lib/format';
import { ErpCollapsibleForm, ErpField } from './ErpUi';
import { btnAmberCls, btnDarkCls, btnEmeraldCls, btnIndigoCls, btnOutlineCls, btnRoseCls, cardCls, inputCls, selectCls, todayOrFyStart } from './proUi';
import { ProSubTabs } from './ProSubTabs';

export function ProAssetsPayrollPanel({
    mode,
    companyId,
    branchId,
    fyId,
    fyStart,
    fyEnd,
    accounts = [],
    branches = [],
    bankAccounts = [],
    documents = [],
    assetRegister,
    itDepSchedule,
    payrollSummary,
}: {
    mode: 'assets' | 'payroll';
    companyId: number;
    branchId: number;
    fyId: number;
    fyStart?: string;
    fyEnd?: string;
    accounts?: any[];
    branches?: any[];
    bankAccounts?: any[];
    documents?: any[];
    assetRegister?: any;
    itDepSchedule?: any;
    payrollSummary?: any;
}) {
    const defaultDate = todayOrFyStart(fyStart);
    const categories = assetRegister?.categories ?? [];
    const assets = assetRegister?.assets ?? [];
    const cashOrVendorCreditors = accounts.filter((a) => ['CASH', 'BANK', 'PAYABLE', 'GENERAL'].includes(a.account_subtype));

    const [assetTab, setAssetTab] = useState<'register' | 'depreciation' | 'categories'>('register');
    const [payrollTab, setPayrollTab] = useState<'employees' | 'runs' | 'payslips'>('employees');

    const [assetForm, setAssetForm] = useState({
        category_id: String(categories[0]?.id ?? ''),
        asset_code: '',
        name: '',
        gross_cost: '',
        purchase_date: defaultDate,
        put_to_use_date: defaultDate,
        credit_account_id: String((cashOrVendorCreditors[0] ?? accounts[0])?.id ?? ''),
    });
    const [catForm, setCatForm] = useState({
        code: '',
        name: '',
        book_method: 'WDV',
        useful_life_months: '60',
        book_rate_bps: '4000',
        it_act_block_name: 'Computers & Peripherals 40%',
        it_act_rate_bps: '4000',
    });
    const [billCap, setBillCap] = useState({
        document_id: String(documents[0]?.id ?? ''),
        category_id: String(categories[0]?.id ?? ''),
        asset_code: '',
        asset_name: '',
    });
    const [depPeriod, setDepPeriod] = useState({
        period_start: fyStart || defaultDate,
        period_end: fyEnd || defaultDate,
    });
    const [disposeTarget, setDisposeTarget] = useState<any | null>(null);
    const [disposeProceeds, setDisposeProceeds] = useState('0');
    const [disposeDate, setDisposeDate] = useState(defaultDate);
    const [disposeAccountId, setDisposeAccountId] = useState(String((cashOrVendorCreditors[0] ?? accounts[0])?.id ?? ''));
    const [transferTarget, setTransferTarget] = useState<any | null>(null);
    const [toBranchId, setToBranchId] = useState(String(branches[0]?.id ?? branchId));
    const [impairTarget, setImpairTarget] = useState<any | null>(null);
    const [impairForm, setImpairForm] = useState({
        impairment_date: defaultDate,
        recoverable_amount: '0',
        reason: 'Market value decline per AS-28',
    });

    const employees = payrollSummary?.employees ?? [];
    const runs = payrollSummary?.runs ?? [];
    const payslips = payrollSummary?.payslips ?? [];

    const [empForm, setEmpForm] = useState({
        employee_code: '',
        full_name: '',
        designation: 'Executive',
        date_of_joining: defaultDate,
        basic_monthly: '30000',
        tax_regime: 'NEW',
    });
    const [structForm, setStructForm] = useState({
        employee_id: String(employees[0]?.id ?? ''),
        effective_from: defaultDate,
        basic_monthly: '35000',
        hra_pct: '40',
        special_allowance: '5000',
    });
    const [attForm, setAttForm] = useState({
        employee_id: String(employees[0]?.id ?? ''),
        pay_period: (fyStart || defaultDate).slice(0, 7),
        calendar_days: '30',
        days_worked: '28',
        lop_days: '2',
        overtime_hours: '0',
        overtime_rate: '0',
    });
    const [runForm, setRunForm] = useState({
        pay_period: (fyStart || defaultDate).slice(0, 7),
        run_date: defaultDate,
    });
    const [remitForm, setRemitForm] = useState({
        statutory_type: 'EPF',
        amount: '',
        bank_ledger_account_id: String(bankAccounts[0]?.account_id ?? cashOrVendorCreditors[0]?.id ?? ''),
        payment_date: defaultDate,
        challan_ref: 'CHLN-001',
    });
    const [payRunForm, setPayRunForm] = useState({
        bank_ledger_account_id: String(bankAccounts[0]?.account_id ?? cashOrVendorCreditors[0]?.id ?? ''),
        payment_date: defaultDate,
    });
    const [printPayslipHtml, setPrintPayslipHtml] = useState<string | null>(null);
    const payslipIframeRef = useRef<HTMLIFrameElement>(null);

    if (mode === 'assets') {
        const summary = assetRegister?.summary ?? {};
        return (
            <div className="space-y-4">
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 text-xs">
                    <div className={cardCls}>
                        <div className="text-slate-500">Gross Block</div>
                        <div className="mt-1 text-lg font-extrabold text-emerald-700">{fmtINR(summary.gross_block_minor ?? 0)}</div>
                        <div className="text-slate-500">Active: {summary.active_assets_count ?? 0} / {summary.total_assets_count ?? 0}</div>
                    </div>
                    <div className={cardCls}>
                        <div className="text-slate-500">Accumulated Depreciation</div>
                        <div className="mt-1 text-lg font-extrabold text-amber-700">{fmtINR(summary.accumulated_depreciation_minor ?? 0)}</div>
                        <div className="text-slate-500">Impairment: {fmtINR(summary.impairment_loss_minor ?? 0)}</div>
                    </div>
                    <div className={cardCls}>
                        <div className="text-slate-500">Net Book Value</div>
                        <div className="mt-1 text-lg font-extrabold text-slate-900">{fmtINR(summary.net_book_value_minor ?? 0)}</div>
                    </div>
                    <div className={cardCls}>
                        <div className="text-slate-500">Income Tax Act WDV</div>
                        <div className="mt-1 text-lg font-extrabold text-indigo-700">{fmtINR(summary.it_act_closing_wdv_minor ?? 0)}</div>
                        <div className="text-slate-500">IT Dep: {fmtINR(itDepSchedule?.total_it_act_depreciation_minor ?? 0)}</div>
                    </div>
                </div>

                <ProSubTabs
                    active={assetTab}
                    onChange={(k) => setAssetTab(k as any)}
                    tabs={[
                        { key: 'register', label: 'Assets, Capitalize & Impair', badge: assets.length },
                        { key: 'depreciation', label: 'Books & IT Act Depreciation' },
                        { key: 'categories', label: 'Categories & Capitalize From Bill', badge: categories.length },
                    ]}
                />

                {assetTab === 'register' && (
                    <div className="space-y-4">
                        <ErpCollapsibleForm
                            title="Register & Capitalize Fixed Asset"
                            subtitle="Capitalize asset with book WDV/SLM & IT Act depreciation block"
                            buttonLabel="Add Fixed Asset"
                        >
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    router.post(
                                        '/fixed-assets',
                                        {
                                            company_id: companyId,
                                            branch_id: branchId,
                                            financial_year_id: fyId,
                                            ...assetForm,
                                            category_id: Number(assetForm.category_id || categories[0]?.id),
                                            credit_account_id: Number(assetForm.credit_account_id || accounts[0]?.id),
                                        },
                                        { preserveScroll: true, onSuccess: () => setAssetForm((p) => ({ ...p, asset_code: '', name: '', gross_cost: '' })) }
                                    );
                                }}
                                className="space-y-3"
                            >
                                {categories.length === 0 && (
                                    <div className="flex justify-end">
                                        <button
                                            type="button"
                                            onClick={() => router.post('/fixed-assets/seed-categories', { company_id: companyId }, { preserveScroll: true })}
                                            className={btnOutlineCls}
                                        >
                                            Seed Standard Categories
                                        </button>
                                    </div>
                                )}
                                <div className="grid gap-3 sm:grid-cols-3">
                                    <ErpField label="Asset Category" required>
                                        <select required value={assetForm.category_id || String(categories[0]?.id ?? '')} onChange={(e) => setAssetForm((p) => ({ ...p, category_id: e.target.value }))} className={selectCls}>
                                            {categories.length === 0 && <option value="">Seed categories first</option>}
                                            {categories.map((c: any) => (
                                                <option key={c.id} value={c.id}>{c.name} ({c.default_book_method})</option>
                                            ))}
                                        </select>
                                    </ErpField>
                                    <ErpField label="Asset Code" required>
                                        <input required placeholder="FA-002" value={assetForm.asset_code} onChange={(e) => setAssetForm((p) => ({ ...p, asset_code: e.target.value }))} className={inputCls} />
                                    </ErpField>
                                    <ErpField label="Asset Description" required>
                                        <input required placeholder="CNC Milling Machine" value={assetForm.name} onChange={(e) => setAssetForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                                    </ErpField>
                                    <ErpField label="Gross Cost (₹)" required>
                                        <input type="number" step="0.01" required placeholder="150000" value={assetForm.gross_cost} onChange={(e) => setAssetForm((p) => ({ ...p, gross_cost: e.target.value }))} className={inputCls} />
                                    </ErpField>
                                    <ErpField label="Put to Use Date" required>
                                        <input type="date" required value={assetForm.put_to_use_date} onChange={(e) => setAssetForm((p) => ({ ...p, put_to_use_date: e.target.value, purchase_date: e.target.value }))} className={inputCls} />
                                    </ErpField>
                                    <ErpField label="Paid / Credited Ledger" required>
                                        <select value={assetForm.credit_account_id} onChange={(e) => setAssetForm((p) => ({ ...p, credit_account_id: e.target.value }))} className={selectCls}>
                                            {(cashOrVendorCreditors.length ? cashOrVendorCreditors : accounts).map((a: any) => (
                                                <option key={a.id} value={a.id}>{a.name}</option>
                                            ))}
                                        </select>
                                    </ErpField>
                                </div>
                                <button type="submit" disabled={categories.length === 0} className={btnEmeraldCls}>
                                    Capitalize Fixed Asset
                                </button>
                            </form>
                        </ErpCollapsibleForm>

                        <div className={cardCls}>
                            <h2 className="mb-3 text-sm font-bold text-slate-900">Fixed Asset Register ({assets.length})</h2>
                            <div className="overflow-auto">
                                <table className="w-full text-left text-xs">
                                    <thead className="border-b text-slate-500">
                                        <tr>
                                            <th className="py-1.5">Code</th>
                                            <th>Name</th>
                                            <th>Method</th>
                                            <th>Put to Use</th>
                                            <th className="text-right">Gross</th>
                                            <th className="text-right">Accum Dep</th>
                                            <th className="text-right">NBV</th>
                                            <th>Status</th>
                                            <th className="text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {assets.map((a: any) => (
                                            <tr key={a.id}>
                                                <td className="py-1.5 font-mono font-semibold">{a.asset_code}</td>
                                                <td>{a.name}</td>
                                                <td>{a.book_method}</td>
                                                <td>{a.put_to_use_date}</td>
                                                <td className="text-right font-mono">{fmtINR(a.gross_cost_minor)}</td>
                                                <td className="text-right font-mono text-amber-700">{fmtINR(a.accumulated_dep_book_minor)}</td>
                                                <td className="text-right font-mono font-bold">{fmtINR(a.net_book_value_minor)}</td>
                                                <td>{a.status}</td>
                                                <td className="text-right">
                                                    {a.status === 'ACTIVE' && (
                                                        <div className="inline-flex gap-1">
                                                            <button type="button" onClick={() => setTransferTarget(a)} className="rounded bg-slate-100 px-1.5 py-0.5 font-semibold text-slate-700 cursor-pointer">
                                                                Transfer
                                                            </button>
                                                            <button
                                                                type="button"
                                                                onClick={() => {
                                                                    setImpairTarget(a);
                                                                    setImpairForm((p) => ({ ...p, recoverable_amount: (a.net_book_value_minor / 200).toFixed(2) }));
                                                                }}
                                                                className="rounded bg-amber-100 px-1.5 py-0.5 font-semibold text-amber-800 cursor-pointer"
                                                            >
                                                                Impair
                                                            </button>
                                                            <button
                                                                type="button"
                                                                onClick={() => {
                                                                    setDisposeTarget(a);
                                                                    setDisposeProceeds((a.net_book_value_minor / 100).toFixed(2));
                                                                }}
                                                                className="rounded bg-rose-100 px-1.5 py-0.5 font-semibold text-rose-800 cursor-pointer"
                                                            >
                                                                Dispose
                                                            </button>
                                                        </div>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {assetTab === 'depreciation' && (
                    <div className={`${cardCls} space-y-3`}>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-sm font-bold text-slate-900">Companies Act Books & Income Tax Act WDV Schedule</h2>
                            <div className="flex gap-2">
                                <button
                                    type="button"
                                    onClick={() => router.post('/fixed-assets/depreciate', { company_id: companyId, financial_year_id: fyId, ...depPeriod }, { preserveScroll: true })}
                                    className={btnIndigoCls}
                                >
                                    Run Books Depreciation JV
                                </button>
                                <button
                                    type="button"
                                    onClick={() => router.post('/fixed-assets/depreciate-it', {}, { preserveScroll: true })}
                                    className={btnDarkCls}
                                >
                                    Run IT Act Schedule
                                </button>
                            </div>
                        </div>
                        <div className="grid max-w-md grid-cols-2 gap-3">
                            <ErpField label="Period Start Date">
                                <input type="date" value={depPeriod.period_start} onChange={(e) => setDepPeriod((p) => ({ ...p, period_start: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Period End Date">
                                <input type="date" value={depPeriod.period_end} onChange={(e) => setDepPeriod((p) => ({ ...p, period_end: e.target.value }))} className={inputCls} />
                            </ErpField>
                        </div>
                        <div className="divide-y divide-slate-100 text-xs">
                            {(itDepSchedule?.blocks ?? []).map((b: any) => (
                                <div key={b.block_name} className="flex justify-between py-1.5">
                                    <span className="font-medium">{b.block_name}</span>
                                    <span className="font-mono">Tax Dep: {fmtINR(b.tax_depreciation_minor)} · WDV: {fmtINR(b.closing_wdv_minor)}</span>
                                </div>
                            ))}
                        </div>
                    </div>
                )}

                {assetTab === 'categories' && (
                    <div className="grid gap-4 lg:grid-cols-2">
                        <div className={`${cardCls} space-y-2.5`}>
                            <div className="flex items-center justify-between">
                                <h2 className="text-sm font-bold text-slate-900">Create Custom Asset Category ({categories.length})</h2>
                                <button
                                    type="button"
                                    onClick={() => router.post('/fixed-assets/seed-categories', { company_id: companyId }, { preserveScroll: true })}
                                    className="rounded bg-indigo-50 px-2 py-1 text-[11px] font-bold text-indigo-700 cursor-pointer"
                                >
                                    Seed Defaults
                                </button>
                            </div>
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    router.post('/fixed-assets/categories', {
                                        ...catForm,
                                        useful_life_months: Number(catForm.useful_life_months),
                                        book_rate_bps: Number(catForm.book_rate_bps),
                                        it_act_rate_bps: Number(catForm.it_act_rate_bps),
                                    }, { preserveScroll: true, onSuccess: () => setCatForm((p) => ({ ...p, code: '', name: '' })) });
                                }}
                                className="grid grid-cols-2 gap-2"
                            >
                                <input required placeholder="Code (PLANT)" value={catForm.code} onChange={(e) => setCatForm((p) => ({ ...p, code: e.target.value.toUpperCase() }))} className={inputCls} />
                                <input required placeholder="Category Name" value={catForm.name} onChange={(e) => setCatForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                                <select value={catForm.book_method} onChange={(e) => setCatForm((p) => ({ ...p, book_method: e.target.value }))} className={selectCls}>
                                    <option value="WDV">WDV</option>
                                    <option value="SLM">SLM</option>
                                </select>
                                <input required type="number" placeholder="Life (Months)" value={catForm.useful_life_months} onChange={(e) => setCatForm((p) => ({ ...p, useful_life_months: e.target.value }))} className={inputCls} />
                                <input required type="number" placeholder="Book Rate bps (4000=40%)" value={catForm.book_rate_bps} onChange={(e) => setCatForm((p) => ({ ...p, book_rate_bps: e.target.value }))} className={inputCls} />
                                <input required type="number" placeholder="IT Act Rate bps" value={catForm.it_act_rate_bps} onChange={(e) => setCatForm((p) => ({ ...p, it_act_rate_bps: e.target.value }))} className={inputCls} />
                                <input required placeholder="IT Block Name" value={catForm.it_act_block_name} onChange={(e) => setCatForm((p) => ({ ...p, it_act_block_name: e.target.value }))} className={`${inputCls} col-span-2`} />
                                <button type="submit" className={`${btnDarkCls} col-span-2`}>Save Category</button>
                            </form>
                        </div>

                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                const docId = Number(billCap.document_id || documents[0]?.id);
                                if (!docId) return;
                                router.post(`/documents/${docId}/capitalize-asset`, {
                                    category_id: Number(billCap.category_id || categories[0]?.id),
                                    asset_code: billCap.asset_code,
                                    asset_name: billCap.asset_name,
                                    put_to_use_date: defaultDate,
                                }, { preserveScroll: true });
                            }}
                            className={`${cardCls} space-y-2.5`}
                        >
                            <h2 className="text-sm font-bold text-slate-900">Capitalize Directly From Purchase Bill ({documents.length})</h2>
                            <select value={billCap.document_id || String(documents[0]?.id ?? '')} onChange={(e) => setBillCap((p) => ({ ...p, document_id: e.target.value }))} className={selectCls}>
                                {documents.length === 0 && <option value="">No Purchase Bills</option>}
                                {documents.map((d) => <option key={d.id} value={d.id}>{d.doc_no} · {fmtINR(d.grand_total_minor)}</option>)}
                            </select>
                            <select value={billCap.category_id || String(categories[0]?.id ?? '')} onChange={(e) => setBillCap((p) => ({ ...p, category_id: e.target.value }))} className={selectCls}>
                                {categories.map((c: any) => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </select>
                            <input required placeholder="Asset Code (FA-CAP-01)" value={billCap.asset_code} onChange={(e) => setBillCap((p) => ({ ...p, asset_code: e.target.value }))} className={inputCls} />
                            <input required placeholder="Asset Description" value={billCap.asset_name} onChange={(e) => setBillCap((p) => ({ ...p, asset_name: e.target.value }))} className={inputCls} />
                            <button type="submit" disabled={documents.length === 0 || categories.length === 0} className={`${btnEmeraldCls} w-full`}>Capitalize Purchase Bill</button>
                        </form>
                    </div>
                )}

                {disposeTarget && (
                    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post(
                                    `/fixed-assets/${disposeTarget.id}/dispose`,
                                    {
                                        company_id: companyId,
                                        financial_year_id: fyId,
                                        disposal_date: disposeDate,
                                        proceeds: disposeProceeds,
                                        proceeds_account_id: Number(disposeAccountId || (cashOrVendorCreditors[0] ?? accounts[0])?.id),
                                    },
                                    { preserveScroll: true, onSuccess: () => setDisposeTarget(null) }
                                );
                            }}
                            className="w-full max-w-sm rounded-2xl bg-white p-5 space-y-3"
                        >
                            <h3 className="text-sm font-bold">Dispose Asset: {disposeTarget.asset_code}</h3>
                            <ErpField label="Disposal Date" required>
                                <input type="date" required value={disposeDate} onChange={(e) => setDisposeDate(e.target.value)} className={inputCls} />
                            </ErpField>
                            <ErpField label="Sale Proceeds (₹)" required>
                                <input type="number" step="0.01" required placeholder="Sale Proceeds ₹" value={disposeProceeds} onChange={(e) => setDisposeProceeds(e.target.value)} className={inputCls} />
                            </ErpField>
                            <ErpField label="Proceeds Account" required>
                                <select value={disposeAccountId} onChange={(e) => setDisposeAccountId(e.target.value)} className={selectCls}>
                                    {(cashOrVendorCreditors.length ? cashOrVendorCreditors : accounts).map((a: any) => <option key={a.id} value={a.id}>{a.code} · {a.name}</option>)}
                                </select>
                            </ErpField>
                            <div className="flex justify-end gap-2">
                                <button type="button" onClick={() => setDisposeTarget(null)} className="rounded bg-slate-100 px-3 py-1.5 text-xs cursor-pointer">Cancel</button>
                                <button type="submit" className={btnRoseCls}>Confirm Disposal</button>
                            </div>
                        </form>
                    </div>
                )}

                {impairTarget && (
                    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post(`/fixed-assets/${impairTarget.id}/impair`, impairForm, {
                                    preserveScroll: true,
                                    onSuccess: () => setImpairTarget(null),
                                });
                            }}
                            className="w-full max-w-sm rounded-2xl bg-white p-5 space-y-3"
                        >
                            <h3 className="text-sm font-bold">AS-28 Asset Impairment · {impairTarget.asset_code}</h3>
                            <input type="date" required value={impairForm.impairment_date} onChange={(e) => setImpairForm((p) => ({ ...p, impairment_date: e.target.value }))} className={inputCls} />
                            <input required placeholder="Recoverable Amount ₹" value={impairForm.recoverable_amount} onChange={(e) => setImpairForm((p) => ({ ...p, recoverable_amount: e.target.value }))} className={inputCls} />
                            <input placeholder="Impairment Reason" value={impairForm.reason} onChange={(e) => setImpairForm((p) => ({ ...p, reason: e.target.value }))} className={inputCls} />
                            <div className="flex justify-end gap-2">
                                <button type="button" onClick={() => setImpairTarget(null)} className="rounded bg-slate-100 px-3 py-1.5 text-xs cursor-pointer">Cancel</button>
                                <button type="submit" className={btnAmberCls}>Record Impairment</button>
                            </div>
                        </form>
                    </div>
                )}

                {transferTarget && (
                    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post(
                                    `/fixed-assets/${transferTarget.id}/transfer`,
                                    { company_id: companyId, movement_date: defaultDate, to_branch_id: Number(toBranchId) },
                                    { preserveScroll: true, onSuccess: () => setTransferTarget(null) }
                                );
                            }}
                            className="w-full max-w-sm rounded-2xl bg-white p-5 space-y-3"
                        >
                            <h3 className="text-sm font-bold">Transfer Asset: {transferTarget.asset_code}</h3>
                            <select value={toBranchId} onChange={(e) => setToBranchId(e.target.value)} className={selectCls}>
                                {branches.map((b: any) => (
                                    <option key={b.id} value={b.id}>{b.code} · {b.name}</option>
                                ))}
                            </select>
                            <div className="flex justify-end gap-2">
                                <button type="button" onClick={() => setTransferTarget(null)} className="rounded bg-slate-100 px-3 py-1.5 text-xs cursor-pointer">Cancel</button>
                                <button type="submit" className={btnDarkCls}>Transfer Branch</button>
                            </div>
                        </form>
                    </div>
                )}
            </div>
        );
    }

    const statSummary = payrollSummary?.summary ?? {};
    return (
        <div className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 text-xs">
                <div className={cardCls}>
                    <div className="text-slate-500">Active Employees</div>
                    <div className="mt-1 text-lg font-extrabold text-emerald-700">{statSummary.active_employees_count ?? 0}</div>
                    <div className="text-slate-500">Monthly CTC: {fmtINR(statSummary.monthly_ctc_total_minor ?? 0)}</div>
                </div>
                <div className={cardCls}>
                    <div className="text-slate-500">Latest Gross ({statSummary.latest_period ?? 'N/A'})</div>
                    <div className="mt-1 text-lg font-extrabold text-slate-900">{fmtINR(statSummary.latest_gross_minor ?? 0)}</div>
                    <div className="text-slate-500">Employer Stat: {fmtINR(statSummary.latest_employer_stat_minor ?? 0)}</div>
                </div>
                <div className={cardCls}>
                    <div className="text-slate-500">Latest Net Pay</div>
                    <div className="mt-1 text-lg font-extrabold text-indigo-700">{fmtINR(statSummary.latest_net_pay_minor ?? 0)}</div>
                </div>
                <div className={cardCls}>
                    <div className="text-slate-500">Payroll Runs</div>
                    <div className="mt-1 text-lg font-extrabold text-slate-900">{runs.length} Runs</div>
                    <button
                        type="button"
                        onClick={() => router.post('/payroll/seed-payheads', { company_id: companyId }, { preserveScroll: true })}
                        className="mt-1 text-[11px] font-bold text-indigo-700 hover:underline cursor-pointer"
                    >
                        Seed Statutory Pay Heads
                    </button>
                </div>
            </div>

            <ProSubTabs
                active={payrollTab}
                onChange={(k) => setPayrollTab(k as any)}
                tabs={[
                    { key: 'employees', label: 'Employees & Salary Structure', badge: employees.length },
                    { key: 'runs', label: 'Attendance & Payroll Run', badge: runs.length },
                    { key: 'payslips', label: 'Payslip Register & Statutory Challan', badge: payslips.length },
                ]}
            />

            {payrollTab === 'employees' && (
                <div className="space-y-4">
                    <div className="grid gap-4 lg:grid-cols-2">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/payroll/employees', { company_id: companyId, branch_id: branchId, ...empForm }, {
                                    preserveScroll: true,
                                    onSuccess: () => setEmpForm((p) => ({ ...p, employee_code: '', full_name: '' })),
                                });
                            }}
                            className={`${cardCls} space-y-3`}
                        >
                            <h2 className="text-sm font-bold text-slate-900">Onboard Employee &amp; CTC</h2>
                            <div className="grid grid-cols-2 gap-2.5 items-end">
                                <ErpField label="Employee Code" required>
                                    <input required placeholder="EMP-03" value={empForm.employee_code} onChange={(e) => setEmpForm((p) => ({ ...p, employee_code: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Full Name" required>
                                    <input required placeholder="Aarav Sharma" value={empForm.full_name} onChange={(e) => setEmpForm((p) => ({ ...p, full_name: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Monthly Basic (₹)" required>
                                    <input type="number" step="0.01" required value={empForm.basic_monthly} onChange={(e) => setEmpForm((p) => ({ ...p, basic_monthly: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Date of Joining" required>
                                    <input type="date" required value={empForm.date_of_joining} onChange={(e) => setEmpForm((p) => ({ ...p, date_of_joining: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="TDS Regime">
                                    <select value={empForm.tax_regime} onChange={(e) => setEmpForm((p) => ({ ...p, tax_regime: e.target.value }))} className={selectCls}>
                                        <option value="NEW">New Regime</option>
                                        <option value="OLD">Old Regime</option>
                                    </select>
                                </ErpField>
                                <button type="submit" className={btnEmeraldCls}>Add Employee</button>
                            </div>
                        </form>

                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                const empId = Number(structForm.employee_id || employees[0]?.id);
                                if (!empId) return;
                                router.post(`/payroll/employees/${empId}/structure`, {
                                    effective_from: structForm.effective_from,
                                    basic_monthly: structForm.basic_monthly,
                                    hra_pct: structForm.hra_pct,
                                    special_allowance: structForm.special_allowance,
                                }, { preserveScroll: true });
                            }}
                            className={`${cardCls} space-y-3`}
                        >
                            <h2 className="text-sm font-bold text-slate-900">Revise Employee Salary Structure</h2>
                            <div className="grid grid-cols-2 gap-2.5">
                                <ErpField label="Employee" className="col-span-2">
                                    <select value={structForm.employee_id || String(employees[0]?.id ?? '')} onChange={(e) => setStructForm((p) => ({ ...p, employee_id: e.target.value }))} className={selectCls}>
                                        {employees.map((emp: any) => <option key={emp.id} value={emp.id}>{emp.employee_code} · {emp.full_name}</option>)}
                                    </select>
                                </ErpField>
                                <ErpField label="Effective Date" required>
                                    <input type="date" required value={structForm.effective_from} onChange={(e) => setStructForm((p) => ({ ...p, effective_from: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="New Monthly Basic (₹)" required>
                                    <input type="number" step="0.01" required value={structForm.basic_monthly} onChange={(e) => setStructForm((p) => ({ ...p, basic_monthly: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="HRA (%)">
                                    <input type="number" step="0.5" placeholder="40" value={structForm.hra_pct} onChange={(e) => setStructForm((p) => ({ ...p, hra_pct: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Special Allowance (₹)">
                                    <input type="number" step="0.01" value={structForm.special_allowance} onChange={(e) => setStructForm((p) => ({ ...p, special_allowance: e.target.value }))} className={inputCls} />
                                </ErpField>
                            </div>
                            <button type="submit" disabled={employees.length === 0} className={`${btnIndigoCls} w-full`}>Update Salary Structure</button>
                        </form>
                    </div>

                    <div className={cardCls}>
                        <h3 className="mb-2 text-sm font-bold text-slate-900">Employee Directory ({employees.length})</h3>
                        <div className="divide-y divide-slate-100 text-xs">
                            {employees.map((e: any) => (
                                <div key={e.id} className="flex justify-between py-1.5">
                                    <span className="font-semibold">{e.employee_code} · {e.full_name} ({e.designation})</span>
                                    <span className="font-mono">{e.tax_regime} · Joined {e.date_of_joining}</span>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {payrollTab === 'runs' && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/payroll/attendance', {
                                company_id: companyId,
                                branch_id: branchId,
                                financial_year_id: fyId,
                                ...attForm,
                                employee_id: Number(attForm.employee_id || employees[0]?.id),
                            }, { preserveScroll: true });
                        }}
                        className={`${cardCls} space-y-2`}
                    >
                        <h2 className="text-sm font-bold text-slate-900">Attendance, LOP & Overtime</h2>
                        <div className="grid grid-cols-2 gap-2.5">
                            <ErpField label="Employee" className="col-span-2" required>
                                <select required value={attForm.employee_id || String(employees[0]?.id ?? '')} onChange={(e) => setAttForm((p) => ({ ...p, employee_id: e.target.value }))} className={selectCls}>
                                    {employees.map((emp: any) => <option key={emp.id} value={emp.id}>{emp.employee_code} · {emp.full_name}</option>)}
                                </select>
                            </ErpField>
                            <ErpField label="Pay Period (YYYY-MM)" required>
                                <input required placeholder="2026-04" value={attForm.pay_period} onChange={(e) => setAttForm((p) => ({ ...p, pay_period: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Days Worked" required>
                                <input type="number" step="0.5" required value={attForm.days_worked} onChange={(e) => setAttForm((p) => ({ ...p, days_worked: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="LOP Days">
                                <input type="number" step="0.5" value={attForm.lop_days} onChange={(e) => setAttForm((p) => ({ ...p, lop_days: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Overtime Hours">
                                <input type="number" step="0.5" value={attForm.overtime_hours} onChange={(e) => setAttForm((p) => ({ ...p, overtime_hours: e.target.value }))} className={inputCls} />
                            </ErpField>
                        </div>
                        <button type="submit" disabled={employees.length === 0} className={`${btnDarkCls} w-full`}>Save Attendance</button>
                    </form>

                    <div className={`${cardCls} space-y-3`}>
                        <h2 className="text-sm font-bold text-slate-900">Run Monthly Payroll &amp; Pay Salaries ({runs.length})</h2>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/payroll/runs', { company_id: companyId, financial_year_id: fyId, ...runForm }, { preserveScroll: true });
                            }}
                            className="grid grid-cols-3 gap-2 items-end"
                        >
                            <ErpField label="Pay Period" required>
                                <input required placeholder="2026-04" value={runForm.pay_period} onChange={(e) => setRunForm((p) => ({ ...p, pay_period: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Run Date" required>
                                <input type="date" required value={runForm.run_date} onChange={(e) => setRunForm((p) => ({ ...p, run_date: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <button type="submit" className={btnIndigoCls}>Run Payroll JV</button>
                        </form>
                        <div className="grid grid-cols-2 gap-2 border-t border-slate-100 pt-2">
                            <ErpField label="Disbursement Bank / Cash">
                                <select value={payRunForm.bank_ledger_account_id} onChange={(e) => setPayRunForm((p) => ({ ...p, bank_ledger_account_id: e.target.value }))} className={selectCls}>
                                    {(cashOrVendorCreditors.length ? cashOrVendorCreditors : accounts).map((a: any) => <option key={a.id} value={a.id}>{a.code} · {a.name}</option>)}
                                </select>
                            </ErpField>
                            <ErpField label="Disbursement Date">
                                <input type="date" value={payRunForm.payment_date} onChange={(e) => setPayRunForm((p) => ({ ...p, payment_date: e.target.value }))} className={inputCls} />
                            </ErpField>
                        </div>
                        <div className="divide-y divide-slate-100 text-xs">
                            {runs.map((r: any) => (
                                <div key={r.id} className="flex items-center justify-between py-2">
                                    <div>
                                        <div className="font-semibold">{r.run_no} ({r.pay_period})</div>
                                        <div className="text-slate-500">{fmtINR(r.total_net_pay_minor)} · {r.status}</div>
                                    </div>
                                    {r.status === 'POSTED' && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                router.post(`/payroll/runs/${r.id}/pay`, {
                                                    company_id: companyId,
                                                    bank_ledger_account_id: Number(payRunForm.bank_ledger_account_id || bankAccounts[0]?.account_id || cashOrVendorCreditors[0]?.id),
                                                    payment_date: payRunForm.payment_date,
                                                }, { preserveScroll: true })
                                            }
                                            className={btnEmeraldCls}
                                        >
                                            Pay via Bank
                                        </button>
                                    )}
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {payrollTab === 'payslips' && (
                <div className="grid gap-4 lg:grid-cols-3">
                    <div className={`${cardCls} lg:col-span-2`}>
                        <h2 className="mb-2 text-sm font-bold text-slate-900">Payslip Register ({payslips.length})</h2>
                        <div className="overflow-auto">
                            <table className="w-full text-left text-xs">
                                <thead className="border-b text-slate-500">
                                    <tr>
                                        <th className="py-1.5">Period</th>
                                        <th>Employee</th>
                                        <th className="text-right">Gross</th>
                                        <th className="text-right">PF</th>
                                        <th className="text-right">ESIC/PT</th>
                                        <th className="text-right">TDS</th>
                                        <th className="text-right">Net Pay</th>
                                        <th>Status</th>
                                        <th className="text-right">Print</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {payslips.map((p: any) => (
                                        <tr key={p.id}>
                                            <td className="py-1.5 font-mono">{p.pay_period}</td>
                                            <td>{p.employee?.employee_code} · {p.employee?.full_name}</td>
                                            <td className="text-right font-mono">{fmtINR(p.gross_earnings_minor)}</td>
                                            <td className="text-right font-mono">{fmtINR(p.pf_employee_minor)}</td>
                                            <td className="text-right font-mono">{fmtINR((p.esic_employee_minor ?? 0) + (p.professional_tax_minor ?? 0))}</td>
                                            <td className="text-right font-mono">{fmtINR(p.tds_192_minor)}</td>
                                            <td className="text-right font-mono font-bold text-emerald-700">{fmtINR(p.net_pay_minor)}</td>
                                            <td>{p.payment_status}</td>
                                            <td className="text-right">
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        const html = `<html><body style="font-family:sans-serif;padding:24px"><h2>Statutory Payslip · ${p.pay_period}</h2><p><strong>${p.employee?.full_name ?? ''}</strong> (${p.employee?.employee_code ?? ''})</p><p>Payable Days: ${p.payable_days} / ${p.calendar_days}</p><table border="1" cellspacing="0" cellpadding="6" width="100%"><tr><td>Gross Earnings</td><td>${fmtINR(p.gross_earnings_minor)}</td></tr><tr><td>EPF (EE)</td><td>${fmtINR(p.pf_employee_minor)}</td></tr><tr><td>ESIC + PT</td><td>${fmtINR((p.esic_employee_minor ?? 0) + (p.professional_tax_minor ?? 0))}</td></tr><tr><td>TDS Sec 192</td><td>${fmtINR(p.tds_192_minor)}</td></tr><tr><th>Net Pay</th><th>${fmtINR(p.net_pay_minor)}</th></tr></table></body></html>`;
                                                        setPrintPayslipHtml(html);
                                                    }}
                                                    className="rounded bg-slate-100 px-2 py-0.5 font-semibold text-slate-700 cursor-pointer"
                                                >
                                                    Payslip
                                                </button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/payroll/remit', {
                                company_id: companyId,
                                branch_id: branchId,
                                financial_year_id: fyId,
                                ...remitForm,
                                bank_ledger_account_id: Number(remitForm.bank_ledger_account_id),
                            }, { preserveScroll: true, onSuccess: () => setRemitForm((p) => ({ ...p, amount: '' })) });
                        }}
                        className={`${cardCls} space-y-2.5`}
                    >
                        <h2 className="text-sm font-bold text-slate-900">Remit Statutory Challan</h2>
                        <ErpField label="Statutory Type">
                            <select value={remitForm.statutory_type} onChange={(e) => setRemitForm((p) => ({ ...p, statutory_type: e.target.value }))} className={selectCls}>
                                <option value="EPF">EPF / PF</option>
                                <option value="ESIC">ESIC</option>
                                <option value="PT">Prof. Tax</option>
                                <option value="TDS_192">TDS Sec 192</option>
                            </select>
                        </ErpField>
                        <ErpField label="Bank / Cash Account">
                            <select value={remitForm.bank_ledger_account_id} onChange={(e) => setRemitForm((p) => ({ ...p, bank_ledger_account_id: e.target.value }))} className={selectCls}>
                                {(cashOrVendorCreditors.length ? cashOrVendorCreditors : accounts).map((a: any) => <option key={a.id} value={a.id}>{a.code} · {a.name}</option>)}
                            </select>
                        </ErpField>
                        <ErpField label="Payment Date">
                            <input type="date" required value={remitForm.payment_date} onChange={(e) => setRemitForm((p) => ({ ...p, payment_date: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <ErpField label="Challan Amount (₹)" required>
                            <input type="number" step="0.01" required placeholder="Challan Amount ₹" value={remitForm.amount} onChange={(e) => setRemitForm((p) => ({ ...p, amount: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <ErpField label="Challan Ref" required>
                            <input required placeholder="Challan Ref" value={remitForm.challan_ref} onChange={(e) => setRemitForm((p) => ({ ...p, challan_ref: e.target.value }))} className={inputCls} />
                        </ErpField>
                        <button type="submit" className={`${btnDarkCls} w-full`}>Post Remittance</button>
                    </form>
                </div>
            )}

            {printPayslipHtml && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <div className="w-full max-w-2xl rounded-2xl bg-white p-4 space-y-3">
                        <div className="flex items-center justify-between border-b pb-2">
                            <span className="text-sm font-bold">Payslip Print Preview</span>
                            <div className="flex gap-2">
                                <button type="button" onClick={() => payslipIframeRef.current?.contentWindow?.print()} className={btnDarkCls}>Print</button>
                                <button type="button" onClick={() => setPrintPayslipHtml(null)} className="rounded bg-slate-100 px-3 py-1 text-xs cursor-pointer">Close</button>
                            </div>
                        </div>
                        <iframe ref={payslipIframeRef} srcDoc={printPayslipHtml} className="h-80 w-full rounded border" title="Payslip Preview" />
                    </div>
                </div>
            )}
        </div>
    );
}
