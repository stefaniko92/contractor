<?php

namespace Tests\Feature;

use App\Models\Document;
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
}
