import React from 'react';

export interface SubTabItem {
    key: string;
    label: string;
    badge?: string | number;
}

export function ProSubTabs({
    tabs,
    active,
    onChange,
}: {
    tabs: SubTabItem[];
    active: string;
    onChange: (key: string) => void;
}) {
    return (
        <div
            role="tablist"
            className="flex flex-nowrap gap-1.5 overflow-x-auto rounded-xl border border-slate-200/90 bg-white p-1.5 shadow-xs sm:flex-wrap"
        >
            {tabs.map((tab) => {
                const isActive = active === tab.key;
                return (
                    <button
                        key={tab.key}
                        type="button"
                        role="tab"
                        aria-selected={isActive}
                        onClick={() => onChange(tab.key)}
                        className={`inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-lg px-3 py-1.5 text-xs font-semibold transition cursor-pointer ${
                            isActive
                                ? 'bg-slate-900 text-white shadow-xs'
                                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                        }`}
                    >
                        <span>{tab.label}</span>
                        {tab.badge !== undefined && (
                            <span
                                className={`rounded-full px-1.5 py-0.2 text-[10px] font-bold ${
                                    isActive ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-700'
                                }`}
                            >
                                {tab.badge}
                            </span>
                        )}
                    </button>
                );
            })}
        </div>
    );
}
