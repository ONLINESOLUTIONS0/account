import React from 'react';
import { router, usePage } from '@inertiajs/react';
import { CheckCircle2, FileText, Printer, XCircle } from 'lucide-react';
import { fmtINR } from '../../lib/format';

interface PortalDocumentLine {
    id: number;
    description: string;
    quantity: string;
    unit_price_minor: number;
    line_total_minor: number;
}

interface PortalDocument {
    id: number;
    doc_no: string;
    doc_type: string;
    doc_date: string;
    due_date?: string | null;
    grand_total_minor: number;
    settled_minor: number;
    status: string;
    portal_status?: string | null;
    lines?: PortalDocumentLine[];
}

export default function PartyPortal({
    token,
    portalData,
    error,
}: {
    token: string;
    portalData: {
        party: { id: number; code: string; name: string; gstin?: string | null; phone?: string | null };
        outstanding_minor: number;
        can_accept_quotes?: boolean;
        documents: PortalDocument[];
    } | null;
    error: string | null;
}) {
    const page = usePage().props as { flash?: { success?: string | null; error?: string | null }; errors?: Record<string, string> };
    const flashMsg = page.flash?.success;
    const errList = Object.values(page.errors ?? {}).filter(Boolean);

    const respondQuote = (quoteId: number, decision: 'ACCEPTED' | 'REJECTED') => {
        router.post(`/portal/${token}/quotes/${quoteId}/respond`, { decision }, { preserveScroll: true });
    };

    if (error || !portalData) {
        return (
            <div className="flex min-h-screen items-center justify-center bg-slate-100 p-6">
                <div className="w-full max-w-md rounded-2xl border border-rose-200 bg-white p-6 text-center shadow-sm">
                    <XCircle className="mx-auto h-10 w-10 text-rose-500" />
                    <h1 className="mt-3 text-lg font-bold text-slate-900">Portal Link Unavailable</h1>
                    <p className="mt-2 text-sm text-slate-600">{error ?? 'This customer portal link is invalid or expired.'}</p>
                </div>
            </div>
        );
    }

    const { party, outstanding_minor, documents, can_accept_quotes = true } = portalData;

    return (
        <div className="min-h-screen bg-slate-50 px-4 py-8 text-slate-900">
            <div className="mx-auto max-w-4xl space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
                    <div>
                        <span className="rounded-full bg-indigo-50 px-2.5 py-0.5 text-[11px] font-bold text-indigo-700">
                            Self-Service Party Portal
                        </span>
                        <h1 className="mt-2 text-2xl font-extrabold text-slate-900">{party.name}</h1>
                        <p className="text-xs text-slate-500">
                            Code: {party.code}
                            {party.gstin ? ` · GSTIN: ${party.gstin}` : ''}
                            {party.phone ? ` · ${party.phone}` : ''}
                        </p>
                    </div>
                    <div className="text-right">
                        <div className="text-xs font-semibold uppercase tracking-wide text-slate-500">Total Outstanding Due</div>
                        <div className="text-2xl font-extrabold text-rose-700">{fmtINR(outstanding_minor)}</div>
                        <button
                            type="button"
                            onClick={() => window.print()}
                            className="mt-2 inline-flex items-center gap-1.5 rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer"
                        >
                            <Printer className="h-3.5 w-3.5" />
                            <span>Print Statement</span>
                        </button>
                    </div>
                </div>

                {flashMsg && (
                    <div className="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold text-emerald-900">
                        {flashMsg}
                    </div>
                )}

                {errList.length > 0 && (
                    <div className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-900">
                        {errList.join(' | ')}
                    </div>
                )}

                <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
                    <h2 className="mb-4 flex items-center gap-2 text-base font-bold text-slate-900">
                        <FileText className="h-4 w-4 text-indigo-600" />
                        <span>Invoices, Quotes & Notes ({documents.length})</span>
                    </h2>

                    <div className="space-y-3">
                        {documents.length === 0 && (
                            <p className="py-6 text-center text-sm text-slate-500">No documents issued yet.</p>
                        )}
                        {documents.map((d) => {
                            const dueMinor = Math.max(0, d.grand_total_minor - d.settled_minor);
                            const isQuote = d.doc_type === 'QUOTE';
                            const canActOnQuote =
                                Boolean(can_accept_quotes) &&
                                isQuote &&
                                !d.portal_status &&
                                !['CONVERTED', 'CANCELLED', 'REJECTED'].includes(d.status);

                            return (
                                <div key={d.id} className="rounded-xl border border-slate-200 p-4 text-xs">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <span className="font-mono text-sm font-bold text-slate-900">{d.doc_no}</span>
                                            <span className="ml-2 rounded bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-700">
                                                {d.doc_type}
                                            </span>
                                            <span className="ml-2 text-slate-500">Date: {d.doc_date}</span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <span className="font-bold text-slate-900">{fmtINR(d.grand_total_minor)}</span>
                                            {dueMinor > 0 && d.status !== 'REJECTED' && (
                                                <span className="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">
                                                    Due: {fmtINR(dueMinor)}
                                                </span>
                                            )}
                                            <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-700">
                                                {d.portal_status || d.status}
                                            </span>
                                        </div>
                                    </div>

                                    {d.lines && d.lines.length > 0 && (
                                        <div className="mt-2 border-t border-slate-100 pt-2 text-[11px] text-slate-600 space-y-1">
                                            {d.lines.map((l) => (
                                                <div key={l.id} className="flex justify-between">
                                                    <span>
                                                        {l.description} × {l.quantity}
                                                    </span>
                                                    <span className="font-mono">{fmtINR(l.line_total_minor)}</span>
                                                </div>
                                            ))}
                                        </div>
                                    )}

                                    {canActOnQuote && (
                                        <div className="mt-3 flex gap-2 border-t border-slate-100 pt-2">
                                            <button
                                                type="button"
                                                onClick={() => respondQuote(d.id, 'ACCEPTED')}
                                                className="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 font-bold text-white hover:bg-emerald-700 cursor-pointer"
                                            >
                                                <CheckCircle2 className="h-3.5 w-3.5" />
                                                <span>Accept Quote</span>
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => respondQuote(d.id, 'REJECTED')}
                                                className="inline-flex items-center gap-1 rounded-lg border border-rose-300 bg-rose-50 px-3 py-1.5 font-bold text-rose-700 hover:bg-rose-100 cursor-pointer"
                                            >
                                                <XCircle className="h-3.5 w-3.5" />
                                                <span>Decline Quote</span>
                                            </button>
                                        </div>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                </div>
            </div>
        </div>
    );
}
