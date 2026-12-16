import React, { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { CheckCircle2, Sparkles, UserPlus } from 'lucide-react';

export default function Login({ canDemoLogin }: { canDemoLogin: boolean }) {
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [tab, setTab] = useState<'login' | 'register'>('login');

    const [loginForm, setLoginForm] = useState({ email: '', password: '', remember: true });
    const [regForm, setRegForm] = useState({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        business_name: '',
        state_code: '27',
        ui_mode: 'SIMPLE' as 'SIMPLE' | 'PRO',
        locale: 'hinglish' as 'en' | 'hi' | 'hinglish',
    });

    const handleLogin = (e: React.FormEvent) => {
        e.preventDefault();
        router.post('/login', loginForm);
    };

    const handleRegister = (e: React.FormEvent) => {
        e.preventDefault();
        router.post('/register', regForm);
    };

    const errorList = Object.values(errors ?? {}).filter(Boolean);

    return (
        <div className="flex min-h-screen items-center justify-center bg-gradient-to-br from-slate-900 via-slate-800 to-emerald-950 p-4">
            <div className="grid w-full max-w-4xl overflow-hidden rounded-3xl bg-white shadow-2xl md:grid-cols-2">
                <div className="flex flex-col justify-between bg-slate-900 p-8 text-white">
                    <div>
                        <div className="inline-flex items-center gap-2 rounded-full bg-emerald-500/20 px-3 py-1 text-xs font-semibold text-emerald-300">
                            <Sparkles className="h-3.5 w-3.5" />
                            <span>LedgerCraft v2</span>
                        </div>
                        <h1 className="mt-4 text-3xl font-extrabold tracking-tight">
                            Simple for Everyone.
                            <br />
                            Built for CAs.
                        </h1>
                        <p className="mt-3 text-sm text-slate-300">
                            Create bills, track udhar/receivables, manage GST & offline POS effortlessly — backed by
                            immutable MySQL double-entry accounting.
                        </p>
                    </div>

                    <ul className="mt-8 space-y-3 text-sm text-slate-200">
                        <li className="flex items-center gap-2">
                            <CheckCircle2 className="h-4 w-4 text-emerald-400" />
                            <span>Zero-jargon Simple Mode in English, हिन्दी & Hinglish</span>
                        </li>
                        <li className="flex items-center gap-2">
                            <CheckCircle2 className="h-4 w-4 text-emerald-400" />
                            <span>1-Click Pro Mode with Tally shortcuts (Alt+G, F4–F9)</span>
                        </li>
                        <li className="flex items-center gap-2">
                            <CheckCircle2 className="h-4 w-4 text-emerald-400" />
                            <span>Works Offline at Retail POS Counters</span>
                        </li>
                    </ul>
                </div>

                <div className="p-8">
                    <div className="mb-6 flex rounded-xl bg-slate-100 p-1 text-sm font-semibold">
                        <button
                            type="button"
                            onClick={() => setTab('login')}
                            className={`flex-1 rounded-lg py-2 cursor-pointer ${
                                tab === 'login' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
                            }`}
                        >
                            Sign In
                        </button>
                        <button
                            type="button"
                            onClick={() => setTab('register')}
                            className={`flex-1 rounded-lg py-2 cursor-pointer ${
                                tab === 'register' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
                            }`}
                        >
                            Create Business
                        </button>
                    </div>

                    {errorList.length > 0 && (
                        <div className="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800">
                            {errorList.join(' | ')}
                        </div>
                    )}

                    {tab === 'login' ? (
                        <form onSubmit={handleLogin} className="space-y-4">
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-slate-600">Email</label>
                                <input
                                    type="email"
                                    required
                                    value={loginForm.email}
                                    onChange={(e) => setLoginForm((p) => ({ ...p, email: e.target.value }))}
                                    placeholder="you@business.com"
                                    className="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-600"
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-slate-600">Password</label>
                                <input
                                    type="password"
                                    required
                                    value={loginForm.password}
                                    onChange={(e) => setLoginForm((p) => ({ ...p, password: e.target.value }))}
                                    placeholder="••••••••"
                                    className="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-600"
                                />
                            </div>
                            <button
                                type="submit"
                                className="w-full rounded-xl bg-slate-900 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 cursor-pointer"
                            >
                                Sign In
                            </button>

                            {canDemoLogin && (
                                <div className="border-t border-slate-200 pt-4">
                                    <button
                                        type="button"
                                        onClick={() => router.post('/demo-login')}
                                        className="w-full rounded-xl border-2 border-emerald-600 bg-emerald-50 py-2.5 text-sm font-bold text-emerald-800 hover:bg-emerald-100 cursor-pointer"
                                    >
                                        1-Click Demo Sign-In (Apex Enterprises)
                                    </button>
                                </div>
                            )}
                        </form>
                    ) : (
                        <form onSubmit={handleRegister} className="space-y-3">
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-slate-600">Your Name</label>
                                <input
                                    required
                                    value={regForm.name}
                                    onChange={(e) => setRegForm((p) => ({ ...p, name: e.target.value }))}
                                    placeholder="Ramesh Kumar"
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-slate-600">Business / Shop Name</label>
                                <input
                                    required
                                    value={regForm.business_name}
                                    onChange={(e) => setRegForm((p) => ({ ...p, business_name: e.target.value }))}
                                    placeholder="Kumar Traders"
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                            </div>
                            <div className="grid grid-cols-2 gap-2">
                                <div>
                                    <label className="mb-1 block text-xs font-semibold text-slate-600">Language</label>
                                    <select
                                        value={regForm.locale}
                                        onChange={(e) =>
                                            setRegForm((p) => ({ ...p, locale: e.target.value as 'en' | 'hi' | 'hinglish' }))
                                        }
                                        className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                    >
                                        <option value="hinglish">Hinglish</option>
                                        <option value="hi">हिन्दी</option>
                                        <option value="en">English</option>
                                    </select>
                                </div>
                                <div>
                                    <label className="mb-1 block text-xs font-semibold text-slate-600">Mode</label>
                                    <select
                                        value={regForm.ui_mode}
                                        onChange={(e) =>
                                            setRegForm((p) => ({ ...p, ui_mode: e.target.value as 'SIMPLE' | 'PRO' }))
                                        }
                                        className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                    >
                                        <option value="SIMPLE">Simple Mode</option>
                                        <option value="PRO">Pro / CA Mode</option>
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-slate-600">Email</label>
                                <input
                                    type="email"
                                    required
                                    value={regForm.email}
                                    onChange={(e) => setRegForm((p) => ({ ...p, email: e.target.value }))}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                            </div>
                            <div className="grid grid-cols-2 gap-2">
                                <input
                                    type="password"
                                    required
                                    minLength={8}
                                    placeholder="Password (8+)"
                                    value={regForm.password}
                                    onChange={(e) => setRegForm((p) => ({ ...p, password: e.target.value }))}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                                <input
                                    type="password"
                                    required
                                    minLength={8}
                                    placeholder="Confirm"
                                    value={regForm.password_confirmation}
                                    onChange={(e) => setRegForm((p) => ({ ...p, password_confirmation: e.target.value }))}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                            </div>
                            <button
                                type="submit"
                                className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700 cursor-pointer"
                            >
                                <UserPlus className="h-4 w-4" />
                                <span>Start Free Workspace</span>
                            </button>
                        </form>
                    )}
                </div>
            </div>
        </div>
    );
}
