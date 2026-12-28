<?php

namespace Tests\Feature;

use App\Filament\Pages\CreateInvoicePage;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Models\BankAccount;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\SefEfakturaSetting;
use App\Models\User;
use App\Models\UserCompany;
use App\Services\InvoiceDocumentFlowService;
use App\Services\Sef\InvoiceValidator;
use App\Services\Sef\RecipientResolver;
use App\Services\Sef\VatProfileResolver;
use App\Services\SefService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class InvoiceManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected UserCompany $userCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'is_grandfathered' => true,
        ]);

        $this->userCompany = UserCompany::create([
            'user_id' => $this->user->id,
            'company_name' => 'Test Company',
            'company_city' => 'Niš',
        ]);

        $this->actingAs($this->user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_create_invoice_page_preselects_primary_bank_account(): void
    {
        $bankAccount = $this->createBankAccount();

        Livewire::test(CreateInvoicePage::class)
            ->assertFormSet([
                'currency' => 'RSD',
                'bank_account_id' => $bankAccount->id,
            ]);
    }

    public function test_selecting_foreign_client_replaces_rsd_options_even_without_primary_eur_account(): void
    {
        $rsd = $this->createBankAccount();
        $eur = $this->createBankAccount([
            'currency' => 'EUR', 'account_type' => 'foreign', 'account_number' => null,
            'iban' => 'RS35160600000082564121', 'is_primary' => false,
        ]);
        $client = $this->createClient(['is_domestic' => false, 'currency' => 'EUR']);

        $page = Livewire::test(CreateInvoicePage::class)
            ->assertFormSet(['bank_account_id' => $rsd->id])
            ->set('data.invoice_type', 'foreign')
            ->set('data.client_id', $client->id)
            ->assertFormSet(['currency' => 'EUR', 'bank_account_id' => null])
            ->assertSeeHtml('bank-account-EUR');

        $field = $page->instance()->form->getComponentByStatePath('bank_account_id');
        $this->assertSame([$eur->id], array_keys($field->getOptions()));

        $page->set('data.currency', 'RSD')
            ->assertFormSet(['bank_account_id' => $rsd->id])
            ->assertSeeHtml('bank-account-RSD');
    }

    public function test_selecting_foreign_client_immediately_selects_primary_eur_account(): void
    {
        $this->createBankAccount();
        $eur = $this->createBankAccount([
            'currency' => 'EUR', 'account_type' => 'foreign', 'account_number' => null,
            'iban' => 'RS35160600000082564121',
        ]);
        $client = $this->createClient(['is_domestic' => false, 'currency' => 'EUR']);

        Livewire::test(CreateInvoicePage::class)
            ->set('data.invoice_type', 'foreign')
            ->set('data.client_id', $client->id)
            ->assertFormSet(['currency' => 'EUR', 'bank_account_id' => $eur->id])
            ->assertSeeHtml('bank-account-EUR');
    }

    public function test_editing_client_refreshes_account_options_when_no_eur_account_exists(): void
    {
        $rsd = $this->createBankAccount();
        $invoice = $this->createInvoice($this->createClient(), ['bank_account_id' => $rsd->id]);
        $foreign = $this->createClient(['tax_id' => '576986799', 'is_domestic' => false, 'currency' => 'EUR']);

        $page = Livewire::test(EditInvoice::class, ['record' => $invoice->id])
            ->set('data.client_id', $foreign->id)
            ->assertFormSet(['currency' => 'EUR', 'bank_account_id' => null])
            ->assertSeeHtml('bank-account-EUR');

        $field = $page->instance()->form->getComponentByStatePath('bank_account_id');
        $this->assertSame([], $field->getOptions());
    }

    public function test_failed_sef_precheck_keeps_edit_modal_open_with_persistent_notification(): void
    {
        Http::fake();
        $invoice = $this->createInvoice($this->createClient(), ['status' => 'issued']);

        $component = Livewire::test(EditInvoice::class, ['record' => $invoice->getRouteKey()])
            ->callAction(TestAction::make('send_to_efaktura')->schemaComponent('form-actions', 'content'), ['due_date' => now()->addMonth()->toDateString()])
            ->assertHasErrors(['sef_submission'])
            ->assertActionMounted(TestAction::make('send_to_efaktura')->schemaComponent('form-actions', 'content'))
            ->assertNotified(Notification::make()
                ->title('SEF nije dostupan')
                ->body(SefService::forUser($this->user->id)->getAvailabilityStatus()['message'])
                ->warning()
                ->persistent());

        $this->assertStringContainsString('Slanje fakture nije potvrđeno', $component->instance()->getMountedAction()->getModalContent()->render());

        Http::assertNothingSent();
        $this->assertNull($invoice->fresh()->efakturaInvoice);
    }

    public function test_unverified_client_keeps_table_send_modal_open(): void
    {
        Http::fake();
        SefEfakturaSetting::factory()->create(['user_id' => $this->user->id]);
        $invoice = $this->createInvoice($this->createClient(), ['status' => 'issued']);

        $component = Livewire::test(ListInvoices::class)
            ->callTableAction('send_to_efaktura', $invoice, ['due_date' => now()->addMonth()->toDateString()])
            ->assertHasErrors(['sef_submission'])
            ->assertNotified('Klijent nije verifikovan');

        $this->assertStringContainsString('Slanje fakture nije potvrđeno', $component->instance()->getMountedAction()->getModalContent()->render());

        Http::assertNothingSent();
    }

    public function test_sef_http_failure_is_visible_and_keeps_the_edit_modal_open(): void
    {
        $invoice = $this->prepareInvoiceForSefFeedbackTest();
        Http::fake([
            '*/publicApi/sales-invoice/ubl*' => Http::response(['Message' => 'Invoice rejected by SEF'], 400),
            '*' => Http::response(['EFakturaRegisteredCompany' => true]),
        ]);

        $component = Livewire::test(EditInvoice::class, ['record' => $invoice->getRouteKey()])
            ->callAction(TestAction::make('send_to_efaktura')->schemaComponent('form-actions', 'content'), ['due_date' => now()->addMonth()->toDateString()])
            ->assertHasErrors(['sef_submission'])
            ->assertActionMounted(TestAction::make('send_to_efaktura')->schemaComponent('form-actions', 'content'));

        $this->assertStringContainsString('Invoice rejected by SEF', $component->instance()->getMountedAction()->getModalContent()->render());
        $this->assertSame('failed', $invoice->fresh()->efakturaInvoice->status);
    }

    public function test_successful_table_send_shows_persistent_confirmation(): void
    {
        $invoice = $this->prepareInvoiceForSefFeedbackTest();
        Http::fake([
            '*/publicApi/sales-invoice/ubl*' => Http::response(['SalesInvoiceId' => 12345]),
            '*' => Http::response(['EFakturaRegisteredCompany' => true]),
        ]);

        $component = Livewire::test(ListInvoices::class)
            ->callTableAction('send_to_efaktura', $invoice, ['due_date' => now()->addMonth()->toDateString()]);

        $this->assertSame([], $component->errors()->all());
        $component->assertNotified(Notification::make()
            ->title('eFaktura uspešno poslata')
            ->body("Faktura {$invoice->invoice_number} je uspešno poslata na SEF. Prihvatanje ili odbijanje od strane primaoca prati se zasebno kroz SEF status.")
            ->success()
            ->persistent());

        $this->assertSame('sent', $invoice->fresh()->efakturaInvoice->status);
        $this->assertSame('12345', (string) $invoice->fresh()->efakturaInvoice->sef_invoice_id);
    }

    protected function prepareInvoiceForSefFeedbackTest(): Invoice
    {
        SefEfakturaSetting::factory()->create([
            'user_id' => $this->user->id, 'default_vat_exemption' => 'PDV-RS-33',
        ]);
        Cache::put('sef_vat_exemption_reasons', [
            ['code' => 'PDV-RS-33', 'description' => 'Mali poreski obveznik.'],
        ], 60);
        $this->userCompany->update(['company_tax_id' => '109270190']);
        $invoice = $this->createInvoice($this->createClient([
            'efaktura_verified' => true, 'efaktura_status' => 'active',
        ]), ['status' => 'issued', 'delivery_date' => now()->subDay()->toDateString()]);
        $this->createInvoiceItem($invoice);

        return $invoice->refresh();
    }

    public function test_invoice_embeds_private_s3_company_logo(): void
    {
        Storage::fake('s3');
        $image = file_get_contents(public_path('images/pausalci-logo-transparent.png'));
        Storage::disk('s3')->put('company-logo.png', $image);
        $this->userCompany->update(['company_logo_path' => 'company-logo.png']);
        $invoice = $this->createInvoice($this->createClient());

        $this->get(route('invoices.preview', $invoice))
            ->assertOk()
            ->assertSee('data:image/png;base64,'.base64_encode($image), false);
    }

    public function test_invoice_retains_support_for_legacy_public_logos(): void
    {
        Storage::fake('s3');
        Storage::fake('local');
        Storage::fake('public');
        $image = file_get_contents(public_path('images/pausalci-logo-transparent.png'));
        Storage::disk('public')->put('old-logo.png', $image);
        $this->userCompany->update(['company_logo_path' => 'old-logo.png']);
        $invoice = $this->createInvoice($this->createClient());

        $this->get(route('invoices.preview', $invoice))
            ->assertOk()
            ->assertSee('data:image/png;base64,'.base64_encode($image), false);
    }

    public function test_invoice_uses_initials_when_logo_is_missing_or_invalid(): void
    {
        Storage::fake('s3');
        Storage::fake('local');
        Storage::fake('public');
        $this->userCompany->update(['company_name' => 'Sample Studio', 'company_logo_path' => 'missing-logo.png']);
        $invoice = $this->createInvoice($this->createClient());

        $this->get(route('invoices.preview', $invoice))
            ->assertOk()
            ->assertSee('SS')
            ->assertDontSee('data:image/png;base64', false);

        Storage::disk('s3')->put('missing-logo.png', 'Not an image');

        $this->get(route('invoices.preview', $invoice))
            ->assertOk()
            ->assertSee('SS')
            ->assertDontSee('data:text/plain;base64', false);
    }

    public function test_invoice_falls_back_to_local_logo_when_s3_is_unavailable(): void
    {
        $s3 = \Mockery::mock(FilesystemAdapter::class);
        $s3->shouldReceive('exists')->with('local-logo.png')
            ->andThrow(new \RuntimeException('S3 unavailable'));
        Storage::set('s3', $s3);
        Storage::fake('local');
        $image = file_get_contents(public_path('images/pausalci-logo-transparent.png'));
        Storage::disk('local')->put('local-logo.png', $image);
        $this->userCompany->update(['company_logo_path' => 'local-logo.png']);
        $invoice = $this->createInvoice($this->createClient());

        $this->get(route('invoices.preview', $invoice))
            ->assertOk()
            ->assertSee('data:image/png;base64,'.base64_encode($image), false);
    }

    public function test_create_invoice_page_does_not_display_fallback_company_data(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(CreateInvoicePage::class)
            ->assertSee('Unesite podatke o kompaniji pre kreiranja fakture.')
            ->assertDontSee('STEFAN RAKIĆ PR RAČUNARSKO PROGRAMIRANJE SR SOFTWARE NIŠ')
            ->assertDontSee('109270190');
    }

    public function test_edit_invoice_page_preselects_primary_bank_account_when_missing(): void
    {
        $bankAccount = $this->createBankAccount();
        $client = $this->createClient();
        $invoice = $this->createInvoice($client);

        Livewire::test(EditInvoice::class, [
            'record' => $invoice->getRouteKey(),
        ])->assertFormSet([
            'bank_account_id' => $bankAccount->id,
        ]);
    }

    public function test_edit_invoice_page_does_not_show_a_manual_sent_action(): void
    {
        $client = $this->createClient();
        $invoice = $this->createInvoice($client);

        Livewire::test(EditInvoice::class, [
            'record' => $invoice->getRouteKey(),
        ])->assertDontSee('Označi kao poslatu');
    }

    public function test_editing_description_preserves_invoice_total_in_list(): void
    {
        $invoice = $this->createInvoice($this->createClient(), [
            'status' => 'issued',
            'delivery_date' => today(),
            'bank_account_id' => $this->createBankAccount()->id,
        ]);
        $this->createInvoiceItem($invoice, ['amount' => 250000, 'unit_price' => 250000]);
        $this->assertSame('250000.00', $invoice->refresh()->amount);

        Livewire::test(EditInvoice::class, ['record' => $invoice->getRouteKey()])
            ->fillForm(['description' => 'Izmenjen opis'])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Izmenjen opis', $invoice->refresh()->description);
        $this->assertSame('250000.00', $invoice->amount);
        Livewire::test(ListInvoices::class)->assertSee('250,000.00 RSD');
    }

    public function test_zero_total_repair_only_updates_eligible_documents(): void
    {
        $client = $this->createClient();
        $repair = require database_path('migrations/2026_12_20_120000_restore_zero_invoice_totals.php');
        foreach (['faktura', 'avansna_faktura', 'profaktura'] as $type) {
            $invoice = $this->createInvoice($client, [
                'invoice_number' => $type,
                'invoice_document_type' => $type,
            ]);
            $this->createInvoiceItem($invoice);
            $this->createInvoiceItem($invoice, ['amount' => 0.25]);
            $invoice->updateQuietly(['amount' => 0]);
            $repair->up();
            $this->assertSame('100.25', $invoice->refresh()->amount);
        }

        $storno = $this->createInvoice($client, ['is_storno' => true, 'amount' => 0]);
        $this->createInvoiceItem($storno);
        $invoice->updateQuietly(['amount' => 42]);
        $repair->up();
        $this->assertSame('0.00', $storno->refresh()->amount);
        $this->assertSame('42.00', $invoice->refresh()->amount);
    }

    public function test_invoice_page_places_help_in_topbar_and_keeps_exchange_button(): void
    {
        config(['exchange.cache_store' => 'array']);
        Cache::store('array')->put('exchange_rates', [
            ['currency_code' => 'EUR', 'currency_name' => 'Euro', 'middle_rate' => 117],
        ]);

        Filament::bootCurrentPanel();
        $topbar = (string) FilamentView::renderHook(PanelsRenderHook::USER_MENU_BEFORE);
        $footer = (string) FilamentView::renderHook(PanelsRenderHook::BODY_END);

        $this->assertStringContainsString('chatbase.co/chatbot-iframe/', $topbar);
        $this->assertStringContainsString('Kursna lista', $footer);
        $this->assertStringNotContainsString('chatbase.co/embed.min.js', $footer);
    }

    public function test_invoice_total_is_recalculated_when_an_invoice_item_is_saved(): void
    {
        $invoice = $this->createInvoice($this->createClient(), [
            'invoice_number' => 'TOTAL-001/2026',
        ]);

        $item = $this->createInvoiceItem($invoice, [
            'amount' => 58700,
            'unit_price' => 58700,
        ]);

        $this->assertSame(58700.0, (float) $invoice->refresh()->amount);

        $item->update([
            'amount' => 60000,
            'unit_price' => 60000,
        ]);

        $this->assertSame(60000.0, (float) $invoice->refresh()->amount);
    }

    public function test_create_invoice_page_issues_invoice_when_using_the_default_create_action(): void
    {
        $client = $this->createClient();
        $bankAccount = $this->createBankAccount();

        Livewire::test(CreateInvoicePage::class)
            ->fillForm([
                'client_id' => $client->id,
                'bank_account_id' => $bankAccount->id,
                'invoice_number' => 'ISSUED-001/2026',
                'description' => 'Issued through the default action',
                'invoice_items' => [[
                    'type' => 'service',
                    'description' => 'Consulting',
                    'unit' => 'sat',
                    'quantity' => 1,
                    'unit_price' => 100,
                    'discount_value' => 0,
                    'discount_type' => 'percent',
                    'total' => 100,
                ]],
            ])
            ->call('create');

        $this->assertDatabaseHas('invoices', [
            'invoice_number' => 'ISSUED-001/2026',
            'status' => 'issued',
        ]);
    }

    public function test_create_invoice_page_saves_drafts_only_when_the_draft_action_is_selected(): void
    {
        $client = $this->createClient();
        $bankAccount = $this->createBankAccount();

        Livewire::test(CreateInvoicePage::class)
            ->fillForm([
                'client_id' => $client->id,
                'bank_account_id' => $bankAccount->id,
                'invoice_number' => 'DRAFT-001/2026',
                'description' => 'Saved as a deliberate draft',
                'invoice_items' => [[
                    'type' => 'service',
                    'description' => 'Consulting',
                    'unit' => 'sat',
                    'quantity' => 1,
                    'unit_price' => 100,
                    'discount_value' => 0,
                    'discount_type' => 'percent',
                    'total' => 100,
                ]],
            ])
            ->call('saveAsDraft');

        $this->assertDatabaseHas('invoices', [
            'invoice_number' => 'DRAFT-001/2026',
            'status' => 'in_preparation',
        ]);
    }

    public function test_table_hides_sef_actions_for_foreign_invoices(): void
    {
        $client = $this->createClient([
            'is_domestic' => false,
            'currency' => 'USD',
        ]);
        $invoice = $this->createInvoice($client, [
            'invoice_number' => '1/2026',
            'status' => 'issued',
            'currency' => 'USD',
        ]);

        Livewire::test(ListInvoices::class)
            ->assertTableActionHidden('send_to_efaktura', $invoice)
            ->assertTableActionHidden('create_credit_note', $invoice);
    }

    public function test_pausal_income_excludes_drafts_and_storno_invoices(): void
    {
        $client = $this->createClient();

        $issuedInvoice = $this->createInvoice($client, [
            'invoice_number' => '1/2026',
            'amount' => 100,
            'status' => 'issued',
        ]);
        $issuedInvoice->updateQuietly(['amount' => 100]);
        $this->createInvoice($client, [
            'invoice_number' => '2/2026',
            'amount' => 200,
            'status' => 'in_preparation',
        ]);
        $this->createInvoice($client, [
            'invoice_number' => '3/2026',
            'amount' => -100,
            'status' => 'storned',
            'is_storno' => true,
        ]);

        $income = Invoice::query()
            ->where('user_id', $this->user->id)
            ->countsTowardsPausalIncome()
            ->sum('amount');

        $this->assertSame(100.0, (float) $income);
    }

    public function test_budget_user_invoice_ubl_includes_order_reference(): void
    {
        $client = $this->createClient([
            'jbkjs' => '80596',
            'efaktura_verified' => true,
            'efaktura_status' => 'active',
        ]);
        $invoice = $this->createInvoice($client, [
            'invoice_number' => '14/2025',
            'delivery_date' => now(),
            'order_reference' => 'NAR-14/2025',
            'contract_reference' => 'UG-2025-14',
            'lot_reference' => 'LOT-3',
        ]);
        $this->createInvoiceItem($invoice);

        $xml = $invoice->generateUblXml();

        $this->assertStringContainsString('<cac:OrderReference>', $xml);
        $this->assertStringContainsString('<cbc:ID>NAR-14/2025</cbc:ID>', $xml);
        $this->assertStringContainsString('<cac:ContractDocumentReference>', $xml);
        $this->assertStringContainsString('<cbc:ID>UG-2025-14</cbc:ID>', $xml);
        $this->assertStringContainsString('<cac:AdditionalDocumentReference>', $xml);
        $this->assertStringContainsString('<cbc:ID>LOT-3</cbc:ID>', $xml);
    }

    public function test_budget_user_invoice_requires_a_real_procurement_reference_before_sending_to_sef(): void
    {
        $this->userCompany->update([
            'company_tax_id' => '109270190',
            'company_address' => 'Bulevar oslobođenja 1',
        ]);

        SefEfakturaSetting::factory()->create([
            'user_id' => $this->user->id,
            'is_enabled' => true,
            'api_key' => 'test-api-key',
            'default_vat_exemption' => 'PDV-RS-33',
            'default_vat_category' => 'SS',
        ]);

        Http::fake([
            '*' => Http::response([[
                'key' => 'PDV-RS-33',
                'text' => 'Mali poreski obveznik.',
            ]]),
        ]);

        $client = $this->createClient([
            'jbkjs' => '80596',
            'efaktura_verified' => true,
            'efaktura_status' => 'active',
        ]);
        $invoice = $this->createInvoice($client, [
            'delivery_date' => now(),
        ]);
        $this->createInvoiceItem($invoice);

        $sefService = SefService::forUser($this->user->id);
        $validation = (new InvoiceValidator(
            new VatProfileResolver($sefService),
            new RecipientResolver($sefService),
        ))->validate($invoice);

        $this->assertTrue($validation->hasErrors());
        $this->assertContains(
            'Za budžetskog korisnika unesite broj narudžbenice, ugovora ili partije.',
            $validation->errors,
        );
    }

    public function test_it_creates_a_final_invoice_with_a_partial_advance_from_a_profaktura(): void
    {
        $client = $this->createClient();
        $profaktura = $this->createInvoice($client, [
            'invoice_number' => 'P1/2026',
            'invoice_document_type' => 'profaktura',
            'amount' => 1000,
        ]);
        $this->createInvoiceItem($profaktura, [
            'amount' => 1000,
            'unit_price' => 1000,
        ]);
        $profaktura->updateAmount();

        $flow = app(InvoiceDocumentFlowService::class);
        $advance = $flow->createAdvanceFromProforma($profaktura, 300);
        $this->assertSame(700.0, $flow->remainingProformaAmount($profaktura));
        $advance->update(['status' => 'charged']);

        $invoice = $flow->createFinalInvoiceFromProforma($profaktura, collect([$advance]));

        $this->assertSame('avansna_faktura', $advance->invoice_document_type);
        $this->assertSame($profaktura->id, $advance->source_profaktura_id);
        $this->assertSame('faktura', $invoice->invoice_document_type);
        $this->assertSame($profaktura->id, $invoice->source_profaktura_id);
        $this->assertSame(700.0, (float) $invoice->amount);
        $this->assertDatabaseHas('invoice_advance_applications', [
            'invoice_id' => $invoice->id,
            'advance_invoice_id' => $advance->id,
            'applied_amount' => 300,
        ]);
        $this->assertSame(0.0, $flow->availableAdvanceAmount($advance));
    }

    public function test_it_creates_a_partial_credit_note_linked_to_the_original_invoice(): void
    {
        $client = $this->createClient();
        $invoice = $this->createInvoice($client, [
            'invoice_number' => '20/2026',
            'amount' => 1000,
            'status' => 'issued',
        ]);
        $this->createInvoiceItem($invoice, [
            'amount' => 1000,
            'unit_price' => 1000,
        ]);
        $invoice->updateAmount();

        $flow = app(InvoiceDocumentFlowService::class);
        $creditNote = $flow->createCreditNote($invoice, 250, 'Umanjenje naknade po dogovoru');

        $this->assertSame('knjizno_odobrenje', $creditNote->invoice_document_type);
        $this->assertSame($invoice->id, $creditNote->original_invoice_id);
        $this->assertSame($invoice->invoice_number, $creditNote->original_invoice_number);
        $this->assertSame(-250.0, (float) $creditNote->amount);
        $this->assertSame(750.0, $flow->availableCreditAmount($invoice));

        $xml = $creditNote->generateUblXml();
        $this->assertStringContainsString('<cbc:InvoiceTypeCode>381</cbc:InvoiceTypeCode>', $xml);
        $this->assertStringContainsString('<cac:BillingReference>', $xml);
        $this->assertStringContainsString('<cbc:ID>20/2026</cbc:ID>', $xml);
    }

    public function test_foreign_invoice_preview_shows_swift_and_full_sender_details(): void
    {
        $this->user->update([
            'email' => 'stefan@example.com',
            'swift_code' => 'BICCODE123',
            'iban' => 'RS35160600000082564121',
        ]);

        $this->userCompany->update([
            'company_name' => 'SR SOFTWARE NIS',
            'company_full_name' => 'STEFAN RAKIC PR RACUNARSKO PROGRAMIRANJE SR SOFTWARE NIS',
            'company_tax_id' => '109270190',
            'company_registry_number' => '64056891',
            'company_address' => 'Branka Radicevica',
            'company_address_number' => '26a/92',
            'company_city' => 'Nis',
            'company_postal_code' => '18000',
            'company_email' => 'stefan@example.com',
            'show_email_on_invoice' => true,
        ]);

        $client = $this->createClient([
            'company_name' => 'Janus Trade d.o.o',
            'address' => 'Koroska Cesta 53c',
            'city' => 'Kranj',
            'country' => 'Slovenija',
            'is_domestic' => false,
            'currency' => 'EUR',
            'tax_id' => '576986799',
        ]);

        $bankAccount = $this->createBankAccount([
            'account_type' => 'foreign',
            'currency' => 'EUR',
            'iban' => 'RS35160600000082564121',
            'bank_name' => 'Banca Intesa',
            'swift' => 'DBDBRSBG',
            'account_number' => null,
        ]);

        $invoice = $this->createInvoice($client, [
            'bank_account_id' => $bankAccount->id,
            'invoice_type' => 'foreign',
            'currency' => 'EUR',
        ]);

        $response = $this->get(route('invoices.preview', $invoice));

        $response->assertOk();
        $response->assertSee('STEFAN RAKIC PR RACUNARSKO PROGRAMIRANJE SR SOFTWARE NIS');
        $response->assertSee('Banca Intesa');
        $response->assertSee('RS35160600000082564121');
        $response->assertSee('DBDBRSBG');
        $response->assertSee('Slovenija');
    }

    public function test_pdf_dates_currency_language_and_payment_details_are_independent(): void
    {
        $this->userCompany->update(['company_city' => 'Niš', 'issue_place' => 'Novi Sad', 'pdf_language' => 'both']);
        $wrong = $this->createBankAccount();
        $invoice = $this->createInvoice($this->createClient(['is_domestic' => false]), [
            'currency' => 'EUR', 'bank_account_id' => $wrong->id, 'issue_date' => '2026-12-28',
            'delivery_date' => '2026-12-27', 'due_date' => '2027-01-08',
        ]);
        $this->createInvoiceItem($invoice);
        $url = route('invoices.preview', $invoice);
        $this->get($url)->assertOk()
            ->assertSeeInOrder(['Invoice Date', '28.12.2026', 'Transaction Date', '27.12.2026', 'Beograd', 'Due Date', '08.01.2027'])
            ->assertSee('pcs / kom')->assertSee('Novi Sad')->assertSee('<span>100.00</span> EUR', false)
            ->assertDontSee('Identification number')->assertDontSee('Subtotal')->assertDontSee('Discount')
            ->assertDontSee($wrong->account_number)->assertDontSee('NBS IPS QR')->assertSee('size: A4')->assertSee('invoice-container');
        $this->get($url.'?language=sr')->assertOk()->assertSee('Datum prometa')->assertDontSee('Transaction Date');
        $invoice->update(['delivery_date' => null]);
        $this->get($url.'?language=en')->assertOk()->assertSee('Transaction Date</small><b>—', false);
    }

    public function test_pdf_uses_saved_line_totals_and_distinguishes_fixed_and_percent_discounts(): void
    {
        $invoice = $this->createInvoice($this->createClient());
        $this->createInvoiceItem($invoice, ['discount_type' => 'fixed', 'discount_value' => 15, 'amount' => 85]);
        $this->createInvoiceItem($invoice, ['discount_type' => 'percent', 'discount_value' => 10, 'amount' => 90]);
        $this->get(route('invoices.preview', $invoice))->assertOk()
            ->assertSee('15.00 RSD')->assertSee('10.00%')->assertSee('<span>175.00</span> RSD', false)->assertSee('Međuzbir');
    }

    public function test_new_invoice_uses_company_city_and_client_payment_term(): void
    {
        $client = $this->createClient(['payment_days' => 10]);
        Livewire::test(CreateInvoicePage::class)
            ->assertFormSet(['trading_place' => 'Niš'])
            ->set('data.client_id', $client->id)
            ->assertFormSet(['due_date' => today()->addDays(10)->toDateString()]);
    }

    public function test_domestic_pdf_supports_qr_brand_preferences_and_english_units(): void
    {
        $this->userCompany->update(['pdf_style' => 'minimal', 'pdf_color' => '#ad3540', 'pdf_hide_brand' => true]);
        $invoice = $this->createInvoice($this->createClient(), ['bank_account_id' => $this->createBankAccount()->id]);
        $this->createInvoiceItem($invoice, ['unit' => 'reč']);
        $this->get(route('invoices.preview', ['invoice' => $invoice, 'language' => 'en']))
            ->assertOk()->assertSee('NBS IPS QR')->assertSee('data:image/svg+xml;base64,', false)
            ->assertSee('invoice-container minimal')->assertSee('#ad3540')->assertSee('word')
            ->assertDontSee('Invoice created on');
    }

    protected function createClient(array $attributes = []): Client
    {
        return Client::create(array_merge([
            'user_id' => $this->user->id,
            'company_name' => 'Client Company',
            'tax_id' => '123456789',
            'address' => 'Client Address',
            'is_domestic' => true,
            'currency' => 'RSD',
        ], $attributes));
    }

    protected function createBankAccount(array $attributes = []): BankAccount
    {
        return BankAccount::create(array_merge([
            'user_company_id' => $this->userCompany->id,
            'account_number' => '160-0000000000000-00',
            'bank_name' => 'Test Bank',
            'account_type' => 'domestic',
            'currency' => 'RSD',
            'is_primary' => true,
        ], $attributes));
    }

    protected function createInvoice(Client $client, array $attributes = []): Invoice
    {
        return Invoice::create(array_merge([
            'user_id' => $this->user->id,
            'client_id' => $client->id,
            'invoice_number' => '10/2026',
            'amount' => 100,
            'description' => 'Test invoice',
            'currency' => 'RSD',
            'issue_date' => now(),
            'due_date' => now()->addDays(30),
            'trading_place' => 'Beograd',
            'status' => 'in_preparation',
            'invoice_type' => 'domestic',
            'invoice_document_type' => 'faktura',
            'bank_account_id' => null,
            'is_storno' => false,
        ], $attributes));
    }

    protected function createInvoiceItem(Invoice $invoice, array $attributes = []): InvoiceItem
    {
        return InvoiceItem::create(array_merge([
            'invoice_id' => $invoice->id,
            'title' => 'Hosting',
            'description' => 'Hosting service',
            'type' => 'service',
            'unit' => 'kom',
            'quantity' => 1,
            'unit_price' => 100,
            'amount' => 100,
        ], $attributes));
    }
}
