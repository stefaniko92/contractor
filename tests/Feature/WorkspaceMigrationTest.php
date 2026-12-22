<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\KpoUpload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkspaceMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_vue_pages_and_access(): void
    {
        $this->withoutVite();
        foreach (['login', 'register', 'password-reset/request', 'password-reset/reset'] as $path) {
            $this->get('/admin/'.$path)->assertOk()->assertViewHas('page', fn ($p) => $p['component'] === 'Account');
        }
        $user = User::factory()->create();
        $this->actingAs($user);
        foreach (['clients', 'company-info', 'owner-info', 'bank-accounts', 'sef-efaktura-settings', 'incomes', 'obligations', 'kpo-entries', 'documents', 'kpo-books', 'tax-obligations', 'analytics', 'subscription-management', 'change-password', 'invoices', 'profakturas', 'avansna-fakturas', 'invoices-overview', 'credits'] as $path) {
            $this->get('/admin/'.$path)->assertOk()->assertViewHas('page');
        }
        foreach (['operations-overview', 'users', 'subscriptions'] as $path) {
            $this->get('/admin/'.$path)->assertForbidden();
        }
        $user->update(['is_admin' => true]);
        foreach (['operations-overview', 'users', 'subscriptions'] as $path) {
            $this->get('/admin/'.$path)->assertOk()->assertViewHas('page');
        }
    }

    public function test_tenant_writes(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $data = ['company_name' => 'Primer', 'currency' => 'RSD', 'is_domestic' => true, 'client_type' => 'pravno_lice'];
        $this->post('/admin/clients', $data + ['user_id' => 900])->assertSessionHasNoErrors();
        $id = $user->clients()->firstOrFail()->id;
        $this->post('/admin/company-info', ['company_name' => 'Moja firma', 'show_email_on_invoice' => true])->assertSessionHasNoErrors();
        $this->post('/admin/bank-accounts', ['bank_name' => 'Banka', 'account_number' => '123', 'account_type' => 'domestic', 'currency' => 'RSD', 'is_primary' => true])->assertSessionHasNoErrors();
        $this->assertTrue($user->fresh()->userCompany->bankAccounts()->exists());
        $this->actingAs(User::factory()->create());
        $this->post('/admin/clients', $data + ['id' => $id])->assertNotFound();
        $this->delete('/admin/clients/'.$id)->assertNotFound();
    }

    public function test_registration_login_and_private_settings(): void
    {
        $this->withoutVite();
        $data = ['email' => 'test@example.test', 'password' => 'Test12345!', 'password_confirmation' => 'Test12345!', 'name' => 'Milan', 'citizenship' => 'Srbija', 'language' => 'sr', 'plan' => 'free', 'is_admin' => true];
        $this->post('/admin/register', $data)->assertRedirect('/admin');
        $this->assertFalse(auth()->user()->isAdmin());
        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->post('/admin/login', $data)->assertRedirect('/admin');
        $this->post('/admin/sef-efaktura-settings', ['api_key' => 'never-return-key', 'default_vat_exemption' => 'PDV-RS-33', 'default_vat_category' => 'SS', 'is_enabled' => true])->assertSessionHasNoErrors();
        $this->get('/admin/sef-efaktura-settings')->assertOk()->assertDontSee('never-return-key');
    }

    public function test_private_files_are_scoped_to_the_owner(): void
    {
        Storage::fake('s3');
        $this->actingAs(User::factory()->create());
        $file = UploadedFile::fake()->create('ugovor.pdf', 10, 'application/pdf');
        $this->post('/admin/files/documents', ['file' => $file, 'document_type' => 'contract', 'name' => 'Ugovor'])->assertSessionHasNoErrors();
        $id = Document::sole()->id;
        $this->get('/admin/files/documents/'.$id)->assertDownload('ugovor.pdf');
        $this->actingAs(User::factory()->create());
        $this->get('/admin/files/documents/'.$id)->assertNotFound();
        $this->delete('/admin/documents/'.$id)->assertNotFound();
    }

    public function test_only_admin_can_manage_local_subscriptions_and_delete_empty_accounts(): void
    {
        $this->withoutVite();
        $user = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);
        $input = ['user_id' => $user->id, 'type' => 'default', 'stripe_id' => 'sub_test_account', 'stripe_status' => 'active'];
        $this->actingAs($user)->post('/admin/subscriptions', $input)->assertForbidden();
        $this->delete('/admin/users/'.$admin->id, ['email' => $admin->email])->assertForbidden();
        $this->actingAs($admin)->post('/admin/subscriptions', $input)->assertSessionHasNoErrors()->assertRedirect('/admin/subscriptions');
        $subscription = $user->subscriptions()->sole();
        $this->get('/admin/subscriptions/'.$subscription->id.'/edit')->assertViewHas('page', fn ($page) => $page['props']['subscriptions'][0]['owner']['email'] === $user->email);
        $this->delete('/admin/subscriptions/'.$subscription->id)->assertRedirect();
        $this->assertDatabaseHas('subscriptions', ['id' => $subscription->id]);
        $input['id'] = $subscription->id;
        $input['stripe_status'] = 'canceled';
        $input['ends_at'] = today()->subDay()->toDateString();
        $this->post('/admin/subscriptions', $input)->assertSessionHasNoErrors();
        $this->delete('/admin/subscriptions/'.$subscription->id)->assertRedirect();
        $this->assertDatabaseMissing('subscriptions', ['id' => $subscription->id]);
        $this->delete('/admin/users/'.$admin->id, ['email' => $admin->email])->assertForbidden();
        $this->delete('/admin/users/'.$user->id, ['email' => $user->email])->assertRedirect();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_new_user_can_register_set_up_issue_and_collect_in_three_languages(): void
    {
        $this->withoutVite();
        $this->get('/admin/register?lang=en')->assertOk()->assertSessionHas('locale', 'en');
        $this->post('/admin/register', ['name' => 'Ana', 'email' => 'qa@example.test', 'citizenship' => 'Srbija', 'password' => 'Testing123!', 'password_confirmation' => 'Testing123!', 'language' => 'en', 'plan' => 'free'])->assertSessionHasNoErrors()->assertRedirect('/admin');
        $user = auth()->user();
        $this->get('/admin')->assertViewHas('page', fn ($page) => $page['props']['locale'] === 'en' && $page['props']['needsFirstInvoice']);
        $this->post('/admin/company-info', ['company_name' => 'Faktura', 'company_city' => 'Niš', 'show_email_on_invoice' => true])->assertSessionHasNoErrors();
        $this->post('/admin/bank-accounts', ['bank_name' => 'Test', 'account_number' => '123', 'account_type' => 'domestic', 'currency' => 'RSD', 'is_primary' => true])->assertSessionHasNoErrors();
        $this->post('/admin/preferences', ['language' => 'ru'])->assertRedirect('/admin');
        $props = $this->get('/admin/company-info')->assertOk()->viewData('page')['props'];
        $this->assertSame('ru', $props['locale']);
        $this->assertSame('Название', $props['fields']['company_name']);
        $this->assertSame('Faktura', $props['rows'][0]['company_name']);
        $id = $this->postJson('/workspace/invoices/clients', ['company_name' => 'Klijent', 'tax_id' => '123456789', 'address' => 'Niš', 'currency' => 'RSD', 'is_domestic' => true])->assertCreated()->json('id');
        $day = today()->toDateString();
        $data = ['client_id' => $id, 'issue_date' => $day, 'delivery_date' => $day, 'due_date' => $day, 'trading_place' => 'Niš', 'currency' => 'RSD', 'status' => 'in_preparation',
            'invoice_items' => [['description' => str_repeat('Analiza ', 40), 'unit' => 'reč', 'type' => 'service', 'quantity' => 3, 'unit_price' => 100, 'discount_value' => 10, 'discount_type' => 'percent']]];
        $this->post(route('vue.invoice.store'), $data)->assertSessionHasNoErrors();
        $invoice = $user->invoices()->sole();
        $url = route('vue.invoice.show', $invoice->id);
        $data['revision'] = $this->get($url)->viewData('page')['props']['revision'];
        $data['status'] = 'issued';
        $this->put($url, $data)->assertSessionHasNoErrors();
        $this->get(route('invoices.preview', $invoice))->assertOk();
        $this->post('/admin/preferences', ['language' => 'sr']);
        $this->post($url.'/payments', ['date' => $day, 'paid' => 0, 'amount' => 100])->assertSessionHasNoErrors();
        $this->post($url.'/payments', ['date' => $day, 'paid' => 10000, 'amount' => 170])->assertSessionHasNoErrors();
        foreach (['clients', 'incomes'] as $area) {
            $url = '/admin/'.$area;
            $row = $this->get($url)->viewData('page')['props']['rows'][0];
            $this->assertNull($row['removal']);
            $row['removal'] = str_repeat('0', 64);
            $this->post($url.'/remove-selected', ['rows' => [$row]])->assertSessionHasErrors('rows');
        }
        $this->assertSame('charged', $invoice->fresh()->status);
        $this->assertEquals(270, $user->incomes()->sum('amount'));
        $this->assertSame('reč', $invoice->items()->sole()->unit);
        $this->get('/admin')->assertViewHas('page', fn ($page) => $page['props']['locale'] === 'sr' && ! $page['props']['needsFirstInvoice']);
        $this->get('/admin/kpo-books')->assertViewHas('page', fn ($page) => $page['props']['years'][0]['totals']['RSD'] == 270);
    }

    public function test_bulk_removal_is_scoped_atomic_and_rejects_changed_records(): void
    {
        $this->withoutVite();
        $user = User::factory()->create();
        $this->actingAs($user);
        $file = KpoUpload::create(['user_id' => $user->id, 'file_name' => 'test.pdf', 'file_path' => 'demo.pdf', 'file_size' => 20]);
        foreach ([1, 2] as $i) {
            $user->clients()->create(['company_name' => 'Studio '.$i, 'currency' => 'RSD', 'is_domestic' => true, 'address' => 'Niš', 'tax_id' => '12345678'.$i]);
            $user->incomes()->create(['date' => today(), 'amount' => 100, 'description' => 'Test']);
            $user->obligations()->create(['type' => 'tax', 'status' => 'pending', 'year' => 2026, 'amount' => 20, 'month' => $i]);
            $file->entries()->create(['user_id' => $user->id, 'date' => today(), 'client_name' => 'Studio '.$i, 'income_amount' => 100]);
        }
        foreach (['incomes', 'obligations', 'clients', 'kpo-entries'] as $area) {
            $url = '/admin/'.$area;
            $rows = $this->get($url)->assertOk()->viewData('page')['props']['rows'];
            $this->assertCount(2, $rows);
            $this->actingAs(User::factory()->create())->post($url.'/remove-selected', ['rows' => $rows])->assertNotFound();
            $this->actingAs($user);
            $stale = $rows;
            $stale[0]['removal'] = str_repeat('0', 64);
            $this->post($url.'/remove-selected', ['rows' => $stale])->assertSessionHasErrors('rows');
            $this->assertCount(2, $this->get($url)->viewData('page')['props']['rows']);
            $this->post($url.'/remove-selected', ['rows' => $rows])->assertSessionHasNoErrors()->assertRedirect($url);
            $this->assertCount(0, $this->get($url)->viewData('page')['props']['rows']);
        }
    }

    public function test_workspace_translations_cover_vue_labels_and_keep_locale_across_requests(): void
    {
        $this->withoutVite();
        $english = json_decode(file_get_contents(lang_path('en.json')), true, 512, JSON_THROW_ON_ERROR);
        $russian = json_decode(file_get_contents(lang_path('ru.json')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertEqualsCanonicalizing(array_keys($english), array_keys($russian));
        $missing = [];
        foreach (glob(resource_path('js/Pages/*.{vue,js}'), GLOB_BRACE) as $path) {
            preg_match_all("/\btr\(\s*'([^']+)'/", file_get_contents($path), $matches);
            $missing = array_merge($missing, array_diff($matches[1], array_keys($english)));
        }
        $this->assertSame([], $missing);
        $user = User::factory()->create();
        $this->actingAs($user);
        foreach (['en' => 'Last 30 days', 'ru' => 'Последние 30 дней', 'sr' => 'Poslednjih 30 dana'] as $language => $label) {
            $this->post('/admin/preferences', ['language' => $language])->assertSessionHasNoErrors();
            $this->get('/admin/analytics?period=30_days')->assertViewHas('page', fn ($page) => $page['props']['locale'] === $language && $page['props']['report']['period']['label'] === $label);
        }
    }
}
