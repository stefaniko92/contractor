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

    public function test_chat_can_be_disabled_and_only_appears_in_the_signed_in_workspace(): void
    {
        $this->withoutVite();
        config(['services.chatbase.agent_id' => 'test-agent']);
        $this->get('/admin/login')->assertViewHas('page', fn ($page) => ! isset($page['props']['chatAgent']));
        $this->actingAs(User::factory()->create());
        $this->get('/admin')->assertViewHas('page', fn ($page) => $page['props']['chatAgent'] === 'test-agent');
        config(['services.chatbase.agent_id' => '']);
        $this->get('/admin')->assertViewHas('page', fn ($page) => ! $page['props']['chatAgent']);
    }

    public function test_existing_user_is_not_interrupted(): void
    {
        $user = User::factory()->create(['onboarding_seen_at' => now()]);
        $this->actingAs($user);
        $this->withoutVite();

        $this->get('/admin')->assertViewHas('page', fn ($p) => ! $p['props']['guide']);
    }
}
