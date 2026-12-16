<?php

declare(strict_types=1);

namespace Tests;

use App\Domains\Organization\Services\OrganizationService;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    protected function actingAsNewUser(string $uiMode = 'SIMPLE', string $locale = 'en', bool $isSuperAdmin = false): User
    {
        $user = User::factory()->create([
            'ui_mode' => $uiMode,
            'locale' => $locale,
            'is_super_admin' => $isSuperAdmin,
        ]);

        Sanctum::actingAs($user, ['*']);
        $this->actingAs($user);

        return $user;
    }

    protected function actingAsCompanyMember(
        int $companyId,
        string $roleCode = 'ADMIN',
        ?string $email = null,
        string $uiMode = 'SIMPLE',
        string $locale = 'en',
    ): User {
        $user = User::factory()->create([
            'email' => $email ?? 'user_'.uniqid().'@ledgercraft.test',
            'ui_mode' => $uiMode,
            'locale' => $locale,
        ]);

        app(OrganizationService::class)->attachUserToCompany(
            companyId: $companyId,
            userId: $user->id,
            userEmail: $user->email,
            roleCode: $roleCode,
            actor: 'test_harness',
        );

        Sanctum::actingAs($user, ['*']);
        $this->actingAs($user);

        return $user;
    }
}
