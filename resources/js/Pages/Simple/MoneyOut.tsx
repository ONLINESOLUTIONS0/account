import React, { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import AppShell, { type SharedProps } from '../../Components/AppShell';
import { getLabels } from '../../i18n/labels';
import { fmtINR } from '../../lib/format';

export default function MoneyOut({
    vendors,
    cashBankAccounts,
    expenseAccounts,
    apAging,
    defaultDate,
}: {
    vendors: Array<{ id: number; name: string }>;
    cashBankAccounts: Array<{ id: number; code: string; name: string; account_subtype: string }>;
    expenseAccounts: Array<{ id: number; code: string; name: string }>;
    apAging: {
        total_outstanding_minor: number;
        bills: Array<{ document_id: number; doc_no: string; party_name: string; unpaid_minor: number; days_overdue: number }>;
    };
    defaultDate: string;
}) {
    const { auth } = usePage().props as unknown as SharedProps;
    const t = getLabels(auth?.user?.locale);

    const [outType, setOutType] = useState<'EXPENSE' | 'SUPPLIER'>('EXPENSE');
    const [form, setForm] = useState({
        party_id: String(vendors[0]?.id ?? ''),
        expense_account_id: String(expenseAccounts[0]?.id ?? ''),
        cash_or_bank_account_id: String(cashBankAccounts[0]?.id ?? ''),
        amount: '',
        payment_date: defaultDate,
        note: '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        router.post('/simple/money-out', {
            out_type: outType,
            party_id: outType === 'SUPPLIER' ? Number(form.party_id) : null,
            expense_account_id: outType === 'EXPENSE' ? Number(form.expense_account_id) : null,
            cash_or_bank_account_id: Number(form.cash_or_bank_account_id),
            amount: form.amount,
            payment_date: form.payment_date,
            note: form.note,
        });
    };

    return (
        <AppShell title={t.moneyOut}>
            <div className="space-y-5">
                <div className="flex items-center justify-between">
                    <Link
                        href="/simple"
                        className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 hover:text-slate-900"
                    >
                        <ArrowLeft className="h-3.5 w-3.5" />
                        <span>{t.backHome}</span>
                    </Link>
                    <span className="rounded-full bg-amber-50 px-3 py-1 text-xs font-bold text-amber-800">
                        Payable: {fmtINR(apAging.total_outstanding_minor)}
                    </span>
                </div>

                <div className="grid gap-6 lg:grid-cols-2">
                    <form onSubmit={submit} className="space-y-4 rounded-2xl border border-slate-200 bg-white p-6">
                        <div className="flex rounded-xl bg-slate-100 p-1 text-sm font-semibold">
                            <button
                                type="button"
                                onClick={() => setOutType('EXPENSE')}
                                className={`flex-1 rounded-lg py-2 cursor-pointer ${
                                    outType === 'EXPENSE' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
                                }`}
                            >
                                Shop / Office Expense
                            </button>
                            <button
                                type="button"
                                onClick={() => setOutType('SUPPLIER')}
                                className={`flex-1 rounded-lg py-2 cursor-pointer ${
                                    outType === 'SUPPLIER' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
                                }`}
                            >
                                Pay a Supplier
                            </button>
                        </div>

                        {outType === 'EXPENSE' ? (
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-slate-600">Expense Category</label>
                                <select
                                    required
                                    value={form.expense_account_id}
                                    onChange={(e) => setForm((p) => ({ ...p, expense_account_id: e.target.value }))}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                                >
                                    {expenseAccounts.map((a) => (
                                        <option key={a.id} value={a.id}>
                                            {a.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        ) : (
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-slate-600">Supplier Name</label>
                                <select
                                    required
                                    value={form.party_id}
                                    onChange={(e) => setForm((p) => ({ ...p, party_id: e.target.value }))}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                                >
                                    {vendors.length === 0 && <option value="">Add a vendor in Pro Desk first</option>}
                                    {vendors.map((v) => (
                                        <option key={v.id} value={v.id}>
                                            {v.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        )}

                        <div className="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-slate-600">Amount Paid (₹)</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    required
                                    placeholder="1500.00"
                                    value={form.amount}
                                    onChange={(e) => setForm((p) => ({ ...p, amount: e.target.value }))}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-slate-600">Paid From</label>
                                <select
                                    required
                                    value={form.cash_or_bank_account_id}
                                    onChange={(e) => setForm((p) => ({ ...p, cash_or_bank_account_id: e.target.value }))}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                                >
                                    {cashBankAccounts.map((a) => (
                                        <option key={a.id} value={a.id}>
                                            {a.name} ({a.account_subtype})
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <input
                                type="date"
                                required
                                value={form.payment_date}
                                onChange={(e) => setForm((p) => ({ ...p, payment_date: e.target.value }))}
                                className="rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                            />
                            <input
                                placeholder="Short note (e.g. Electricity bill)"
                                value={form.note}
                                onChange={(e) => setForm((p) => ({ ...p, note: e.target.value }))}
                                className="rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                            />
                        </div>

                        <button
                            type="submit"
                            disabled={
                                cashBankAccounts.length === 0 ||
                                (outType === 'SUPPLIER' && (!form.party_id || vendors.length === 0)) ||
                                (outType === 'EXPENSE' && (!form.expense_account_id || expenseAccounts.length === 0))
                            }
                            className="w-full rounded-xl bg-amber-600 py-3 text-sm font-bold text-white hover:bg-amber-700 disabled:opacity-40 cursor-pointer"
                        >
                            Save Payment / Expense
                        </button>
                    </form>

                    <div className="rounded-2xl border border-slate-200 bg-white p-6">
                        <div className="mb-3 flex items-center justify-between">
                            <h2 className="text-base font-bold text-slate-900">Pending Supplier Bills</h2>
                            <span className="text-sm font-extrabold text-rose-700">
                                {fmtINR(apAging.total_outstanding_minor)}
                            </span>
                        </div>
                        <div className="divide-y divide-slate-100">
                            {apAging.bills.length === 0 && (
                                <p className="py-6 text-center text-sm text-slate-500">No supplier payables pending.</p>
                            )}
                            {apAging.bills.map((b) => (
                                <div key={b.document_id} className="flex items-center justify-between py-2.5 text-xs">
                                    <div>
                                        <div className="font-semibold text-slate-900">{b.party_name}</div>
                                        <div className="text-slate-500">{b.doc_no}</div>
                                    </div>
                                    <span className="font-bold text-rose-700">{fmtINR(b.unpaid_minor)}</span>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            </div>
        </AppShell>
    );
}
