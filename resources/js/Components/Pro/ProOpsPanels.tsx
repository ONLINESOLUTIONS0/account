import React from 'react';
import { router } from '@inertiajs/react';
import { fmtINR } from '../../lib/format';

export function PartiesPanel({ parties }: { parties: any[] }) {
    return (
        <div className="rounded-2xl border border-slate-200 bg-white p-6">
            <h2 className="mb-3 text-base font-bold text-slate-900">Parties, Credit Control & MSME ({parties.length})</h2>
            <table className="w-full text-left text-xs">
                <thead className="border-b text-slate-500">
                    <tr>
                        <th className="py-2">Code</th>
                        <th>Name</th>
                        <th>Type</th>
                        <th>GSTIN</th>
                        <th>Credit Limit</th>
                        <th>MSME</th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {parties.map((p) => (
                        <tr key={p.id}>
                            <td className="py-1.5 font-mono">{p.code}</td>
                            <td className="font-semibold">{p.name}</td>
                            <td>{p.party_type}</td>
                            <td className="font-mono">{p.gstin ?? 'URP'}</td>
                            <td className="font-mono">{fmtINR(p.credit_limit_minor ?? 0)}</td>
                            <td>{p.is_msme ? p.msme_type : '—'}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export function DocumentsPanel({
    companyId,
    documents,
}: {
    companyId: number;
    documents: any[];
}) {
    return (
        <div className="rounded-2xl border border-slate-200 bg-white p-6">
            <h2 className="mb-3 text-base font-bold text-slate-900">Commercial Pipelines & Invoices ({documents.length})</h2>
            <table className="w-full text-left text-xs">
                <thead className="border-b text-slate-500">
                    <tr>
                        <th className="py-2">Doc No</th>
                        <th>Type</th>
                        <th>Party</th>
                        <th>Date</th>
                        <th className="text-right">Total</th>
                        <th>Status</th>
                        <th>e-Invoice</th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {documents.map((d) => (
                        <tr key={d.id}>
                            <td className="py-1.5 font-mono font-semibold">{d.doc_no}</td>
                            <td>{d.doc_type}</td>
                            <td>{d.party?.name ?? '—'}</td>
                            <td>{d.doc_date}</td>
                            <td className="text-right font-mono">{fmtINR(d.grand_total_minor)}</td>
                            <td>{d.status}</td>
                            <td>
                                {d.doc_type === 'TAX_INVOICE' && d.status !== 'DRAFT' && (
                                    <button
                                        type="button"
                                        onClick={() => router.post(`/documents/${d.id}/einvoice`, { company_id: companyId })}
                                        className="rounded bg-indigo-50 px-2 py-0.5 font-semibold text-indigo-700 cursor-pointer"
                                    >
                                        Generate IRN
                                    </button>
                                )}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export function AgingPanel({ arAging, apAging, msmeCompliance }: { arAging: any; apAging: any; msmeCompliance: any }) {
    return (
        <div className="grid gap-4 sm:grid-cols-3">
            <div className="rounded-2xl border border-slate-200 bg-white p-5">
                <div className="text-xs text-slate-500">AR Outstanding</div>
                <div className="mt-1 text-xl font-extrabold text-emerald-700">{fmtINR(arAging?.total_outstanding_minor ?? 0)}</div>
            </div>
            <div className="rounded-2xl border border-slate-200 bg-white p-5">
                <div className="text-xs text-slate-500">AP Outstanding</div>
                <div className="mt-1 text-xl font-extrabold text-rose-700">{fmtINR(apAging?.total_outstanding_minor ?? 0)}</div>
            </div>
            <div className="rounded-2xl border border-slate-200 bg-white p-5">
                <div className="text-xs text-slate-500">MSME 43B(h) Overdue</div>
                <div className="mt-1 text-xl font-extrabold text-amber-700">{fmtINR(msmeCompliance?.total_msme_overdue_minor ?? 0)}</div>
            </div>
        </div>
    );
}

export function InventoryPanel({ items, stockSummary, reorderAlerts }: { items: any[]; stockSummary: any; reorderAlerts: any[] }) {
    return (
        <div className="rounded-2xl border border-slate-200 bg-white p-6 space-y-3">
            <div className="flex items-center justify-between">
                <h2 className="text-base font-bold text-slate-900">Inventory & Valuation ({items.length} SKUs)</h2>
                <span className="text-xs font-bold text-indigo-700">
                    Total: {fmtINR(stockSummary?.total_valuation_minor ?? 0)} · Low Alerts: {reorderAlerts.length}
                </span>
            </div>
            <table className="w-full text-left text-xs">
                <thead className="border-b text-slate-500">
                    <tr>
                        <th className="py-2">SKU</th>
                        <th>Item</th>
                        <th>Unit</th>
                        <th>Method</th>
                        <th className="text-right">Qty</th>
                        <th className="text-right">Value</th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {(stockSummary?.items ?? []).map((it: any) => (
                        <tr key={it.item_id}>
                            <td className="py-1.5 font-mono">{it.sku}</td>
                            <td className="font-semibold">
                                {it.name}
                                {it.below_reorder && (
                                    <span className="ml-1.5 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-800">
                                        LOW
                                    </span>
                                )}
                            </td>
                            <td className="font-mono">{it.unit_code ?? 'PCS'}</td>
                            <td>{it.valuation_method}</td>
                            <td className="text-right font-mono">{Number(it.qty_on_hand)}</td>
                            <td className="text-right font-mono">{fmtINR(it.valuation_minor)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export function TaxPanel({ gstr1, gstr3b, einvoices, form26q, clause44 }: { gstr1: any; gstr3b: any; einvoices: any[]; form26q: any; clause44: any }) {
    const outTaxableMinor = gstr3b?.sup_details?.['3_1_a_outward_taxable']?.txval_minor ?? 0;
    const netCashPayableMinor = gstr3b?.net_tax_summary?.net_cash_payable_minor ?? 0;
    const eligibleItcMinor = gstr3b?.net_tax_summary?.eligible_itc_total_minor ?? 0;

    return (
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 text-xs">
            <div className="rounded-2xl border border-slate-200 bg-white p-5 space-y-1">
                <div className="font-bold text-slate-900">GSTR-1 Outward Supplies</div>
                <div className="mt-2">B2B Buyers: <strong>{gstr1?.b2b?.length ?? 0}</strong></div>
                <div>B2CS Buckets: <strong>{gstr1?.b2cs?.length ?? 0}</strong></div>
                <div>HSN Rows: <strong>{gstr1?.hsn?.data?.length ?? 0}</strong></div>
            </div>
            <div className="rounded-2xl border border-slate-200 bg-white p-5 space-y-1">
                <div className="font-bold text-slate-900">GSTR-3B Liability</div>
                <div className="mt-2">Outward Taxable: <strong>{fmtINR(outTaxableMinor)}</strong></div>
                <div>Eligible ITC: <strong>{fmtINR(eligibleItcMinor)}</strong></div>
                <div>Net Payable: <strong>{fmtINR(netCashPayableMinor)}</strong></div>
            </div>
            <div className="rounded-2xl border border-slate-200 bg-white p-5 space-y-1">
                <div className="font-bold text-slate-900">e-Invoice, TDS 26Q & Clause 44</div>
                <div className="mt-2">IRNs Generated: <strong>{einvoices.length}</strong></div>
                <div>TDS Deducted: <strong>{fmtINR(form26q?.total_tds_deducted_minor ?? 0)}</strong></div>
                <div>Clause 44 Total: <strong>{fmtINR(clause44?.total_expenditure_minor ?? 0)}</strong></div>
            </div>
        </div>
    );
}

export function BankingPanel({ companyId, bankAccounts, brsReport, cheques, upiRequests, fxSummary }: any) {
    return (
        <div className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-3 text-xs">
                <div className="rounded-2xl border border-slate-200 bg-white p-5">
                    <div className="font-bold text-slate-900">Bank Accounts ({bankAccounts.length})</div>
                    {bankAccounts.map((b: any) => (
                        <div key={b.id} className="mt-2 flex items-center justify-between">
                            <span>{b.bank_name}</span>
                            <button
                                type="button"
                                onClick={() => router.post('/bank/auto-brs', { company_id: companyId, bank_account_id: b.id })}
                                className="rounded bg-slate-900 px-2 py-1 text-white cursor-pointer"
                            >
                                Run Auto-BRS
                            </button>
                        </div>
                    ))}
                </div>
                <div className="rounded-2xl border border-slate-200 bg-white p-5">
                    <div className="font-bold text-slate-900">BRS & Cheques</div>
                    <div className="mt-2">BRS Diff: <strong>{fmtINR(brsReport?.reconciliation_difference_minor ?? 0)}</strong></div>
                    <div>Cheques / PDCs: <strong>{cheques.length}</strong></div>
                    <div>UPI Requests: <strong>{upiRequests.length}</strong></div>
                </div>
                <div className="rounded-2xl border border-slate-200 bg-white p-5">
                    <div className="font-bold text-slate-900">Multi-Currency FX</div>
                    <div className="mt-2">Realized Gain/Loss: <strong>{fmtINR(fxSummary?.realized_fx_gain_loss_minor ?? 0)}</strong></div>
                    <div>Unrealized Gain/Loss: <strong>{fmtINR(fxSummary?.unrealized_fx_gain_loss_minor ?? 0)}</strong></div>
                </div>
            </div>
        </div>
    );
}

export function AssetsPayrollPanel({ mode, assetRegister, itDepSchedule, payrollSummary }: any) {
    if (mode === 'assets') {
        return (
            <div className="rounded-2xl border border-slate-200 bg-white p-6 text-xs space-y-2">
                <h2 className="text-base font-bold text-slate-900">Fixed Assets Register & IT Act Depreciation</h2>
                <div>Active Assets: <strong>{assetRegister?.summary?.active_assets_count ?? 0}</strong></div>
                <div>Gross Block: <strong>{fmtINR(assetRegister?.summary?.gross_block_minor ?? 0)}</strong></div>
                <div>Net Book Value: <strong>{fmtINR(assetRegister?.summary?.net_book_value_minor ?? 0)}</strong></div>
                <div>IT Act Depreciation: <strong>{fmtINR(itDepSchedule?.total_it_act_depreciation_minor ?? 0)}</strong></div>
            </div>
        );
    }

    return (
        <div className="rounded-2xl border border-slate-200 bg-white p-6 text-xs space-y-2">
            <h2 className="text-base font-bold text-slate-900">Payroll & Statutory Compliance (EPF/ESIC/PT/TDS)</h2>
            <div>Active Employees: <strong>{payrollSummary?.summary?.active_employees_count ?? 0}</strong></div>
            <div>Monthly CTC Total: <strong>{fmtINR(payrollSummary?.summary?.monthly_ctc_total_minor ?? 0)}</strong></div>
            <div>Latest Net Pay: <strong>{fmtINR(payrollSummary?.summary?.latest_net_pay_minor ?? 0)}</strong></div>
        </div>
    );
}
