<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\KpoUpload;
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

    public function test_kpo_book_keeps_currencies_and_reversals_separate_and_excludes_drafts(): void
    {
        $user = auth()->user();
        $this->invoice($user, 'A', 'issued', 125.50);
        $this->invoice($user, 'B', 'issued', 300, 'EUR');
        $this->invoice($user, 'C', 'storned', 25.50)->updateQuietly(['is_storno' => true]);
        $this->invoice($user, 'D', 'issued', -7, 'EUR')->updateQuietly(['invoice_document_type' => 'knjizno_odobrenje']);
        $this->invoice($user, 'E', 'in_preparation', 200);
        $this->invoice($user, 'F', 'issued', 300)->updateQuietly(['invoice_document_type' => 'profaktura']);
        $this->invoice(User::factory()->create(), 'G', 'issued', 400);
        $year = $this->get('/admin/kpo-books')->assertOk()->viewData('page')['props']['years'][0];
        $this->assertSame(4, $year['count']);
        $this->assertEquals(['EUR' => 293, 'RSD' => 100], (array) $year['totals']);
        $this->get('/kpo/download/2026')->assertOk()->assertDownload('KPO-Knjiga-2026.pdf');
    }

    public function test_income_and_import_references_are_private_and_linked_entries_are_protected(): void
    {
        $user = auth()->user();
        $invoice = $this->invoice($user, 'INVOICE', 'charged', 20, 'EUR');
        $invoice->incomes()->create(['user_id' => $user->id, 'amount' => 20, 'date' => today(), 'description' => 'Uplata']);
        $income = $this->get('/admin/incomes')->assertOk()->viewData('page')['props']['rows'][0];
        $this->assertSame('EUR', $income['currency']);
        $this->assertSame($invoice->invoice_number, $income['invoice_number']);
        $this->assertSame($invoice->client->company_name, $income['client_name']);
        $upload = KpoUpload::create(['user_id' => $user->id, 'file_name' => 'primer.pdf', 'file_path' => 'private/kpo.pdf', 'file_size' => 1234, 'status' => 'completed']);
        $entry = $upload->entries()->create(['user_id' => $user->id, 'client_id' => $invoice->client_id, 'client_name' => 'Studio', 'invoice_id' => $invoice->id, 'income_amount' => 20, 'currency' => 'EUR', 'date' => today()]);
        $book = $this->get('/admin/kpo-books')->assertOk()->assertDontSee('private/kpo.pdf')->viewData('page')['props']['rows'][0];
        $this->assertSame(1, $book['entries_count']);
        $row = $this->get('/admin/kpo-entries')->assertOk()->viewData('page')['props']['rows'][0];
        $this->assertSame('primer.pdf', $row['upload']);
        $this->assertEquals($invoice->id, $row['invoice_id']);
        $this->delete('/admin/kpo-entries/'.$entry->id);
        $this->assertDatabaseHas('kpo_entries', ['id' => $entry->id]);
        $this->actingAs(User::factory()->create());
        foreach (['kpo-books', 'kpo-entries', 'incomes'] as $area) {
            $this->assertCount(0, $this->get('/admin/'.$area)->viewData('page')['props']['rows']);
        }
    }

    public function test_pending_obligation_does_not_keep_old_payment_date(): void
    {
        $data = ['year' => 2026, 'month' => 8, 'type' => 'pension', 'amount' => 125.30, 'status' => 'paid', 'payment_date' => '2026-08-01'];
        $this->post('/admin/obligations', $data)->assertSessionHasNoErrors();
        $obligation = auth()->user()->obligations()->sole();
        $this->post('/admin/obligations', ['id' => $obligation->id, 'status' => 'pending'] + $data)->assertSessionHasNoErrors();
        $this->assertNull($obligation->refresh()->payment_date);
    }

    public function test_bulk_payment_records_only_outstanding_balances_and_rejects_replays(): void
    {
        $user = auth()->user();
        $a = $this->invoice($user, 'A', 'issued', 125.25);
        $b = $this->invoice($user, 'B', 'issued', 35, 'EUR');
        $b->updateQuietly(['invoice_document_type' => 'avansna_faktura']);
        $a->incomes()->create(['user_id' => $user->id, 'amount' => 25, 'date' => today(), 'description' => 'Partial']);
        $this->get('/workspace/invoices?year=2025')->assertViewHas('page', fn ($page) => $page['props']['rows']['total'] === 0);
        $rows = collect($this->get('/admin/invoices-overview?year=2026')->assertOk()->viewData('page')['props']['rows']['data'])->keyBy('id');
        $this->assertSame(10025, $rows[$a->id]['remaining']);
        $data = ['action' => 'pay', 'date' => today()->toDateString(), 'rows' => $rows->values()->all()];
        $this->post('/workspace/invoices/bulk', $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('charged', $a->fresh()->status);
        $this->assertSame('charged', $b->fresh()->status);
        $this->assertEquals(125.25, $a->incomes()->sum('amount'));
        $this->post('/workspace/invoices/bulk', $data)->assertSessionHasErrors('rows');
        $this->assertEquals(35, $b->incomes()->sum('amount'));
        $this->get('/workspace/invoices/new?duplicate='.$b->id)->assertViewHas('page', fn ($page) => $page['props']['documentType'] === 'avansna_faktura');
    }

    public function test_stale_or_foreign_selection_rolls_back_entire_batch(): void
    {
        $a = $this->invoice(auth()->user(), 'A', 'issued', 10);
        $b = $this->invoice(auth()->user(), 'B', 'issued', 15);
        $other = $this->invoice(User::factory()->create(), 'C', 'issued', 10);
        $data = ['action' => 'pay', 'date' => today()->toDateString(), 'rows' => [
            ['id' => $a->id, 'remaining' => 1000, 'currency' => 'RSD'],
            ['id' => $b->id, 'remaining' => 1000, 'currency' => 'RSD'],
        ]];
        $this->post('/workspace/invoices/bulk', $data)->assertSessionHasErrors('rows');
        $data['rows'][1]['id'] = $other->id;
        $this->post('/workspace/invoices/bulk', $data)->assertNotFound();
        $this->assertSame('issued', $a->fresh()->status);
        $this->assertDatabaseCount('incomes', 0);
    }

    public function test_batch_delete_checks_draft_versions_and_protects_issued_invoices(): void
    {
        $a = $this->invoice(auth()->user(), 'D', 'in_preparation', 10);
        $b = $this->invoice(auth()->user(), 'B', 'issued', 15);
        $draft = $this->get('/workspace/invoices?status=draft')->viewData('page')['props']['rows']['data'][0];
        $data = ['action' => 'delete', 'rows' => [$draft]];
        $data['rows'][0]['id'] = $b->id;
        $this->post('/workspace/invoices/bulk', $data)->assertSessionHasErrors('rows');
        $data['rows'][0] = $draft;
        $a->updateQuietly(['description' => 'Changed']);
        $this->post('/workspace/invoices/bulk', $data)->assertSessionHasErrors('rows');
        $data['rows'][0] = $this->get('/workspace/invoices?status=draft')->viewData('page')['props']['rows']['data'][0];
        $this->post('/workspace/invoices/bulk', $data)->assertSessionHasNoErrors();
        $this->assertNull(Invoice::find($a->id));
        $this->assertNotNull(Invoice::find($b->id));
    }

    public function test_admin_directory_reports_usage_and_protects_nonempty_accounts(): void
    {
        $user = auth()->user();
        $this->invoice($user, 'INV', 'issued', 100);
        $free = User::factory()->create(['is_grandfathered' => false]);
        $admin = User::factory()->create(['is_admin' => true]);
        $data = ['confirmation' => 'OBRIŠI', 'rows' => [['id' => $free->id, 'identity' => $free->email]]];
        $this->post('/admin/users/bulk-delete', $data)->assertForbidden();
        $rows = collect($this->actingAs($admin)->get('/admin/users')->assertOk()->viewData('page')['props']['users'])->keyBy('id');
        $this->assertEquals(1, $rows[$user->id]['monthly_invoices']);
        $this->assertSame('free', $rows[$free->id]['plan']);
        $this->assertFalse($rows[$user->id]['can_delete']);
        $this->assertFalse($rows[$admin->id]['can_delete']);
        $data['rows'][] = ['id' => $user->id, 'identity' => $user->email];
        $this->post('/admin/users/bulk-delete', $data)->assertSessionHasErrors('rows');
        $this->assertNotNull($free->fresh());
        array_pop($data['rows']);
        $this->post('/admin/users/bulk-delete', $data)->assertSessionHasNoErrors();
        $this->assertNull(User::find($free->id));
    }

    public function test_admin_bulk_delete_preserves_active_subscriptions_and_requires_confirmation(): void
    {
        $member = auth()->user();
        $admin = User::factory()->create(['is_admin' => true]);
        $old = $member->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_expired', 'stripe_status' => 'canceled', 'ends_at' => today()->subDay()]);
        $current = $member->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_active', 'stripe_status' => 'active', 'created_at' => now()->addSecond()]);
        $payload = ['rows' => [['id' => $old->id, 'identity' => $old->stripe_id]]];
        $this->post('/admin/subscriptions/bulk-delete', $payload)->assertForbidden();
        $this->actingAs($admin)->post('/admin/subscriptions/bulk-delete', $payload)->assertSessionHasErrors('confirmation');
        $payload['confirmation'] = 'OBRIŠI';
        $payload['rows'][] = ['id' => $current->id, 'identity' => $current->stripe_id];
        $this->post('/admin/subscriptions/bulk-delete', $payload)->assertSessionHasErrors('rows');
        $this->assertDatabaseCount('subscriptions', 2);
        array_pop($payload['rows']);
        $this->post('/admin/subscriptions/bulk-delete', $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertDatabaseHas('subscriptions', ['id' => $current->id]);
        $this->get('/admin/users')->assertViewHas('page', fn ($page) => collect($page['props']['users'])->firstWhere('id', $member->id)['plan'] === 'paid');
    }

    public function test_combined_status_and_currency_filters_and_admin_verification(): void
    {
        $user = auth()->user();
        $this->invoice($user, 'A', 'issued', 10);
        $this->invoice($user, 'B', 'charged', 15, 'EUR');
        $this->invoice($user, 'C', 'issued', 15, 'USD');
        $this->invoice($user, 'D', 'in_preparation', 15);
        $this->get('/workspace/invoices?states=issued,charged&currency=RSD,EUR')->assertViewHas('page', fn ($page) => $page['props']['rows']['total'] === 2);
        $admin = User::factory()->create(['is_admin' => true]);
        $data = ['id' => $user->id, 'email' => $user->email, 'name' => 'Test', 'is_admin' => false, 'is_grandfathered' => false, 'default_currency' => 'RSD', 'verified_at' => '2026-08-01T12:30:00'];
        $this->actingAs($admin)->post('/admin/users', $data)->assertSessionHasNoErrors();
        $this->assertSame('2026-08-01 12:30:00', $user->fresh()->email_verified_at->toDateTimeString());
        $data['email'] = 'another@example.com';
        $this->post('/admin/users', $data)->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_paid_proforma_marker_does_not_record_income_or_mark_regular_invoices(): void
    {
        $invoice = $this->invoice(auth()->user(), 'A', 'issued', 125);
        $proforma = $this->invoice(auth()->user(), 'P', 'issued', 125);
        $proforma->updateQuietly(['invoice_document_type' => 'profaktura']);
        $data = ['action' => 'proforma', 'rows' => $this->get('/admin/profakturas')->viewData('page')['props']['rows']['data']];
        $this->post('/workspace/invoices/bulk', $data)->assertSessionHasNoErrors();
        $this->assertSame('charged', $proforma->fresh()->status);
        $this->assertDatabaseCount('incomes', 0);
        $data['rows'][0]['id'] = $invoice->id;
        $this->post('/workspace/invoices/bulk', $data)->assertSessionHasErrors('rows');
        $this->assertSame('issued', $invoice->fresh()->status);
    }

    private function invoice(User $user, string $number, string $status, float $amount, string $currency = 'RSD'): Invoice
    {
        $client = Client::create(['user_id' => $user->id, 'company_name' => $number, 'tax_id' => fake()->unique()->numerify('#########'), 'address' => 'Niš', 'is_domestic' => $currency === 'RSD', 'currency' => $currency]);
        $invoice = Invoice::create(['user_id' => $user->id, 'client_id' => $client->id, 'invoice_number' => $number.'/2026', 'amount' => $amount, 'description' => 'Test', 'currency' => $currency, 'issue_date' => today()->subDays(4), 'due_date' => today()->subDay(), 'trading_place' => 'Niš', 'status' => $status, 'invoice_type' => $currency === 'RSD' ? 'domestic' : 'foreign', 'invoice_document_type' => 'faktura']);
        $invoice->updateQuietly(['amount' => $amount]);

        return $invoice;
    }
}
