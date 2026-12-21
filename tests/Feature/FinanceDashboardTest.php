<?php

namespace Tests\Feature;

use App\Filament\Pages\CreateInvoicePage;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\TaxObligations;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\TaxObligation;
use App\Models\User;
use App\Services\FinanceOverview;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FinanceDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 8, 18));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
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
        Livewire::test(Dashboard::class)->assertSee('123,45 RSD')->assertSee('75,00 EUR')->assertDontSee('PRIVATE');
        Livewire::test(ListInvoices::class)->set('activeTab', 'late')
            ->assertCanSeeTableRecords([$late])->assertCanNotSeeTableRecords([$draft, $other])
            ->set('activeTab', 'drafts')->assertCanSeeTableRecords([$draft])->assertCanNotSeeTableRecords([$late, $other]);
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
        $response = $this->get('/admin/clients')->assertOk()->assertSee('panel-navigation')->assertDontSee('operations-overview');
        $this->get('/admin/classic')->assertOk()->assertSee('Promet');
        auth()->logout();
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_inline_client_creation_preserves_invoice_and_rejects_duplicates(): void
    {
        $page = Livewire::test(CreateInvoicePage::class)
            ->set('data.description', 'Sačuvaj opis')
            ->call('beginClient')->assertSee('Dodaj klijenta i nastavi');
        $fields = ['tax_id' => '100111222', 'company_name' => 'Studio PR', 'address' => 'Niš', 'currency' => 'RSD'];
        $page->set('newClient', $fields)->call('saveClient')->assertHasNoErrors()
            ->assertSet('addingClient', false)->assertSet('data.description', 'Sačuvaj opis')
            ->assertSet('data.client_id', auth()->user()->clients()->sole()->id);
        $page->call('beginClient')->set('newClient', $fields)->call('saveClient')->assertHasErrors(['newClient.tax_id']);
        $this->assertSame(1, auth()->user()->clients()->count());
    }

    public function test_calendar_and_dashboard_use_the_same_unpaid_obligations(): void
    {
        $tax = TaxObligation::create(['user_id' => auth()->id(), 'year' => 2026, 'month' => 8, 'type' => 'pio', 'description' => 'Avgust PIO', 'amount' => 1234.56, 'status' => 'pending']);
        Livewire::test(Dashboard::class)->assertSee('1.234,56 RSD');
        Livewire::test(TaxObligations::class)->assertSee('Avgust PIO')->call('markObligationAsPaid', $tax->id, true)->assertSee('Plaćeno 1 od 1');
        Livewire::test(Dashboard::class)->assertDontSee('1.234,56 RSD');
    }

    private function invoice(User $user, string $number, string $status, float $amount, string $currency = 'RSD'): Invoice
    {
        $client = Client::create(['user_id' => $user->id, 'company_name' => $number, 'tax_id' => fake()->unique()->numerify('#########'), 'address' => 'Niš', 'is_domestic' => $currency === 'RSD', 'currency' => $currency]);
        $invoice = Invoice::create(['user_id' => $user->id, 'client_id' => $client->id, 'invoice_number' => $number.'/2026', 'amount' => $amount, 'description' => 'Test', 'currency' => $currency, 'issue_date' => today()->subDays(4), 'due_date' => today()->subDay(), 'trading_place' => 'Niš', 'status' => $status, 'invoice_type' => $currency === 'RSD' ? 'domestic' : 'foreign', 'invoice_document_type' => 'faktura']);
        $invoice->updateQuietly(['amount' => $amount]);

        return $invoice;
    }
}
