<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $ctx = $request->user() ? app(TenantContext::class)->resolveForRequest($request) : null;

        return [
            ...parent::share($request),
            'appName' => config('app.name', 'LedgerCraft'),
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'ui_mode' => $ctx['ui_mode'] ?? 'SIMPLE',
                    'locale' => $ctx['locale'] ?? 'en',
                ] : null,
            ],
            'tenant' => $ctx && $ctx['company'] ? [
                'company' => [
                    'id' => $ctx['company']->id,
                    'code' => $ctx['company']->code,
                    'name' => $ctx['company']->name,
                    'base_currency' => $ctx['company']->base_currency,
                    'gst_scheme' => $ctx['company']->gst_scheme,
                    'tenancy_mode' => $ctx['company']->tenancy_mode ?? 'SHARED',
                    'business_category' => $ctx['company']->resolvedBusinessCategory(),
                    'pos_settings' => $ctx['company']->resolvedPosSettings(),
                ],
                'categories' => \App\Domains\Organization\Support\BusinessCategories::catalog(),
                'activeBranch' => $ctx['branch'] ? [
                    'id' => $ctx['branch']->id,
                    'code' => $ctx['branch']->code,
                    'name' => $ctx['branch']->name,
                    'gstin' => $ctx['branch']->gstin,
                    'state_code' => $ctx['branch']->state_code,
                ] : null,
                'activeFy' => $ctx['fy'] ? [
                    'id' => $ctx['fy']->id,
                    'code' => $ctx['fy']->code,
                    'start_date' => $ctx['fy']->start_date->format('Y-m-d'),
                    'end_date' => $ctx['fy']->end_date->format('Y-m-d'),
                    'is_closed' => $ctx['fy']->is_closed,
                ] : null,
                'companies' => $ctx['companies']->map(fn ($c) => [
                    'id' => $c->id,
                    'code' => $c->code,
                    'name' => $c->name,
                ])->values(),
                'branches' => $ctx['company']->branches->map(fn ($b) => [
                    'id' => $b->id,
                    'code' => $b->code,
                    'name' => $b->name,
                    'gstin' => $b->gstin,
                    'state_code' => $b->state_code,
                ])->values(),
                'financialYears' => $ctx['company']->financialYears->map(fn ($f) => [
                    'id' => $f->id,
                    'code' => $f->code,
                    'start_date' => $f->start_date->format('Y-m-d'),
                    'end_date' => $f->end_date->format('Y-m-d'),
                    'is_closed' => (bool) $f->is_closed,
                    'is_active' => (bool) $f->is_active,
                ])->values(),
            ] : null,
            'flash' => [
                'success' => fn () => $request->session()->get('flash'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
