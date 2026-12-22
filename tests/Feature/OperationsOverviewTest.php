<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationsOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_access_operations_overview(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->assertTrue($admin->isAdmin());
        $this->actingAs($admin);
        $this->withoutVite();
        $this->get('/admin/operations-overview')->assertOk()->assertViewHas('page', fn ($p) => isset($p['props']['operations']['funnel']));
    }

    public function test_regular_user_cannot_access_operations_overview(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user);
        $this->withoutVite();

        $this->get('/admin/operations-overview')->assertForbidden();
    }
}
