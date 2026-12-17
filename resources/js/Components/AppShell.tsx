import React, { useEffect, useMemo, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import {
    Building2,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Command,
    Globe,
    KeyRound,
    LogOut,
    Menu,
    PanelLeftClose,
    PanelLeftOpen,
    Plus,
    Search,
    Settings,
    ShoppingCart,
    SlidersHorizontal,
    Sparkles,
    Store,
    ToggleLeft,
    ToggleRight,
    X,
} from 'lucide-react';
import { getLabels } from '../i18n/labels';
import {
    CATEGORY_CODES,
    resolveCategoryMeta,
    type BusinessCategoryInfo,
    type PosSettings,
} from '../lib/businessCategories';
import { GO_TO_COMMANDS, PRO_NAV_GROUPS, SIMPLE_NAV_ITEMS } from '../lib/navigation';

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
            business_category?: string;
            pos_settings?: PosSettings;
        };
        categories?: Record<string, BusinessCategoryInfo>;
        activeBranch: { id: number; code: string; name: string; gstin?: string; state_code: string } | null;
        activeFy: { id: number; code: string; start_date: string; end_date: string; is_closed: boolean } | null;
        companies: Array<{ id: number; code: string; name: string }>;
        branches?: Array<{ id: number; code: string; name: string; state_code?: string }>;
        financialYears?: Array<{ id: number; code: string; start_date: string; end_date: string; is_closed: boolean; is_active: boolean }>;
    } | null;
    flash?: { success?: string | null; error?: string | null };
    errors?: Record<string, string>;
}

export default function AppShell({
    children,
    title,
    activeProSection,
    hideSidebar = false,
    onQuickCreateLedger,
}: {
    children: React.ReactNode;
    title?: string;
    activeProSection?: string;
    hideSidebar?: boolean;
    onQuickCreateLedger?: () => void;
}) {
    const page = usePage<SharedProps>();
    const { auth, tenant, flash, errors } = page.props;
    const user = auth?.user;
    const uiMode = user?.ui_mode ?? 'SIMPLE';
    const locale = user?.locale ?? 'en';
    const t = getLabels(locale);
    const currentPath = page.url.split('?')[0];

    const isProRoute = currentPath.startsWith('/pro') || (uiMode === 'PRO' && !currentPath.startsWith('/simple') && !currentPath.startsWith('/pos'));

    const [sidebarCollapsed, setSidebarCollapsed] = useState<boolean>(() => {
        if (typeof window === 'undefined') return false;
        return window.localStorage.getItem('lc_sidebar_collapsed') === '1';
    });
    const [mobileNavOpen, setMobileNavOpen] = useState(false);
    const [sidebarFilter, setSidebarFilter] = useState('');
    const [openGroupIds, setOpenGroupIds] = useState<string[]>(() => {
        const activeGrp = PRO_NAV_GROUPS.find((g) => g.items.some((it) => it.key === activeProSection));
        return activeGrp ? Array.from(new Set(['books', 'sales', activeGrp.id])) : ['books', 'sales'];
    });

    const [quickMenuOpen, setQuickMenuOpen] = useState(false);
    const [paletteOpen, setPaletteOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [drawerOpen, setDrawerOpen] = useState(false);
    const [drawerSubSection, setDrawerSubSection] = useState<'none' | 'company' | 'password'>('none');

    const [companyForm, setCompanyForm] = useState({
        code: '',
        name: '',
        business_category: 'GENERAL_RETAIL',
        state_code: '27',
        pan: '',
        gst_scheme: 'REGULAR',
        ho_gstin: '',
        fy_code: '2026-27',
        fy_start_date: '2026-04-01',
        fy_end_date: '2027-03-31',
    });
    const [storeSettingsForm, setStoreSettingsForm] = useState({
        business_category: tenant?.company?.business_category ?? 'GENERAL_RETAIL',
        pos_mode: (tenant?.company?.pos_settings?.pos_mode ?? 'SALE_AND_RECEIVE') as 'SALE_ONLY' | 'SALE_AND_RECEIVE',
        show_shift_totals_on_pos: Boolean(tenant?.company?.pos_settings?.show_shift_totals_on_pos ?? false),
        allow_pos_returns: Boolean(tenant?.company?.pos_settings?.allow_pos_returns ?? false),
        allow_item_discount: Boolean(tenant?.company?.pos_settings?.allow_item_discount ?? true),
        allow_global_discount: Boolean(tenant?.company?.pos_settings?.allow_global_discount ?? false),
    });
    const activeCategoryMeta = resolveCategoryMeta(tenant?.company?.business_category, tenant?.categories);

    useEffect(() => {
        setStoreSettingsForm({
            business_category: tenant?.company?.business_category ?? 'GENERAL_RETAIL',
            pos_mode: (tenant?.company?.pos_settings?.pos_mode ?? 'SALE_AND_RECEIVE') as 'SALE_ONLY' | 'SALE_AND_RECEIVE',
            show_shift_totals_on_pos: Boolean(tenant?.company?.pos_settings?.show_shift_totals_on_pos ?? false),
            allow_pos_returns: Boolean(tenant?.company?.pos_settings?.allow_pos_returns ?? false),
            allow_item_discount: Boolean(tenant?.company?.pos_settings?.allow_item_discount ?? true),
            allow_global_discount: Boolean(tenant?.company?.pos_settings?.allow_global_discount ?? false),
        });
    }, [
        tenant?.company?.id,
        tenant?.company?.business_category,
        tenant?.company?.pos_settings?.pos_mode,
        tenant?.company?.pos_settings?.show_shift_totals_on_pos,
        tenant?.company?.pos_settings?.allow_pos_returns,
        tenant?.company?.pos_settings?.allow_item_discount,
        tenant?.company?.pos_settings?.allow_global_discount,
    ]);
    const [passwordForm, setPasswordForm] = useState({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const toggleCollapse = () => {
        setSidebarCollapsed((prev) => {
            const next = !prev;
            try {
                window.localStorage.setItem('lc_sidebar_collapsed', next ? '1' : '0');
            } catch {
                // Ignore storage restriction
            }
            return next;
        });
    };

    const toggleGroup = (id: string) => {
        setOpenGroupIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
    };

    const toggleMode = () => {
        const nextMode = uiMode === 'SIMPLE' ? 'PRO' : 'SIMPLE';
        setDrawerOpen(false);
        setMobileNavOpen(false);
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
                setMobileNavOpen(false);
                setQuickMenuOpen(false);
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

    const filteredCommands = useMemo(
        () => GO_TO_COMMANDS.filter((c) => c.label.toLowerCase().includes(query.trim().toLowerCase())),
        [query]
    );

    const filteredProGroups = useMemo(() => {
        const q = sidebarFilter.trim().toLowerCase();
        if (!q) return PRO_NAV_GROUPS;
        return PRO_NAV_GROUPS.map((g) => ({
            ...g,
            items: g.items.filter((i) => i.label.toLowerCase().includes(q) || i.key.toLowerCase().includes(q)),
        })).filter((g) => g.items.length > 0);
    }, [sidebarFilter]);

    const currentSectionLabel = useMemo(() => {
        if (title) return title;
        if (isProRoute && activeProSection) {
            for (const g of PRO_NAV_GROUPS) {
                const hit = g.items.find((it) => it.key === activeProSection);
                if (hit) return hit.label;
            }
        }
        const simpleHit = SIMPLE_NAV_ITEMS.find((s) => (s.exact ? currentPath === s.href : currentPath.startsWith(s.href)));
        if (simpleHit) {
            if (simpleHit.labelKey === 'home') return t.backHome.replace('Back to ', '');
            return t[simpleHit.labelKey];
        }
        return 'Workspace';
    }, [title, isProRoute, activeProSection, currentPath, t]);

    const errorList = errors ? Object.values(errors).filter(Boolean) : [];
    const initials = (user?.name ?? 'U')
        .split(' ')
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase() ?? '')
        .join('');

    const renderSidebarBody = (compact: boolean, onNavigate?: () => void) => (
        <div className="flex h-full flex-col bg-slate-950 text-slate-300">
            {/* Brand Header */}
            <div className="flex h-14 shrink-0 items-center justify-between border-b border-slate-800/90 px-3.5">
                <Link
                    href={isProRoute ? '/pro/overview' : '/simple'}
                    onClick={onNavigate}
                    className="flex min-w-0 items-center gap-2.5"
                >
                    <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-emerald-500 text-slate-950 shadow-sm">
                        <Sparkles className="h-4 w-4" />
                    </div>
                    {!compact && (
                        <div className="min-w-0">
                            <div className="truncate text-sm font-extrabold tracking-tight text-white">LedgerCraft</div>
                            <div className="truncate text-[10px] font-semibold uppercase tracking-wider text-emerald-400">
                                {isProRoute ? 'Pro / CA Suite' : 'Smart Billing'}
                            </div>
                        </div>
                    )}
                </Link>
                {onNavigate && (
                    <button
                        type="button"
                        onClick={onNavigate}
                        className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-800 hover:text-white lg:hidden cursor-pointer"
                        aria-label="Close Menu"
                    >
                        <X className="h-4 w-4" />
                    </button>
                )}
            </div>

            {/* Primary CTA + Filter */}
            <div className="space-y-2 border-b border-slate-800/80 p-3">
                <Link
                    href={isProRoute ? '/pro/documents' : '/simple/bill'}
                    onClick={onNavigate}
                    title={isProRoute ? 'Create New Invoice or Bill' : t.createBill}
                    className={`flex items-center justify-center gap-2 rounded-xl bg-emerald-500 py-2 text-xs font-bold text-slate-950 shadow-sm transition hover:bg-emerald-400 ${
                        compact ? 'px-2' : 'px-3'
                    }`}
                >
                    <Plus className="h-4 w-4 shrink-0" />
                    {!compact && <span>{isProRoute ? 'New Invoice / Bill' : t.createBill}</span>}
                </Link>

                {isProRoute && !compact && (
                    <div className="relative">
                        <Search className="pointer-events-none absolute top-1/2 left-2.5 h-3.5 w-3.5 -translate-y-1/2 text-slate-500" />
                        <input
                            type="text"
                            value={sidebarFilter}
                            onChange={(e) => setSidebarFilter(e.target.value)}
                            placeholder="Filter modules..."
                            className="w-full rounded-lg border border-slate-800 bg-slate-900/90 py-1.5 pr-7 pl-8 text-xs text-slate-200 placeholder:text-slate-500 focus:border-emerald-500 focus:outline-none"
                        />
                        {sidebarFilter && (
                            <button
                                type="button"
                                onClick={() => setSidebarFilter('')}
                                className="absolute top-1/2 right-2 -translate-y-1/2 text-slate-500 hover:text-slate-300 cursor-pointer"
                            >
                                <X className="h-3 w-3" />
                            </button>
                        )}
                    </div>
                )}
            </div>

            {/* Scrollable Navigation Links */}
            <nav aria-label="Primary Workspace Navigation" className="flex-1 space-y-2 overflow-y-auto px-2.5 py-3">
                {isProRoute ? (
                    filteredProGroups.map((grp) => {
                        const isForceOpen = sidebarFilter.trim().length > 0 || compact;
                        const isOpen = isForceOpen || openGroupIds.includes(grp.id) || grp.items.some((it) => it.key === activeProSection);
                        return (
                            <div key={grp.id} className="space-y-0.5">
                                {!compact && (
                                    <button
                                        type="button"
                                        onClick={() => toggleGroup(grp.id)}
                                        className="flex w-full items-center justify-between rounded-md px-2 py-1 text-[10px] font-bold uppercase tracking-wider text-slate-500 hover:text-slate-300 cursor-pointer"
                                    >
                                        <span>{grp.label}</span>
                                        {isOpen ? <ChevronDown className="h-3 w-3" /> : <ChevronRight className="h-3 w-3" />}
                                    </button>
                                )}
                                {isOpen && (
                                    <div className="space-y-0.5">
                                        {grp.items.map((item) => {
                                            const Icon = item.icon;
                                            const active = activeProSection === item.key || currentPath === item.href;
                                            return (
                                                <Link
                                                    key={item.key}
                                                    href={item.href}
                                                    preserveScroll
                                                    onClick={onNavigate}
                                                    title={item.label}
                                                    className={`group flex items-center justify-between rounded-lg px-2.5 py-2 text-xs font-medium transition ${
                                                        active
                                                            ? 'bg-emerald-500/15 text-emerald-300 ring-1 ring-emerald-500/30'
                                                            : 'text-slate-300 hover:bg-slate-800/80 hover:text-white'
                                                    } ${compact ? 'justify-center px-2' : ''}`}
                                                >
                                                    <span className="flex min-w-0 items-center gap-2.5">
                                                        <Icon className={`h-4 w-4 shrink-0 ${active ? 'text-emerald-400' : 'text-slate-400 group-hover:text-slate-200'}`} />
                                                        {!compact && <span className="truncate">{item.label}</span>}
                                                    </span>
                                                    {!compact && item.shortcut && (
                                                        <span className="rounded bg-slate-800 px-1.5 py-0.5 font-mono text-[9px] text-slate-400">
                                                            {item.shortcut}
                                                        </span>
                                                    )}
                                                </Link>
                                            );
                                        })}
                                    </div>
                                )}
                            </div>
                        );
                    })
                ) : (
                    <div className="space-y-1">
                        {!compact && (
                            <div className="px-2 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-500">
                                Business Menu
                            </div>
                        )}
                        {SIMPLE_NAV_ITEMS.map((item) => {
                            const Icon = item.icon;
                            const active = item.exact ? currentPath === item.href : currentPath.startsWith(item.href);
                            const label = item.labelKey === 'home' ? t.backHome.replace('Back to ', '') : t[item.labelKey];
                            return (
                                <Link
                                    key={item.href}
                                    href={item.href}
                                    onClick={onNavigate}
                                    title={label}
                                    className={`group flex items-center gap-2.5 rounded-lg px-3 py-2.5 text-xs font-semibold transition ${
                                        active
                                            ? 'bg-emerald-500/15 text-emerald-300 ring-1 ring-emerald-500/30'
                                            : 'text-slate-300 hover:bg-slate-800/80 hover:text-white'
                                    } ${compact ? 'justify-center px-2' : ''}`}
                                >
                                    <Icon className={`h-4 w-4 shrink-0 ${active ? 'text-emerald-400' : 'text-slate-400 group-hover:text-white'}`} />
                                    {!compact && <span className="truncate">{label}</span>}
                                </Link>
                            );
                        })}
                    </div>
                )}
            </nav>

            {/* Sidebar Footer */}
            <div className="shrink-0 space-y-1.5 border-t border-slate-800/90 p-2.5">
                {onQuickCreateLedger && !compact && (
                    <button
                        type="button"
                        onClick={onQuickCreateLedger}
                        className="flex w-full items-center justify-between rounded-lg bg-slate-900 px-2.5 py-1.5 text-[11px] font-semibold text-slate-300 hover:bg-slate-800 hover:text-white cursor-pointer"
                    >
                        <span>+ Quick Ledger</span>
                        <kbd className="rounded bg-slate-800 px-1.5 py-0.5 font-mono text-[10px] text-slate-400">Alt+C</kbd>
                    </button>
                )}
                <button
                    type="button"
                    onClick={() => {
                        onNavigate?.();
                        setDrawerOpen(true);
                    }}
                    title="Company, FY & Settings"
                    className={`flex w-full items-center gap-2.5 rounded-lg bg-slate-900/90 px-2.5 py-2 text-xs font-semibold text-slate-200 transition hover:bg-slate-800 cursor-pointer ${
                        compact ? 'justify-center' : 'justify-between'
                    }`}
                >
                    <span className="flex min-w-0 items-center gap-2">
                        <Settings className="h-4 w-4 shrink-0 text-emerald-400" />
                        {!compact && <span className="truncate">Company, FY & Settings</span>}
                    </span>
                    {!compact && <ChevronRight className="h-3.5 w-3.5 shrink-0 text-slate-500" />}
                </button>
            </div>
        </div>
    );

    return (
        <div className="flex min-h-screen w-full bg-slate-100 text-slate-900">
            {/* Desktop Persistent Enterprise Sidebar */}
            {!hideSidebar && (
                <aside
                    data-app-sidebar="true"
                    className={`hidden shrink-0 lg:sticky lg:top-0 lg:block lg:h-screen transition-all duration-200 ${
                        sidebarCollapsed ? 'lg:w-[72px]' : 'lg:w-64'
                    }`}
                >
                    {renderSidebarBody(sidebarCollapsed)}
                </aside>
            )}

            {/* Mobile & Tablet Off-Canvas Sidebar Drawer */}
            {!hideSidebar && mobileNavOpen && (
                <div className="fixed inset-0 z-50 flex lg:hidden">
                    <div className="w-72 max-w-[85vw] shrink-0 shadow-2xl">
                        {renderSidebarBody(false, () => setMobileNavOpen(false))}
                    </div>
                    <div
                        className="flex-1 bg-slate-950/60 backdrop-blur-[1px]"
                        onClick={() => setMobileNavOpen(false)}
                        aria-hidden="true"
                    />
                </div>
            )}

            {/* Fluid Full-Width Content Workspace */}
            <div className="flex min-w-0 flex-1 flex-col">
                <header className="no-print sticky top-0 z-30 flex h-14 w-full items-center justify-between gap-2 border-b border-slate-200 bg-white/95 px-3 backdrop-blur sm:px-5">
                    <div className="flex min-w-0 items-center gap-2 sm:gap-3">
                        {!hideSidebar && (
                            <>
                                <button
                                    type="button"
                                    onClick={() => setMobileNavOpen(true)}
                                    aria-label="Open Navigation Menu"
                                    className="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 lg:hidden cursor-pointer"
                                >
                                    <Menu className="h-4 w-4" />
                                </button>
                                <button
                                    type="button"
                                    onClick={toggleCollapse}
                                    title={sidebarCollapsed ? 'Expand Sidebar' : 'Collapse Sidebar'}
                                    className="hidden h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 lg:inline-flex cursor-pointer"
                                >
                                    {sidebarCollapsed ? <PanelLeftOpen className="h-4 w-4" /> : <PanelLeftClose className="h-4 w-4" />}
                                </button>
                            </>
                        )}

                        {hideSidebar && (
                            <Link
                                href={uiMode === 'SIMPLE' ? '/simple' : '/pro/overview'}
                                className="flex shrink-0 items-center gap-2 rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-bold text-white"
                            >
                                <ChevronLeft className="h-4 w-4 text-emerald-400" />
                                <span>LedgerCraft</span>
                            </Link>
                        )}

                        <div className="min-w-0">
                            <div className="truncate text-sm font-bold text-slate-900">{currentSectionLabel}</div>
                        </div>

                        {tenant?.company && (
                            <button
                                type="button"
                                onClick={() => setDrawerOpen(true)}
                                title="Switch Company, Business Category, Branch or Settings"
                                className="hidden md:inline-flex min-w-0 items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer"
                            >
                                <Building2 className="h-3.5 w-3.5 shrink-0 text-slate-500" />
                                <span className="truncate max-w-[180px] xl:max-w-xs">
                                    {tenant.company.name}
                                    {tenant.activeBranch ? ` · ${tenant.activeBranch.code}` : ''}
                                    {tenant.activeFy ? ` · FY ${tenant.activeFy.code}` : ''}
                                </span>
                                <span className="rounded-md bg-indigo-100 px-1.5 py-0.5 text-[10px] font-bold text-indigo-800">
                                    {activeCategoryMeta.short_label}
                                </span>
                                <ChevronDown className="h-3.5 w-3.5 shrink-0 text-slate-400" />
                            </button>
                        )}
                    </div>

                    <div className="flex shrink-0 items-center gap-1.5 sm:gap-2">
                        {/* Quick Create Menu */}
                        <div className="relative">
                            <button
                                type="button"
                                onClick={() => setQuickMenuOpen((v) => !v)}
                                className="inline-flex items-center gap-1 rounded-lg bg-indigo-600 px-2.5 py-1.5 text-xs font-semibold text-white shadow-xs hover:bg-indigo-700 cursor-pointer"
                            >
                                <Plus className="h-3.5 w-3.5" />
                                <span className="hidden sm:inline">Quick Add</span>
                                <ChevronDown className="h-3 w-3 opacity-80" />
                            </button>
                            {quickMenuOpen && (
                                <>
                                    <div className="fixed inset-0 z-40" onClick={() => setQuickMenuOpen(false)} aria-hidden="true" />
                                    <div className="absolute right-0 z-50 mt-1.5 w-56 rounded-xl border border-slate-200 bg-white p-1.5 text-xs shadow-xl">
                                        <div className="px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                            Create Instantly
                                        </div>
                                        {[
                                            { label: 'Sales Invoice / Purchase Bill', href: isProRoute ? '/pro/documents' : '/simple/bill' },
                                            { label: 'Accounting Voucher (F4–F9)', href: '/pro/voucher' },
                                            { label: 'Customer / Vendor Master', href: '/pro/parties' },
                                            { label: 'Inventory Item / Stock', href: isProRoute ? '/pro/inventory' : '/simple/stock' },
                                            { label: 'Retail POS Sale', href: '/pos' },
                                        ].map((q) => (
                                            <Link
                                                key={q.label}
                                                href={q.href}
                                                onClick={() => setQuickMenuOpen(false)}
                                                className="block rounded-lg px-2.5 py-2 font-medium text-slate-700 hover:bg-slate-100"
                                            >
                                                {q.label}
                                            </Link>
                                        ))}
                                    </div>
                                </>
                            )}
                        </div>

                        <button
                            type="button"
                            onClick={() => setPaletteOpen(true)}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-100 cursor-pointer"
                            title="Alt+G or Ctrl+K"
                        >
                            <Search className="h-3.5 w-3.5" />
                            <span className="hidden sm:inline">Go To</span>
                            <kbd className="hidden md:inline rounded bg-slate-100 px-1 text-[10px] text-slate-500">Alt+G</kbd>
                        </button>

                        <Link
                            href="/pos"
                            className="inline-flex items-center gap-1.5 rounded-lg border border-emerald-600 bg-emerald-50 px-2.5 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-100"
                        >
                            <ShoppingCart className="h-3.5 w-3.5" />
                            <span className="hidden md:inline">{t.posCounter}</span>
                        </Link>

                        <button
                            type="button"
                            onClick={() => setDrawerOpen(true)}
                            aria-label="Open Workspace Settings"
                            className="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-slate-800 cursor-pointer"
                        >
                            <span className="flex h-4 w-4 items-center justify-center rounded-full bg-emerald-500 text-[9px] font-extrabold text-slate-950">
                                {initials || 'U'}
                            </span>
                            <span className="hidden sm:inline">Settings</span>
                        </button>
                    </div>
                </header>

                <main className="w-full flex-1 px-3 py-4 sm:px-5 sm:py-5 lg:px-6">
                    {flash?.success && (
                        <div className="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold text-emerald-900 shadow-xs">
                            {flash.success}
                        </div>
                    )}

                    {(flash?.error || errorList.length > 0) && (
                        <div className="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-900 shadow-xs">
                            {flash?.error ?? errorList.join(' | ')}
                        </div>
                    )}

                    {children}
                </main>
            </div>

            {/* Right Slide-Over Workspace & Account Settings Drawer */}
            {drawerOpen && (
                <div className="fixed inset-0 z-50 flex justify-end bg-slate-900/50 backdrop-blur-[1px]">
                    <div className="flex-1" onClick={() => setDrawerOpen(false)} aria-hidden="true" />
                    <aside
                        aria-label="Workspace Settings Drawer"
                        className="flex h-full w-full max-w-md flex-col border-l border-slate-200 bg-white shadow-2xl"
                    >
                        <div className="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                            <div>
                                <h2 className="text-sm font-extrabold text-slate-900">Workspace &amp; Preferences</h2>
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

                            <div className="space-y-3 rounded-2xl border border-indigo-200 bg-indigo-50/40 p-4">
                                <div className="flex items-center justify-between">
                                    <div className="flex items-center gap-1.5 font-bold uppercase tracking-wide text-indigo-900">
                                        <Store className="h-3.5 w-3.5 text-indigo-600" />
                                        <span>Admin Main Settings (Category &amp; POS)</span>
                                    </div>
                                    <SlidersHorizontal className="h-3.5 w-3.5 text-indigo-500" />
                                </div>

                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        router.post('/organization/store-settings', storeSettingsForm, {
                                            preserveScroll: true,
                                            onSuccess: () => setDrawerOpen(false),
                                        });
                                    }}
                                    className="space-y-2.5"
                                >
                                    <div>
                                        <label className="mb-1 block font-semibold text-slate-700">Business Category (Drives Dashboard &amp; POS)</label>
                                        <select
                                            aria-label="Business Category"
                                            value={storeSettingsForm.business_category}
                                            onChange={(e) => setStoreSettingsForm((p) => ({ ...p, business_category: e.target.value }))}
                                            className="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-800"
                                        >
                                            {CATEGORY_CODES.map((code) => {
                                                const meta = resolveCategoryMeta(code, tenant?.categories);
                                                return (
                                                    <option key={code} value={code}>
                                                        {meta.label}
                                                    </option>
                                                );
                                            })}
                                        </select>
                                        <p className="mt-1 text-[11px] leading-snug text-slate-600">
                                            {resolveCategoryMeta(storeSettingsForm.business_category, tenant?.categories).description}
                                        </p>
                                    </div>

                                    <div>
                                        <label className="mb-1 block font-semibold text-slate-700">POS Counter Scope</label>
                                        <select
                                            aria-label="POS Counter Scope"
                                            value={storeSettingsForm.pos_mode}
                                            onChange={(e) => setStoreSettingsForm((p) => ({ ...p, pos_mode: e.target.value as 'SALE_ONLY' | 'SALE_AND_RECEIVE' }))}
                                            className="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-medium text-slate-800"
                                        >
                                            <option value="SALE_AND_RECEIVE">Counter Sale + Receive Purchase Order</option>
                                            <option value="SALE_ONLY">Counter Sale Only</option>
                                        </select>
                                    </div>

                                    <div className="space-y-1.5 rounded-xl border border-indigo-100 bg-white p-2.5 text-[11px] text-slate-700">
                                        <label className="flex items-center gap-2 cursor-pointer">
                                            <input
                                                type="checkbox"
                                                checked={storeSettingsForm.show_shift_totals_on_pos}
                                                onChange={(e) => setStoreSettingsForm((p) => ({ ...p, show_shift_totals_on_pos: e.target.checked }))}
                                                className="rounded border-slate-300 text-indigo-600"
                                            />
                                            <span>Show opening float &amp; shift sales totals on POS header</span>
                                        </label>
                                        <label className="flex items-center gap-2 cursor-pointer">
                                            <input
                                                type="checkbox"
                                                checked={storeSettingsForm.allow_pos_returns}
                                                onChange={(e) => setStoreSettingsForm((p) => ({ ...p, allow_pos_returns: e.target.checked }))}
                                                className="rounded border-slate-300 text-indigo-600"
                                            />
                                            <span>Allow salesperson to process POS returns</span>
                                        </label>
                                        <label className="flex items-center gap-2 cursor-pointer">
                                            <input
                                                type="checkbox"
                                                checked={storeSettingsForm.allow_item_discount}
                                                onChange={(e) => setStoreSettingsForm((p) => ({ ...p, allow_item_discount: e.target.checked }))}
                                                className="rounded border-slate-300 text-indigo-600"
                                            />
                                            <span>Allow line-item discount at counter</span>
                                        </label>
                                        <label className="flex items-center gap-2 cursor-pointer">
                                            <input
                                                type="checkbox"
                                                checked={storeSettingsForm.allow_global_discount}
                                                onChange={(e) => setStoreSettingsForm((p) => ({ ...p, allow_global_discount: e.target.checked }))}
                                                className="rounded border-slate-300 text-indigo-600"
                                            />
                                            <span>Allow extra bill-level discount at counter</span>
                                        </label>
                                    </div>

                                    <button
                                        type="submit"
                                        className="w-full rounded-xl bg-indigo-600 py-2 font-bold text-white hover:bg-indigo-700 cursor-pointer"
                                    >
                                        Save Category &amp; POS Settings
                                    </button>
                                </form>
                            </div>

                            <div className="space-y-3 rounded-2xl border border-slate-200 p-4">
                                <div className="font-bold uppercase tracking-wide text-slate-500">Mode &amp; Language</div>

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

                            <div className="space-y-2.5 rounded-2xl border border-slate-200 p-4">
                                <div className="font-bold uppercase tracking-wide text-slate-500">
                                    Business &amp; Account Actions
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
                                                        business_category: 'GENERAL_RETAIL',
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
                                        <select
                                            aria-label="New Business Category"
                                            value={companyForm.business_category}
                                            onChange={(e) => setCompanyForm((p) => ({ ...p, business_category: e.target.value }))}
                                            className="w-full rounded-lg border border-slate-300 px-2.5 py-2"
                                        >
                                            {CATEGORY_CODES.map((code) => {
                                                const meta = resolveCategoryMeta(code, tenant?.categories);
                                                return <option key={code} value={code}>{meta.label}</option>;
                                            })}
                                        </select>
                                        <div className="grid grid-cols-3 gap-2">
                                            <input
                                                placeholder="FY Code (2026-27)"
                                                value={companyForm.fy_code}
                                                onChange={(e) => setCompanyForm((p) => ({ ...p, fy_code: e.target.value }))}
                                                className="rounded-lg border border-slate-300 px-2.5 py-2"
                                            />
                                            <input
                                                type="date"
                                                aria-label="FY Start Date"
                                                value={companyForm.fy_start_date}
                                                onChange={(e) => setCompanyForm((p) => ({ ...p, fy_start_date: e.target.value }))}
                                                className="rounded-lg border border-slate-300 px-2 py-2"
                                            />
                                            <input
                                                type="date"
                                                aria-label="FY End Date"
                                                value={companyForm.fy_end_date}
                                                onChange={(e) => setCompanyForm((p) => ({ ...p, fy_end_date: e.target.value }))}
                                                className="rounded-lg border border-slate-300 px-2 py-2"
                                            />
                                        </div>
                                        <button
                                            type="submit"
                                            className="w-full rounded-xl bg-emerald-600 py-2 font-bold text-white hover:bg-emerald-700 cursor-pointer"
                                        >
                                            Create &amp; Switch Company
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
