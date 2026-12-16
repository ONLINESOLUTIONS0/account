import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { fmtINR } from '../../lib/format';
import { btnDarkCls, btnEmeraldCls, btnIndigoCls, btnRoseCls, cardCls, inputCls, selectCls } from './proUi';

export function ProEnterprisePanel({
    companyId,
    branchId,
    fyId,
    enterpriseSummary,
    documents = [],
}: {
    companyId: number;
    branchId: number;
    fyId: number;
    enterpriseSummary: any;
    documents?: any[];
}) {
    const roles = enterpriseSummary?.roles ?? [];
    const userRoles = enterpriseSummary?.user_roles ?? [];
    const approvals = enterpriseSummary?.approval_requests ?? [];
    const udfs = enterpriseSummary?.udfs ?? [];
    const printTemplates = enterpriseSummary?.print_templates ?? [];
    const webhooks = enterpriseSummary?.webhooks ?? [];
    const backupProviders = enterpriseSummary?.backup_providers ?? [];
    const backupDestinations = enterpriseSummary?.backup_destinations ?? [];
    const backups = enterpriseSummary?.backups ?? [];
    const dpdpRequests = enterpriseSummary?.dpdp_requests ?? [];

    const [selectedDestIds, setSelectedDestIds] = useState<number[]>(() =>
        backupDestinations.slice(0, 1).map((d: any) => d.id)
    );
    const [backupFormat, setBackupFormat] = useState<'JSON_BUNDLE' | 'SQL_DUMP'>('JSON_BUNDLE');
    const [backupPassphrase, setBackupPassphrase] = useState('');
    const [destForm, setDestForm] = useState({
        provider_type: 'GOOGLE_DRIVE',
        name: '',
        folder_or_bucket: '',
        region: 'ap-south-1',
        endpoint_url: '',
        access_token: '',
    });
    const [udfForm, setUdfForm] = useState({
        target_entity: 'COMMERCIAL_DOCUMENT',
        field_key: '',
        label: '',
        field_type: 'TEXT',
    });
    const [tplForm, setTplForm] = useState({
        template_code: 'CUSTOM_INV_A4',
        name: 'Branded A4 Tax Invoice',
        doc_type: 'TAX_INVOICE',
        paper_size: 'A4',
        accent_color: '#059669',
    });
    const [roleForm, setRoleForm] = useState({ actor_identifier: '', role_code: 'ACCOUNTANT' });
    const [ruleForm, setRuleForm] = useState({ entity_type: 'VOUCHER', min_amount: '50000', required_role_code: 'APPROVER' });
    const [webhookForm, setWebhookForm] = useState({ name: '', target_url: '', events: 'voucher.posted,invoice.created' });
    const [tallyXmlText, setTallyXmlText] = useState('');
    const [partiesCsvText, setPartiesCsvText] = useState('');
    const [dpdpForm, setDpdpForm] = useState({ subject_type: 'PARTY', subject_id: '', reason: '' });
    const [printHtmlPreview, setPrintHtmlPreview] = useState<string | null>(null);

    const openDocPrint = async (docId: number) => {
        const res = await fetch(`/documents/${docId}/print`, { headers: { Accept: 'application/json' } });
        if (res.ok) {
            const json = await res.json();
            setPrintHtmlPreview(json?.data?.html ?? null);
        }
    };

    const toggleDest = (id: number) =>
        setSelectedDestIds((p) => (p.includes(id) ? p.filter((x) => x !== id) : [...p, id]));

    return (
        <div className="space-y-4">
            {/* Cash Flow Direct, Funds Flow, Governance Counts */}
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 text-xs">
                <div className={cardCls}>
                    <div className="text-slate-500">Direct Cash Flow Net</div>
                    <div className="mt-1 text-lg font-extrabold text-emerald-700">
                        {fmtINR(enterpriseSummary?.cash_flow_direct?.net_direct_cash_flow_minor ?? 0)}
                    </div>
                    <div className="text-slate-500">
                        In: {fmtINR(enterpriseSummary?.cash_flow_direct?.total_cash_receipts_minor ?? 0)} · Out: {fmtINR(enterpriseSummary?.cash_flow_direct?.total_cash_payments_minor ?? 0)}
                    </div>
                </div>
                <div className={cardCls}>
                    <div className="text-slate-500">Funds Flow Working Cap Delta</div>
                    <div className="mt-1 text-lg font-extrabold text-indigo-700">
                        {fmtINR(enterpriseSummary?.funds_flow?.net_working_capital_change_minor ?? 0)}
                    </div>
                    <div className="text-slate-500">
                        Sources: {fmtINR(enterpriseSummary?.funds_flow?.sources_of_funds_minor ?? 0)}
                    </div>
                </div>
                <div className={cardCls}>
                    <div className="text-slate-500">RBAC Roles & Approvals</div>
                    <div className="mt-1 text-lg font-extrabold text-slate-900">
                        {roles.length} Roles · {approvals.filter((a: any) => a.status === 'PENDING').length} Pending
                    </div>
                    <div className="text-slate-500">{udfs.length} UDFs · {printTemplates.length} Print Templates</div>
                </div>
                <div className={cardCls}>
                    <div className="text-slate-500">Backups, Hooks & DPDP</div>
                    <div className="mt-1 text-lg font-extrabold text-slate-900">
                        {backups.length} Backups · {webhooks.length} Hooks
                    </div>
                    <div className="text-slate-500">DPDP Pseudonymizations: {dpdpRequests.length}</div>
                </div>
            </div>

            {/* Maker-Checker Queue + RBAC Roles */}
            <div className="grid gap-4 lg:grid-cols-2">
                <div className={`${cardCls} space-y-3`}>
                    <h2 className="text-sm font-bold text-slate-900">Maker-Checker Approval Queue & Rules</h2>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/enterprise/approval-rules', { company_id: companyId, ...ruleForm }, { preserveScroll: true });
                        }}
                        className="grid grid-cols-4 gap-1.5"
                    >
                        <select value={ruleForm.entity_type} onChange={(e) => setRuleForm((p) => ({ ...p, entity_type: e.target.value }))} className={selectCls}>
                            <option value="VOUCHER">Voucher</option>
                            <option value="COMMERCIAL_DOCUMENT">Document</option>
                        </select>
                        <input
                            required
                            placeholder="Min ₹"
                            value={ruleForm.min_amount}
                            onChange={(e) => setRuleForm((p) => ({ ...p, min_amount: e.target.value }))}
                            className={inputCls}
                        />
                        <input
                            required
                            placeholder="Role (APPROVER)"
                            value={ruleForm.required_role_code}
                            onChange={(e) => setRuleForm((p) => ({ ...p, required_role_code: e.target.value }))}
                            className={inputCls}
                        />
                        <button type="submit" className={btnDarkCls}>Add Rule</button>
                    </form>
                    <div className="max-h-40 overflow-auto divide-y divide-slate-100 text-xs">
                        {approvals.length === 0 && <p className="py-3 text-slate-500">No pending approval requests.</p>}
                        {approvals.map((req: any) => (
                            <div key={req.id} className="flex items-center justify-between py-2">
                                <div>
                                    <div className="font-semibold">{req.entity_type} #{req.entity_id} · {fmtINR(req.amount_minor)}</div>
                                    <div className="text-slate-500">By {req.requested_by} · {req.status}</div>
                                </div>
                                {req.status === 'PENDING' && (
                                    <div className="flex gap-1">
                                        <button
                                            type="button"
                                            onClick={() => router.post(`/enterprise/approvals/${req.id}/review`, { company_id: companyId, decision: 'APPROVED' }, { preserveScroll: true })}
                                            className="rounded bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-800 cursor-pointer"
                                        >
                                            Approve
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => router.post(`/enterprise/approvals/${req.id}/review`, { company_id: companyId, decision: 'REJECTED' }, { preserveScroll: true })}
                                            className="rounded bg-rose-100 px-2 py-0.5 font-semibold text-rose-800 cursor-pointer"
                                        >
                                            Reject
                                        </button>
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>
                </div>

                <div className={`${cardCls} space-y-3`}>
                    <div className="flex items-center justify-between">
                        <h2 className="text-sm font-bold text-slate-900">RBAC Roles & User Assignment</h2>
                        <button
                            type="button"
                            onClick={() => router.post('/enterprise/roles/seed', { company_id: companyId }, { preserveScroll: true })}
                            className="rounded bg-indigo-50 px-2.5 py-1 text-[11px] font-bold text-indigo-700 cursor-pointer"
                        >
                            Seed 6 Standard Roles
                        </button>
                    </div>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/enterprise/roles/assign', { company_id: companyId, ...roleForm }, { preserveScroll: true, onSuccess: () => setRoleForm((p) => ({ ...p, actor_identifier: '' })) });
                        }}
                        className="grid grid-cols-3 gap-2"
                    >
                        <input
                            required
                            placeholder="User Email / Actor"
                            value={roleForm.actor_identifier}
                            onChange={(e) => setRoleForm((p) => ({ ...p, actor_identifier: e.target.value }))}
                            className={inputCls}
                        />
                        <select value={roleForm.role_code} onChange={(e) => setRoleForm((p) => ({ ...p, role_code: e.target.value }))} className={selectCls}>
                            {(roles.length ? roles : [{ role_code: 'ADMIN' }, { role_code: 'CA_AUDITOR' }, { role_code: 'APPROVER' }, { role_code: 'ACCOUNTANT' }, { role_code: 'POS_CASHIER' }, { role_code: 'VIEWER' }]).map((r: any) => (
                                <option key={r.role_code} value={r.role_code}>{r.role_code}</option>
                            ))}
                        </select>
                        <button type="submit" className={btnDarkCls}>Assign Role</button>
                    </form>
                    <div className="max-h-32 overflow-auto divide-y divide-slate-100 text-xs">
                        {userRoles.map((ur: any) => (
                            <div key={ur.id} className="flex justify-between py-1">
                                <span className="font-medium">{ur.actor_identifier}</span>
                                <span className="font-mono font-bold text-indigo-700">{ur.role?.role_code}</span>
                            </div>
                        ))}
                    </div>
                </div>
            </div>

            {/* Multi-Cloud Backups + Tally/CSV Imports */}
            <div className="grid gap-4 lg:grid-cols-2">
                <div className={`${cardCls} space-y-3`}>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="text-sm font-bold text-slate-900">Multi-Cloud & Encrypted MySQL Backups</h2>
                        <div className="flex gap-1.5">
                            <button
                                type="button"
                                onClick={() => router.post('/enterprise/backups', { company_id: companyId }, { preserveScroll: true })}
                                className={btnEmeraldCls}
                            >
                                Quick Local Backup
                            </button>
                            <button
                                type="button"
                                onClick={() =>
                                    router.post('/enterprise/backups/multi', {
                                        company_id: companyId,
                                        destination_ids: selectedDestIds,
                                        format: backupFormat,
                                        encryption_passphrase: backupPassphrase || null,
                                    }, { preserveScroll: true })
                                }
                                className={btnIndigoCls}
                            >
                                Multi-Target ({selectedDestIds.length || 1})
                            </button>
                        </div>
                    </div>

                    <div className="grid grid-cols-2 gap-2">
                        <select value={backupFormat} onChange={(e) => setBackupFormat(e.target.value as 'JSON_BUNDLE' | 'SQL_DUMP')} className={selectCls}>
                            <option value="JSON_BUNDLE">JSON Snapshot (.json)</option>
                            <option value="SQL_DUMP">SQL Dump (.sql)</option>
                        </select>
                        <input
                            type="password"
                            placeholder="Optional AES-256 Passphrase"
                            value={backupPassphrase}
                            onChange={(e) => setBackupPassphrase(e.target.value)}
                            className={inputCls}
                        />
                    </div>

                    {backupDestinations.length > 0 && (
                        <div className="grid grid-cols-2 gap-1.5 text-xs">
                            {backupDestinations.map((d: any) => (
                                <label key={d.id} className="flex items-center gap-1.5 rounded border border-slate-200 p-1.5 cursor-pointer">
                                    <input type="checkbox" checked={selectedDestIds.includes(d.id)} onChange={() => toggleDest(d.id)} />
                                    <span className="truncate">{d.name} ({d.provider_type})</span>
                                </label>
                            ))}
                        </div>
                    )}

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/enterprise/backup-destinations', { company_id: companyId, ...destForm }, {
                                preserveScroll: true,
                                onSuccess: () => setDestForm((p) => ({ ...p, name: '', access_token: '' })),
                            });
                        }}
                        className="grid grid-cols-3 gap-1.5 border-t border-slate-200 pt-2"
                    >
                        <select value={destForm.provider_type} onChange={(e) => setDestForm((p) => ({ ...p, provider_type: e.target.value }))} className={selectCls}>
                            {backupProviders.map((p: any) => (
                                <option key={p.code} value={p.code}>{p.name}</option>
                            ))}
                        </select>
                        <input required placeholder="Target Name" value={destForm.name} onChange={(e) => setDestForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                        <input placeholder="Bucket / Folder" value={destForm.folder_or_bucket} onChange={(e) => setDestForm((p) => ({ ...p, folder_or_bucket: e.target.value }))} className={inputCls} />
                        <input placeholder="OAuth Token / Endpoint URL" value={destForm.access_token} onChange={(e) => setDestForm((p) => ({ ...p, access_token: e.target.value }))} className={`${inputCls} col-span-2`} />
                        <button type="submit" className={btnDarkCls}>Add Cloud Target</button>
                    </form>

                    <div className="max-h-36 overflow-auto divide-y divide-slate-100 text-xs">
                        {backups.map((b: any) => (
                            <div key={b.id} className="flex items-center justify-between py-1.5 font-mono">
                                <span>{b.backup_no} [{b.provider_type}] · {b.status}</span>
                                <div className="flex gap-2">
                                    <button
                                        type="button"
                                        onClick={() => router.post(`/enterprise/backups/${b.id}/verify`, { company_id: companyId }, { preserveScroll: true })}
                                        className="font-sans font-semibold text-indigo-700 hover:underline cursor-pointer"
                                    >
                                        Verify
                                    </button>
                                    <a href={`/enterprise/backups/${b.id}/download`} className="font-sans font-semibold text-emerald-700 hover:underline">
                                        Download
                                    </a>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>

                {/* UDFs, Print Studio, Webhooks, Migration Importers */}
                <div className={`${cardCls} space-y-3`}>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="text-sm font-bold text-slate-900">UDFs, Print Studio, Webhooks & Data Migration</h2>
                        <div className="flex gap-1.5 text-xs">
                            {documents[0] && (
                                <button type="button" onClick={() => openDocPrint(documents[0].id)} className={btnDarkCls}>
                                    Print Sample ({documents[0].doc_no})
                                </button>
                            )}
                            <a href="/api/v1/openapi.json" target="_blank" rel="noreferrer" className="rounded-lg border border-slate-300 px-2.5 py-1.5 font-semibold text-slate-700">
                                OpenAPI 3.1
                            </a>
                        </div>
                    </div>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/enterprise/udfs', { company_id: companyId, ...udfForm }, {
                                preserveScroll: true,
                                onSuccess: () => setUdfForm((p) => ({ ...p, field_key: '', label: '' })),
                            });
                        }}
                        className="grid grid-cols-4 gap-1.5"
                    >
                        <input required placeholder="Key (po_ref)" value={udfForm.field_key} onChange={(e) => setUdfForm((p) => ({ ...p, field_key: e.target.value }))} className={inputCls} />
                        <input required placeholder="Label" value={udfForm.label} onChange={(e) => setUdfForm((p) => ({ ...p, label: e.target.value }))} className={inputCls} />
                        <select value={udfForm.field_type} onChange={(e) => setUdfForm((p) => ({ ...p, field_type: e.target.value }))} className={selectCls}>
                            <option value="TEXT">TEXT</option>
                            <option value="NUMBER">NUMBER</option>
                            <option value="DATE">DATE</option>
                        </select>
                        <button type="submit" className={btnEmeraldCls}>Add UDF</button>
                    </form>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/enterprise/print-templates', {
                                company_id: companyId,
                                template_code: tplForm.template_code,
                                name: tplForm.name,
                                doc_type: tplForm.doc_type,
                                paper_size: tplForm.paper_size,
                                style_json: { accent_color: tplForm.accent_color, font: 'Inter', show_border: true },
                            }, { preserveScroll: true });
                        }}
                        className="grid grid-cols-4 gap-1.5"
                    >
                        <input required placeholder="Tpl Code" value={tplForm.template_code} onChange={(e) => setTplForm((p) => ({ ...p, template_code: e.target.value }))} className={inputCls} />
                        <input required placeholder="Template Name" value={tplForm.name} onChange={(e) => setTplForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                        <select value={tplForm.paper_size} onChange={(e) => setTplForm((p) => ({ ...p, paper_size: e.target.value }))} className={selectCls}>
                            <option value="A4">A4</option>
                            <option value="A5">A5</option>
                            <option value="THERMAL_80MM">80mm</option>
                        </select>
                        <button type="submit" className={btnDarkCls}>Save Tpl</button>
                    </form>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/enterprise/webhooks', {
                                company_id: companyId,
                                name: webhookForm.name,
                                target_url: webhookForm.target_url,
                                events: webhookForm.events.split(',').map((s) => s.trim()).filter(Boolean),
                            }, { preserveScroll: true, onSuccess: () => setWebhookForm((p) => ({ ...p, name: '', target_url: '' })) });
                        }}
                        className="grid grid-cols-3 gap-1.5"
                    >
                        <input required placeholder="Webhook Name" value={webhookForm.name} onChange={(e) => setWebhookForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                        <input required type="url" placeholder="https://..." value={webhookForm.target_url} onChange={(e) => setWebhookForm((p) => ({ ...p, target_url: e.target.value }))} className={inputCls} />
                        <button type="submit" className={btnIndigoCls}>Add Webhook</button>
                    </form>

                    <div className="grid gap-2 sm:grid-cols-2 border-t border-slate-200 pt-2">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/enterprise/imports/tally-xml', {
                                    company_id: companyId,
                                    branch_id: branchId,
                                    financial_year_id: fyId,
                                    xml_content: tallyXmlText,
                                }, { preserveScroll: true, onSuccess: () => setTallyXmlText('') });
                            }}
                            className="space-y-1.5"
                        >
                            <textarea
                                rows={2}
                                required
                                placeholder="Paste Tally XML (<ENVELOPE>...)"
                                value={tallyXmlText}
                                onChange={(e) => setTallyXmlText(e.target.value)}
                                className={`${inputCls} font-mono`}
                            />
                            <button type="submit" className={`${btnDarkCls} w-full`}>Import Tally XML</button>
                        </form>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/enterprise/imports/parties-csv', {
                                    company_id: companyId,
                                    csv_content: partiesCsvText,
                                }, { preserveScroll: true, onSuccess: () => setPartiesCsvText('') });
                            }}
                            className="space-y-1.5"
                        >
                            <textarea
                                rows={2}
                                required
                                placeholder="Code,Name,Type,GSTIN,Limit,Days"
                                value={partiesCsvText}
                                onChange={(e) => setPartiesCsvText(e.target.value)}
                                className={`${inputCls} font-mono`}
                            />
                            <button type="submit" className={`${btnEmeraldCls} w-full`}>Import Parties CSV</button>
                        </form>
                    </div>
                </div>
            </div>

            {/* DPDP Act PII Pseudonymization */}
            <div className={cardCls}>
                <h2 className="text-sm font-bold text-slate-900">
                    DPDP Act PII Pseudonymization (Preserves 8-Year Ledger & Hash Chain)
                </h2>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.post('/enterprise/dpdp/pseudonymize', {
                            company_id: companyId,
                            subject_type: dpdpForm.subject_type,
                            subject_id: Number(dpdpForm.subject_id),
                            reason: dpdpForm.reason,
                        });
                    }}
                    className="mt-3 grid gap-2 sm:grid-cols-4"
                >
                    <select value={dpdpForm.subject_type} onChange={(e) => setDpdpForm((p) => ({ ...p, subject_type: e.target.value }))} className={selectCls}>
                        <option value="PARTY">Party</option>
                        <option value="EMPLOYEE">Employee</option>
                        <option value="USER">User</option>
                    </select>
                    <input
                        type="number"
                        required
                        placeholder="Subject ID"
                        value={dpdpForm.subject_id}
                        onChange={(e) => setDpdpForm((p) => ({ ...p, subject_id: e.target.value }))}
                        className={inputCls}
                    />
                    <input
                        required
                        placeholder="Erasure Request Reason"
                        value={dpdpForm.reason}
                        onChange={(e) => setDpdpForm((p) => ({ ...p, reason: e.target.value }))}
                        className={inputCls}
                    />
                    <button type="submit" className={btnRoseCls}>Pseudonymize PII</button>
                </form>
            </div>

            {printHtmlPreview && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <div className="w-full max-w-3xl rounded-2xl bg-white p-4 space-y-3">
                        <div className="flex items-center justify-between border-b pb-2">
                            <span className="text-sm font-bold">Print Studio Preview</span>
                            <div className="flex gap-2">
                                <button type="button" onClick={() => window.print()} className={btnDarkCls}>Print</button>
                                <button type="button" onClick={() => setPrintHtmlPreview(null)} className="rounded bg-slate-100 px-3 py-1 text-xs cursor-pointer">Close</button>
                            </div>
                        </div>
                        <iframe srcDoc={printHtmlPreview} className="h-96 w-full rounded border" title="Print Studio Preview" />
                    </div>
                </div>
            )}
        </div>
    );
}
