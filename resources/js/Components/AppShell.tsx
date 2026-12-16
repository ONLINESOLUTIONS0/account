import React, { useEffect, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { Command, LogOut, Search, ShoppingCart, Sparkles, ToggleLeft, ToggleRight } from 'lucide-react';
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
    { label: 'Pro: Distribution, FEFO Bins & Schemes', href: '/pro/distribution', mode: 'PRO' },
    { label: 'Pro: AI Intelligence, OCR & 13-Wk Cash', href: '/pro/intelligence', mode: 'PRO' },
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

    const toggleMode = () => {
        const nextMode = uiMode === 'SIMPLE' ? 'PRO' : 'SIMPLE';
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
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    });

    const filteredCommands = GO_TO_COMMANDS.filter((c) =>
        c.label.toLowerCase().includes(query.trim().toLowerCase())
    );

    const errorList = errors ? Object.values(errors).filter(Boolean) : [];

    return (
        <div className="min-h-screen bg-slate-50 text-slate-900">
            <header className="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur">
                <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <div className="flex items-center gap-3">
                        <Link
                            href={uiMode === 'SIMPLE' ? '/simple' : '/pro/overview'}
                            className="flex items-center gap-2 rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-bold text-white"
                        >
                            <Sparkles className="h-4 w-4 text-emerald-400" />
                            <span>LedgerCraft</span>
                        </Link>

                        {tenant?.companies && tenant.companies.length > 0 && (
                            <select
                                aria-label="Active Company"
                                value={tenant.company.id}
                                onChange={(e) => router.post('/companies/switch', { company_id: Number(e.target.value) })}
                                className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-800"
                            >
                                {tenant.companies.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name} ({c.code})
                                    </option>
                                ))}
                            </select>
                        )}

                        {tenant?.branches && tenant.branches.length > 0 && (
                            <select
                                aria-label="Active Branch"
                                value={tenant.activeBranch?.id ?? ''}
                                onChange={(e) => router.post('/branches/switch', { branch_id: Number(e.target.value) })}
                                className="hidden rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs font-medium text-slate-700 md:inline-block"
                            >
                                {tenant.branches.map((b) => (
                                    <option key={b.id} value={b.id}>
                                        {b.code} · {b.name}
                                    </option>
                                ))}
                            </select>
                        )}

                        {tenant?.financialYears && tenant.financialYears.length > 0 ? (
                            <select
                                aria-label="Active Financial Year"
                                value={tenant.activeFy?.id ?? ''}
                                onChange={(e) =>
                                    router.post('/financial-years/switch', { financial_year_id: Number(e.target.value) })
                                }
                                className="hidden rounded-lg border border-slate-300 bg-slate-50 px-2 py-1.5 text-xs font-medium text-slate-700 md:inline-block"
                            >
                                {tenant.financialYears.map((fy) => (
                                    <option key={fy.id} value={fy.id}>
                                        FY {fy.code}{fy.is_closed ? ' (Closed)' : ''}
                                    </option>
                                ))}
                            </select>
                        ) : (
                            tenant?.activeFy && (
                                <span className="hidden rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600 md:inline-block">
                                    FY {tenant.activeFy.code}
                                </span>
                            )
                        )}
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={() => setPaletteOpen(true)}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-100 cursor-pointer"
                            title="Alt+G or Ctrl+K"
                        >
                            <Search className="h-3.5 w-3.5" />
                            <span className="hidden sm:inline">Go To</span>
                            <kbd className="rounded bg-slate-100 px-1 text-[10px] text-slate-500">Alt+G</kbd>
                        </button>

                        <Link
                            href="/pos"
                            className="inline-flex items-center gap-1.5 rounded-lg border border-emerald-600 bg-emerald-50 px-2.5 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-100"
                        >
                            <ShoppingCart className="h-3.5 w-3.5" />
                            <span>{t.posCounter}</span>
                        </Link>

                        <div className="flex items-center rounded-lg border border-slate-300 bg-slate-100 p-0.5 text-xs">
                            {(['en', 'hi', 'hinglish'] as const).map((loc) => (
                                <button
                                    key={loc}
                                    type="button"
                                    onClick={() => changeLocale(loc)}
                                    className={`rounded-md px-2 py-1 font-medium cursor-pointer ${
                                        locale === loc ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900'
                                    }`}
                                >
                                    {loc === 'en' ? 'EN' : loc === 'hi' ? 'हिन्दी' : 'Hinglish'}
                                </button>
                            ))}
                        </div>

                        <button
                            type="button"
                            onClick={toggleMode}
                            className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold cursor-pointer ${
                                uiMode === 'SIMPLE'
                                    ? 'bg-indigo-600 text-white hover:bg-indigo-700'
                                    : 'bg-amber-500 text-slate-950 hover:bg-amber-400'
                            }`}
                            title="Ctrl+Shift+M"
                        >
                            {uiMode === 'SIMPLE' ? (
                                <ToggleLeft className="h-4 w-4" />
                            ) : (
                                <ToggleRight className="h-4 w-4" />
                            )}
                            <span>{uiMode === 'SIMPLE' ? t.switchToPro : t.switchToSimple}</span>
                        </button>

                        <button
                            type="button"
                            onClick={() => router.post('/logout')}
                            className="inline-flex items-center gap-1 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-rose-50 hover:text-rose-700 cursor-pointer"
                        >
                            <LogOut className="h-3.5 w-3.5" />
                            <span className="hidden sm:inline">{t.logout}</span>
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
