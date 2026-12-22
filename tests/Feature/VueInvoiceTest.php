<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use App\Services\FinanceOverview;
use App\Services\InvoiceDocumentFlowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VueInvoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_must_sign_in_to_open_the_editor(): void
    {
        $this->get(route('vue.invoice'))->assertRedirect('/admin/login');
        $this->postJson(route('vue.invoice.store'), [])->assertUnauthorized();
    }

    public function test_editor_scopes_clients_and_rejects_cross_account_writes(): void
    {
        $client = User::factory()->create()->clients()->create(['company_name' => 'Hidden company', 'tax_id' => '123456789', 'address' => 'Niš', 'currency' => 'RSD', 'is_domestic' => true]);
        $this->actingAs(User::factory()->create())->withoutVite();
        $this->get(route('vue.invoice'))->assertOk()->assertSee('InvoiceEditor')->assertDontSee('Hidden company');
        $this->postJson(route('vue.invoice.store'), ['client_id' => $client->id, 'bank_account_id' => 999])->assertJsonValidationErrors(['client_id', 'bank_account_id']);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_editor_saves_inline_client_and_recomputes_draft_and_issued_totals(): void
    {
        $user = User::factory()->create(['is_grandfathered' => true]);
        $this->actingAs($user);
        $client = ['company_name' => 'Studio PR', 'tax_id' => '123456789', 'address' => 'Niš', 'currency' => 'RSD', 'is_domestic' => true];
        $id = $this->postJson('/workspace/invoices/clients', $client)->assertCreated()->json('id');
        $this->postJson('/workspace/invoices/clients', $client)->assertJsonValidationErrors('tax_id');
        $payload = [
            'client_id' => $id, 'issue_date' => today()->toDateString(), 'delivery_date' => today()->toDateString(),
            'due_date' => today()->toDateString(), 'trading_place' => 'Niš', 'currency' => 'RSD', 'status' => 'in_preparation',
            'invoice_items' => [['description' => str_repeat('Rad ', 100).'kraj', 'unit' => 'sat', 'type' => 'service', 'quantity' => 2, 'unit_price' => 100, 'discount_value' => 10, 'discount_type' => 'percent', 'total' => 1]],
        ];
        foreach (['in_preparation', 'issued'] as $status) {
            $payload['status'] = $status;
            $this->post(route('vue.invoice.store'), $payload, ['X-Inertia' => 'true'])->assertSessionHasNoErrors()->assertStatus(409)->assertHeader('X-Inertia-Location');
            $invoice = $user->invoices()->where('status', $status)->sole();
            $this->assertEquals(180, $invoice->amount);
            $this->assertSame($payload['invoice_items'][0]['description'], $invoice->items()->sole()->description);
        }
    }

    private function draft(): array
    {
        $user = User::factory()->create(['is_grandfathered' => true]);
        $this->actingAs($user)->withoutVite();
        $client = $user->clients()->create(['company_name' => 'Studio Niš', 'tax_id' => '123456789', 'address' => 'Niš', 'currency' => 'RSD', 'is_domestic' => true]);
        $data = [
            'client_id' => $client->id, 'issue_date' => today()->toDateString(), 'delivery_date' => today()->toDateString(),
            'due_date' => today()->toDateString(), 'trading_place' => 'Niš', 'currency' => 'RSD', 'status' => 'in_preparation',
            'invoice_items' => [['description' => 'Razvoj', 'unit' => 'sat', 'type' => 'service', 'quantity' => 2, 'unit_price' => 100, 'discount_value' => 0, 'discount_type' => 'percent']],
        ];
        $this->post(route('vue.invoice.store'), $data)->assertSessionHasNoErrors();
        $invoice = $user->invoices()->sole();
        $url = route('vue.invoice.show', $invoice->id);
        $page = $this->get($url)->assertOk()->viewData('page');
        $this->assertSame('InvoiceEditor', $page['component']);
        $this->assertNotEmpty($page['props']['navigation']);

        return [$invoice, $url, $data + ['revision' => $page['props']['revision'], 'invoice_number' => $invoice->invoice_number]];
    }

    public function test_draft_updates_in_place_rejects_stale_updates_and_can_be_issued_and_paid(): void
    {
        [$invoice,$url,$data] = $this->draft();
        $data['invoice_items'][0]['quantity'] = 3;
        $this->put($url, $data)->assertSessionHasNoErrors();
        $this->assertEquals(300, $invoice->refresh()->amount);
        $this->putJson($url, $data)->assertJsonValidationErrors('revision');
        $data['revision'] = $this->get($url)->viewData('page')['props']['revision'];
        $data['status'] = 'issued';
        $this->put($url, $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('invoice_items', 1);
        $this->get($url)->assertOk()->assertSee('InvoiceDetails');
        $this->deleteJson($url, $data)->assertJsonValidationErrors('revision');
        $payment = ['date' => today()->toDateString(), 'amount' => 125, 'paid' => 0];
        $this->post($url.'/payments', $payment)->assertSessionHasNoErrors();
        $this->assertSame('uncharged', $invoice->refresh()->status);
        $this->assertEquals(175, app(FinanceOverview::class)->forUser($invoice->user)['open']['RSD']);
        $page = $this->get(route('vue.invoices', ['month' => today()->format('Y-m')]))->assertOk()->viewData('page');
        $this->assertEquals(125, $page['props']['totals'][0]['collected']);
        $this->postJson($url.'/payments', $payment)->assertJsonValidationErrors('amount');
        $report = $this->get('/admin/analytics')->assertOk()->viewData('page')['props']['report'];
        $this->assertSame('125 RSD', $report['paid']);
        $this->assertSame('175 RSD', $report['outstanding']);
        $payment['paid'] = 12500;
        $payment['amount'] = 176;
        $this->postJson($url.'/payments', $payment)->assertJsonValidationErrors('amount');
        $payment['amount'] = 175;
        $this->post($url.'/payments', $payment)->assertSessionHasNoErrors();
        $this->assertSame('charged', $invoice->refresh()->status);
        $this->assertEquals(300, $invoice->incomes()->sum('amount'));
        $this->postJson($url.'/payments', $payment)->assertJsonValidationErrors('amount');
    }

    public function test_foreign_currency_and_rounding_match_the_print_template(): void
    {
        [$invoice, $url, $data] = $this->draft();
        $data['currency'] = 'EUR';
        $line = array_merge($data['invoice_items'][0], ['quantity' => 1, 'unit_price' => 0.05, 'discount_value' => 10]);
        $data['invoice_items'] = [$line, $line];
        $this->put($url, $data)->assertSessionHasNoErrors();
        $this->assertSame('0.10', $invoice->refresh()->amount);
        $this->assertSame(['EUR', 'EUR'], $invoice->items->pluck('currency')->all());
        $this->get(route('invoices.preview', $invoice))->assertOk()->assertSee('<span>0.10</span>', false);
        $this->postJson(route('invoices.draft-preview'), $data)->assertOk()->assertSee('<span>0.10</span>', false);
    }

    public function test_invoice_search_copy_and_delete_are_scoped_to_the_owner(): void
    {
        [$invoice,$url,$data] = $this->draft();
        $copy = route('vue.invoice', ['copy_from_invoice' => $invoice->id]);
        $this->get(route('vue.invoices', ['q' => '123456789', 'status' => 'draft']))->assertOk()->assertSee('Studio');
        $this->get(route('vue.invoices', ['status' => 'paid']))->assertDontSee('Studio');
        $fields = $this->get($copy)->assertOk()->viewData('page')['props']['initial'];
        $this->assertArrayNotHasKey('invoice_number', $fields);
        $this->assertSame('Razvoj', $fields['invoice_items'][0]['description']);
        $this->actingAs(User::factory()->create());
        $this->get($copy)->assertNotFound();
        $this->get($url)->assertNotFound();
        $this->get(route('vue.invoices'))->assertDontSee('Studio');
        $this->deleteJson($url, $data)->assertNotFound();
        $this->actingAs($invoice->user);
        $this->delete($url, $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_proforma_advance_payment_and_final_invoice_use_one_workspace(): void
    {
        [$draft,$url,$data] = $this->draft();
        unset($data['revision'],$data['invoice_number']);
        $data['invoice_document_type'] = 'profaktura';
        $data['status'] = 'issued';
        $this->post('/workspace/invoices', $data)->assertSessionHasNoErrors();
        $proforma = Invoice::where('invoice_document_type', 'profaktura')->sole();
        $this->assertEquals(0, array_sum($this->get('/admin')->viewData('page')['props']['monthly']));
        $this->assertEquals(1, $this->get('/admin/profakturas')->viewData('page')['props']['rows']['total']);
        $path = '/workspace/invoices/'.$proforma->id.'/actions/';
        $this->post($path.'advance', ['amount' => 250])->assertSessionHasErrors('amount');
        $this->post($path.'advance', ['amount' => 75])->assertSessionHasNoErrors();
        $advance = $proforma->advanceInvoices()->sole();
        $base = '/workspace/invoices/'.$advance->id;
        $this->post($base.'/actions/issue')->assertSessionHasNoErrors();
        $this->post($base.'/payments', ['amount' => 75, 'date' => today()->toDateString(), 'paid' => 0])->assertSessionHasNoErrors();
        $this->assertSame('charged', $advance->fresh()->status);
        $this->post($path.'final', ['advances' => [$advance->id]])->assertSessionHasNoErrors();
        $final = Invoice::where('source_profaktura_id', $proforma->id)->where('invoice_document_type', 'faktura')->sole();
        $this->assertEquals(125, $final->amount);
        $this->postJson($base.'/actions/storno')->assertForbidden();
        $this->deleteJson($base.'/payments/'.$advance->incomes()->sole()->id, ['paid' => 7500])->assertJsonValidationErrors('amount');
        $this->post('/workspace/invoices/'.$final->id.'/actions/issue')->assertSessionHasNoErrors();
        $this->assertSame('issued', $final->fresh()->status);
        $this->post('/workspace/invoices/'.$final->id.'/actions/storno')->assertSessionHasNoErrors();
        $this->assertEquals(75, app(InvoiceDocumentFlowService::class)->availableAdvanceAmount($advance->refresh()));
        $this->assertCount(1, $final->advanceApplications);

        $this->actingAs(User::factory()->create())->post($path.'advance', ['amount' => 30])->assertNotFound();
    }

    public function test_register_counts_and_sort_use_the_filtered_workspace_before_pagination(): void
    {
        [$draft, ,$payload] = $this->draft();
        unset($payload['revision'], $payload['invoice_number']);
        $payload['status'] = 'issued';
        $payload['issue_date'] = today()->subDays(3)->toDateString();
        $payload['due_date'] = today()->subDay()->toDateString();
        $this->post(route('vue.invoice.store'), $payload)->assertSessionHasNoErrors();
        $overdue = Invoice::where('status', 'issued')->sole();
        $payload['invoice_items'][0]['quantity'] = 5;
        $payload['due_date'] = today()->toDateString();
        $this->post(route('vue.invoice.store'), $payload)->assertSessionHasNoErrors();
        $largest = Invoice::latest('id')->firstOrFail();
        $other = User::factory()->create();
        $client = $other->clients()->create(['company_name' => 'Studio Private', 'tax_id' => '123456780', 'address' => 'Niš', 'is_domestic' => true]);
        $other->invoices()->save($draft->replicate()->fill(['client_id' => $client->id, 'invoice_number' => 'PRIVATE']));
        $load = fn ($filters) => $this->get(route('vue.invoices', $filters))->assertOk()->viewData('page')['props'];
        $open = $load(['status' => 'open', 'sort' => 'highest', 'q' => 'Studio']);
        $this->assertEquals(['all' => 3, 'draft' => 1, 'open' => 2, 'late' => 1, 'paid' => 0], $open['counts']);
        $this->assertSame([$largest->id, $overdue->id], array_column($open['rows']['data'], 'id'));
        $this->assertSame($overdue->id, $load(['sort' => 'due'])['rows']['data'][0]['id']);
        $this->assertSame(1, $load(['status' => 'late'])['rows']['total']);
        $this->assertSame(0, $load(['currency' => 'USD'])['counts']['all']);
        foreach (range(1, 20) as $number) {
            $draft->replicate()->fill(['invoice_number' => 'COPY-'.$number])->save();
        }
        $next = $load(['page' => 2, 'sort' => 'oldest']);
        $this->assertSame(23, $next['counts']['all']);
        $this->assertCount(3, $next['rows']['data']);
    }

    private function issued(): array
    {
        [$invoice,$url,$data] = $this->draft();
        $data['status'] = 'issued';
        $this->put($url, $data)->assertSessionHasNoErrors();

        return [$invoice->refresh(), $url];
    }

    public function test_reversal_never_creates_revenue_even_for_legacy_charged_originals(): void
    {
        [$invoice,$url] = $this->issued();
        $this->post($url.'/actions/storno')->assertSessionHasNoErrors();
        $this->assertSame('storned', $invoice->refresh()->status);
        $this->assertTrue($invoice->stornoInvoices()->exists());
        $invoice->updateQuietly(['status' => 'charged']);
        $this->assertSame('Nema podataka', $this->get('/admin/analytics')->viewData('page')['props']['report']['paid']);
        $this->assertEquals(0, $this->get('/admin')->viewData('page')['props']['monthly'][today()->month - 1]);
        $list = $this->get('/workspace/invoices')->viewData('page')['props'];
        $this->assertEquals(0, $list['counts']['paid']);
        $this->assertCount(0, $list['totals']);
        $this->postJson($url.'/actions/storno')->assertForbidden();
    }

    public function test_multiple_credits_reduce_collectible_balance_in_all_views(): void
    {
        [$invoice,$url] = $this->issued();
        $payment = ['amount' => 25, 'date' => today()->toDateString(), 'paid' => 0];
        $this->post($url.'/payments', $payment)->assertSessionHasNoErrors();
        $flow = app(InvoiceDocumentFlowService::class);
        $flow->createCreditNote($invoice, 30, 'A');
        $flow->createCreditNote($invoice, 20, 'B');
        $this->assertSame('125 RSD', $this->get('/admin/analytics')->viewData('page')['props']['report']['outstanding']);
        $dashboard = $this->get('/admin')->viewData('page')['props'];
        $this->assertEquals(125, $dashboard['outstanding']['RSD']);
        $this->assertEquals(150, $dashboard['billed']['RSD']);
        $this->assertEquals(150, $this->get('/workspace/invoices')->viewData('page')['props']['totals'][0]['billed']);
        $this->assertEquals(15000, $this->get($url)->viewData('page')['props']['record']['net']);
        $payment['paid'] = 2500;
        $this->postJson($url.'/payments', ['amount' => 125.01] + $payment)->assertJsonValidationErrors('amount');
        $this->post($url.'/payments', ['amount' => 125] + $payment)->assertSessionHasNoErrors();
        $this->assertSame('charged', $invoice->refresh()->status);
        $this->assertSame('150 RSD', $this->get('/admin/analytics')->viewData('page')['props']['report']['paid']);
    }

    public function test_corrections_retain_records_and_reject_stale_or_unrelated_payments(): void
    {
        [$invoice,$url] = $this->issued();
        $path = $url.'/payments';
        $date = today()->toDateString();
        $this->post($path, ['paid' => 0, 'amount' => 200, 'date' => $date])->assertSessionHasNoErrors();
        $original = $invoice->incomes()->sole();
        $this->deleteJson($path.'/'.$original->id, ['paid' => 100])->assertJsonValidationErrors('amount');
        $correction = ['amount' => 75, 'date' => $date, 'paid' => 20000];
        $this->put($path.'/'.$original->id, $correction)->assertSessionHasNoErrors();
        $this->assertSoftDeleted($original);
        $this->assertSame('uncharged', $invoice->refresh()->status);
        $this->assertSame('125 RSD', $this->get('/admin/analytics')->viewData('page')['props']['report']['outstanding']);
        $this->putJson($path.'/'.$original->id, $correction)->assertNotFound();
        $new = $invoice->incomes()->sole();
        $this->actingAs(User::factory()->create());
        $this->deleteJson($path.'/'.$new->id, ['paid' => 7500])->assertNotFound();
        $this->actingAs($invoice->user);
        $this->delete($path.'/'.$new->id, ['paid' => 7500])->assertSessionHasNoErrors();
        $this->assertSame('issued', $invoice->refresh()->status);
        $this->assertCount(0, $invoice->incomes);
        $this->assertSoftDeleted($new);
    }

    public function test_reversing_unused_advance_restores_proforma_balance(): void
    {
        [$invoice,$url] = $this->issued();
        $invoice->updateQuietly(['invoice_document_type' => 'profaktura']);
        $flow = app(InvoiceDocumentFlowService::class);
        $advance = $flow->createAdvanceFromProforma($invoice, 75);
        $advance->updateQuietly(['status' => 'issued']);
        $this->post('/workspace/invoices/'.$advance->id.'/actions/storno')->assertSessionHasNoErrors();
        $this->assertSame(200.0, $flow->remainingProformaAmount($invoice));
        $this->assertSame(0.0, $flow->availableAdvanceAmount($advance->refresh()));
        $this->postJson($url.'/actions/send_to_efaktura')->assertForbidden();
    }

    public function test_full_credit_does_not_create_a_payment_or_a_late_receivable(): void
    {
        [$invoice,$url] = $this->issued();
        $invoice->updateQuietly(['due_date' => today()->subDay()]);
        app(InvoiceDocumentFlowService::class)->createCreditNote($invoice, 200, 'Odobrenje');
        $record = $this->get($url)->viewData('page')['props']['record'];
        $this->assertSame('credited', $record['status']);
        $this->assertFalse($record['late']);
        $this->assertFalse($record['canPay']);
        $this->assertSame(0, $this->get('/admin')->viewData('page')['props']['openCount']);
        $this->assertSame('Nema podataka', $this->get('/admin/analytics')->viewData('page')['props']['report']['paid']);
    }
}
