import React, { useState } from 'react';
import { CheckCircle2, Copy, ExternalLink, QrCode, Smartphone } from 'lucide-react';
import { fmtINR } from '../../lib/format';

interface UpiRequestData {
    id: number;
    txn_ref: string;
    payee_vpa: string;
    payee_name: string;
    amount_minor: number;
    purpose_note?: string | null;
    upi_uri: string;
    status: string;
    utr_no?: string | null;
    paid_at?: string | null;
    expires_at?: string | null;
    party?: { name: string } | null;
}

export default function UpiPayLink({
    upiRequest,
    companyName,
}: {
    upiRequest: UpiRequestData;
    companyName: string;
}) {
    const [copied, setCopied] = useState(false);

    const copyUri = async () => {
        try {
            await navigator.clipboard.writeText(upiRequest.upi_uri);
            setCopied(true);
            setTimeout(() => setCopied(false), 2000);
        } catch {
            setCopied(false);
        }
    };

    const isPaid = upiRequest.status === 'PAID';
    const isClosed = isPaid || ['EXPIRED', 'CANCELLED'].includes(upiRequest.status);

    return (
        <div className="flex min-h-screen items-center justify-center bg-gradient-to-br from-slate-900 via-slate-800 to-emerald-950 p-4">
            <div className="w-full max-w-md rounded-3xl border border-slate-200 bg-white p-6 shadow-2xl space-y-5">
                <div className="flex items-start justify-between border-b border-slate-100 pb-4">
                    <div>
                        <div className="text-xs font-bold uppercase tracking-wide text-emerald-700">{companyName}</div>
                        <h1 className="mt-1 text-xl font-extrabold text-slate-900">UPI Payment Request</h1>
                        {upiRequest.party && (
                            <p className="text-xs text-slate-500">Customer: {upiRequest.party.name}</p>
                        )}
                    </div>
                    <span
                        className={`rounded-full px-2.5 py-1 text-[11px] font-bold ${
                            isPaid ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900'
                        }`}
                    >
                        {upiRequest.status}
                    </span>
                </div>

                <div className="rounded-2xl bg-slate-50 p-4 text-center">
                    <div className="text-xs font-semibold text-slate-500">Amount Payable</div>
                    <div className="mt-1 text-3xl font-extrabold text-slate-900">{fmtINR(upiRequest.amount_minor)}</div>
                    {upiRequest.purpose_note && (
                        <div className="mt-1 text-xs text-slate-600">{upiRequest.purpose_note}</div>
                    )}
                </div>

                <div className="space-y-2 rounded-2xl border border-slate-200 p-4 text-xs">
                    <div className="flex justify-between">
                        <span className="text-slate-500">Payee VPA</span>
                        <span className="font-mono font-bold text-slate-900">{upiRequest.payee_vpa}</span>
                    </div>
                    <div className="flex justify-between">
                        <span className="text-slate-500">Reference No</span>
                        <span className="font-mono text-slate-800">{upiRequest.txn_ref}</span>
                    </div>
                    {upiRequest.utr_no && (
                        <div className="flex justify-between text-emerald-700 font-bold">
                            <span>Settled UTR</span>
                            <span className="font-mono">{upiRequest.utr_no}</span>
                        </div>
                    )}
                    {upiRequest.paid_at && (
                        <div className="flex justify-between text-slate-600">
                            <span>Paid At</span>
                            <span className="font-mono">{new Date(upiRequest.paid_at).toLocaleString()}</span>
                        </div>
                    )}
                    {!isPaid && upiRequest.expires_at && (
                        <div className="flex justify-between text-slate-500">
                            <span>Expires At</span>
                            <span className="font-mono">{new Date(upiRequest.expires_at).toLocaleString()}</span>
                        </div>
                    )}
                </div>

                {isPaid ? (
                    <div className="flex items-center justify-center gap-2 rounded-xl bg-emerald-50 py-3 text-sm font-bold text-emerald-800">
                        <CheckCircle2 className="h-5 w-5" />
                        <span>Payment Received &amp; Recorded</span>
                    </div>
                ) : isClosed ? (
                    <div className="rounded-xl bg-rose-50 py-3 text-center text-sm font-bold text-rose-700">
                        This payment link is {upiRequest.status} and can no longer accept payments.
                    </div>
                ) : (
                    <div className="space-y-2">
                        <a
                            href={upiRequest.upi_uri}
                            className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 py-3 text-sm font-bold text-white hover:bg-emerald-700"
                        >
                            <Smartphone className="h-4 w-4" />
                            <span>Pay via UPI App (GPay / PhonePe / Paytm)</span>
                            <ExternalLink className="h-3.5 w-3.5" />
                        </a>
                        <button
                            type="button"
                            onClick={copyUri}
                            className="inline-flex w-full items-center justify-center gap-2 rounded-xl border border-slate-300 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                        >
                            <Copy className="h-3.5 w-3.5" />
                            <span>{copied ? 'UPI Intent URI Copied!' : 'Copy UPI Intent URI'}</span>
                        </button>
                        <div className="flex items-center gap-2 rounded-xl bg-slate-100 p-2.5 text-[10px] font-mono text-slate-600 break-all">
                            <QrCode className="h-4 w-4 shrink-0 text-slate-500" />
                            <span>{upiRequest.upi_uri}</span>
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
}
