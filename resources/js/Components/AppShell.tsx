import React, { useEffect, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import {
    Building2,
    ChevronDown,
    Command,
    Globe,
    KeyRound,
    LogOut,
    Plus,
    Search,
    Settings,
    ShoppingCart,
    Sparkles,
    ToggleLeft,
    ToggleRight,
    X,
} from 'lucide-react';
import { getLabels } from '../i18n/labels';

export interface SharedProps extends Record<string, unknown> {
    appName: string;
    auth: {
        user: {
            id: number;
            name: string;
            email: string;
            ui_mode: 'SIMPLE' | 'PRO';
            locale: 'en' | 'hi' | 'hinglish';
        } | null;
    };
    tenant: {
        company: {
            id: number;
            code: string;
            name: string;
            base_currency: string;
            gst_scheme: string;
            tenancy_mode: string;
        };
        activeBranch: { id: number; code: string; name: string; gstin?: string; state_code: string } | null;
        activeFy: { id: number; code: string; start_date: string; end_date: string; is_closed: boolean } | null;
        companies: Array<{ id: number; code: string; name: string }>;
        branches?: Array<{ id: number; code: string; name: string; state_code?: string }>;
        financialYears?: Array<{ id: number; code: string; start_date: string; end_date: string; is_closed: boolean; is_active: boolean }>;
    } | null;
    flash?: { success?: string | null; error?: string | null };
    errors?: Record<string, string>;
}

const GO_TO_COMMANDS = [
    { label: 'Simple Home (Create Bill / Money In / Out / Stock)', href: '/simple', mode: 'SIMPLE' },
    { label: 'Create Bill / बिल बनाएं', href: '/simple/bill', mode: 'SIMPLE' },
    { label: 'Money In / पैसे आए', href: '/simple/money-in', mode: 'SIMPLE' },
    { label: 'Money Out & Expense / खर्च', href: '/simple/money-out', mode: 'SIMPLE' },
    { label: 'Stock Check / स्टॉक देखें', href: '/simple/stock', mode: 'SIMPLE' },
    { label: 'Offline POS Counter / रिटेल POS', href: '/pos', mode: 'ALL' },
    { label: 'Pro: Overview & KPIs', href: '/pro/overview', mode: 'PRO' },
    { label: 'Pro: Voucher Entry (F4–F9)', href: '/pro/voucher', mode: 'PRO' },
    { label: 'Pro: Day Book', href: '/pro/daybook', mode: 'PRO' },
    { label: 'Pro: Parties & Credit Limits', href: '/pro/parties', mode: 'PRO' },
    { label: 'Pro: Invoices & Pipelines', href: '/pro/documents', mode: 'PRO' },
    { label: 'Pro: Aging & MSME 43B(h)', href: '/pro/aging', mode: 'PRO' },
    { label: 'Pro: Inventory & Godowns', href: '/pro/inventory', mode: 'PRO' },
    { label: 'Pro: Manufacturing, BOMs & Job Work', href: '/pro/manufacturing', mode: 'PRO' },
    { label: 'Pro: Distribution, FEFO Bins & Schemes', href: '/pro/distribution', mode: 'PRO' },
    { label: 'Pro: Recurring Schedules & Automation', href: '/pro/recurring', mode: 'PRO' },
    { label: 'Pro: AI Intelligence, OCR & 13-Wk Cash', href: '/pro/intelligence', mode: 'PRO' },
    { label: 'Pro: Budgets & Variance', href: '/pro/budgets', mode: 'PRO' },
    { label: 'Pro: Consolidation, Ind AS 115 & MRP', href: '/pro/consolidation', mode: 'PRO' },
    { label: 'Pro: GST, e-Invoice & TDS', href: '/pro/tax', mode: 'PRO' },
    { label: 'Pro: Banking, BRS, Cheques & FX', href: '/pro/banking', mode: 'PRO' },
    { label: 'Pro: Fixed Assets & Depreciation', href: '/pro/assets', mode: 'PRO' },
    { label: 'Pro: Payroll & Statutory', href: '/pro/payroll', mode: 'PRO' },
    { label: 'Pro: Trial Balance', href: '/pro/trial', mode: 'PRO' },
    { label: 'Pro: Profit & Loss', href: '/pro/pnl', mode: 'PRO' },
    { label: 'Pro: Balance Sheet', href: '/pro/bs', mode: 'PRO' },
    { label: 'Pro: Chart of Accounts', href: '/pro/coa', mode: 'PRO' },
    { label: 'Pro: MCA Audit Log', href: '/pro/audit', mode: 'PRO' },
    { label: 'Pro: Governance, RBAC, DPDP & Backups', href: '/pro/enterprise', mode: 'PRO' },
];

export default function AppShell({
    children,
    title,
}: {
    children: React.ReactNode;
    title?: string;
}) {
    const page = usePage<SharedProps>();
    const { auth, tenant, flash, errors } = page.props;
    const user = auth?.user;
    const uiMode = user?.ui_mode ?? 'SIMPLE';
    const locale = user?.locale ?? 'en';
    const t = getLabels(locale);

    const [paletteOpen, setPaletteOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [drawerOpen, setDrawerOpen] = useState(false);
    const [drawerSubSection, setDrawerSubSection] = useState<'none' | 'company' | 'password'>('none');

    const [companyForm, setCompanyForm] = useState({
        code: '',
        name: '',
        state_code: '27',
        pan: '',
        gst_scheme: 'REGULAR',
        ho_gstin: '',
        fy_code: '2026-27',
        fy_start_date: '2026-04-01',
        fy_end_date: '2027-03-31',
    });
    const [passwordForm, setPasswordForm] = useState({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const toggleMode = () => {
        const nextMode = uiMode === 'SIMPLE' ? 'PRO' : 'SIMPLE';
        setDrawerOpen(false);
        router.post(
            '/preferences',
            { ui_mode: nextMode },
            {
                preserveScroll: true,
                onSuccess: () => {
                    router.visit(nextMode === 'SIMPLE' ? '/simple' : '/pro/overview');
                },
            }
        );
    };

    const changeLocale = (nextLocale: 'en' | 'hi' | 'hinglish') => {
        router.post('/preferences', { locale: nextLocale }, { preserveScroll: true });
    };

    useEffect(() => {
        const onKeyDown = (e: KeyboardEvent) => {
            if ((e.altKey && e.key.toLowerCase() === 'g') || ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k')) {
                e.preventDefault();
                setPaletteOpen((v) => !v);
            } else if (e.ctrlKey && e.shiftKey && e.key.toLowerCase() === 'm') {
                e.preventDefault();
                toggleMode();
            } else if (e.key === 'Escape') {
                setPaletteOpen(false);
                setDrawerOpen(false);
            }
        };
        const openSettings = () => setDrawerOpen(true);
        window.addEventListener('keydown', onKeyDown);
        window.addEventListener('lc:open-settings', openSettings);
        return () => {
            window.removeEventListener('keydown', onKeyDown);
            window.removeEventListener('lc:open-settings', openSettings);
        };
    });

    const filteredCommands = GO_TO_COMMANDS.filter((c) =>
        c.label.toLowerCase().includes(query.trim().toLowerCase())
    );

    const errorList = errors ? Object.values(errors).filter(Boolean) : [];

    return (
        <div className="min-h-screen bg-slate-50 text-slate-900">
            <header className="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur">
                <div className="mx-auto flex h-14 max-w-7xl items-center justify-between gap-3 px-4">
                    <div className="flex min-w-0 items-center gap-2.5">
                        <Link
                            href={uiMode === 'SIMPLE' ? '/simple' : '/pro/overview'}
                            className="flex shrink-0 items-center gap-2 whitespace-nowrap rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-bold text-white"
                        >
                            <Sparkles className="h-4 w-4 text-emerald-400" />
                            <span>LedgerCraft</span>
                        </Link>

                        {tenant?.company && (
                            <button
                                type="button"
                                onClick={() => setDrawerOpen(true)}
                                title="Switch Company, Branch, FY or Settings"
                                className="inline-flex min-w-0 items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer"
                            >
                                <Building2 className="h-3.5 w-3.5 shrink-0 text-slate-500" />
                                <span className="truncate max-w-[220px] sm:max-w-xs">
                                    {tenant.company.name}
                                    {tenant.activeBranch ? ` · ${tenant.activeBranch.code}` : ''}
                                    {tenant.activeFy ? ` · FY ${tenant.activeFy.code}` : ''}
                                </span>
                                <ChevronDown className="h-3.5 w-3.5 shrink-0 text-slate-400" />
                            </button>
                        )}
                    </div>

                    <div className="flex shrink-0 items-center gap-2">
                        <button
                            type="button"
                            onClick={() => setPaletteOpen(true)}
                            className="inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-100 cursor-pointer"
                            title="Alt+G or Ctrl+K"
                        >
                            <Search className="h-3.5 w-3.5" />
                            <span className="hidden sm:inline">Go To</span>
                            <kbd className="rounded bg-slate-100 px-1 text-[10px] text-slate-500">Alt+G</kbd>
                        </button>

                        <Link
                            href="/pos"
                            className="inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg border border-emerald-600 bg-emerald-50 px-2.5 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-100"
                        >
                            <ShoppingCart className="h-3.5 w-3.5" />
                            <span className="hidden sm:inline">{t.posCounter}</span>
                        </Link>

                        <button
                            type="button"
                            onClick={() => setDrawerOpen(true)}
                            aria-label="Open Workspace Settings"
                            className="inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800 cursor-pointer"
                        >
                            <Settings className="h-3.5 w-3.5 text-emerald-400" />
                            <span>Settings</span>
                        </button>
                    </div>
                </div>
            </header>

            <main className="mx-auto max-w-7xl px-4 py-6">
                {title && <h1 className="mb-4 text-xl font-bold text-slate-900">{title}</h1>}

                {flash?.success && (
                    <div className="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900">
                        {flash.success}
                    </div>
                )}

                {(flash?.error || errorList.length > 0) && (
                    <div className="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-900">
                        {flash?.error ?? errorList.join(' | ')}
                    </div>
                )}

                {children}
            </main>

            {/* Right Slide-Over Workspace & Account Settings Drawer */}
            {drawerOpen && (
                <div className="fixed inset-0 z-50 flex justify-end bg-slate-900/50 backdrop-blur-[1px]">
                    <div
                        className="flex-1"
                        onClick={() => setDrawerOpen(false)}
                        aria-hidden="true"
                    />
                    <aside
                        aria-label="Workspace Settings Drawer"
                        className="flex h-full w-full max-w-md flex-col border-l border-slate-200 bg-white shadow-2xl"
                    >
                        <div className="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                            <div>
                                <h2 className="text-sm font-extrabold text-slate-900">Workspace & Preferences</h2>
                                {user && (
                                    <p className="text-xs text-slate-500">
                                        {user.name} · {user.email}
                                    </p>
                                )}
                            </div>
                            <button
                                type="button"
                                onClick={() => setDrawerOpen(false)}
                                aria-label="Close Settings"
                                className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 cursor-pointer"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        </div>

                        <div className="flex-1 space-y-5 overflow-y-auto p-5 text-xs">
                            {/* Company / Branch / FY Context */}
                            {tenant && (
                                <div className="space-y-3 rounded-2xl border border-slate-200 bg-slate-50/70 p-4">
                                    <div className="font-bold uppercase tracking-wide text-slate-500">
                                        Active Organization Context
                                    </div>

                                    {tenant.companies && tenant.companies.length > 0 && (
                                        <div>
                                            <label className="mb-1 block font-semibold text-slate-700">Company</label>
                                            <select
                                                aria-label="Active Company"
                                                value={tenant.company.id}
                                                onChange={(e) => {
                                                    setDrawerOpen(false);
                                                    router.post('/companies/switch', { company_id: Number(e.target.value) });
                                                }}
                                                className="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-800"
                                            >
                                                {tenant.companies.map((c) => (
                                                    <option key={c.id} value={c.id}>
                                                        {c.name} ({c.code})
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                    )}

                                    {tenant.branches && tenant.branches.length > 0 && (
                                        <div>
                                            <label className="mb-1 block font-semibold text-slate-700">Branch</label>
                                            <select
                                                aria-label="Active Branch"
                                                value={tenant.activeBranch?.id ?? ''}
                                                onChange={(e) => {
                                                    setDrawerOpen(false);
                                                    router.post('/branches/switch', { branch_id: Number(e.target.value) });
                                                }}
                                                className="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-medium text-slate-700"
                                            >
                                                {tenant.branches.map((b) => (
                                                    <option key={b.id} value={b.id}>
                                                        {b.code} · {b.name}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                    )}

                                    {tenant.financialYears && tenant.financialYears.length > 0 && (
                                        <div>
                                            <label className="mb-1 block font-semibold text-slate-700">Financial Year</label>
                                            <select
                                                aria-label="Active Financial Year"
                                                value={tenant.activeFy?.id ?? ''}
                                                onChange={(e) => {
                                                    setDrawerOpen(false);
                                                    router.post('/financial-years/switch', { financial_year_id: Number(e.target.value) });
                                                }}
                                                className="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-medium text-slate-700"
                                            >
                                                {tenant.financialYears.map((fy) => (
                                                    <option key={fy.id} value={fy.id}>
                                                        FY {fy.code}{fy.is_closed ? ' (Closed)' : ''}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                    )}
                                </div>
                            )}

                            {/* Mode & Language */}
                            <div className="space-y-3 rounded-2xl border border-slate-200 p-4">
                                <div className="font-bold uppercase tracking-wide text-slate-500">
                                    Mode & Language
                                </div>

                                <button
                                    type="button"
                                    onClick={toggleMode}
                                    className={`flex w-full items-center justify-between rounded-xl px-4 py-2.5 text-xs font-bold cursor-pointer ${
                                        uiMode === 'SIMPLE'
                                            ? 'bg-indigo-600 text-white hover:bg-indigo-700'
                                            : 'bg-amber-500 text-slate-950 hover:bg-amber-400'
                                    }`}
                                >
                                    <span className="flex items-center gap-2">
                                        {uiMode === 'SIMPLE' ? <ToggleLeft className="h-4 w-4" /> : <ToggleRight className="h-4 w-4" />}
                                        <span>{uiMode === 'SIMPLE' ? t.switchToPro : t.switchToSimple}</span>
                                    </span>
                                    <span className="rounded bg-black/15 px-2 py-0.5 text-[10px]">Ctrl+Shift+M</span>
                                </button>

                                <div>
                                    <div className="mb-1.5 flex items-center gap-1.5 font-semibold text-slate-700">
                                        <Globe className="h-3.5 w-3.5 text-slate-500" />
                                        <span>Language</span>
                                    </div>
                                    <div className="grid grid-cols-3 gap-1.5 rounded-xl border border-slate-200 bg-slate-100 p-1">
                                        {(['en', 'hi', 'hinglish'] as const).map((loc) => (
                                            <button
                                                key={loc}
                                                type="button"
                                                onClick={() => changeLocale(loc)}
                                                className={`rounded-lg py-1.5 font-semibold cursor-pointer ${
                                                    locale === loc ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900'
                                                }`}
                                            >
                                                {loc === 'en' ? 'English' : loc === 'hi' ? 'हिन्दी' : 'Hinglish'}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            </div>

                            {/* New Business & Password Management */}
                            <div className="space-y-2.5 rounded-2xl border border-slate-200 p-4">
                                <div className="font-bold uppercase tracking-wide text-slate-500">
                                    Business & Account Actions
                                </div>

                                <div className="grid grid-cols-2 gap-2">
                                    <button
                                        type="button"
                                        onClick={() => setDrawerSubSection((v) => (v === 'company' ? 'none' : 'company'))}
                                        className={`inline-flex items-center justify-center gap-1.5 rounded-xl border px-3 py-2 font-semibold cursor-pointer ${
                                            drawerSubSection === 'company'
                                                ? 'border-slate-900 bg-slate-900 text-white'
                                                : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
                                        }`}
                                    >
                                        <Plus className="h-3.5 w-3.5" />
                                        <span>New Business</span>
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setDrawerSubSection((v) => (v === 'password' ? 'none' : 'password'))}
                                        className={`inline-flex items-center justify-center gap-1.5 rounded-xl border px-3 py-2 font-semibold cursor-pointer ${
                                            drawerSubSection === 'password'
                                                ? 'border-slate-900 bg-slate-900 text-white'
                                                : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
                                        }`}
                                    >
                                        <KeyRound className="h-3.5 w-3.5" />
                                        <span>Change Password</span>
                                    </button>
                                </div>

                                {drawerSubSection === 'company' && (
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            router.post('/companies', companyForm, {
                                                onSuccess: () => {
                                                    setDrawerSubSection('none');
                                                    setDrawerOpen(false);
                                                    setCompanyForm({
                                                        code: '',
                                                        name: '',
                                                        state_code: '27',
                                                        pan: '',
                                                        gst_scheme: 'REGULAR',
                                                        ho_gstin: '',
                                                        fy_code: '2026-27',
                                                        fy_start_date: '2026-04-01',
                                                        fy_end_date: '2027-03-31',
                                                    });
                                                },
                                            });
                                        }}
                                        className="space-y-2 border-t border-slate-200 pt-3"
                                    >
                                        <div className="grid grid-cols-2 gap-2">
                                            <input
                                                required
                                                placeholder="Code (KUM26)"
                                                value={companyForm.code}
                                                onChange={(e) => setCompanyForm((p) => ({ ...p, code: e.target.value.toUpperCase() }))}
                                                className="rounded-lg border border-slate-300 px-2.5 py-2"
                                            />
                                            <input
                                                required
                                                placeholder="Business Name"
                                                value={companyForm.name}
                                                onChange={(e) => setCompanyForm((p) => ({ ...p, name: e.target.value }))}
                                                className="rounded-lg border border-slate-300 px-2.5 py-2"
                                            />
                                        </div>
                                        <div className="grid grid-cols-2 gap-2">
                                            <input
                                                required
                                                maxLength={2}
                                                placeholder="State (27)"
                                                value={companyForm.state_code}
                                                onChange={(e) => setCompanyForm((p) => ({ ...p, state_code: e.target.value }))}
                                                className="rounded-lg border border-slate-300 px-2.5 py-2"
                                            />
                                            <select
                                                value={companyForm.gst_scheme}
                                                onChange={(e) => setCompanyForm((p) => ({ ...p, gst_scheme: e.target.value }))}
                                                className="rounded-lg border border-slate-300 px-2.5 py-2"
                                            >
                                                <option value="REGULAR">Regular GST</option>
                                                <option value="COMPOSITION">Composition</option>
                                                <option value="UNREGISTERED">Unregistered</option>
                                            </select>
                                        </div>
                                        <div className="grid grid-cols-2 gap-2">
                                            <input
                                                placeholder="FY Code (2026-27)"
                                                value={companyForm.fy_code}
                                                onChange={(e) => setCompanyForm((p) => ({ ...p, fy_code: e.target.value }))}
                                                className="rounded-lg border border-slate-300 px-2.5 py-2"
                                            />
                                            <input
                                                type="date"
                                                value={companyForm.fy_start_date}
                                                onChange={(e) => setCompanyForm((p) => ({ ...p, fy_start_date: e.target.value }))}
                                                className="rounded-lg border border-slate-300 px-2.5 py-2"
                                            />
                                        </div>
                                        <button
                                            type="submit"
                                            className="w-full rounded-xl bg-emerald-600 py-2 font-bold text-white hover:bg-emerald-700 cursor-pointer"
                                        >
                                            Create & Switch Company
                                        </button>
                                    </form>
                                )}

                                {drawerSubSection === 'password' && (
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            router.post('/profile/password', passwordForm, {
                                                onSuccess: () => {
                                                    setDrawerSubSection('none');
                                                    setDrawerOpen(false);
                                                    setPasswordForm({ current_password: '', password: '', password_confirmation: '' });
                                                },
                                            });
                                        }}
                                        className="space-y-2 border-t border-slate-200 pt-3"
                                    >
                                        <input
                                            type="password"
                                            required
                                            placeholder="Current password"
                                            value={passwordForm.current_password}
                                            onChange={(e) => setPasswordForm((p) => ({ ...p, current_password: e.target.value }))}
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2"
                                        />
                                        <input
                                            type="password"
                                            required
                                            minLength={8}
                                            placeholder="New password (8+ chars)"
                                            value={passwordForm.password}
                                            onChange={(e) => setPasswordForm((p) => ({ ...p, password: e.target.value }))}
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2"
                                        />
                                        <input
                                            type="password"
                                            required
                                            minLength={8}
                                            placeholder="Confirm new password"
                                            value={passwordForm.password_confirmation}
                                            onChange={(e) => setPasswordForm((p) => ({ ...p, password_confirmation: e.target.value }))}
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2"
                                        />
                                        <button
                                            type="submit"
                                            className="w-full rounded-xl bg-slate-900 py-2 font-bold text-white hover:bg-slate-800 cursor-pointer"
                                        >
                                            Update Password
                                        </button>
                                    </form>
                                )}
                            </div>
                        </div>

                        <div className="border-t border-slate-200 p-4">
                            <button
                                type="button"
                                onClick={() => router.post('/logout')}
                                className="flex w-full items-center justify-center gap-2 rounded-xl border border-rose-200 bg-rose-50 py-2.5 text-xs font-bold text-rose-700 hover:bg-rose-100 cursor-pointer"
                            >
                                <LogOut className="h-4 w-4" />
                                <span>{t.logout}</span>
                            </button>
                        </div>
                    </aside>
                </div>
            )}

            {paletteOpen && (
                <div className="fixed inset-0 z-50 flex items-start justify-center bg-slate-900/60 p-4 pt-20">
                    <div className="w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                        <div className="flex items-center gap-2 border-b border-slate-200 px-4 py-3">
                            <Command className="h-4 w-4 text-slate-400" />
                            <input
                                autoFocus
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                placeholder="Search screens: bill, stock, gst, voucher, pos..."
                                className="w-full text-sm text-slate-900 outline-none"
                            />
                            <button
                                type="button"
                                onClick={() => setPaletteOpen(false)}
                                className="rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-600 cursor-pointer"
                            >
                                Esc
                            </button>
                        </div>
                        <div className="max-h-72 divide-y divide-slate-100 overflow-y-auto">
                            {filteredCommands.map((cmd) => (
                                <button
                                    key={cmd.href}
                                    type="button"
                                    onClick={() => {
                                        setPaletteOpen(false);
                                        setQuery('');
                                        router.visit(cmd.href);
                                    }}
                                    className="flex w-full items-center justify-between px-4 py-2.5 text-left text-sm hover:bg-slate-50 cursor-pointer"
                                >
                                    <span className="font-medium text-slate-800">{cmd.label}</span>
                                    <span className="rounded bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600">
                                        {cmd.mode}
                                    </span>
                                </button>
                            ))}
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
