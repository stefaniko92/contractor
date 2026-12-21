<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\TaxObligation;
use App\Models\User;
use App\Services\FinanceOverview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 8, 18));
        $this->withoutVite();
        $this->actingAs(User::factory()->create(['onboarding_seen_at' => now()]));
    }

    public function test_regular_user_can_open_dashboard_outside_local_environment_but_not_admin_operations(): void
    {
        config(['app.env' => 'staging']);
        $this->withoutVite();

        $this->get('/admin')->assertOk();
        $this->get('/admin/operations-overview')->assertForbidden();
    }

    public function test_summary_is_scoped_and_separates_currencies_drafts_and_tax_periods(): void
    {
        $user = auth()->user();
        $late = $this->invoice($user, 'OPEN', 'issued', 123.45);
        $this->invoice($user, 'FOREIGN', 'uncharged', 75, 'EUR');
        $draft = $this->invoice($user, 'DRAFT', 'in_preparation', 70);
        $other = $this->invoice(User::factory()->create(), 'PRIVATE', 'issued', 2000);
        $overview = app(FinanceOverview::class)->forUser($user);
        $this->assertSame(12345, $overview['monthly'][7]);
        $this->assertSame(12345, $overview['limits'][1][3]);
        $this->assertSame(2, $overview['late']);
        $this->get('/admin')->assertDontSee('PRIVATE')->assertViewHas('page', fn ($p) => $p['props']['outstanding']['EUR'] == 75 && $p['props']['outstanding']['RSD'] == 123.45);
        $rows = fn ($status) => array_column($this->get('/workspace/invoices?status='.$status)->viewData('page')['props']['rows']['data'], 'id');
        $this->assertContains($late->id, $rows('late'));
        $this->assertNotContains($other->id, $rows('late'));
        $this->assertNotContains($draft->id, $rows('late'));
        $this->assertSame([$draft->id], $rows('draft'));
    }

    public function test_vue_dashboard_shows_only_own_totals_tasks_and_navigation(): void
    {
        $this->withoutVite();
        $user = auth()->user();
        $invoice = $this->invoice($user, 'DOM', 'issued', 123.45);
        $this->invoice($user, 'EUR', 'charged', 75, 'EUR');
        $this->invoice($user, 'DRAFT', 'in_preparation', 80);
        $this->invoice(User::factory()->create(), 'PRIVATE', 'issued', 999);
        TaxObligation::create(['user_id' => $user->id, 'year' => 2026, 'month' => 8, 'type' => 'pio', 'description' => 'PIO', 'amount' => 1200, 'status' => 'pending']);
        $page = $this->get('/admin')->assertOk()->assertDontSee('PRIVATE')->assertDontSee('operations-overview')->viewData('page');
        $this->assertSame('Dashboard', $page['component']);
        $props = json_decode(json_encode($page['props']), true);
        $this->assertSame(12345, $props['monthly'][7]);
        $this->assertEquals(75, $props['billed']['EUR']);
        $this->assertEquals(123.45, $props['outstanding']['RSD']);
        $this->assertEquals(1200, $props['tax']['due']['RSD']);
        $this->assertSame(1, $props['drafts']);
        $this->assertSame(1, $props['late']);
        $this->assertContains('/workspace/invoices/'.$invoice->id, array_column($props['recent'], 'url'));
        $this->assertContains('/workspace/invoices', collect($props['navigation'])->pluck('links')->flatten(1)->pluck('href')->all());
    }

    public function test_clients_share_the_workspace_navigation_and_guests_cannot_open_the_dashboard(): void
    {
        $this->withoutVite();
        $this->get('/admin/clients')->assertOk()->assertSee('Directory')->assertDontSee('operations-overview');
        $this->get('/admin/classic')->assertRedirect('/admin?guide=1');
        auth()->logout();
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_inline_client_creation_preserves_invoice_and_rejects_duplicates(): void
    {
        $fields = ['tax_id' => '100111222', 'company_name' => 'Studio PR', 'address' => 'Niš', 'currency' => 'RSD', 'is_domestic' => true];
        $this->postJson('/workspace/invoices/clients', $fields)->assertCreated();
        $this->postJson('/workspace/invoices/clients', $fields)->assertJsonValidationErrors('tax_id');
        $this->assertSame(1, auth()->user()->clients()->count());
    }

    public function test_analytics_preserves_decimals_and_excludes_invoices_due_today_from_overdue_amount(): void
    {
        $this->invoice(auth()->user(), 'TODAY', 'issued', 12.50)->updateQuietly(['due_date' => today()]);
        $this->invoice(auth()->user(), 'LATE', 'issued', 20.05);
        $report = $this->get('/admin/analytics')->assertOk()->viewData('page')['props']['report'];
        $this->assertSame('32,55 RSD', $report['outstanding']);
        $this->assertSame('20,05 RSD', $report['overdue']);
        $this->assertSame(1, $report['overdue_count']);
    }

    public function test_guide_is_prominent_until_the_first_regular_invoice_is_issued(): void
    {
        $this->invoice(User::factory()->create(), 'OTHER', 'issued', 20);
        $draft = $this->invoice(auth()->user(), 'DRAFT', 'in_preparation', 10);
        $this->invoice(auth()->user(), 'PRO', 'issued', 20)->updateQuietly(['invoice_document_type' => 'profaktura']);
        $this->get('/admin/clients')->assertViewHas('page', fn ($page) => $page['props']['needsFirstInvoice']);
        $draft->updateQuietly(['status' => 'issued']);
        $this->get('/admin')->assertViewHas('page', fn ($page) => ! $page['props']['needsFirstInvoice'] && ! $page['props']['guide']);
        $this->get('/admin?guide=1')->assertViewHas('page', fn ($page) => $page['props']['guide'] && $page['props']['guideProgress']['client']);
    }

    public function test_calendar_and_dashboard_use_the_same_unpaid_obligations(): void
    {
        $tax = TaxObligation::create(['user_id' => auth()->id(), 'year' => 2026, 'month' => 8, 'type' => 'pio', 'description' => 'Avgust PIO', 'due_date' => '2026-08-15', 'amount' => 1234.56, 'status' => 'pending']);
        $this->assertEquals(1234.56, $this->get('/admin')->viewData('page')['props']['tax']['due']['RSD']);
        $calendar = $this->get('/admin/tax-obligations')->assertSee('Avgust PIO')->viewData('page');
        $this->assertSame('2026-08-15', $calendar['props']['taxes'][0]['due_date']);
        $this->post('/admin/tax-obligations/'.$tax->id, ['paid' => true])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->get('/admin')->viewData('page')['props']['tax']['paid']);
    }

    private function invoice(User $user, string $number, string $status, float $amount, string $currency = 'RSD'): Invoice
    {
        $client = Client::create(['user_id' => $user->id, 'company_name' => $number, 'tax_id' => fake()->unique()->numerify('#########'), 'address' => 'Niš', 'is_domestic' => $currency === 'RSD', 'currency' => $currency]);
        $invoice = Invoice::create(['user_id' => $user->id, 'client_id' => $client->id, 'invoice_number' => $number.'/2026', 'amount' => $amount, 'description' => 'Test', 'currency' => $currency, 'issue_date' => today()->subDays(4), 'due_date' => today()->subDay(), 'trading_place' => 'Niš', 'status' => $status, 'invoice_type' => $currency === 'RSD' ? 'domestic' : 'foreign', 'invoice_document_type' => 'faktura']);
        $invoice->updateQuietly(['amount' => $amount]);

        return $invoice;
    }
}
