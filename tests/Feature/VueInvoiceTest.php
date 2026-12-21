<?php

namespace Tests\Feature;

use App\Models\User;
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
}
