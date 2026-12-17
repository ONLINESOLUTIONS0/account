import React, { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, MessageCircle } from 'lucide-react';
import AppShell, { type SharedProps } from '../../Components/AppShell';
import { getLabels } from '../../i18n/labels';
import { buildWhatsAppShareUrl, fmtINR } from '../../lib/format';

export default function MoneyIn({
    customers,
    cashBankAccounts,
    arAging,
    defaultDate,
}: {
    customers: Array<{ id: number; name: string; phone: string | null }>;
    cashBankAccounts: Array<{ id: number; code: string; name: string; account_subtype: string }>;
    arAging: {
        total_outstanding_minor: number;
        bills: Array<{ document_id: number; doc_no: string; party_id?: number; party_name: string; unpaid_minor: number; days_overdue: number }>;
    };
    defaultDate: string;
}) {
    const { auth, tenant } = usePage().props as unknown as SharedProps;
    const t = getLabels(auth?.user?.locale);

    const [form, setForm] = useState({
        party_id: String(customers[0]?.id ?? ''),
        account_id: String(cashBankAccounts[0]?.id ?? ''),
        amount: '',
        settlement_date: defaultDate,
        reference_no: '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        router.post('/simple/money-in', {
            party_id: Number(form.party_id),
            account_id: Number(form.account_id),
            amount: form.amount,
            settlement_date: form.settlement_date,
            reference_no: form.reference_no || null,
        });
    };

    return (
        <AppShell title={t.moneyIn}>
            <div className="space-y-5">
                <div className="flex items-center justify-between">
                    <Link
                        href="/simple"
                        className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 hover:text-slate-900"
                    >
                        <ArrowLeft className="h-3.5 w-3.5" />
                        <span>{t.backHome}</span>
                    </Link>
                    <span className="rounded-full bg-sky-50 px-3 py-1 text-xs font-bold text-sky-800">
                        Receivable: {fmtINR(arAging.total_outstanding_minor)}
                    </span>
                </div>

                <div className="grid gap-6 lg:grid-cols-2">
                    <form onSubmit={submit} className="space-y-4 rounded-2xl border border-slate-200 bg-white p-6">
                        <h2 className="text-base font-bold text-slate-900">Record Customer Payment</h2>
                        <div>
                            <label className="mb-1 block text-xs font-semibold text-slate-600">Who Paid You?</label>
                            <select
                                required
                                value={form.party_id}
                                onChange={(e) => setForm((p) => ({ ...p, party_id: e.target.value }))}
                                className="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                            >
                                {customers.length === 0 && <option value="">Add a customer first</option>}
                                {customers.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-slate-600">Amount Received (₹)</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    required
                                    placeholder="5000.00"
                                    value={form.amount}
                                    onChange={(e) => setForm((p) => ({ ...p, amount: e.target.value }))}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-slate-600">Where Received?</label>
                                <select
                                    required
                                    value={form.account_id}
                                    onChange={(e) => setForm((p) => ({ ...p, account_id: e.target.value }))}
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
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-slate-600">Date</label>
                                <input
                                    type="date"
                                    required
                                    value={form.settlement_date}
                                    onChange={(e) => setForm((p) => ({ ...p, settlement_date: e.target.value }))}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-slate-600">UPI / UTR / Ref (Optional)</label>
                                <input
                                    placeholder="UTR123456"
                                    value={form.reference_no}
                                    onChange={(e) => setForm((p) => ({ ...p, reference_no: e.target.value }))}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                                />
                            </div>
                        </div>

                        <button
                            type="submit"
                            disabled={customers.length === 0 || cashBankAccounts.length === 0 || !form.party_id || !form.account_id}
                            className="w-full rounded-xl bg-sky-600 py-3 text-sm font-bold text-white hover:bg-sky-700 disabled:opacity-40 cursor-pointer"
                        >
                            Save Money Received (Auto-Settle Oldest Bills)
                        </button>
                    </form>

                    <div className="rounded-2xl border border-slate-200 bg-white p-6">
                        <div className="mb-3 flex items-center justify-between">
                            <h2 className="text-base font-bold text-slate-900">Pending to Receive</h2>
                            <span className="text-sm font-extrabold text-emerald-700">
                                {fmtINR(arAging.total_outstanding_minor)}
                            </span>
                        </div>
                        <div className="divide-y divide-slate-100">
                            {arAging.bills.length === 0 && (
                                <p className="py-6 text-center text-sm text-slate-500">All customer bills are paid!</p>
                            )}
                            {arAging.bills.map((b) => (
                                <div key={b.document_id} className="flex items-center justify-between py-2.5 text-xs">
                                    <div>
                                        <div className="font-semibold text-slate-900">{b.party_name}</div>
                                        <div className="text-slate-500">
                                            {b.doc_no} · {b.days_overdue > 0 ? `${b.days_overdue} days overdue` : 'Due'}
                                        </div>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <span className="font-bold text-slate-900">{fmtINR(b.unpaid_minor)}</span>
                                        <a
                                            href={buildWhatsAppShareUrl(
                                                customers.find((c) => c.id === b.party_id || c.name === b.party_name)?.phone ?? null,
                                                `Reminder from ${tenant?.company?.name ?? 'LedgerCraft'}: Bill ${b.doc_no} balance ${fmtINR(b.unpaid_minor)} is pending.`
                                            )}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex items-center gap-1 rounded-lg bg-emerald-100 px-2 py-1 font-semibold text-emerald-800"
                                        >
                                            <MessageCircle className="h-3 w-3" />
                                            <span>Remind</span>
                                        </a>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            </div>
        </AppShell>
    );
}
