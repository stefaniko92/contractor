<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnboardingGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_user_sees_guide_once_and_can_reopen_it(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $this->actingAs($user);
        $this->withoutVite();

        $this->get('/admin')->assertViewHas('page', fn ($p) => $p['props']['guide']);
        $this->post('/admin/preferences', ['guide' => true]);

        $this->assertNotNull($user->fresh()->onboarding_seen_at);
        $this->assertNull($otherUser->fresh()->onboarding_seen_at);
        $this->assertSame(0, $user->invoices()->count());

        $this->get('/admin?guide=1')->assertViewHas('page', fn ($p) => $p['props']['guide']);
    }

    public function test_existing_user_is_not_interrupted(): void
    {
        $user = User::factory()->create(['onboarding_seen_at' => now()]);
        $this->actingAs($user);
        $this->withoutVite();

        $this->get('/admin')->assertViewHas('page', fn ($p) => ! $p['props']['guide']);
    }
}
