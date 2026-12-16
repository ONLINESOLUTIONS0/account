<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Organization\Services\OrganizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_and_authenticated_user_loads_home(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertStatus(200);

        $boot = app(OrganizationService::class)->createCompany(
            code: 'HOME',
            name: 'Home Test Traders',
            actor: 'test',
        );
        $this->actingAsCompanyMember($boot['company']->id, 'ADMIN', uiMode: 'SIMPLE');

        $this->get('/')->assertStatus(200);
        $this->get('/pro/overview')->assertStatus(200);
    }
}
