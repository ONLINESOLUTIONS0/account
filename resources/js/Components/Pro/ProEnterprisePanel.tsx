import React, { useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { fmtINR } from '../../lib/format';
import { ErpField } from './ErpUi';
import { btnAmberCls, btnDarkCls, btnEmeraldCls, btnIndigoCls, btnRoseCls, cardCls, inputCls, selectCls, todayOrFyStart } from './proUi';
import { ProSubTabs } from './ProSubTabs';

export function ProEnterprisePanel({
    companyId,
    branchId,
    fyId,
    fyStart,
    branches = [],
    enterpriseSummary,
    documents = [],
}: {
    companyId: number;
    branchId: number;
    fyId: number;
    fyStart?: string;
    branches?: any[];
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
    const attachments = enterpriseSummary?.attachments ?? [];
    const financialYears = enterpriseSummary?.financial_years ?? [];
    const vouchers = enterpriseSummary?.vouchers ?? [];

    const [tab, setTab] = useState<'organization' | 'governance' | 'files' | 'backups' | 'integrations'>('organization');

    const [branchForm, setBranchForm] = useState({ code: '', name: '', state_code: '27', gstin: '', address: '' });
    const [fyForm, setFyForm] = useState({ code: '2027-28', start_date: '2027-04-01', end_date: '2028-03-31', is_active: false });
    const [lockForm, setLockForm] = useState({ financial_year_id: String(fyId), lock_date: todayOrFyStart(fyStart), is_closed: false });
    const [closeFyForm, setCloseFyForm] = useState({
        fy_id: String(fyId),
        next_fy_code: '2027-28',
        next_start_date: '2027-04-01',
        next_end_date: '2028-03-31',
        closing_stock: '',
    });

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
    const [decryptModal, setDecryptModal] = useState<any | null>(null);
    const [decryptPassphrase, setDecryptPassphrase] = useState('');
    const [decryptPreview, setDecryptPreview] = useState<string | null>(null);
    const [decryptError, setDecryptError] = useState<string | null>(null);

    const [submitAppForm, setSubmitAppForm] = useState({
        entity_type: 'VOUCHER',
        entity_id: String(vouchers[0]?.id ?? documents[0]?.id ?? ''),
        amount: '75000',
        remarks: 'High value transaction verification',
    });
    const [udfForm, setUdfForm] = useState({ target_entity: 'COMMERCIAL_DOCUMENT', field_key: '', label: '', field_type: 'TEXT' });
    const [udfValForm, setUdfValForm] = useState({
        entity_type: 'COMMERCIAL_DOCUMENT',
        entity_id: String(documents[0]?.id ?? ''),
        field_key: String(udfs[0]?.field_key ?? ''),
        field_value: '',
    });
    const [attForm, setAttForm] = useState<{ entity_type: string; entity_id: string; file: File | null }>({
        entity_type: 'COMMERCIAL_DOCUMENT',
        entity_id: String(documents[0]?.id ?? vouchers[0]?.id ?? ''),
        file: null,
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
    const [dispatchEvent, setDispatchEvent] = useState('voucher.posted');
    const [tallyXmlText, setTallyXmlText] = useState('');
    const [partiesCsvText, setPartiesCsvText] = useState('');
    const [dpdpForm, setDpdpForm] = useState({ subject_type: 'PARTY', subject_id: '', reason: '' });
    const [printHtmlPreview, setPrintHtmlPreview] = useState<string | null>(null);
    const printIframeRef = useRef<HTMLIFrameElement>(null);

    const openDocPrint = async (docId: number) => {
        const res = await fetch(`/documents/${docId}/print`, { headers: { Accept: 'application/json' } });
        if (res.ok) {
            const json = await res.json();
            setPrintHtmlPreview(json?.data?.html ?? null);
        }
    };

    const runDecrypt = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!decryptModal) return;
        setDecryptError(null);
        setDecryptPreview(null);
        const xsrfMatch = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
        const res = await fetch(`/enterprise/backups/${decryptModal.id}/decrypt`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': xsrfMatch ? decodeURIComponent(xsrfMatch[1]) : '',
            },
            body: JSON.stringify({ passphrase: decryptPassphrase }),
        });
        const json = await res.json();
        if (res.ok) {
            setDecryptPreview(json?.data?.preview ?? '');
        } else {
            setDecryptError(json?.error ?? 'Invalid passphrase or corrupted payload.');
        }
    };

    const toggleDest = (id: number) =>
        setSelectedDestIds((p) => (p.includes(id) ? p.filter((x) => x !== id) : [...p, id]));

    return (
        <div className="space-y-4">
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
                    <div className="text-slate-500">Branches & FYs</div>
                    <div className="mt-1 text-lg font-extrabold text-indigo-700">
                        {branches.length} Branches · {financialYears.length} FYs
                    </div>
                    <div className="text-slate-500">Period Lock & Year-End Rollover Ready</div>
                </div>
                <div className={cardCls}>
                    <div className="text-slate-500">RBAC Roles & Approvals</div>
                    <div className="mt-1 text-lg font-extrabold text-slate-900">
                        {roles.length} Roles · {approvals.filter((a: any) => a.status === 'PENDING').length} Pending
                    </div>
                    <div className="text-slate-500">{udfs.length} UDFs · {attachments.length} SHA-256 Files</div>
                </div>
                <div className={cardCls}>
                    <div className="text-slate-500">Backups, Hooks & DPDP</div>
                    <div className="mt-1 text-lg font-extrabold text-slate-900">
                        {backups.length} Backups · {webhooks.length} Hooks
                    </div>
                    <div className="text-slate-500">DPDP Erasures: {dpdpRequests.length}</div>
                </div>
            </div>

            <ProSubTabs
                active={tab}
                onChange={(k) => setTab(k as any)}
                tabs={[
                    { key: 'organization', label: 'Branches, FYs & Year-End Close', badge: financialYears.length },
                    { key: 'governance', label: 'RBAC & Approvals Queue', badge: approvals.length },
                    { key: 'files', label: 'Attachments, UDFs & Print Studio', badge: attachments.length },
                    { key: 'backups', label: 'Multi-Cloud Backups & Decrypt', badge: backups.length },
                    { key: 'integrations', label: 'Webhooks, Imports & DPDP', badge: webhooks.length },
                ]}
            />

            {tab === 'organization' && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/organization/branches', branchForm, {
                                preserveScroll: true,
                                onSuccess: () => setBranchForm({ code: '', name: '', state_code: '27', gstin: '', address: '' }),
                            });
                        }}
                        className={`${cardCls} space-y-2.5`}
                    >
                        <h2 className="text-sm font-bold text-slate-900">Branches & Locations ({branches.length})</h2>
                        <div className="grid grid-cols-2 gap-2">
                            <input required placeholder="Branch Code (BR-MUM)" value={branchForm.code} onChange={(e) => setBranchForm((p) => ({ ...p, code: e.target.value.toUpperCase() }))} className={inputCls} />
                            <input required placeholder="Branch Name" value={branchForm.name} onChange={(e) => setBranchForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                            <input required maxLength={2} placeholder="State Code (27)" value={branchForm.state_code} onChange={(e) => setBranchForm((p) => ({ ...p, state_code: e.target.value }))} className={inputCls} />
                            <input placeholder="Branch GSTIN (optional)" value={branchForm.gstin} onChange={(e) => setBranchForm((p) => ({ ...p, gstin: e.target.value.toUpperCase() }))} className={inputCls} />
                        </div>
                        <button type="submit" className={btnEmeraldCls}>+ Create Branch</button>
                        <div className="divide-y divide-slate-100 text-xs pt-1">
                            {branches.map((b: any) => (
                                <div key={b.id} className="flex justify-between py-1">
                                    <span className="font-semibold">{b.code} · {b.name}</span>
                                    <span className="font-mono text-slate-500">State {b.state_code} · {b.gstin ?? 'No GSTIN'}</span>
                                </div>
                            ))}
                        </div>
                    </form>

                    <div className={`${cardCls} space-y-3`}>
                        <h2 className="text-sm font-bold text-slate-900">Financial Years, Period Locks & Year-End Close</h2>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/organization/financial-years', fyForm, { preserveScroll: true });
                            }}
                            className="grid grid-cols-4 gap-1.5"
                        >
                            <input required placeholder="FY (2027-28)" value={fyForm.code} onChange={(e) => setFyForm((p) => ({ ...p, code: e.target.value }))} className={inputCls} />
                            <input type="date" required value={fyForm.start_date} onChange={(e) => setFyForm((p) => ({ ...p, start_date: e.target.value }))} className={inputCls} />
                            <input type="date" required value={fyForm.end_date} onChange={(e) => setFyForm((p) => ({ ...p, end_date: e.target.value }))} className={inputCls} />
                            <button type="submit" className={btnDarkCls}>+ Add FY</button>
                        </form>

                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/organization/period-lock', {
                                    financial_year_id: Number(lockForm.financial_year_id),
                                    lock_date: lockForm.lock_date,
                                    is_closed: lockForm.is_closed,
                                }, { preserveScroll: true });
                            }}
                            className="grid grid-cols-4 gap-1.5 border-t border-slate-200 pt-2 items-center"
                        >
                            <select value={lockForm.financial_year_id} onChange={(e) => setLockForm((p) => ({ ...p, financial_year_id: e.target.value }))} className={selectCls}>
                                {financialYears.map((fy: any) => <option key={fy.id} value={fy.id}>FY {fy.code}</option>)}
                            </select>
                            <input type="date" value={lockForm.lock_date} onChange={(e) => setLockForm((p) => ({ ...p, lock_date: e.target.value }))} className={inputCls} />
                            <label className="flex items-center gap-1 text-xs">
                                <input type="checkbox" checked={lockForm.is_closed} onChange={(e) => setLockForm((p) => ({ ...p, is_closed: e.target.checked }))} />
                                <span>Mark Closed</span>
                            </label>
                            <button type="submit" className={btnAmberCls}>Lock Period</button>
                        </form>

                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post(`/organization/financial-years/${closeFyForm.fy_id}/close`, closeFyForm, { preserveScroll: true });
                            }}
                            className="grid grid-cols-3 gap-1.5 border-t border-slate-200 pt-2"
                        >
                            <select value={closeFyForm.fy_id} onChange={(e) => setCloseFyForm((p) => ({ ...p, fy_id: e.target.value }))} className={selectCls}>
                                {financialYears.map((fy: any) => <option key={fy.id} value={fy.id}>Close: {fy.code}</option>)}
                            </select>
                            <input required placeholder="Next FY Code" value={closeFyForm.next_fy_code} onChange={(e) => setCloseFyForm((p) => ({ ...p, next_fy_code: e.target.value }))} className={inputCls} />
                            <input placeholder="Closing Stock ₹" value={closeFyForm.closing_stock} onChange={(e) => setCloseFyForm((p) => ({ ...p, closing_stock: e.target.value }))} className={inputCls} />
                            <input type="date" required value={closeFyForm.next_start_date} onChange={(e) => setCloseFyForm((p) => ({ ...p, next_start_date: e.target.value }))} className={inputCls} />
                            <input type="date" required value={closeFyForm.next_end_date} onChange={(e) => setCloseFyForm((p) => ({ ...p, next_end_date: e.target.value }))} className={inputCls} />
                            <button type="submit" className={btnRoseCls}>Close FY & Roll Forward</button>
                        </form>
                    </div>
                </div>
            )}

            {tab === 'governance' && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <div className={`${cardCls} space-y-3`}>
                        <h2 className="text-sm font-bold text-slate-900">Maker-Checker Approval Rules, Submit & Queue</h2>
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
                            <input required placeholder="Min ₹" value={ruleForm.min_amount} onChange={(e) => setRuleForm((p) => ({ ...p, min_amount: e.target.value }))} className={inputCls} />
                            <input required placeholder="Role" value={ruleForm.required_role_code} onChange={(e) => setRuleForm((p) => ({ ...p, required_role_code: e.target.value }))} className={inputCls} />
                            <button type="submit" className={btnDarkCls}>Add Rule</button>
                        </form>

                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/enterprise/approvals', submitAppForm, { preserveScroll: true });
                            }}
                            className="grid grid-cols-4 gap-1.5 border-t border-slate-200 pt-2"
                        >
                            <select value={submitAppForm.entity_type} onChange={(e) => setSubmitAppForm((p) => ({ ...p, entity_type: e.target.value }))} className={selectCls}>
                                <option value="VOUCHER">Voucher</option>
                                <option value="COMMERCIAL_DOCUMENT">Document</option>
                            </select>
                            <input required type="number" placeholder="Entity ID" value={submitAppForm.entity_id} onChange={(e) => setSubmitAppForm((p) => ({ ...p, entity_id: e.target.value }))} className={inputCls} />
                            <input required placeholder="Amount ₹" value={submitAppForm.amount} onChange={(e) => setSubmitAppForm((p) => ({ ...p, amount: e.target.value }))} className={inputCls} />
                            <button type="submit" className={btnIndigoCls}>Submit Req</button>
                        </form>

                        <div className="max-h-44 overflow-auto divide-y divide-slate-100 text-xs">
                            {approvals.length === 0 && <p className="py-3 text-slate-500">No approval requests.</p>}
                            {approvals.map((req: any) => (
                                <div key={req.id} className="flex items-center justify-between py-2">
                                    <div>
                                        <div className="font-semibold">{req.entity_type} #{req.entity_id} · {fmtINR(req.amount_minor)}</div>
                                        <div className="text-slate-500">By {req.requested_by} · {req.status}</div>
                                    </div>
                                    {req.status === 'PENDING' && (
                                        <div className="flex gap-1">
                                            <button type="button" onClick={() => router.post(`/enterprise/approvals/${req.id}/review`, { company_id: companyId, decision: 'APPROVED' }, { preserveScroll: true })} className="rounded bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-800 cursor-pointer">Approve</button>
                                            <button type="button" onClick={() => router.post(`/enterprise/approvals/${req.id}/review`, { company_id: companyId, decision: 'REJECTED' }, { preserveScroll: true })} className="rounded bg-rose-100 px-2 py-0.5 font-semibold text-rose-800 cursor-pointer">Reject</button>
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className={`${cardCls} space-y-3`}>
                        <div className="flex items-center justify-between">
                            <h2 className="text-sm font-bold text-slate-900">RBAC Roles & User Assignment</h2>
                            <button type="button" onClick={() => router.post('/enterprise/roles/seed', { company_id: companyId }, { preserveScroll: true })} className="rounded bg-indigo-50 px-2.5 py-1 text-[11px] font-bold text-indigo-700 cursor-pointer">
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
                            <input required placeholder="User Email / Actor" value={roleForm.actor_identifier} onChange={(e) => setRoleForm((p) => ({ ...p, actor_identifier: e.target.value }))} className={inputCls} />
                            <select value={roleForm.role_code} onChange={(e) => setRoleForm((p) => ({ ...p, role_code: e.target.value }))} className={selectCls}>
                                {(roles.length ? roles : [{ role_code: 'ADMIN' }, { role_code: 'CA_AUDITOR' }, { role_code: 'APPROVER' }, { role_code: 'ACCOUNTANT' }, { role_code: 'POS_CASHIER' }, { role_code: 'VIEWER' }]).map((r: any) => (
                                    <option key={r.role_code} value={r.role_code}>{r.role_code}</option>
                                ))}
                            </select>
                            <button type="submit" className={btnDarkCls}>Assign Role</button>
                        </form>
                        <div className="max-h-40 overflow-auto divide-y divide-slate-100 text-xs">
                            {userRoles.map((ur: any) => (
                                <div key={ur.id} className="flex justify-between py-1">
                                    <span className="font-medium">{ur.actor_identifier}</span>
                                    <span className="font-mono font-bold text-indigo-700">{ur.role?.role_code}</span>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {tab === 'files' && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <div className={`${cardCls} space-y-3`}>
                        <h2 className="text-sm font-bold text-slate-900">Tamper-Proof SHA-256 Attachments ({attachments.length})</h2>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                if (!attForm.file) return;
                                router.post('/enterprise/attachments', attForm, {
                                    forceFormData: true,
                                    preserveScroll: true,
                                    onSuccess: () => setAttForm((p) => ({ ...p, file: null })),
                                });
                            }}
                            className="space-y-2"
                        >
                            <div className="grid grid-cols-2 gap-2">
                                <select value={attForm.entity_type} onChange={(e) => setAttForm((p) => ({ ...p, entity_type: e.target.value }))} className={selectCls}>
                                    <option value="COMMERCIAL_DOCUMENT">Commercial Document</option>
                                    <option value="VOUCHER">Voucher</option>
                                    <option value="FIXED_ASSET">Fixed Asset</option>
                                </select>
                                <input required type="number" placeholder="Entity ID" value={attForm.entity_id} onChange={(e) => setAttForm((p) => ({ ...p, entity_id: e.target.value }))} className={inputCls} />
                            </div>
                            <input
                                required
                                type="file"
                                onChange={(e) => setAttForm((p) => ({ ...p, file: e.target.files?.[0] ?? null }))}
                                className="block w-full text-xs text-slate-600 file:mr-2 file:rounded file:border-0 file:bg-slate-100 file:px-2.5 file:py-1 file:text-xs file:font-semibold"
                            />
                            <button type="submit" disabled={!attForm.file} className={btnEmeraldCls}>Upload & Hash Attachment</button>
                        </form>
                        <div className="max-h-36 overflow-auto divide-y divide-slate-100 text-xs">
                            {attachments.map((att: any) => (
                                <div key={att.id} className="flex items-center justify-between py-1.5">
                                    <span className="truncate font-medium">{att.original_filename} ({att.entity_type} #{att.entity_id})</span>
                                    <button
                                        type="button"
                                        onClick={() => router.get(`/enterprise/attachments/${att.id}/verify`, {}, { preserveScroll: true })}
                                        className="rounded bg-indigo-50 px-2 py-0.5 font-semibold text-indigo-700 cursor-pointer"
                                    >
                                        Verify SHA-256
                                    </button>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className={`${cardCls} space-y-3`}>
                        <div className="flex items-center justify-between">
                            <h2 className="text-sm font-bold text-slate-900">UDFs & Print Studio ({udfs.length} UDFs · {printTemplates.length} Templates)</h2>
                            {documents[0] && (
                                <button type="button" onClick={() => openDocPrint(documents[0].id)} className={btnDarkCls}>
                                    Print Sample ({documents[0].doc_no})
                                </button>
                            )}
                        </div>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/enterprise/udfs', { company_id: companyId, ...udfForm }, {
                                    preserveScroll: true,
                                    onSuccess: () => setUdfForm((p) => ({ ...p, field_key: '', label: '' })),
                                });
                            }}
                            className="grid grid-cols-5 gap-1.5"
                        >
                            <select value={udfForm.target_entity} onChange={(e) => setUdfForm((p) => ({ ...p, target_entity: e.target.value }))} className={selectCls}>
                                <option value="COMMERCIAL_DOCUMENT">Document</option>
                                <option value="VOUCHER">Voucher</option>
                                <option value="PARTY">Party</option>
                                <option value="ITEM">Item</option>
                            </select>
                            <input required placeholder="Key (po_ref)" value={udfForm.field_key} onChange={(e) => setUdfForm((p) => ({ ...p, field_key: e.target.value }))} className={inputCls} />
                            <input required placeholder="Label" value={udfForm.label} onChange={(e) => setUdfForm((p) => ({ ...p, label: e.target.value }))} className={inputCls} />
                            <select value={udfForm.field_type} onChange={(e) => setUdfForm((p) => ({ ...p, field_type: e.target.value }))} className={selectCls}>
                                <option value="TEXT">TEXT</option>
                                <option value="NUMBER">NUMBER</option>
                                <option value="DATE">DATE</option>
                            </select>
                            <button type="submit" className={btnEmeraldCls}>+ Define UDF</button>
                        </form>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/enterprise/udfs/values', udfValForm, { preserveScroll: true });
                            }}
                            className="grid grid-cols-5 gap-1.5"
                        >
                            <select value={udfValForm.entity_type} onChange={(e) => setUdfValForm((p) => ({ ...p, entity_type: e.target.value }))} className={selectCls}>
                                <option value="COMMERCIAL_DOCUMENT">Document</option>
                                <option value="VOUCHER">Voucher</option>
                                <option value="PARTY">Party</option>
                                <option value="ITEM">Item</option>
                            </select>
                            <input required type="number" placeholder="Entity ID" value={udfValForm.entity_id} onChange={(e) => setUdfValForm((p) => ({ ...p, entity_id: e.target.value }))} className={inputCls} />
                            <input required placeholder="Field Key" value={udfValForm.field_key} onChange={(e) => setUdfValForm((p) => ({ ...p, field_key: e.target.value }))} className={inputCls} />
                            <input required placeholder="Value" value={udfValForm.field_value} onChange={(e) => setUdfValForm((p) => ({ ...p, field_value: e.target.value }))} className={inputCls} />
                            <button type="submit" className={btnIndigoCls}>Set UDF Val</button>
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
                            className="grid grid-cols-6 gap-1.5 border-t border-slate-200 pt-2 items-center"
                        >
                            <input required placeholder="Tpl Code" value={tplForm.template_code} onChange={(e) => setTplForm((p) => ({ ...p, template_code: e.target.value }))} className={inputCls} />
                            <input required placeholder="Template Name" value={tplForm.name} onChange={(e) => setTplForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                            <select value={tplForm.doc_type} onChange={(e) => setTplForm((p) => ({ ...p, doc_type: e.target.value }))} className={selectCls}>
                                <option value="TAX_INVOICE">TAX INVOICE</option>
                                <option value="EXPORT_INVOICE">EXPORT INV</option>
                                <option value="QUOTE">QUOTE</option>
                                <option value="POS_BILL">POS BILL</option>
                                <option value="PAYSLIP">PAYSLIP</option>
                            </select>
                            <select value={tplForm.paper_size} onChange={(e) => setTplForm((p) => ({ ...p, paper_size: e.target.value }))} className={selectCls}>
                                <option value="A4">A4</option>
                                <option value="A5">A5</option>
                                <option value="THERMAL_80MM">80mm</option>
                            </select>
                            <input type="color" aria-label="Accent Color" value={tplForm.accent_color} onChange={(e) => setTplForm((p) => ({ ...p, accent_color: e.target.value }))} className="h-8 w-full rounded border border-slate-300 p-0.5 cursor-pointer" />
                            <button type="submit" className={btnDarkCls}>Save Tpl</button>
                        </form>
                    </div>
                </div>
            )}

            {tab === 'backups' && (
                <div className={`${cardCls} space-y-3`}>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="text-sm font-bold text-slate-900">Multi-Cloud & AES-256 Encrypted Backups ({backups.length})</h2>
                        <div className="flex gap-1.5">
                            <button type="button" onClick={() => router.post('/enterprise/backups', { company_id: companyId }, { preserveScroll: true })} className={btnEmeraldCls}>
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
                        <div className="grid grid-cols-3 gap-1.5 text-xs">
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
                            {backupProviders.map((p: any) => <option key={p.code} value={p.code}>{p.name}</option>)}
                        </select>
                        <input required placeholder="Target Name" value={destForm.name} onChange={(e) => setDestForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                        <input placeholder="Bucket / Folder" value={destForm.folder_or_bucket} onChange={(e) => setDestForm((p) => ({ ...p, folder_or_bucket: e.target.value }))} className={inputCls} />
                        <input placeholder="OAuth Token / Endpoint URL" value={destForm.access_token} onChange={(e) => setDestForm((p) => ({ ...p, access_token: e.target.value }))} className={`${inputCls} col-span-2`} />
                        <button type="submit" className={btnDarkCls}>Add Cloud Target</button>
                    </form>

                    <div className="max-h-48 overflow-auto divide-y divide-slate-100 text-xs">
                        {backups.map((b: any) => (
                            <div key={b.id} className="flex items-center justify-between py-1.5 font-mono">
                                <span>{b.backup_no} [{b.provider_type}] · {b.status}</span>
                                <div className="flex gap-2 font-sans">
                                    <button type="button" onClick={() => router.post(`/enterprise/backups/${b.id}/verify`, { company_id: companyId }, { preserveScroll: true })} className="font-semibold text-indigo-700 hover:underline cursor-pointer">
                                        Verify
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setDecryptModal(b);
                                            setDecryptPassphrase('');
                                            setDecryptPreview(null);
                                            setDecryptError(null);
                                        }}
                                        className="font-semibold text-amber-700 hover:underline cursor-pointer"
                                    >
                                        Decrypt
                                    </button>
                                    <a href={`/enterprise/backups/${b.id}/download`} className="font-semibold text-emerald-700 hover:underline">
                                        Download
                                    </a>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            )}

            {tab === 'integrations' && (
                <div className="space-y-4">
                    <div className="grid gap-4 lg:grid-cols-2">
                        <div className={`${cardCls} space-y-2.5`}>
                            <div className="flex items-center justify-between">
                                <h2 className="text-sm font-bold text-slate-900">Webhook Endpoints ({webhooks.length})</h2>
                                <a href="/api/v1/openapi.json" target="_blank" rel="noreferrer" className="rounded border border-slate-300 px-2 py-1 text-xs font-semibold text-slate-700">
                                    OpenAPI 3.1
                                </a>
                            </div>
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
                                className="grid grid-cols-3 gap-2 items-end"
                            >
                                <ErpField label="Endpoint Name" required>
                                    <input required placeholder="ERP Sync Hook" value={webhookForm.name} onChange={(e) => setWebhookForm((p) => ({ ...p, name: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <ErpField label="Target HTTPS URL" required>
                                    <input required type="url" placeholder="https://..." value={webhookForm.target_url} onChange={(e) => setWebhookForm((p) => ({ ...p, target_url: e.target.value }))} className={inputCls} />
                                </ErpField>
                                <button type="submit" className={btnIndigoCls}>Add Webhook</button>
                                <ErpField label="Subscribed Events (comma-separated)" className="col-span-3" required>
                                    <input required placeholder="voucher.posted,invoice.created" value={webhookForm.events} onChange={(e) => setWebhookForm((p) => ({ ...p, events: e.target.value }))} className={inputCls} />
                                </ErpField>
                            </form>
                            <div className="flex items-end gap-2 border-t border-slate-100 pt-3">
                                <ErpField label="Test Event Name" className="flex-1">
                                    <input value={dispatchEvent} onChange={(e) => setDispatchEvent(e.target.value)} placeholder="voucher.posted" className={inputCls} />
                                </ErpField>
                                <button
                                    type="button"
                                    onClick={() => router.post('/enterprise/webhooks/dispatch', { event_name: dispatchEvent }, { preserveScroll: true })}
                                    className={btnDarkCls}
                                >
                                    Test Dispatch
                                </button>
                            </div>
                        </div>

                        <div className={`${cardCls} space-y-3`}>
                            <h2 className="text-sm font-bold text-slate-900">Tally XML &amp; Parties CSV Migration</h2>
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    router.post('/enterprise/imports/tally-xml', { company_id: companyId, branch_id: branchId, financial_year_id: fyId, xml_content: tallyXmlText }, { preserveScroll: true, onSuccess: () => setTallyXmlText('') });
                                }}
                                className="space-y-2"
                            >
                                <ErpField label="Tally Export XML" hint="Export Day Book or Masters XML from Tally and paste here">
                                    <textarea rows={2} required placeholder="<ENVELOPE>...</ENVELOPE>" value={tallyXmlText} onChange={(e) => setTallyXmlText(e.target.value)} className={`${inputCls} font-mono`} />
                                </ErpField>
                                <button type="submit" className={`${btnDarkCls} w-full`}>Import Tally XML</button>
                            </form>
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    router.post('/enterprise/imports/parties-csv', { company_id: companyId, csv_content: partiesCsvText }, { preserveScroll: true, onSuccess: () => setPartiesCsvText('') });
                                }}
                                className="space-y-2 border-t border-slate-100 pt-3"
                            >
                                <ErpField label="Parties Bulk CSV" hint="Header columns: Code,Name,Type,GSTIN,Limit,Days">
                                    <textarea rows={2} required placeholder="CUST-01,Acme Ltd,CUSTOMER,27AAACS...,50000,30" value={partiesCsvText} onChange={(e) => setPartiesCsvText(e.target.value)} className={`${inputCls} font-mono`} />
                                </ErpField>
                                <button type="submit" className={`${btnEmeraldCls} w-full`}>Import Parties CSV</button>
                            </form>
                        </div>
                    </div>

                    <div className={cardCls}>
                        <h2 className="text-sm font-bold text-slate-900">DPDP Act PII Pseudonymization (Preserves 8-Year Ledger &amp; Hash Chain)</h2>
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
                            className="mt-3 grid gap-2.5 sm:grid-cols-4 items-end"
                        >
                            <ErpField label="Subject Type">
                                <select value={dpdpForm.subject_type} onChange={(e) => setDpdpForm((p) => ({ ...p, subject_type: e.target.value }))} className={selectCls}>
                                    <option value="PARTY">Party</option>
                                    <option value="EMPLOYEE">Employee</option>
                                    <option value="USER">User</option>
                                </select>
                            </ErpField>
                            <ErpField label="Subject Record ID" required>
                                <input type="number" required placeholder="ID e.g. 12" value={dpdpForm.subject_id} onChange={(e) => setDpdpForm((p) => ({ ...p, subject_id: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <ErpField label="Compliance Reason" required>
                                <input required placeholder="Erasure Request #..." value={dpdpForm.reason} onChange={(e) => setDpdpForm((p) => ({ ...p, reason: e.target.value }))} className={inputCls} />
                            </ErpField>
                            <button type="submit" className={btnRoseCls}>Pseudonymize PII</button>
                        </form>
                    </div>
                </div>
            )}

            {decryptModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <form onSubmit={runDecrypt} className="w-full max-w-lg rounded-2xl bg-white p-5 space-y-3">
                        <div className="flex items-center justify-between">
                            <h3 className="text-sm font-bold">Decrypt Backup: {decryptModal.backup_no}</h3>
                            <button type="button" onClick={() => setDecryptModal(null)} className="rounded bg-slate-100 px-2.5 py-1 text-xs cursor-pointer">Close</button>
                        </div>
                        <input
                            type="password"
                            placeholder="AES-256 Passphrase (leave empty for unencrypted)"
                            value={decryptPassphrase}
                            onChange={(e) => setDecryptPassphrase(e.target.value)}
                            className={inputCls}
                        />
                        <button type="submit" className={btnIndigoCls}>Decrypt & Preview</button>
                        {decryptError && <div className="rounded bg-rose-50 p-2 text-xs text-rose-800">{decryptError}</div>}
                        {decryptPreview !== null && (
                            <pre className="max-h-56 overflow-auto rounded bg-slate-900 p-3 text-[11px] font-mono text-emerald-300">
                                {decryptPreview}
                            </pre>
                        )}
                    </form>
                </div>
            )}

            {printHtmlPreview && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                    <div className="w-full max-w-3xl rounded-2xl bg-white p-4 space-y-3">
                        <div className="flex items-center justify-between border-b pb-2">
                            <span className="text-sm font-bold">Print Studio Preview</span>
                            <div className="flex gap-2">
                                <button type="button" onClick={() => printIframeRef.current?.contentWindow?.print()} className={btnDarkCls}>Print</button>
                                <button type="button" onClick={() => setPrintHtmlPreview(null)} className="rounded bg-slate-100 px-3 py-1 text-xs cursor-pointer">Close</button>
                            </div>
                        </div>
                        <iframe ref={printIframeRef} srcDoc={printHtmlPreview} className="h-96 w-full rounded border" title="Print Studio Preview" />
                    </div>
                </div>
            )}
        </div>
    );
}
