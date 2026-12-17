import React, { useEffect, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, Eye, EyeOff, Loader2, Sparkles, UserPlus } from 'lucide-react';
import { CATEGORY_CODES, resolveCategoryMeta, type BusinessCategoryInfo } from '../../lib/businessCategories';

const INDIA_GST_STATES: Array<[string, string]> = [
    ['01', '01 · Jammu & Kashmir'], ['02', '02 · Himachal Pradesh'], ['03', '03 · Punjab'],
    ['04', '04 · Chandigarh'], ['05', '05 · Uttarakhand'], ['06', '06 · Haryana'],
    ['07', '07 · Delhi'], ['08', '08 · Rajasthan'], ['09', '09 · Uttar Pradesh'],
    ['10', '10 · Bihar'], ['11', '11 · Sikkim'], ['12', '12 · Arunachal Pradesh'],
    ['13', '13 · Nagaland'], ['14', '14 · Manipur'], ['15', '15 · Mizoram'],
    ['16', '16 · Tripura'], ['17', '17 · Meghalaya'], ['18', '18 · Assam'],
    ['19', '19 · West Bengal'], ['20', '20 · Jharkhand'], ['21', '21 · Odisha'],
    ['22', '22 · Chhattisgarh'], ['23', '23 · Madhya Pradesh'], ['24', '24 · Gujarat'],
    ['26', '26 · Dadra & Nagar Haveli and Daman & Diu'], ['27', '27 · Maharashtra'],
    ['29', '29 · Karnataka'], ['30', '30 · Goa'], ['31', '31 · Lakshadweep'],
    ['32', '32 · Kerala'], ['33', '33 · Tamil Nadu'], ['34', '34 · Puducherry'],
    ['35', '35 · Andaman & Nicobar'], ['36', '36 · Telangana'], ['37', '37 · Andhra Pradesh'],
    ['38', '38 · Ladakh'],
];

export default function Login({
    canDemoLogin,
    businessCategories,
}: {
    canDemoLogin: boolean;
    businessCategories?: Record<string, BusinessCategoryInfo>;
}) {
    const { errors: sharedErrors } = usePage().props as { errors: Record<string, string> };
    const [tab, setTab] = useState<'login' | 'register'>('login');
    const [showPassword, setShowPassword] = useState(false);
    const [clientError, setClientError] = useState<string | null>(null);

    const loginForm = useForm({ email: '', password: '', remember: true });
    const demoForm = useForm({});
    const regForm = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        business_name: '',
        business_category: 'GENERAL_RETAIL',
        state_code: '27',
        ui_mode: 'SIMPLE' as 'SIMPLE' | 'PRO',
        locale: 'hinglish' as 'en' | 'hi' | 'hinglish',
    });

    useEffect(() => {
        const offHttp = router.on('httpException', (event) => {
            const status = event.detail.response.status;
            if (status === 419) {
                setClientError('Session expired (419). Please refresh the page and sign in again.');
            } else {
                setClientError(`Unexpected server response (${status}). Please try again or refresh the page.`);
            }
            return false;
        });
        const offNet = router.on('networkError', () => {
            setClientError('Network or connection error while signing in. Check your connection and try again.');
            return false;
        });
        return () => {
            offHttp();
            offNet();
        };
    }, []);

    const handleLogin = (e: React.FormEvent) => {
        e.preventDefault();
        setClientError(null);
        loginForm.post('/login', {
            onError: (errs) => {
                if (!Object.keys(errs).length) {
                    setClientError('Sign-in failed. Please verify your email and password.');
                }
            },
        });
    };

    const handleDemoLogin = () => {
        setClientError(null);
        demoForm.post('/demo-login', {
            onError: () => setClientError('Demo sign-in could not be completed.'),
        });
    };

    const handleRegister = (e: React.FormEvent) => {
        e.preventDefault();
        setClientError(null);
        regForm.post('/register', {
            onError: (errs) => {
                if (!Object.keys(errs).length) {
                    setClientError('Could not create business workspace. Check all fields and try again.');
                }
            },
        });
    };

    const errorList = Array.from(
        new Set([
            ...(clientError ? [clientError] : []),
            ...Object.values(sharedErrors ?? {}),
            ...Object.values(loginForm.errors ?? {}),
            ...Object.values(regForm.errors ?? {}),
        ].filter(Boolean)),
    );

    const anyProcessing = loginForm.processing || regForm.processing || demoForm.processing;

    return (
        <div className="flex min-h-screen w-full items-center justify-center bg-gradient-to-br from-slate-950 via-slate-900 to-indigo-950 p-3 sm:p-6">
            <div className="grid w-full max-w-5xl overflow-hidden rounded-3xl border border-white/10 bg-white shadow-2xl md:grid-cols-12">
                <div className="flex flex-col justify-between bg-slate-950 p-7 text-white md:col-span-5 sm:p-9">
                    <div>
                        <div className="inline-flex items-center gap-2 rounded-full bg-emerald-500/15 px-3 py-1 text-xs font-semibold text-emerald-300 ring-1 ring-emerald-500/30">
                            <Sparkles className="h-3.5 w-3.5" />
                            <span>LedgerCraft ERP v2</span>
                        </div>
                        <h1 className="mt-5 text-2xl font-extrabold tracking-tight sm:text-3xl">
                            Billing, Accounting &amp; Retail POS Unified.
                        </h1>
                        <p className="mt-3 text-xs leading-relaxed text-slate-300 sm:text-sm">
                            Built for retail counters, distributors, manufacturers &amp; CA practices — combining Zoho-clean GST invoicing, Tally speed shortcuts, and Marg offline POS in one adaptive suite.
                        </p>
                    </div>

                    <div className="mt-8 space-y-3 border-t border-white/10 pt-6">
                        <div className="grid grid-cols-2 gap-2.5 text-xs">
                            <div className="rounded-xl border border-white/10 bg-white/5 p-3">
                                <div className="font-bold text-emerald-300">Tally + CA Desk</div>
                                <div className="mt-0.5 text-[11px] text-slate-400">F4–F9 Vouchers, GSTR-1/2B/3B, Audit Chain</div>
                            </div>
                            <div className="rounded-xl border border-white/10 bg-white/5 p-3">
                                <div className="font-bold text-indigo-300">Touch Retail POS</div>
                                <div className="mt-0.5 text-[11px] text-slate-400">Barcode Scan, Parked Bills, 80mm Print</div>
                            </div>
                        </div>
                        <ul className="space-y-2 text-xs text-slate-300">
                            <li className="flex items-center gap-2">
                                <CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-400" />
                                <span>Simple Mode in English, हिन्दी &amp; Hinglish</span>
                            </li>
                            <li className="flex items-center gap-2">
                                <CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-400" />
                                <span>Adapts smoothly to mobile, tablet &amp; desktop displays</span>
                            </li>
                        </ul>
                    </div>
                </div>

                <div className="p-6 sm:p-9 md:col-span-7">
                    <div className="mb-6 flex rounded-xl bg-slate-100 p-1 text-sm font-semibold">
                        <button
                            type="button"
                            onClick={() => {
                                setClientError(null);
                                setTab('login');
                            }}
                            className={`flex-1 cursor-pointer rounded-lg py-2 ${
                                tab === 'login' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
                            }`}
                        >
                            Sign In
                        </button>
                        <button
                            type="button"
                            onClick={() => {
                                setClientError(null);
                                setTab('register');
                            }}
                            className={`flex-1 cursor-pointer rounded-lg py-2 ${
                                tab === 'register' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
                            }`}
                        >
                            Create Business
                        </button>
                    </div>

                    {errorList.length > 0 && (
                        <div
                            role="alert"
                            className="mb-4 flex items-start gap-2 rounded-xl border border-rose-300 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-800"
                        >
                            <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-rose-600" />
                            <div>{errorList.join(' | ')}</div>
                        </div>
                    )}

                    {tab === 'login' ? (
                        <form onSubmit={handleLogin} className="space-y-4">
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-slate-600">Email</label>
                                <input
                                    type="email"
                                    required
                                    autoComplete="email"
                                    value={loginForm.data.email}
                                    onChange={(e) => loginForm.setData('email', e.target.value)}
                                    placeholder="you@business.com"
                                    className="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-600"
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-slate-600">Password</label>
                                <div className="relative">
                                    <input
                                        type={showPassword ? 'text' : 'password'}
                                        required
                                        autoComplete="current-password"
                                        value={loginForm.data.password}
                                        onChange={(e) => loginForm.setData('password', e.target.value)}
                                        placeholder="••••••••"
                                        className="w-full rounded-xl border border-slate-300 py-2.5 pl-3.5 pr-10 text-sm outline-none focus:border-emerald-600"
                                    />
                                    <button
                                        type="button"
                                        onClick={() => setShowPassword((v) => !v)}
                                        aria-label={showPassword ? 'Hide password' : 'Show password'}
                                        className="absolute inset-y-0 right-0 flex items-center px-3 text-slate-400 hover:text-slate-700 cursor-pointer"
                                    >
                                        {showPassword ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                                    </button>
                                </div>
                            </div>
                            <label className="flex items-center gap-2 text-xs text-slate-600 cursor-pointer select-none">
                                <input
                                    type="checkbox"
                                    checked={loginForm.data.remember}
                                    onChange={(e) => loginForm.setData('remember', e.target.checked)}
                                    className="rounded border-slate-300"
                                />
                                <span>Keep me signed in on this browser</span>
                            </label>
                            <button
                                type="submit"
                                disabled={anyProcessing}
                                className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-slate-900 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-60 cursor-pointer"
                            >
                                {loginForm.processing && <Loader2 className="h-4 w-4 animate-spin" />}
                                <span>{loginForm.processing ? 'Signing In...' : 'Sign In'}</span>
                            </button>

                            {canDemoLogin && (
                                <div className="border-t border-slate-200 pt-4">
                                    <button
                                        type="button"
                                        disabled={anyProcessing}
                                        onClick={handleDemoLogin}
                                        className="inline-flex w-full items-center justify-center gap-2 rounded-xl border-2 border-emerald-600 bg-emerald-50 py-2.5 text-sm font-bold text-emerald-800 hover:bg-emerald-100 disabled:opacity-60 cursor-pointer"
                                    >
                                        {demoForm.processing && <Loader2 className="h-4 w-4 animate-spin" />}
                                        <span>1-Click Demo Sign-In (Apex Enterprises)</span>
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
                                    value={regForm.data.name}
                                    onChange={(e) => regForm.setData('name', e.target.value)}
                                    placeholder="Ramesh Kumar"
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-slate-600">Business / Shop Name</label>
                                <input
                                    required
                                    value={regForm.data.business_name}
                                    onChange={(e) => regForm.setData('business_name', e.target.value)}
                                    placeholder="Kumar Traders"
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-slate-600">Store Business Category</label>
                                <select
                                    value={regForm.data.business_category}
                                    onChange={(e) => regForm.setData('business_category', e.target.value)}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                >
                                    {CATEGORY_CODES.map((code) => {
                                        const meta = resolveCategoryMeta(code, businessCategories);
                                        return <option key={code} value={code}>{meta.label}</option>;
                                    })}
                                </select>
                            </div>
                            <div className="grid grid-cols-3 gap-2">
                                <div>
                                    <label className="mb-1 block text-xs font-semibold text-slate-600">State (GST)</label>
                                    <select
                                        value={regForm.data.state_code}
                                        onChange={(e) => regForm.setData('state_code', e.target.value)}
                                        className="w-full rounded-xl border border-slate-300 px-2.5 py-2 text-sm"
                                    >
                                        {INDIA_GST_STATES.map(([code, label]) => (
                                            <option key={code} value={code}>{label}</option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="mb-1 block text-xs font-semibold text-slate-600">Language</label>
                                    <select
                                        value={regForm.data.locale}
                                        onChange={(e) => regForm.setData('locale', e.target.value as 'en' | 'hi' | 'hinglish')}
                                        className="w-full rounded-xl border border-slate-300 px-2.5 py-2 text-sm"
                                    >
                                        <option value="hinglish">Hinglish</option>
                                        <option value="hi">हिन्दी</option>
                                        <option value="en">English</option>
                                    </select>
                                </div>
                                <div>
                                    <label className="mb-1 block text-xs font-semibold text-slate-600">Mode</label>
                                    <select
                                        value={regForm.data.ui_mode}
                                        onChange={(e) => regForm.setData('ui_mode', e.target.value as 'SIMPLE' | 'PRO')}
                                        className="w-full rounded-xl border border-slate-300 px-2.5 py-2 text-sm"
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
                                    value={regForm.data.email}
                                    onChange={(e) => regForm.setData('email', e.target.value)}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                            </div>
                            <div className="grid grid-cols-2 gap-2">
                                <input
                                    type={showPassword ? 'text' : 'password'}
                                    required
                                    minLength={8}
                                    placeholder="Password (8+)"
                                    value={regForm.data.password}
                                    onChange={(e) => regForm.setData('password', e.target.value)}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                                <input
                                    type={showPassword ? 'text' : 'password'}
                                    required
                                    minLength={8}
                                    placeholder="Confirm"
                                    value={regForm.data.password_confirmation}
                                    onChange={(e) => regForm.setData('password_confirmation', e.target.value)}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                            </div>
                            <button
                                type="submit"
                                disabled={anyProcessing}
                                className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-60 cursor-pointer"
                            >
                                {regForm.processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <UserPlus className="h-4 w-4" />}
                                <span>{regForm.processing ? 'Creating Workspace...' : 'Start Free Workspace'}</span>
                            </button>
                        </form>
                    )}
                </div>
            </div>
        </div>
    );
}
