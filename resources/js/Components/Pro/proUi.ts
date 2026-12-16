export const cardCls = 'rounded-2xl border border-slate-200 bg-white p-5';
export const inputCls = 'w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-900';
export const selectCls = 'w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-900';
export const btnDarkCls = 'rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-bold text-white hover:bg-slate-800 cursor-pointer';
export const btnEmeraldCls = 'rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-700 cursor-pointer';
export const btnIndigoCls = 'rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-indigo-700 cursor-pointer';
export const btnAmberCls = 'rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-amber-700 cursor-pointer';
export const btnRoseCls = 'rounded-lg bg-rose-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-rose-700 cursor-pointer';

export function todayOrFyStart(fyStart?: string): string {
    return fyStart || new Date().toISOString().slice(0, 10);
}
