<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Domains\Accounting\Exceptions\AccountingException;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Company;
use App\Domains\Organization\Models\CompanyUser;
use App\Domains\Organization\Models\FinancialYear;
use App\Domains\Organization\Services\OrganizationService;
use App\Domains\Organization\Support\BusinessCategories;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\TenantContext;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class AuthController extends Controller
{
    public function showLogin(): Response|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Auth/Login', [
            'canDemoLogin' => app()->environment(['local', 'testing']),
            'businessCategories' => BusinessCategories::catalog(),
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            Log::channel('cert_in_siem')->warning('auth.login_failed', [
                'ist_timestamp' => now('Asia/Kolkata')->toIso8601String(),
                'email' => strtolower(trim((string) $credentials['email'])),
                'ip' => $request->ip(),
            ]);

            throw ValidationException::withMessages([
                'email' => 'Invalid email or password.',
            ]);
        }

        $request->session()->regenerate();
        Log::channel('cert_in_siem')->info('auth.login_success', [
            'ist_timestamp' => now('Asia/Kolkata')->toIso8601String(),
            'user_id' => $request->user()?->id,
            'email' => $request->user()?->email,
            'ip' => $request->ip(),
        ]);

        $intended = (string) $request->session()->get('url.intended', '');
        $intendedPath = $intended !== '' ? (string) parse_url($intended, PHP_URL_PATH) : '';
        if ($intendedPath === '' || in_array($intendedPath, ['/pos', '/login', '/register', '/logout'], true)) {
            $request->session()->forget('url.intended');

            return redirect()->route('dashboard');
        }

        return redirect()->intended(route('dashboard'));
    }

    public function register(Request $request, OrganizationService $org): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'business_name' => ['required', 'string', 'max:180'],
            'business_category' => ['nullable', 'in:'.implode(',', BusinessCategories::CODES)],
            'state_code' => ['nullable', 'string', 'max:10'],
            'ui_mode' => ['nullable', 'in:SIMPLE,PRO'],
            'locale' => ['nullable', 'in:en,hi,hinglish'],
        ]);

        $user = User::query()->create([
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'password' => $data['password'],
            'ui_mode' => $data['ui_mode'] ?? 'SIMPLE',
            'locale' => $data['locale'] ?? 'en',
        ]);

        $codePrefix = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $data['business_name']) ?: 'BIZ');
        $companyCode = substr($codePrefix, 0, 12).'_'.substr((string) $user->id, -4);
        $boot = $org->createCompany(
            code: $companyCode,
            name: trim($data['business_name']),
            stateCode: $data['state_code'] ?? '27',
            actor: $user->email,
            businessCategory: $data['business_category'] ?? null,
        );

        $org->attachUserToCompany(
            companyId: $boot['company']->id,
            userId: $user->id,
            userEmail: $user->email,
            roleCode: 'ADMIN',
            defaultBranchId: $boot['branch']->id,
            actor: $user->email,
        );

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('active_company_id', $boot['company']->id);

        Log::channel('cert_in_siem')->info('auth.register', [
            'ist_timestamp' => now('Asia/Kolkata')->toIso8601String(),
            'user_id' => $user->id,
            'email' => $user->email,
            'company_id' => $boot['company']->id,
            'ip' => $request->ip(),
        ]);

        return redirect()->route('dashboard')->with('flash', 'Welcome to LedgerCraft! Your business workspace is ready.');
    }

    public function demoLogin(Request $request, OrganizationService $org): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 403, 'Demo login is disabled outside local/testing.');

        if (! Company::query()->exists()) {
            app(DemoCompanySeeder::class)->run();
        }

        $company = Company::query()->with('branches')->orderBy('id')->firstOrFail();
        $user = User::query()->firstOrCreate(
            ['email' => 'founder@ledgercraft.local'],
            [
                'name' => 'Apex Founder',
                'password' => Hash::make('password'),
                'ui_mode' => 'SIMPLE',
                'locale' => 'hinglish',
            ]
        );

        $org->attachUserToCompany(
            companyId: $company->id,
            userId: $user->id,
            userEmail: $user->email,
            roleCode: 'ADMIN',
            defaultBranchId: $company->branches->first()?->id,
            actor: 'demo_seed',
        );

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('active_company_id', $company->id);

        return redirect()->route('dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        Log::channel('cert_in_siem')->info('auth.logout', [
            'ist_timestamp' => now('Asia/Kolkata')->toIso8601String(),
            'user_id' => $request->user()?->id,
            'email' => $request->user()?->email,
            'ip' => $request->ip(),
        ]);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function updatePreferences(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'ui_mode' => ['nullable', 'in:SIMPLE,PRO'],
            'locale' => ['nullable', 'in:en,hi,hinglish'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $updates = [];
        if (isset($data['ui_mode'])) {
            $updates['ui_mode'] = $data['ui_mode'];
            CompanyUser::query()
                ->where('user_id', $user->id)
                ->whereNotNull('ui_mode_override')
                ->update(['ui_mode_override' => null]);
        }
        if (isset($data['locale'])) {
            $updates['locale'] = $data['locale'];
        }

        if ($updates !== []) {
            $user->update($updates);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => ['ui_mode' => $user->ui_mode, 'locale' => $user->locale]]);
        }

        $flash = match ($user->locale) {
            'hi' => 'पसंद सेव हो गई।',
            'hinglish' => 'Preferences save ho gayi.',
            default => 'Preferences updated.',
        };

        return back()->with('flash', $flash);
    }

    public function switchCompany(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $companyId = (int) $data['company_id'];

        $allowed = $user->is_super_admin || CompanyUser::query()
            ->where('company_id', $companyId)
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->exists();

        abort_unless($allowed, 403, 'You do not have access to this company.');

        $request->session()->put('active_company_id', $companyId);
        $request->session()->forget(['active_branch_id', 'active_fy_id']);

        return redirect()->route('dashboard');
    }

    public function switchBranch(Request $request, TenantContext $ctx): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
        ]);

        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $branch = Branch::query()
            ->where('company_id', $company->id)
            ->where('id', (int) $data['branch_id'])
            ->where('is_active', true)
            ->first();

        abort_unless($branch !== null, 403, 'Branch does not belong to the active company.');

        $request->session()->put('active_branch_id', $branch->id);

        return back();
    }

    public function switchFinancialYear(Request $request, TenantContext $ctx): RedirectResponse
    {
        $data = $request->validate([
            'financial_year_id' => ['required', 'integer'],
        ]);

        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $fy = FinancialYear::query()
            ->where('company_id', $company->id)
            ->where('id', (int) $data['financial_year_id'])
            ->first();

        abort_unless($fy !== null, 403, 'Financial year does not belong to the active company.');

        $request->session()->put('active_fy_id', $fy->id);

        return back();
    }

    public function createCompany(Request $request, OrganizationService $org): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:24'],
            'name' => ['required', 'string', 'max:180'],
            'business_category' => ['nullable', 'in:'.implode(',', BusinessCategories::CODES)],
            'state_code' => ['required', 'string', 'max:10'],
            'pan' => ['nullable', 'string', 'max:20'],
            'gst_scheme' => ['nullable', 'in:REGULAR,COMPOSITION,UNREGISTERED'],
            'ho_gstin' => ['nullable', 'string', 'max:20'],
            'fy_code' => ['nullable', 'string', 'max:20'],
            'fy_start_date' => ['nullable', 'date_format:Y-m-d'],
            'fy_end_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        /** @var User $user */
        $user = $request->user();

        try {
            $boot = $org->createCompany(
                code: $data['code'],
                name: $data['name'],
                stateCode: $data['state_code'],
                pan: $data['pan'] ?? null,
                gstScheme: $data['gst_scheme'] ?? 'REGULAR',
                hoGstin: $data['ho_gstin'] ?? null,
                fyCode: $data['fy_code'] ?? '2026-27',
                fyStartDate: $data['fy_start_date'] ?? '2026-04-01',
                fyEndDate: $data['fy_end_date'] ?? '2027-03-31',
                actor: $user->email,
                businessCategory: $data['business_category'] ?? null,
            );
        } catch (AccountingException $e) {
            return back()->withErrors(['company' => $e->getMessage()]);
        }

        $org->attachUserToCompany(
            companyId: $boot['company']->id,
            userId: $user->id,
            userEmail: $user->email,
            roleCode: 'ADMIN',
            defaultBranchId: $boot['branch']->id,
            actor: $user->email,
        );

        $request->session()->put('active_company_id', $boot['company']->id);
        $request->session()->forget(['active_branch_id', 'active_fy_id']);

        return redirect()->route('dashboard')->with('flash', "Created and switched to {$boot['company']->name}.");
    }

    public function changePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        /** @var User $user */
        $user = $request->user();
        $user->password = $data['password'];
        $user->save();

        Log::channel('cert_in_siem')->info('auth.password_changed', [
            'ist_timestamp' => now('Asia/Kolkata')->toIso8601String(),
            'user_id' => $user->id,
            'email' => $user->email,
            'ip' => $request->ip(),
        ]);

        return back()->with('flash', 'Password updated successfully.');
    }

    public function apiLogin(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $email = strtolower(trim((string) $data['email']));
        $user = User::query()->where('email', $email)->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            Log::channel('cert_in_siem')->warning('auth.api_login_failed', [
                'ist_timestamp' => now('Asia/Kolkata')->toIso8601String(),
                'email' => $email,
                'ip' => $request->ip(),
            ]);

            return response()->json(['error' => 'Invalid credentials.'], 401);
        }

        $token = $user->createToken($data['device_name'] ?? 'api-client')->plainTextToken;
        Log::channel('cert_in_siem')->info('auth.api_login_success', [
            'ist_timestamp' => now('Asia/Kolkata')->toIso8601String(),
            'user_id' => $user->id,
            'email' => $user->email,
            'ip' => $request->ip(),
        ]);

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'ui_mode' => $user->ui_mode,
                'locale' => $user->locale,
            ],
        ]);
    }

    public function apiMe(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'ui_mode' => $user->ui_mode,
                'locale' => $user->locale,
                'companies' => CompanyUser::query()
                    ->where('user_id', $user->id)
                    ->where('is_active', true)
                    ->with('company')
                    ->get(),
            ],
        ]);
    }
}
