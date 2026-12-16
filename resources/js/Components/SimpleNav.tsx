import React from 'react';
import { Link, usePage } from '@inertiajs/react';
import { ArrowDownLeft, ArrowUpRight, Boxes, FilePlus2, Home, ShoppingCart } from 'lucide-react';
import type { SharedProps } from './AppShell';
import { getLabels } from '../i18n/labels';

export default function SimpleNav() {
    const page = usePage<SharedProps>();
    const locale = page.props.auth?.user?.locale;
    const t = getLabels(locale);
    const currentPath = page.url.split('?')[0];

    const navItems = [
        { href: '/simple', label: t.backHome.replace('Back to ', ''), icon: Home, exact: true },
        { href: '/simple/bill', label: t.createBill, icon: FilePlus2, exact: false },
        { href: '/simple/money-in', label: t.moneyIn, icon: ArrowDownLeft, exact: false },
        { href: '/simple/money-out', label: t.moneyOut, icon: ArrowUpRight, exact: false },
        { href: '/simple/stock', label: t.stockCheck, icon: Boxes, exact: false },
        { href: '/pos', label: t.posCounter, icon: ShoppingCart, exact: false },
    ];

    return (
        <nav aria-label="Simple Mode Navigation" className="flex flex-wrap items-center gap-2 rounded-2xl border border-slate-200 bg-white p-2 shadow-xs">
            {navItems.map((item) => {
                const active = item.exact ? currentPath === item.href : currentPath.startsWith(item.href);
                const Icon = item.icon;
                return (
                    <Link
                        key={item.href}
                        href={item.href}
                        className={`inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-semibold transition ${
                            active
                                ? 'bg-slate-900 text-white shadow-xs'
                                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                        }`}
                    >
                        <Icon className="h-3.5 w-3.5" />
                        <span>{item.label}</span>
                    </Link>
                );
            })}
        </nav>
    );
}
