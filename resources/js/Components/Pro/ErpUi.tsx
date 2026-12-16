import { ChevronDown, ChevronUp, Plus, Search, X } from 'lucide-react';
import { ReactNode, useState } from 'react';
import { btnIndigoCls, btnOutlineCls, cardCls } from './proUi';

export function ErpField({
    label,
    hint,
    required,
    className = '',
    children,
}: {
    label: string;
    hint?: string;
    required?: boolean;
    className?: string;
    children: ReactNode;
}) {
    return (
        <label className={`block space-y-1 ${className}`}>
            <span className="block text-[11px] font-semibold uppercase tracking-wide text-slate-600">
                {label}
                {required && <span className="ml-0.5 text-rose-500">*</span>}
            </span>
            {children}
            {hint && <span className="block text-[10px] leading-snug text-slate-400">{hint}</span>}
        </label>
    );
}

export function ErpSearchBar({
    value,
    onChange,
    placeholder = 'Search records...',
    className = '',
}: {
    value: string;
    onChange: (value: string) => void;
    placeholder?: string;
    className?: string;
}) {
    return (
        <div className={`relative min-w-[200px] ${className}`}>
            <Search className="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
            <input
                type="text"
                value={value}
                onChange={(e) => onChange(e.target.value)}
                placeholder={placeholder}
                className="w-full rounded-lg border border-slate-300 bg-white py-1.5 pr-7 pl-8 text-xs text-slate-800 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
            />
            {value && (
                <button
                    type="button"
                    onClick={() => onChange('')}
                    title="Clear search"
                    className="absolute top-1/2 right-2 -translate-y-1/2 rounded p-0.5 text-slate-400 hover:text-slate-700 cursor-pointer"
                >
                    <X className="h-3.5 w-3.5" />
                </button>
            )}
        </div>
    );
}

export function ErpSectionToolbar({
    title,
    subtitle,
    count,
    search,
    onSearchChange,
    searchPlaceholder,
    actions,
}: {
    title: string;
    subtitle?: string;
    count?: number | string;
    search?: string;
    onSearchChange?: (val: string) => void;
    searchPlaceholder?: string;
    actions?: ReactNode;
}) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200/90 bg-white px-4 py-3.5 shadow-xs">
            <div className="min-w-0">
                <div className="flex items-center gap-2">
                    <h2 className="text-sm font-bold text-slate-900">{title}</h2>
                    {count !== undefined && (
                        <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">
                            {count}
                        </span>
                    )}
                </div>
                {subtitle && <p className="mt-0.5 text-xs text-slate-500">{subtitle}</p>}
            </div>
            <div className="flex flex-wrap items-center gap-2">
                {onSearchChange !== undefined && (
                    <ErpSearchBar
                        value={search ?? ''}
                        onChange={onSearchChange}
                        placeholder={searchPlaceholder}
                        className="w-56"
                    />
                )}
                {actions}
            </div>
        </div>
    );
}

export function ErpCollapsibleForm({
    title,
    subtitle,
    buttonLabel,
    badge,
    defaultOpen = false,
    open: controlledOpen,
    onToggle,
    children,
}: {
    title: string;
    subtitle?: string;
    buttonLabel?: string;
    badge?: string;
    defaultOpen?: boolean;
    open?: boolean;
    onToggle?: (next: boolean) => void;
    children: ReactNode;
}) {
    const [internalOpen, setInternalOpen] = useState(defaultOpen);
    const isOpen = controlledOpen !== undefined ? controlledOpen : internalOpen;
    const setOpen = (next: boolean) => {
        if (onToggle) onToggle(next);
        if (controlledOpen === undefined) setInternalOpen(next);
    };

    return (
        <div className={cardCls}>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div className="flex items-center gap-2">
                        <h3 className="text-sm font-bold text-slate-900">{title}</h3>
                        {badge && (
                            <span className="rounded-md bg-indigo-50 px-2 py-0.5 text-[10px] font-semibold text-indigo-700">
                                {badge}
                            </span>
                        )}
                    </div>
                    {subtitle && <p className="mt-0.5 text-xs text-slate-500">{subtitle}</p>}
                </div>
                <button
                    type="button"
                    onClick={() => setOpen(!isOpen)}
                    className={isOpen ? btnOutlineCls : btnIndigoCls}
                >
                    {isOpen ? (
                        <>
                            <ChevronUp className="h-3.5 w-3.5" />
                            <span>Hide Form</span>
                        </>
                    ) : (
                        <>
                            <Plus className="h-3.5 w-3.5" />
                            <span>{buttonLabel || `Open ${title}`}</span>
                        </>
                    )}
                </button>
            </div>
            {isOpen && <div className="mt-4 border-t border-slate-100 pt-4">{children}</div>}
        </div>
    );
}

export function ErpBadge({
    tone = 'slate',
    children,
}: {
    tone?: 'slate' | 'emerald' | 'amber' | 'rose' | 'indigo';
    children: ReactNode;
}) {
    const styles: Record<string, string> = {
        slate: 'bg-slate-100 text-slate-700',
        emerald: 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200/70',
        amber: 'bg-amber-50 text-amber-800 ring-1 ring-amber-200/70',
        rose: 'bg-rose-50 text-rose-700 ring-1 ring-rose-200/70',
        indigo: 'bg-indigo-50 text-indigo-700 ring-1 ring-indigo-200/70',
    };
    return (
        <span className={`inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-semibold ${styles[tone]}`}>
            {children}
        </span>
    );
}

export function ErpEmptyRow({ colSpan, message }: { colSpan: number; message: string }) {
    return (
        <tr>
            <td colSpan={colSpan} className="px-4 py-8 text-center text-xs text-slate-400">
                {message}
            </td>
        </tr>
    );
}
