<?php

namespace App\Filament\Pages;

use App\Models\BankAccount;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Services\FinanceOverview;
use App\Services\PibLookupService;
use App\Support\InvoiceParticipantInformation;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\Action as FormAction;
use Filament\Actions\Action as NotificationAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;

class CreateInvoicePage extends Page implements HasForms
{
    use InteractsWithForms;

    protected function getPrimaryBankAccountIdForCurrency(?string $currency): ?int
    {
        if (blank($currency) || ! Auth::check()) {
            return null;
        }

        return BankAccount::query()
            ->whereHas('userCompany', function ($query): void {
                $query->where('user_id', Auth::id());
            })
            ->where('currency', $currency)
            ->where('is_primary', true)
            ->value('id');
    }

    protected function applyDefaultBankAccountSelection(): void
    {
        if (! empty($this->data['bank_account_id'])) {
            return;
        }

        $currency = $this->data['currency'] ?? 'RSD';
        $this->data['bank_account_id'] = $this->getPrimaryBankAccountIdForCurrency($currency);
    }

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-plus';

    protected string $view = 'filament.pages.create-invoice-page';

    protected static string|\UnitEnum|null $navigationGroup = 'Fakturisanje';

    public static function getNavigationLabel(): string
    {
        return __('create_invoice.navigation_label');
    }

    public function getTitle(): string
    {
        return __('create_invoice.title');
    }

    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 15;

    public ?array $data = [];

    public string $invoice_type = 'domestic';

    public ?int $client_id = null;

    public function mount(): void
    {
        $user = Auth::user();

        // Check if user can create more invoices
        if (! $user->canCreateInvoice()) {
            $limit = $user->getMonthlyInvoiceLimit();
            $current = $user->getMonthlyInvoiceCount();

            Notification::make()
                ->title('Dostigli ste mesečni limit faktura')
                ->body("Trenutno ste kreirali {$current} od {$limit} dozvoljenih faktura za ovaj mesec. Nadogradite na Basic plan za neograničen broj faktura.")
                ->danger()
                ->persistent()
                ->actions([
                    NotificationAction::make('upgrade')
                        ->label('Nadogradi na Basic')
                        ->url('/admin/subscription-management')
                        ->button(),
                ])
                ->send();

            $this->redirect('/admin/invoices');

            return;
        }

        $this->data = [
            'invoice_type' => 'domestic',
            'client_id' => null,
            'invoice_number' => '',
            'issue_date' => now()->format('Y-m-d'),
            'delivery_date' => now()->format('Y-m-d'),
            'due_date' => now()->addDays(30)->format('Y-m-d'),
            'trading_place' => 'Beograd',
            'currency' => 'RSD',
            'description' => null,
            'status' => 'in_preparation',
            'bank_account_id' => null,
            'order_reference' => null,
            'contract_reference' => null,
            'lot_reference' => null,
            'invoice_items' => [
                [
                    'type' => 'service',
                    'description' => '',
                    'unit' => 'kom',
                    'quantity' => 1,
                    'unit_price' => 0.00,
                    'discount_value' => 0,
                    'discount_type' => 'percent',
                    'total' => 0.00,
                ],
            ],
        ];

        // Handle copying from existing invoice
        if (request()->has('copy_from_invoice')) {
            $invoiceId = request()->get('copy_from_invoice');
            $sourceInvoice = Invoice::with('items', 'client')->find($invoiceId);

            if ($sourceInvoice) {
                $this->data = [
                    'invoice_type' => $sourceInvoice->invoice_type,
                    'client_id' => $sourceInvoice->client_id,
                    'invoice_number' => '',
                    'issue_date' => now()->format('Y-m-d'),
                    'delivery_date' => now()->format('Y-m-d'),
                    'due_date' => now()->addDays(30)->format('Y-m-d'),
                    'trading_place' => $sourceInvoice->trading_place,
                    'currency' => $sourceInvoice->currency,
                    'description' => $sourceInvoice->description,
                    'status' => 'in_preparation',
                    'bank_account_id' => $sourceInvoice->bank_account_id,
                    'order_reference' => $sourceInvoice->order_reference,
                    'contract_reference' => $sourceInvoice->contract_reference,
                    'lot_reference' => $sourceInvoice->lot_reference,
                    'invoice_items' => $sourceInvoice->items->map(function ($item) {
                        return [
                            'type' => $item->type,
                            'description' => $item->description,
                            'unit' => $item->unit,
                            'quantity' => $item->quantity,
                            'unit_price' => $item->unit_price,
                            'discount_value' => $item->discount_value,
                            'discount_type' => $item->discount_type,
                            'total' => $item->amount,
                        ];
                    })->toArray(),
                ];

                $this->invoice_type = $sourceInvoice->invoice_type;
                $this->client_id = $sourceInvoice->client_id;

                $documentTypeLabel = match ($sourceInvoice->invoice_document_type) {
                    'faktura' => __('create_invoice.document_types.faktura'),
                    'profaktura' => __('create_invoice.document_types.profaktura'),
                    'avansna_faktura' => __('create_invoice.document_types.avansna_faktura'),
                    default => __('create_invoice.document_types.default')
                };

                Notification::make()
                    ->title(__('create_invoice.notifications.copied_from_invoice.title'))
                    ->body(__('create_invoice.notifications.copied_from_invoice.body', [
                        'type' => $documentTypeLabel,
                        'number' => $sourceInvoice->invoice_number,
                    ]))
                    ->success()
                    ->send();
            }
        }

        // Handle copying from profaktura
        if (request()->has('copy_from_profaktura')) {
            $profakturaId = request()->get('copy_from_profaktura');
            $profaktura = Invoice::with('items', 'client')->find($profakturaId);

            if ($profaktura && $profaktura->invoice_document_type === 'profaktura') {
                $this->data = [
                    'invoice_type' => $profaktura->invoice_type,
                    'client_id' => $profaktura->client_id,
                    'invoice_number' => '',
                    'issue_date' => now()->format('Y-m-d'),
                    'delivery_date' => now()->format('Y-m-d'),
                    'due_date' => now()->addDays(30)->format('Y-m-d'),
                    'trading_place' => $profaktura->trading_place,
                    'currency' => $profaktura->currency,
                    'description' => 'Faktura na osnovu profakture '.$profaktura->invoice_number.' od '.$profaktura->issue_date->format('d.m.Y'),
                    'status' => 'in_preparation',
                    'bank_account_id' => $profaktura->bank_account_id,
                    'order_reference' => $profaktura->order_reference,
                    'contract_reference' => $profaktura->contract_reference,
                    'lot_reference' => $profaktura->lot_reference,
                    'invoice_items' => $profaktura->items->map(function ($item) {
                        return [
                            'type' => $item->type,
                            'description' => $item->description,
                            'unit' => $item->unit,
                            'quantity' => $item->quantity,
                            'unit_price' => $item->unit_price,
                            'discount_value' => $item->discount_value,
                            'discount_type' => $item->discount_type,
                            'total' => $item->amount,
                        ];
                    })->toArray(),
                ];

                $this->invoice_type = $profaktura->invoice_type;
                $this->client_id = $profaktura->client_id;

                Notification::make()
                    ->title(__('create_invoice.notifications.copied_from_profaktura.title'))
                    ->body(__('create_invoice.notifications.copied_from_profaktura.body', [
                        'number' => $profaktura->invoice_number,
                    ]))
                    ->success()
                    ->send();
            }
        }

        if (request()->integer('client') && empty($this->data['client_id'])) {
            $client = $user->clients()->findOrFail(request()->integer('client'));
            $this->data['invoice_type'] = $this->invoice_type = $client->is_domestic ? 'domestic' : 'foreign';
            $this->data['client_id'] = $this->client_id = $client->id;
            $this->data['currency'] = $client->currency ?: 'RSD';
        }

        $this->applyDefaultBankAccountSelection();
    }

    #[Computed]
    public function previewLimits(): array
    {
        return app(FinanceOverview::class)->income(Auth::user())['limits'];
    }

    public bool $addingClient = false;

    public array $newClient = [];

    public function beginClient(): void
    {
        $this->addingClient = true;
        $this->clientForm->fill();
    }

    public function saveClient(): void
    {
        if (! $this->addingClient || ! Auth::user()->canCreateInvoice()) {
            return;
        }
        $data = $this->clientForm->getState();
        $data['user_id'] = Auth::id();
        $data['is_domestic'] = $this->invoice_type === 'domestic';
        $client = Client::create($data);
        $this->client_id = $this->data['client_id'] = $client->id;
        $this->data['currency'] = $client->currency;
        $this->data['bank_account_id'] = $this->getPrimaryBankAccountIdForCurrency($client->currency);
        $this->addingClient = false;
        $this->newClient = [];
    }

    public function clientForm(Schema $schema): Schema
    {
        return $schema->statePath('newClient')->columns(2)->components([
            TextInput::make('tax_id')
                ->label(__('create_invoice.client_form.tax_id'))
                ->unique(table: Client::class, column: 'tax_id', modifyRuleUsing: fn ($rule) => $rule->where('user_id', Auth::id()))
                ->validationMessages(['unique' => 'PIB već postoji u imeniku. Izaberite postojećeg klijenta.'])
                ->required()
                ->live(onBlur: true)
                ->suffixAction(
                    FormAction::make('fetch_by_pib')
                        ->label('Pretraži')
                        ->icon('heroicon-o-magnifying-glass')
                        ->visible(fn () => $this->invoice_type === 'domestic')
                        ->action(function (Set $set, Get $get) {
                            $pib = $get('tax_id');

                            if (empty($pib)) {
                                Notification::make()
                                    ->title('PIB je obavezan')
                                    ->body('Molimo unesite PIB pre preuzimanja podataka.')
                                    ->warning()
                                    ->send();

                                return;
                            }

                            $pibLookupService = new PibLookupService;
                            $result = $pibLookupService->fetchByPib($pib);

                            if (! $result['success']) {
                                Notification::make()
                                    ->title('Greška pri preuzimanju podataka')
                                    ->body($result['error'] ?? 'Podaci nisu pronađeni.')
                                    ->danger()
                                    ->send();

                                return;
                            }

                            // Transform and fill the form
                            $clientData = $pibLookupService->transformToClientData($result);

                            foreach ($clientData as $field => $value) {
                                if ($value !== null && $field !== 'is_domestic' && $field !== 'client_type') {
                                    $set($field, $value);
                                }
                            }

                            Notification::make()
                                ->title('Podaci uspešno preuzeti')
                                ->body('Informacije o kompaniji su automatski popunjene.')
                                ->success()
                                ->send();
                        })
                ),

            TextInput::make('company_name')
                ->label(__('create_invoice.client_form.company_name'))
                ->required(),
            TextInput::make('registration_number')
                ->label(__('create_invoice.client_form.registration_number'))
                ->visible(fn () => $this->invoice_type === 'domestic'),
            TextInput::make('address')
                ->label(__('create_invoice.client_form.address'))
                ->required()
                ->columnSpanFull(),
            TextInput::make('city')
                ->label(__('create_invoice.client_form.city'))
                ->visible(fn () => $this->invoice_type === 'foreign'),
            TextInput::make('country')
                ->label(__('create_invoice.client_form.country'))
                ->visible(fn () => $this->invoice_type === 'foreign'),
            TextInput::make('vat_number')
                ->label(__('create_invoice.client_form.vat_number'))
                ->visible(fn () => $this->invoice_type === 'foreign'),
            Select::make('currency')
                ->label('Podrazumevana valuta')
                ->options([
                    'RSD' => 'RSD - Srpski dinar',
                    'EUR' => 'EUR - Evro',
                    'USD' => 'USD - Američki dolar',
                    'GBP' => 'GBP - Britanska funta',
                    'CHF' => 'CHF - Švajcarski franak',
                ])
                ->default($this->invoice_type === 'foreign' ? 'EUR' : 'RSD')
                ->required(),
            TextInput::make('email')
                ->label(__('create_invoice.client_form.email'))
                ->email(),
            TextInput::make('phone')
                ->label(__('create_invoice.client_form.phone')),

        ]);
    }

    protected function getFormSchema(): array
    {
        return [
            Section::make(__('create_invoice.sections.invoice_type.title'))
                ->description(__('create_invoice.sections.invoice_type.description'))
                ->schema([
                    Radio::make('invoice_type')
                        ->label(__('create_invoice.fields.invoice_type.label'))
                        ->options([
                            'domestic' => __('create_invoice.fields.invoice_type.options.domestic'),
                            'foreign' => __('create_invoice.fields.invoice_type.options.foreign'),
                        ])
                        ->default('domestic')
                        ->live()
                        ->afterStateUpdated(function ($state, $set) {
                            $this->invoice_type = $state;
                            $this->addingClient = false;
                            $this->client_id = null;
                            $set('client_id', null);
                            $set('invoice_type', $state);
                        }),
                ]),

            Section::make(__('create_invoice.sections.client_selection.title'))
                ->description(__('create_invoice.sections.client_selection.description'))
                ->schema([
                    Select::make('client_id')
                        ->label(__('create_invoice.fields.client_id.label'))
                        ->placeholder(__('create_invoice.fields.client_id.placeholder'))
                        ->rules([Rule::exists('clients', 'id')->where('user_id', Auth::id())])
                        ->visible(fn () => ! $this->addingClient)
                        ->options(function () {
                            $isDomestic = $this->invoice_type === 'domestic';

                            return Client::where('user_id', Auth::id())
                                ->where('is_domestic', $isDomestic)
                                ->get()
                                ->mapWithKeys(fn (Client $client) => [$client->id => $client->company_name.' · '.$client->tax_id]);
                        })
                        ->searchable()
                        ->required()
                        ->live()
                        ->afterStateUpdated(function ($state, $set) {
                            $this->client_id = $state;
                            $set('client_id', $state);

                            // Auto-set currency from client's default
                            if ($state) {
                                $client = Auth::user()->clients()->find($state);
                                if ($client && $client->currency) {
                                    $set('currency', $client->currency);

                                    // Auto-select primary bank account for this currency
                                    $primaryBankAccountId = $this->getPrimaryBankAccountIdForCurrency($client->currency);

                                    if ($primaryBankAccountId) {
                                        $set('bank_account_id', $primaryBankAccountId);
                                    }
                                }
                            }
                        })
                        ->columnSpanFull(),
                    Actions::make([
                        Action::make('beginClient')->label('Novi klijent · PIB ili ručni unos')
                            ->visible(fn () => ! $this->addingClient)
                            ->action(fn () => $this->beginClient()),
                    ]),
                    EmbeddedSchema::make('clientForm')->visible(fn () => $this->addingClient),
                    Actions::make([
                        Action::make('saveClient')->label('Dodaj klijenta i nastavi')->action(fn () => $this->saveClient()),
                        Action::make('cancelClient')->label('Odustani')->color('gray')->action(fn () => $this->addingClient = false),
                    ])->visible(fn () => $this->addingClient),
                ]),

            Section::make(__('create_invoice.sections.participants_info.title'))
                ->collapsible()
                ->description(__('create_invoice.sections.participants_info.description'))
                ->schema([
                    Placeholder::make('company_info')
                        ->label(__('create_invoice.fields.company_info.label'))
                        ->content(function () {
                            $bankAccountId = $this->data['bank_account_id'] ?? null;
                            $bankAccount = BankAccount::query()
                                ->whereKey($bankAccountId)
                                ->whereHas('userCompany', fn ($query) => $query->where('user_id', Auth::id()))
                                ->first();

                            return InvoiceParticipantInformation::forUser(Auth::user(), $bankAccount);
                        })
                        ->columnSpan(1),

                    Placeholder::make('client_info')
                        ->label(__('create_invoice.fields.client_info.label'))
                        ->content(function () {
                            $clientId = $this->data['client_id'] ?? null;

                            if (! $clientId) {
                                return __('create_invoice.fields.client_info.select_client');
                            }

                            $client = Auth::user()->clients()->find($clientId);
                            if (! $client) {
                                return __('create_invoice.fields.client_info.not_found');
                            }

                            $info = [];
                            $info[] = $client->company_name;
                            $info[] = $client->address;

                            if ($client->city) {
                                $city = $client->city;
                                if ($client->country) {
                                    $city .= ', '.$client->country;
                                }
                                $info[] = $city;
                            }

                            if ($client->email) {
                                $info[] = 'E-mail: '.$client->email;
                            }

                            if ($client->phone) {
                                $info[] = 'Telefon: '.$client->phone;
                            }

                            if ($client->tax_id) {
                                $info[] = 'PIB: '.$client->tax_id;
                            }

                            if ($client->registration_number) {
                                $info[] = 'MB: '.$client->registration_number;
                            }

                            if ($client->vat_number) {
                                $info[] = 'VAT/EIB: '.$client->vat_number;
                            }

                            return new HtmlString('<div class="space-y-1">'.
                                implode('<br>', array_map(fn ($line) => '<div>'.e($line).'</div>', $info)).
                            '</div>');
                        })
                        ->columnSpan(1),
                ])
                ->columns(2),

            Section::make(__('create_invoice.sections.basic_info.title'))
                ->schema([
                    TextInput::make('invoice_number')
                        ->label(__('create_invoice.fields.invoice_number.label'))
                        ->placeholder(__('create_invoice.fields.invoice_number.placeholder'))
                        ->helperText(__('create_invoice.fields.invoice_number.helper')),

                    DatePicker::make('issue_date')
                        ->label(__('create_invoice.fields.issue_date.label'))
                        ->required()
                        ->default(now()),

                    DatePicker::make('delivery_date')
                        ->label('Datum prometa')
                        ->helperText('Obavezan datum za slanje fakture kroz SEF.')
                        ->required()
                        ->default(now()),

                    DatePicker::make('due_date')
                        ->label(__('create_invoice.fields.due_date.label'))
                        ->required()
                        ->default(now()->addDays(30)),

                    TextInput::make('trading_place')
                        ->label(__('create_invoice.fields.trading_place.label'))
                        ->default('Beograd'),

                    Select::make('currency')
                        ->label(__('create_invoice.fields.currency.label'))
                        ->options([
                            'RSD' => __('create_invoice.currencies.RSD'),
                            'EUR' => __('create_invoice.currencies.EUR'),
                            'USD' => __('create_invoice.currencies.USD'),
                        ])
                        ->default('RSD')
                        ->required()
                        ->live()
                        ->afterStateUpdated(function ($state, $set, $get) {
                            // Update discount type options based on currency
                            $this->updateDiscountTypeOptions($state);
                            // Recalculate all item totals
                            $this->recalculateAllTotals();

                            // Auto-select primary bank account for new currency
                            $primaryBankAccountId = $this->getPrimaryBankAccountIdForCurrency($state);

                            if ($primaryBankAccountId) {
                                $set('bank_account_id', $primaryBankAccountId);
                            } else {
                                $set('bank_account_id', null);
                            }
                        }),

                    Select::make('bank_account_id')
                        ->label('Bankovni račun')
                        ->placeholder('Izaberite bankovni račun')
                        ->options(function ($get) {
                            $currency = $get('currency') ?? 'RSD';

                            return BankAccount::whereHas('userCompany', function ($query) {
                                $query->where('user_id', Auth::id());
                            })
                                ->where('currency', $currency)
                                ->get()
                                ->mapWithKeys(function ($account) {
                                    // Use IBAN for foreign accounts, account_number for domestic
                                    $accountNumber = $account->account_type === 'foreign'
                                        ? ($account->iban ?? 'N/A')
                                        : ($account->account_number ?? 'N/A');

                                    $label = $account->bank_name.' - '.$accountNumber;
                                    if ($account->is_primary) {
                                        $label .= ' (Podrazumevani)';
                                    }

                                    return [$account->id => $label];
                                });
                        })
                        ->searchable()
                        ->helperText(function ($get) {
                            $currency = $get('currency') ?? 'RSD';
                            $count = BankAccount::whereHas('userCompany', function ($query) {
                                $query->where('user_id', Auth::id());
                            })
                                ->where('currency', $currency)
                                ->count();

                            if ($count === 0) {
                                return "Nemate bankovnih računa u valuti {$currency}. Dodajte račun u sekciji Bankovni računi.";
                            }

                            return "Prikazani su samo računi u valuti: {$currency}";
                        })
                        ->live()
                        ->afterStateHydrated(function ($state, $set, $get) {
                            if (filled($state)) {
                                return;
                            }

                            $primaryBankAccountId = $this->getPrimaryBankAccountIdForCurrency($get('currency') ?? 'RSD');

                            if ($primaryBankAccountId) {
                                $set('bank_account_id', $primaryBankAccountId);
                            }
                        })
                        ->columnSpanFull(),

                    Textarea::make('description')
                        ->label(__('create_invoice.fields.description.label'))
                        ->nullable()
                        ->columnSpanFull(),
                ])
                ->columns(2),

            Section::make('SEF podaci za budžetskog korisnika')
                ->description('SEF zahteva najmanje jedan stvarni broj: narudžbenice, ugovora ili partije.')
                ->visible(fn (Get $get): bool => filled(Auth::user()->clients()->find($get('client_id'))?->jbkjs))
                ->schema([
                    TextInput::make('order_reference')
                        ->label('Broj narudžbenice'),
                    TextInput::make('contract_reference')
                        ->label('Broj ugovora'),
                    TextInput::make('lot_reference')
                        ->label('Broj partije'),
                ])
                ->columns(3),

            Section::make(__('create_invoice.sections.invoice_items.title'))
                ->description(__('create_invoice.sections.invoice_items.description'))
                ->schema([
                    Repeater::make('invoice_items')
                        ->label(__('create_invoice.fields.invoice_items.label'))
                        ->schema([
                            // Row 1: Type selection with radio buttons
                            Radio::make('type')
                                ->label(__('create_invoice.fields.invoice_items.type'))
                                ->options([
                                    'service' => __('create_invoice.item_types.service'),
                                    'product' => __('create_invoice.item_types.product'),
                                ])
                                ->default('service')
                                ->inline()
                                ->required()
                                ->columnSpanFull(),

                            // Keep long descriptions separate from numeric fields.
                            Textarea::make('description')->rows(2)->autosize()
                                ->label(__('create_invoice.fields.invoice_items.description'))
                                ->required()
                                ->columnSpanFull(),

                            Select::make('unit')
                                ->label(__('create_invoice.fields.invoice_items.unit'))
                                ->selectablePlaceholder(false)
                                ->default('kom')
                                ->required()
                                ->options([
                                    'kom' => __('create_invoice.units.kom'),
                                    'sat' => __('create_invoice.units.sat'),
                                    'm' => __('create_invoice.units.m'),
                                    'm2' => __('create_invoice.units.m2'),
                                    'm3' => __('create_invoice.units.m3'),
                                    'kg' => __('create_invoice.units.kg'),
                                    'l' => __('create_invoice.units.l'),
                                    'pak' => __('create_invoice.units.pak'),
                                    'reč' => __('create_invoice.units.reč'),
                                    'dan' => __('create_invoice.units.dan'),
                                ])
                                ->columnSpan(1),

                            TextInput::make('quantity')
                                ->label(__('create_invoice.fields.invoice_items.quantity'))
                                ->numeric()
                                ->default(1)
                                ->required()
                                ->live(onBlur: true)
                                ->afterStateUpdated(function ($state, $set, $get) {
                                    $this->calculateItemTotal($set, $get);
                                })
                                ->columnSpan(1),

                            TextInput::make('unit_price')
                                ->label(__('create_invoice.fields.invoice_items.unit_price'))
                                ->numeric()
                                ->step(0.01)
                                ->required()
                                ->live(onBlur: true)
                                ->afterStateUpdated(function ($state, $set, $get) {
                                    $this->calculateItemTotal($set, $get);
                                })
                                ->columnSpan(1),

                            TextInput::make('discount_value')
                                ->label(__('create_invoice.fields.invoice_items.discount'))
                                ->numeric()
                                ->step(0.01)
                                ->default(0)
                                ->live(onBlur: true)
                                ->afterStateUpdated(function ($state, $set, $get) {
                                    $this->calculateItemTotal($set, $get);
                                })
                                ->columnSpan(1),

                            Select::make('discount_type')
                                ->label(__('create_invoice.fields.invoice_items.discount_type'))
                                ->options(function () {
                                    $currency = $this->data['currency'] ?? 'RSD';

                                    return [
                                        'percent' => __('create_invoice.discount_types.percent'),
                                        'fixed' => __('create_invoice.discount_types.fixed', ['currency' => $currency]),
                                    ];
                                })
                                ->default('percent')
                                ->live()
                                ->afterStateUpdated(function ($state, $set, $get) {
                                    $this->calculateItemTotal($set, $get);
                                })
                                ->columnSpan(1),

                            TextInput::make('total')
                                ->label(__('create_invoice.fields.invoice_items.total'))
                                ->numeric()
                                ->step(0.01)
                                ->disabled()
                                ->dehydrated()
                                ->default(0)
                                ->columnSpan(1),
                        ])
                        ->columns(['sm' => 2, 'lg' => 3, '2xl' => 6])->cloneable()
                        ->columnSpanFull()
                        ->defaultItems(1)
                        ->addActionLabel('Dodaj stavku')
                        ->live(),

                    Placeholder::make('invoice_total')
                        ->label(__('create_invoice.fields.invoice_total'))
                        ->content(function () {
                            $total = 0;

                            if (isset($this->data['invoice_items']) && is_array($this->data['invoice_items'])) {
                                foreach ($this->data['invoice_items'] as $item) {
                                    if (isset($item['total']) && is_numeric($item['total'])) {
                                        $total += (float) $item['total'];
                                    }
                                }
                            }

                            $currency = $this->data['currency'] ?? 'RSD';

                            return new HtmlString('<div class="text-2xl font-bold text-blue-600">'.number_format($total, 2).' '.$currency.'</div>');
                        })
                        ->columnSpanFull(),
                ]),
        ];
    }

    protected function getFormStatePath(): string
    {
        return 'data';
    }

    public function calculateItemTotal($set, $get): void
    {
        $quantity = (float) ($get('quantity') ?? 0);
        $unitPrice = (float) ($get('unit_price') ?? 0);
        $discountValue = (float) ($get('discount_value') ?? 0);
        $discountType = $get('discount_type') ?? 'percent';

        $subtotal = $quantity * $unitPrice;

        if ($discountType === 'percent') {
            $discount = $subtotal * ($discountValue / 100);
        } else {
            $discount = $discountValue;
        }

        $total = $subtotal - $discount;
        $set('total', max(0, round($total, 2)));
    }

    public function createInvoice(string $status): void
    {
        if ($this->addingClient) {
            Notification::make()->title('Prvo sačuvajte klijenta ili odustanite od unosa.')->warning()->send();

            return;
        }

        // Validate form data
        $this->form->validate();
        $this->recalculateAllTotals();

        $data = $this->data;

        // Check if user can create more invoices
        $user = Auth::user();
        if (! $user->canCreateInvoice()) {
            Notification::make()
                ->title('Dostigli ste mesečni limit faktura')
                ->body('Ne možete kreirati više faktura ovog meseca.')
                ->danger()
                ->send();

            return;
        }

        // Check if client_id is present
        if (! isset($data['client_id']) || empty($data['client_id'])) {
            Notification::make()
                ->title(__('create_invoice.notifications.error_no_client.title'))
                ->body(__('create_invoice.notifications.error_no_client.body'))
                ->danger()
                ->send();

            return;
        }

        $invoiceData = [
            'user_id' => Auth::id(),
            'client_id' => $data['client_id'],
            'bank_account_id' => $data['bank_account_id'] ?? null,
            'invoice_type' => $data['invoice_type'],
            'invoice_document_type' => 'faktura',
            'issue_date' => $data['issue_date'],
            'delivery_date' => $data['delivery_date'],
            'due_date' => $data['due_date'],
            'trading_place' => $data['trading_place'],
            'order_reference' => $data['order_reference'] ?? null,
            'contract_reference' => $data['contract_reference'] ?? null,
            'lot_reference' => $data['lot_reference'] ?? null,
            'currency' => $data['currency'],
            'description' => $data['description'],
            'status' => $status,
            'amount' => 0, // Will be updated automatically after items are created
        ];

        // Add custom invoice number if provided
        if (! empty($data['invoice_number'])) {
            $invoiceData['invoice_number'] = $data['invoice_number'];
        }

        $invoice = Invoice::create($invoiceData);

        // Create invoice items
        if (isset($data['invoice_items'])) {
            foreach ($data['invoice_items'] as $item) {
                InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'title' => mb_substr($item['description'], 0, 255),
                    'description' => $item['description'],
                    'type' => $item['type'],
                    'unit' => $item['unit'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'discount_value' => $item['discount_value'] ?? 0,
                    'discount_type' => $item['discount_type'] ?? 'percent',
                    'amount' => $item['total'],
                ]);
            }

            // Update invoice amount after all items are created
            $invoice->updateAmount();
        }

        // Show different notifications based on action
        $notificationKey = match ($status) {
            'issued' => 'issued',
            'sent' => 'sent',
            default => 'saved'
        };

        Notification::make()
            ->title(__("create_invoice.notifications.{$notificationKey}.title"))
            ->body(__("create_invoice.notifications.{$notificationKey}.body", [
                'number' => $invoice->invoice_number,
            ]))
            ->success()
            ->send();

        $this->redirect('/admin/invoices/'.$invoice->id.'/edit');
    }

    // Keep the old create method for backward compatibility
    public function create(): void
    {
        $this->createInvoice('issued');
    }

    protected function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label(__('create_invoice.actions.save_draft'))
                ->icon('heroicon-o-document')
                ->color('gray')
                ->submit('saveAsDraft')
                ->extraAttributes(['class' => 'mt-6']),

            Action::make('issue')
                ->label(__('create_invoice.actions.issue'))
                ->icon('heroicon-o-check-circle')
                ->color('primary')
                ->submit('issueInvoice')
                ->extraAttributes(['class' => 'mt-6']),
        ];
    }

    public function saveAsDraft(): void
    {
        $this->createInvoice('in_preparation');
    }

    public function issueInvoice(): void
    {
        $this->createInvoice('issued');
    }

    protected function updateDiscountTypeOptions(string $currency): void
    {
        // This method is called when currency changes
        // The discount_type options will be automatically updated via the reactive options() function

        // Force form to refresh discount type fields
        $this->form->fill($this->data);
    }

    protected function recalculateAllTotals(): void
    {
        // Recalculate totals for all invoice items when currency changes
        if (isset($this->data['invoice_items']) && is_array($this->data['invoice_items'])) {
            foreach ($this->data['invoice_items'] as $index => $item) {
                $quantity = (float) ($item['quantity'] ?? 0);
                $unitPrice = (float) ($item['unit_price'] ?? 0);
                $discountValue = (float) ($item['discount_value'] ?? 0);
                $discountType = $item['discount_type'] ?? 'percent';

                $subtotal = $quantity * $unitPrice;

                if ($discountType === 'percent') {
                    $discount = $subtotal * ($discountValue / 100);
                } else {
                    $discount = $discountValue;
                }

                $total = $subtotal - $discount;
                $this->data['invoice_items'][$index]['total'] = max(0, round($total, 2));
            }
        }
    }
}
