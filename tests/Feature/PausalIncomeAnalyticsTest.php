<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use App\PausalIncomeAnalytics;
use App\Services\WorkspaceAnalytics;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PausalIncomeAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_calculates_a_365_day_projection_and_expiring_income(): void
    {
        Carbon::setTestNow('2026-09-30 12:00:00');

        $user = User::factory()->create();
        $domesticClient = Client::create([
            'user_id' => $user->id,
            'company_name' => 'Domaći klijent',
            'tax_id' => '123456789',
            'address' => 'Beograd',
            'is_domestic' => true,
            'currency' => 'RSD',
        ]);
        $foreignClient = Client::create([
            'user_id' => $user->id,
            'company_name' => 'Foreign client',
            'tax_id' => 'US-123',
            'address' => 'New York',
            'is_domestic' => false,
            'currency' => 'USD',
        ]);

        $this->createInvoice($user, $domesticClient, '2025-11-01', 100);
        $this->createInvoice($user, $domesticClient, '2026-04-15', 200);
        $this->createInvoice($user, $domesticClient, '2026-10-15', 300);
        $this->createInvoice($user, $domesticClient, '2026-05-01', 400, 'in_preparation');
        $this->createInvoice($user, $foreignClient, '2026-05-01', 500);

        $analytics = app(PausalIncomeAnalytics::class)->forDate($user->id, Carbon::parse('2026-11-01'));

        $this->assertSame(500.0, $analytics['income']);
        $this->assertSame(7_999_500.0, $analytics['remaining']);
        $this->assertSame(100.0, $analytics['falling_off']);
        $this->assertSame(200.0, $analytics['change_from_today']);
        $this->assertSame('2025-11-02', $analytics['period_start']->toDateString());
        $this->assertSame('2026-11-01', $analytics['period_end']->toDateString());
    }

    public function test_dashboard_projection_widget_explains_the_365_day_calculation(): void
    {
        $this->actingAs(User::factory()->create());

        $this->withoutVite();
        $this->get('/admin/analytics')->assertViewHas('page', fn ($p) => $p['props']['projection']['limit'] === 8000000);
    }

    public function test_analytics_page_separates_currency_totals_and_lists_top_clients(): void
    {
        Carbon::setTestNow('2026-09-30 12:00:00');

        $user = User::factory()->create();
        $domesticClient = Client::create([
            'user_id' => $user->id,
            'company_name' => 'Najveći domaći klijent',
            'tax_id' => '123456789',
            'address' => 'Beograd',
            'is_domestic' => true,
            'currency' => 'RSD',
        ]);
        $foreignClient = Client::create([
            'user_id' => $user->id,
            'company_name' => 'Foreign client',
            'tax_id' => 'US-123',
            'address' => 'New York',
            'is_domestic' => false,
            'currency' => 'USD',
        ]);
        $this->createInvoice($user, $domesticClient, '2026-09-01', 250);
        $this->createInvoice($user, $foreignClient, '2026-09-15', 35, 'charged');

        $this->actingAs($user);

        $this->withoutVite();
        $report = $this->get('/admin/analytics')->viewData('page')['props']['report'];
        $this->assertSame('Najveći domaći klijent', $report['clients'][0]['name']);
        $this->assertStringContainsString('250 RSD', $report['invoiced']);
        $this->assertStringContainsString('35 USD', $report['invoiced']);
        $this->assertSame('Poslednjih 30 dana', $this->get('/admin/analytics?period=30_days')->viewData('page')['props']['report']['period']['label']);
    }

    public function test_custom_period_includes_both_boundary_dates(): void
    {
        $bounds = WorkspaceAnalytics::periodBounds('custom', '2026-02-01', '2026-02-28');

        $this->assertSame('2026-02-01 00:00:00', $bounds['start']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-02-28 23:59:59', $bounds['end']->format('Y-m-d H:i:s'));
    }

    public function test_invalid_custom_period_keeps_the_last_applied_range(): void
    {
        $this->actingAs(User::factory()->create());

        $this->withoutVite();
        $this->get('/admin/analytics?period=custom&dateFrom=2026-09-01&dateTo=2026-08-01')->assertSessionHasErrors('dateTo');
        $this->get('/admin/analytics?period=custom&dateFrom=2026-09-01&dateTo=2026-09-30')->assertOk()->assertViewHas('page', fn ($p) => $p['props']['report']['period']['start']->toDateString() === '2026-09-01');
    }

    protected function createInvoice(User $user, Client $client, string $issueDate, float $amount, string $status = 'issued'): void
    {
        $invoice = Invoice::create([
            'user_id' => $user->id,
            'client_id' => $client->id,
            'invoice_number' => fake()->unique()->numerify('####').'/2026',
            'amount' => $amount,
            'description' => 'Test invoice',
            'currency' => $client->currency,
            'issue_date' => $issueDate,
            'due_date' => Carbon::parse($issueDate)->addDays(30),
            'trading_place' => 'Beograd',
            'status' => $status,
            'invoice_type' => $client->is_domestic ? 'domestic' : 'foreign',
            'invoice_document_type' => 'faktura',
        ]);

        $invoice->updateQuietly(['amount' => $amount]);
    }
}
