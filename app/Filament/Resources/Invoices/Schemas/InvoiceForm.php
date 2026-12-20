<?php

namespace App\Filament\Resources\Invoices\Schemas;

use App\Models\BankAccount;
use App\Models\Client;
use App\Models\InvoiceItem;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rule;

class InvoiceForm
{
    protected static function getPrimaryBankAccountIdForCurrency(?string $currency): ?int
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

    private static function prepareItem(array $data): array
    {
        $data['description'] = $data['title'];
        $data['title'] = mb_substr($data['title'], 0, 255);

        return $data;
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->schema([
                        Hidden::make('user_id')
                            ->default(fn () => Auth::id()),

                        Section::make('Klijent')
                            ->schema([
                                Select::make('client_id')
                                    ->label('Klijent')
                                    ->rules([Rule::exists('clients', 'id')->where('user_id', Auth::id())])
                                    ->searchable()
                                    ->getSearchResultsUsing(fn (string $search): array => Auth::user()->clients()
                                        ->where(fn ($query) => $query->where('company_name', 'like', "%{$search}%")
                                            ->orWhere('tax_id', 'like', "%{$search}%"))
                                        ->limit(50)
                                        ->pluck('company_name', 'id')
                                        ->toArray())
                                    ->getOptionLabelUsing(fn ($value): ?string => Auth::user()->clients()->find($value)?->company_name)
                                    ->createOptionForm([
                                        TextInput::make('company_name')
                                            ->label('Naziv kompanije')
                                            ->required(),
                                        TextInput::make('tax_id')
                                            ->label('PIB')
                                            ->required(),
                                        TextInput::make('address')
                                            ->label('Adresa')
                                            ->required(),
                                        TextInput::make('email')
                                            ->label('Email')
                                            ->email(),
                                        TextInput::make('phone')
                                            ->label('Telefon'),
                                    ])
                                    ->createOptionUsing(function (array $data): int {
                                        $data['user_id'] = Auth::id();

                                        return Client::create($data)->getKey();
                                    })
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function ($state, $set, $get) {
                                        // When client changes, update currency based on client type
                                        if ($state) {
                                            $client = Auth::user()->clients()->find($state);
                                            if ($client) {
                                                $isDomestic = $client->is_domestic === 1 || $client->is_domestic === true || $client->is_domestic === '1';

                                                // Set currency based on client type
                                                $newCurrency = $isDomestic ? 'RSD' : 'EUR';
                                                $set('currency', $newCurrency);

                                                // Auto-select primary bank account for the new currency
                                                $primaryBankAccountId = self::getPrimaryBankAccountIdForCurrency($newCurrency);

                                                if ($primaryBankAccountId) {
                                                    $set('bank_account_id', $primaryBankAccountId);
                                                } else {
                                                    $set('bank_account_id', null);
                                                }
                                            }
                                        }
                                    })
                                    ->columnSpanFull(),
                            ])
                            ->columnSpanFull(),

                        Section::make('Osnovne informacije fakture')
                            ->schema([
                                Hidden::make('invoice_document_type')
                                    ->default('faktura'),

                                TextInput::make('invoice_number')
                                    ->label('Broj fakture')
                                    ->disabled()
                                    ->dehydrated(false),

                                TextInput::make('trading_place')
                                    ->label('Mesto prometa')
                                    ->default('Beograd'),

                                DatePicker::make('issue_date')
                                    ->label('Datum izdavanja')
                                    ->required()
                                    ->default(now()),

                                DatePicker::make('delivery_date')
                                    ->label('Datum prometa')
                                    ->helperText('Obavezan datum za slanje fakture kroz SEF.')
                                    ->required()
                                    ->default(now()),

                                DatePicker::make('due_date')
                                    ->label('Datum dospeća')
                                    ->required()
                                    ->default(now()->addDays(30)),

                                Select::make('currency')
                                    ->label('Valuta')
                                    ->options([
                                        'RSD' => 'RSD - Srpski dinar',
                                        'EUR' => 'EUR - Evro',
                                        'USD' => 'USD - Američki dolar',
                                        'CHF' => 'CHF - Švajcarski franak',
                                        'GBP' => 'GBP - Britanska funta',
                                    ])
                                    ->default('RSD')
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function ($state, $set) {
                                        $primaryBankAccountId = self::getPrimaryBankAccountIdForCurrency($state);

                                        if ($primaryBankAccountId) {
                                            $set('bank_account_id', $primaryBankAccountId);
                                        } else {
                                            $set('bank_account_id', null);
                                        }
                                    })
                                    ->helperText(function ($get) {
                                        $clientId = $get('client_id');
                                        if ($clientId) {
                                            $client = Auth::user()->clients()->find($clientId);
                                            if ($client) {
                                                $isDomestic = $client->is_domestic === 1 || $client->is_domestic === true || $client->is_domestic === '1';
                                                if (! $isDomestic) {
                                                    return 'Za inostrane klijente koristite EUR, USD, CHF ili GBP';
                                                }
                                            }
                                        }

                                        return null;
                                    }),

                                Select::make('status')
                                    ->label('Status')
                                    ->options([
                                        'sent' => 'Poslana',
                                        'issued' => 'Izdata',
                                        'in_preparation' => 'U pripremi',
                                        'charged' => 'Naplaćena',
                                        'uncharged' => 'Nenaplaćena',
                                        'storned' => 'Stornirana',
                                    ])
                                    ->default('in_preparation')
                                    ->required(),

                                Select::make('bank_account_id')
                                    ->label('Bankovni račun')
                                    ->placeholder('Izaberite bankovni račun')
                                    ->options(function ($get, $record) {
                                        $currency = $get('currency') ?? $record?->currency ?? 'RSD';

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
                                    ->helperText(function ($get, $record) {
                                        $currency = $get('currency') ?? $record?->currency ?? 'RSD';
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
                                    ->afterStateHydrated(function ($state, $set, $get, $record) {
                                        if (filled($state)) {
                                            return;
                                        }

                                        $currency = $get('currency') ?? $record?->currency ?? 'RSD';
                                        $primaryBankAccountId = self::getPrimaryBankAccountIdForCurrency($currency);

                                        if ($primaryBankAccountId) {
                                            $set('bank_account_id', $primaryBankAccountId);
                                        }
                                    })
                                    ->columnSpanFull(),

                                Textarea::make('description')
                                    ->label('Opis')
                                    ->nullable()
                                    ->columnSpanFull(),
                            ])
                            ->columns(2),

                        Section::make('SEF podaci za budžetskog korisnika')
                            ->description('SEF zahteva najmanje jedan stvarni broj: narudžbenice, ugovora ili partije.')
                            ->visible(function ($get): bool {
                                $clientId = $get('client_id');

                                return filled($clientId) && filled(Auth::user()->clients()->find($clientId)?->jbkjs);
                            })
                            ->schema([
                                TextInput::make('order_reference')
                                    ->label('Broj narudžbenice'),
                                TextInput::make('contract_reference')
                                    ->label('Broj ugovora'),
                                TextInput::make('lot_reference')
                                    ->label('Broj partije'),
                            ])
                            ->columns(3),

                        Section::make('SEF period obračuna PDV-a')
                            ->description('Popunjava se samo kada je u SEF podešavanjima izabrana kategorija S10 ili S20.')
                            ->collapsed()
                            ->schema([
                                DatePicker::make('invoice_period_start_date')
                                    ->label('Početak perioda'),
                                DatePicker::make('invoice_period_end_date')
                                    ->label('Kraj perioda'),
                                Select::make('invoice_period_description_code')
                                    ->label('Šifra perioda')
                                    ->options([
                                        '3' => '3 - kalendarski mesec',
                                        '35' => '35 - kalendarska godina',
                                        '432' => '432 - drugi period',
                                    ]),
                            ])
                            ->columns(3),

                        Section::make('Stavke fakture')
                            ->description('Stavke sa cenama')
                            ->schema([
                                Repeater::make('items')
                                    ->label('Stavke')
                                    ->relationship()
                                    ->mutateRelationshipDataBeforeFillUsing(function (array $data): array {
                                        $data['title'] = InvoiceItem::displayTitle($data['title'], $data['description'] ?? null);

                                        return $data;
                                    })
                                    ->mutateRelationshipDataBeforeSaveUsing(function (array $data, $record): array {
                                        if ($data['title'] === $record->title) {
                                            return $data;
                                        }

                                        return self::prepareItem($data);
                                    })
                                    ->mutateRelationshipDataBeforeCreateUsing(self::prepareItem(...))
                                    ->schema([
                                        // Row 1: Type selection with radio buttons
                                        Radio::make('type')
                                            ->label('Tip stavke')
                                            ->options([
                                                'service' => 'Usluga',
                                                'product' => 'Proizvod',
                                            ])
                                            ->default('service')
                                            ->inline()
                                            ->required()
                                            ->columnSpanFull(),

                                        // Row 2: All other fields
                                        Textarea::make('title')->rows(2)->autosize()
                                            ->label('Naziv')
                                            ->required()
                                            ->columnSpanFull(),

                                        Select::make('unit')
                                            ->label('Jedinica')
                                            ->options([
                                                'kom' => 'komad',
                                                'sat' => 'sat',
                                                'm' => 'm',
                                                'm2' => 'm2',
                                                'm3' => 'm3',
                                                'kg' => 'kg',
                                                'l' => 'l',
                                                'pak' => 'pak',
                                                'reč' => 'reč',
                                                'dan' => 'dan',
                                            ])
                                            ->columnSpan(1),

                                        TextInput::make('quantity')
                                            ->label('Količina')
                                            ->numeric()
                                            ->default(1)
                                            ->required()
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(function ($state, $get, $set) {
                                                self::calculateItemTotal($get, $set);
                                            })
                                            ->columnSpan(1),

                                        TextInput::make('unit_price')
                                            ->label('Cena')
                                            ->numeric()
                                            ->step(0.01)
                                            ->required()
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(function ($state, $get, $set) {
                                                self::calculateItemTotal($get, $set);
                                            })
                                            ->columnSpan(1),

                                        TextInput::make('discount_value')
                                            ->label('Popust')
                                            ->numeric()
                                            ->step(0.01)
                                            ->default(0)
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(function ($state, $get, $set) {
                                                self::calculateItemTotal($get, $set);
                                            })
                                            ->columnSpan(1),

                                        Select::make('discount_type')
                                            ->label('Tip pop.')
                                            ->options([
                                                'percent' => '%',
                                                'fixed' => 'RSD',
                                            ])
                                            ->default('percent')
                                            ->live()
                                            ->afterStateUpdated(function ($state, $get, $set) {
                                                self::calculateItemTotal($get, $set);
                                            })
                                            ->columnSpan(1),

                                        TextInput::make('amount')
                                            ->label('Ukupno')
                                            ->numeric()
                                            ->step(0.01)
                                            ->disabled()
                                            ->dehydrated()
                                            ->default(0)
                                            ->columnSpan(1),
                                    ])
                                    ->columns(['sm' => 2, 'lg' => 3, '2xl' => 6])
                                    ->columnSpanFull()
                                    ->defaultItems(1),

                                Placeholder::make('invoice_total')
                                    ->label('UKUPNO ZA FAKTURU')
                                    ->content(function ($record, $get) {
                                        $total = 0;
                                        $items = $get('items') ?? [];

                                        foreach ($items as $item) {
                                            if (isset($item['amount'])) {
                                                $total += (float) $item['amount'];
                                            }
                                        }

                                        $currency = $get('currency') ?? 'RSD';

                                        return new HtmlString('<div class="text-2xl font-bold text-blue-600">'.number_format($total, 2).' '.$currency.'</div>');
                                    })
                                    ->live()
                                    ->columnSpanFull(),
                            ])
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    protected static function calculateItemTotal($get, $set): void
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
        $set('amount', max(0, round($total, 2)));
    }
}
