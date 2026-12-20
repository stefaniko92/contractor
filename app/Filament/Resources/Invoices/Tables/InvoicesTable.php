<?php

namespace App\Filament\Resources\Invoices\Tables;

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Helpers\FilamentHelper;
use App\Models\EfakturaInvoice;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Services\InvoiceDocumentFlowService;
use App\Services\Sef\InvoiceValidator;
use App\Services\Sef\RecipientResolver;
use App\Services\Sef\VatProfileResolver;
use App\Services\SefService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class InvoicesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->header(fn ($livewire) => view('filament.pages.invoice-summary', [
                'totals' => $livewire->getFilteredTableQuery()
                    ->countsTowardsPausalIncome()
                    ->reorder()
                    ->select('invoices.currency')
                    ->selectRaw('SUM(invoices.amount) as billed')
                    ->selectRaw("SUM(CASE WHEN invoices.status IN ('charged', 'paid') THEN invoices.amount ELSE 0 END) as collected")
                    ->groupBy('invoices.currency')
                    ->get(),
            ]))
            ->columns([
                // Default visible columns
                TextColumn::make('client.company_name')
                    ->label('Klijent')
                    ->searchable()
                    ->sortable()
                    ->wrap()
                    ->width('250px'),

                TextColumn::make('invoice_number')
                    ->label('Broj dokumenta')
                    ->searchable()
                    ->sortable(query: function ($query, $direction) {
                        // Custom sort for invoice numbers in format "n/year"
                        // Works with SQLite: sort by year DESC, then by number DESC
                        $db = config('database.default');

                        if ($db === 'sqlite') {
                            // SQLite version
                            return $query->orderByRaw("
                                CAST(SUBSTR(invoice_number, INSTR(invoice_number, '/') + 1) AS INTEGER) {$direction},
                                CAST(SUBSTR(invoice_number, 1, INSTR(invoice_number, '/') - 1) AS INTEGER) {$direction}
                            ");
                        } else {
                            // MySQL/PostgreSQL version
                            return $query->orderByRaw("
                                CAST(SUBSTRING_INDEX(invoice_number, '/', -1) AS UNSIGNED) {$direction},
                                CAST(SUBSTRING_INDEX(invoice_number, '/', 1) AS UNSIGNED) {$direction}
                            ");
                        }
                    })
                    ->formatStateUsing(function ($state, $record) {
                        if ($record->is_storno) {
                            return $state.' (STORNO)';
                        }

                        return $state;
                    })
                    ->color(function ($record) {
                        return $record->is_storno ? 'danger' : null;
                    }),

                TextColumn::make('issue_date')
                    ->label('Datum')
                    ->date('d.m.Y')
                    ->sortable(),

                TextColumn::make('amount')
                    ->label('Iznos')
                    ->numeric(2)
                    ->sortable()
                    ->formatStateUsing(function ($state, $record) {
                        return number_format($state, 2, ',', '.').' '.$record->currency;
                    }),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'sent' => 'info',
                        'issued' => 'success',
                        'in_preparation' => 'warning',
                        'charged' => 'success',
                        'uncharged' => 'danger',
                        'storned' => 'gray',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'sent' => 'Poslana',
                        'issued' => 'Izdata',
                        'in_preparation' => 'U pripremi',
                        'charged' => 'Naplaćena',
                        'uncharged' => 'Nenaplaćena',
                        'storned' => 'Stornirana',
                        default => $state,
                    }),

                TextColumn::make('efakturaInvoice.status')
                    ->label('eFaktura Status')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'pending', 'sending' => 'warning',
                        'sent' => 'info',
                        'delivered' => 'primary',
                        'accepted' => 'success',
                        'rejected' => 'danger',
                        'cancelled' => 'warning',
                        'failed' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (?string $state): string => EfakturaInvoice::statusLabel($state))
                    ->default('Nije poslato')
                    ->tooltip(function ($record) {
                        if ($record->efakturaInvoice) {
                            $sent = $record->efakturaInvoice->sent_at?->format('d.m.Y H:i');
                            $updated = $record->efakturaInvoice->updated_at?->format('d.m.Y H:i');

                            return "Poslato: {$sent}\nAžurirano: {$updated}";
                        }

                        return null;
                    }),

                // Additional toggleable columns (hidden by default)
                TextColumn::make('invoice_document_type')
                    ->label('Tip dokumenta')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'faktura' => 'success',
                        'profaktura' => 'info',
                        'avansna_faktura' => 'warning',
                        'knjizno_odobrenje' => 'warning',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'faktura' => 'Faktura',
                        'profaktura' => 'Profaktura',
                        'avansna_faktura' => 'Avansna Faktura',
                        'knjizno_odobrenje' => 'Knjižno odobrenje',
                        default => $state,
                    })
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('invoice_type')
                    ->label('Tip fakture')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'domestic' => 'success',
                        'foreign' => 'info',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'domestic' => 'Domaća',
                        'foreign' => 'Inostrana',
                        default => $state,
                    })
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('due_date')
                    ->label('Datum dospeća')
                    ->date('d.m.Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('currency')
                    ->label('Valuta')
                    ->badge()
                    ->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('trading_place')
                    ->label('Mesto prometa')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('description')
                    ->label('Opis')
                    ->limit(30)
                    ->tooltip(function (TextColumn $column): ?string {
                        $state = $column->getState();
                        if (strlen($state) <= 30) {
                            return null;
                        }

                        return $state;
                    })
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label('Kreirana')
                    ->dateTime('d.m.Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->label('Ažurirana')
                    ->dateTime('d.m.Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('invoice_number', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'sent' => 'Poslana',
                        'issued' => 'Izdata',
                        'in_preparation' => 'U pripremi',
                        'charged' => 'Naplaćena',
                        'uncharged' => 'Nenaplaćena',
                        'storned' => 'Stornirana',
                    ])
                    ->multiple()
                    ->searchable(),

                SelectFilter::make('currency')
                    ->label('Valuta')
                    ->options([
                        'RSD' => 'RSD',
                        'EUR' => 'EUR',
                        'USD' => 'USD',
                    ])
                    ->multiple()
                    ->searchable(),

                SelectFilter::make('month')
                    ->label('Mesec izdavanja')
                    ->options(collect(range(1, 12))->mapWithKeys(fn (int $month) => [$month => now()->startOfYear()->month($month)->translatedFormat('F')]))
                    ->query(function ($query, array $data) {
                        return $query->when($data['value'] ?? null, fn ($query, $month) => $query->whereMonth('issue_date', (int) $month));
                    }),
                SelectFilter::make('year')
                    ->label('Godina')
                    ->options(function () {
                        $currentYear = now()->year;
                        $years = range($currentYear - 5, $currentYear + 1);

                        return array_combine($years, $years);
                    })
                    ->query(function ($query, $data) {
                        if (! empty($data['value'])) {
                            return $query->whereYear('issue_date', $data['value']);
                        }

                        return $query;
                    })
                    ->searchable(),
            ], layout: FiltersLayout::AboveContentCollapsible)
            ->defaultPaginationPageOption(25)
            ->recordActions([
                Action::make('print')
                    ->label('Štampaj')
                    ->icon('heroicon-o-printer')
                    ->color('gray')
                    ->url(fn ($record): string => route('invoices.print', $record))
                    ->openUrlInNewTab(),

                Action::make('enter_payment')
                    ->label('Unesi plaćanje')
                    ->icon('heroicon-o-currency-dollar')
                    ->color('success')
                    ->visible(function ($record) {
                        // Don't show payment entry for storno invoices
                        return ! $record->is_storno;
                    })
                    ->form([
                        DatePicker::make('payment_date')
                            ->label('Datum plaćanja')
                            ->default(now())
                            ->required(),
                        TextInput::make('payment_amount')
                            ->label('Iznos plaćanja')
                            ->numeric()
                            ->step(0.01)
                            ->required()
                            ->helperText(function ($record) {
                                return 'Ukupan iznos fakture: '.number_format($record->amount, 2).' '.$record->currency;
                            }),
                    ])
                    ->fillForm(function ($record) {
                        return [
                            'payment_date' => now(),
                            'payment_amount' => $record->amount,
                        ];
                    })
                    ->action(function (array $data, $record) {
                        // Update invoice status based on payment amount
                        $paymentAmount = (float) $data['payment_amount'];
                        $invoiceAmount = (float) $record->amount;

                        if ($paymentAmount >= $invoiceAmount) {
                            $record->update(['status' => 'charged']);
                            $statusMessage = 'Status fakture promenjen na "Naplaćena"';
                        } else {
                            $record->update(['status' => 'uncharged']);
                            $statusMessage = 'Status fakture promenjen na "Nenaplaćena" (delimično plaćanje)';
                        }

                        Notification::make()
                            ->title('Plaćanje zabeleženo')
                            ->body('Plaćanje od '.number_format($paymentAmount, 2).' '.$record->currency." je uspešno zabeleženo za fakturu {$record->invoice_number}. ".$statusMessage)
                            ->success()
                            ->send();
                    }),

                ActionGroup::make([
                    EditAction::make()
                        ->label('Uredi')
                        ->icon('heroicon-o-pencil')
                        ->visible(function ($record) {
                            // Don't allow editing of storno invoices
                            return ! $record->is_storno;
                        }),

                    Action::make('download')
                        ->label('Preuzmi PDF')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('gray')
                        ->url(fn ($record): string => route('invoices.download', $record))
                        ->openUrlInNewTab(),

                    Action::make('copy')
                        ->label('Kopiraj')
                        ->icon('heroicon-o-document-duplicate')
                        ->color('gray')
                        ->action(function ($record) {
                            // Redirect to invoice creation form with prefilled data
                            return redirect()->to(
                                '/admin/create-invoice-page?'.http_build_query([
                                    'copy_from_invoice' => $record->id,
                                ])
                            );
                        }),

                    Action::make('storno')
                        ->label('Storniraj')
                        ->icon('heroicon-o-x-mark')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading('Storniraj fakturu')
                        ->modalDescription(function ($record) {
                            return "Da li ste sigurni da želite da stornirate fakturu {$record->invoice_number}? Biće kreirana nova storno faktura sa negativnim iznosima u skladu sa srpskim zakonskim propisima. Obe fakture će biti zabeležene u knjizi prihoda.";
                        })
                        ->modalSubmitActionLabel(__('actions.storno'))
                        ->modalIcon('heroicon-o-exclamation-triangle')
                        ->visible(fn (Invoice $record): bool => self::canStornoInvoice($record))
                        ->action(function ($record) {
                            // Create storno (reversal) invoice with negative amounts
                            $stornoInvoice = Invoice::create([
                                'user_id' => $record->user_id,
                                'client_id' => $record->client_id,
                                'invoice_type' => $record->invoice_type,
                                'invoice_document_type' => $record->invoice_document_type,
                                'issue_date' => now(),
                                'due_date' => now()->addDays(30),
                                'trading_place' => $record->trading_place,
                                'currency' => $record->currency,
                                'description' => 'Storno fakture '.$record->invoice_number.' od '.$record->issue_date->format('d.m.Y'),
                                'status' => 'storned',
                                'amount' => -$record->amount, // Negative amount
                                'is_storno' => true,
                                'original_invoice_id' => $record->id,
                                'original_invoice_number' => $record->invoice_number,
                                'original_invoice_date' => $record->issue_date,
                                // invoice_number will be auto-generated by the model's boot method
                            ]);

                            // Create negative invoice items
                            foreach ($record->items as $item) {
                                InvoiceItem::create([
                                    'invoice_id' => $stornoInvoice->id,
                                    'title' => $item->title,
                                    'description' => 'Storno: '.$item->description,
                                    'type' => $item->type,
                                    'unit' => $item->unit,
                                    'quantity' => $item->quantity,
                                    'unit_price' => -$item->unit_price, // Negative unit price
                                    'discount_value' => $item->discount_value,
                                    'discount_type' => $item->discount_type,
                                    'amount' => -$item->amount, // Negative amount
                                    'currency' => $item->currency,
                                ]);
                            }

                            // Update original invoice status to charged (since stornoing implies it was paid)
                            $record->update(['status' => 'charged']);

                            Notification::make()
                                ->title('Storno faktura kreirana')
                                ->body("Kreirana je storno faktura {$stornoInvoice->invoice_number} za originalnu fakturu {$record->invoice_number}. Obe fakture su zabeležene u knjizi prihoda u skladu sa zakonskim propisima.")
                                ->success()
                                ->send();
                        }),

                    Action::make('create_credit_note')
                        ->label('Knjižno odobrenje')
                        ->icon('heroicon-o-document-minus')
                        ->color('warning')
                        ->modalHeading('Kreiraj knjižno odobrenje')
                        ->modalDescription(fn (Invoice $record): string => "Odobrenje će biti vezano za fakturu {$record->invoice_number}.")
                        ->modalSubmitActionLabel('Kreiraj odobrenje')
                        ->form([
                            TextInput::make('amount')
                                ->label('Iznos odobrenja')
                                ->numeric()
                                ->required()
                                ->minValue(0.01)
                                ->maxValue(fn (Invoice $record): float => app(InvoiceDocumentFlowService::class)->availableCreditAmount($record))
                                ->suffix(fn (Invoice $record): string => $record->currency),
                            Textarea::make('reason')
                                ->label('Razlog odobrenja')
                                ->required()
                                ->maxLength(1000),
                        ])
                        ->visible(fn (Invoice $record): bool => self::canCreateCreditNote($record))
                        ->action(function (array $data, Invoice $record) {
                            try {
                                $creditNote = app(InvoiceDocumentFlowService::class)->createCreditNote(
                                    $record,
                                    (float) $data['amount'],
                                    $data['reason'],
                                );

                                Notification::make()
                                    ->title('Knjižno odobrenje je kreirano')
                                    ->body("Dokument {$creditNote->invoice_number} je vezan za fakturu {$record->invoice_number}.")
                                    ->success()
                                    ->send();

                                return redirect()->to(InvoiceResource::getUrl('edit', ['record' => $creditNote]));
                            } catch (ValidationException $exception) {
                                Notification::make()
                                    ->title('Knjižno odobrenje nije kreirano')
                                    ->body(implode(' ', $exception->errors()['amount'] ?? $exception->errors()['reason'] ?? []))
                                    ->danger()
                                    ->send();
                            }
                        }),

                    Action::make('send_to_efaktura')
                        ->label('eFaktura')
                        ->icon('heroicon-o-envelope')
                        ->color('primary')
                        ->requiresConfirmation()
                        ->modalHeading('Slanje fakture putem eFaktura sistema')
                        ->modalDescription('Da li sigurno želiš da pošalješ fakturu putem portala eFaktura?')
                        ->modalContent(function ($record, Component $livewire) {
                            return view('filament.modals.efaktura-confirmation', [
                                'invoice' => $record,
                                'submissionError' => $livewire->getErrorBag()->first('sef_submission'),
                            ]);
                        })
                        ->form([
                            DatePicker::make('due_date')
                                ->label('Odaberi datum dospeća fakture:')
                                ->default(fn ($record) => $record->due_date ?? now()->addDays(30))
                                ->required()
                                ->native(false)
                                ->helperText('Datum kada faktura dospećava na naplatu'),
                        ])
                        ->fillForm(function ($record) {
                            return [
                                'due_date' => $record->due_date ?? now()->addDays(30),
                            ];
                        })
                        ->modalSubmitActionLabel(__('actions.yes'))
                        ->modalCancelActionLabel(__('actions.no'))
                        ->modalIcon('heroicon-o-envelope')
                        ->modalWidth(FilamentHelper::getModalSizeForContext('efaktura_modal'))
                        ->visible(fn (Invoice $record): bool => self::canSendToSef($record))
                        ->action(function (array $data, $record) {
                            try {
                                $dueDate = $data['due_date'] ?? now()->addDays(30);

                                // Update the due date if it was changed
                                if ($dueDate !== $record->due_date) {
                                    $record->update(['due_date' => $dueDate]);
                                }

                                // Initialize SEF service for the authenticated user
                                $sefService = SefService::forAuthenticatedUser();

                                // Check if SEF is configured and available
                                $availabilityStatus = $sefService->getAvailabilityStatus();

                                if (! $availabilityStatus['available']) {
                                    Notification::make()
                                        ->title('SEF nije dostupan')
                                        ->body($availabilityStatus['message'])
                                        ->warning()
                                        ->persistent()
                                        ->send();

                                    Log::warning('SEF not available for invoice sending', [
                                        'invoice_id' => $record->id,
                                        'invoice_number' => $record->invoice_number,
                                        'availability_status' => $availabilityStatus,
                                    ]);

                                    throw ValidationException::withMessages(['sef_submission' => $availabilityStatus['message']]);
                                }

                                // Check if client is verified in eFaktura system or has bypass enabled
                                if (! $record->client->efaktura_verified && ! $record->client->allow_efaktura_bypass) {
                                    Notification::make()
                                        ->title('Klijent nije verifikovan')
                                        ->body('Faktura nije poslata. Otvorite Klijenti i pokrenite proveru ovog klijenta u eFaktura sistemu.')
                                        ->warning()
                                        ->persistent()
                                        ->send();

                                    Log::warning('Client not verified in eFaktura', [
                                        'invoice_id' => $record->id,
                                        'invoice_number' => $record->invoice_number,
                                        'client_id' => $record->client_id,
                                        'client_name' => $record->client->company_name,
                                    ]);

                                    throw ValidationException::withMessages(['sef_submission' => 'Faktura nije poslata. Klijent nije verifikovan. Pokrenite proveru na stranici klijenta.']);
                                }

                                if ($record->client->efaktura_status !== 'active' && ! $record->client->allow_efaktura_bypass) {
                                    Notification::make()
                                        ->title('Klijent nije pronađen u eFaktura')
                                        ->body('Faktura nije poslata. Proverite SEF status i podatke klijenta, pa ponovite proveru klijenta.')
                                        ->danger()
                                        ->persistent()
                                        ->send();

                                    Log::warning('Client not found in eFaktura', [
                                        'invoice_id' => $record->id,
                                        'invoice_number' => $record->invoice_number,
                                        'client_id' => $record->client_id,
                                        'client_name' => $record->client->company_name,
                                        'efaktura_status' => $record->client->efaktura_status,
                                        'verification_error' => $record->client->efaktura_verification_error,
                                    ]);

                                    throw ValidationException::withMessages(['sef_submission' => 'Faktura nije poslata. Klijent nema potvrđen aktivan SEF status. Proverite podatke i ponovite proveru klijenta.']);
                                }

                                $validation = (new InvoiceValidator(
                                    new VatProfileResolver($sefService),
                                    new RecipientResolver($sefService),
                                ))->validate($record);

                                if ($validation->hasErrors()) {
                                    Notification::make()
                                        ->title('Faktura nije spremna za SEF')
                                        ->body(implode(' ', $validation->errors))
                                        ->danger()
                                        ->persistent()
                                        ->send();

                                    throw ValidationException::withMessages(['sef_submission' => implode(' ', $validation->errors)]);
                                }

                                // Generate UBL XML from invoice
                                Log::info('eFaktura send action triggered', [
                                    'invoice_id' => $record->id,
                                    'invoice_number' => $record->invoice_number,
                                    'due_date' => is_string($dueDate) ? $dueDate : $dueDate->format('Y-m-d'),
                                    'sef_configured' => true,
                                ]);

                                $xmlContent = $record->generateUblXml();

                                Log::info('UBL XML generated successfully', [
                                    'invoice_id' => $record->id,
                                    'xml_length' => strlen($xmlContent),
                                ]);

                                $efakturaInvoice = EfakturaInvoice::forSubmission($record);

                                $response = $sefService->sendInvoice(
                                    $xmlContent,
                                    ! empty($record->client->jbkjs) ? 'Yes' : 'No',
                                    $efakturaInvoice->sef_request_id,
                                );

                                if (isset($response['error'])) {
                                    // Update existing record or create new one
                                    EfakturaInvoice::updateOrCreate(
                                        ['invoice_id' => $record->id],
                                        [
                                            'user_id' => $record->user_id,
                                            'status' => 'failed',
                                            'last_error' => $response['error'],
                                            'last_error_at' => now(),
                                            'sef_response' => $response,
                                        ]
                                    );

                                    Notification::make()
                                        ->title('Greška pri slanju fakture')
                                        ->body($response['error'])
                                        ->danger()
                                        ->persistent()
                                        ->send();

                                    Log::error('Failed to send invoice to eFaktura', [
                                        'invoice_id' => $record->id,
                                        'invoice_number' => $record->invoice_number,
                                        'error' => $response,
                                    ]);

                                    throw ValidationException::withMessages(['sef_submission' => $response['error']]);
                                }

                                // Update existing record or create new one
                                $efakturaInvoice = EfakturaInvoice::updateOrCreate(
                                    ['invoice_id' => $record->id],
                                    [
                                        'user_id' => $record->user_id,
                                        'sef_invoice_id' => $response['SalesInvoiceId'] ?? $response['salesInvoiceId'] ?? $response['InvoiceId'] ?? $response['invoiceId'] ?? $response['id'] ?? null,
                                        'sef_invoice_number' => $response['InvoiceNumber'] ?? $response['invoiceNumber'] ?? null,
                                        'sef_request_id' => $response['RequestId'] ?? $response['requestId'] ?? $efakturaInvoice->sef_request_id,
                                        'status' => 'sent',
                                        'sent_at' => now(),
                                        'last_error' => null,
                                        'last_error_at' => null,
                                        'sef_response' => $response,
                                        'status_history' => [
                                            [
                                                'from' => $record->efakturaInvoice?->status ?? 'draft',
                                                'to' => 'sent',
                                                'changed_at' => now()->toISOString(),
                                                'data' => $response,
                                            ],
                                        ],
                                    ]
                                );

                                Notification::make()
                                    ->title('eFaktura uspešno poslata')
                                    ->body("Faktura {$record->invoice_number} je uspešno poslata na SEF. Prihvatanje ili odbijanje od strane primaoca prati se zasebno kroz SEF status.")
                                    ->success()
                                    ->persistent()
                                    ->send();

                                $record->unsetRelation('efakturaInvoice');

                                Log::info('Invoice sent to eFaktura successfully', [
                                    'invoice_id' => $record->id,
                                    'invoice_number' => $record->invoice_number,
                                    'efaktura_invoice_id' => $efakturaInvoice->id,
                                    'sef_response' => $response,
                                ]);
                            } catch (ValidationException $exception) {
                                throw $exception;
                            } catch (\Throwable $e) {
                                Notification::make()
                                    ->title('Greška pri generisanju ili slanju fakture')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->persistent()
                                    ->send();

                                Log::error('Exception during invoice sending', [
                                    'invoice_id' => $record->id,
                                    'invoice_number' => $record->invoice_number,
                                    'exception' => $e->getMessage(),
                                    'trace' => $e->getTraceAsString(),
                                ]);

                                throw ValidationException::withMessages(['sef_submission' => 'Slanje nije potvrđeno. '.$e->getMessage().' Proverite status na SEF-u pre ponovnog pokušaja.']);
                            }
                        }),

                    Action::make('refresh_efaktura_status')
                        ->label('Osvježi eFaktura status')
                        ->icon('heroicon-o-arrow-path')
                        ->color('info')
                        ->visible(function ($record) {
                            // Only show if invoice has been sent to eFaktura
                            return $record->efakturaInvoice !== null;
                        })
                        ->requiresConfirmation()
                        ->modalHeading('Osvježi status fakture na eFaktura sistemu')
                        ->modalDescription('Da li želiš da proveriš trenutni status ove fakture na eFaktura portalu?')
                        ->modalSubmitActionLabel(__('actions.refresh'))
                        ->action(function ($record) {
                            $efakturaInvoice = $record->efakturaInvoice;

                            if (! $efakturaInvoice) {
                                Notification::make()
                                    ->title('Greška')
                                    ->body('Ova faktura nije poslata na eFaktura sistem.')
                                    ->warning()
                                    ->send();

                                return;
                            }

                            try {
                                $response = $efakturaInvoice->refreshStatus();

                                if (isset($response['error'])) {
                                    Notification::make()
                                        ->title('Greška pri osvježavanju statusa')
                                        ->body($response['error'])
                                        ->danger()
                                        ->send();

                                    return;
                                }

                                Notification::make()
                                    ->title('Status osvježen')
                                    ->body('Trenutni status fakture na eFaktura sistemu: '.EfakturaInvoice::statusLabel($efakturaInvoice->status))
                                    ->success()
                                    ->send();

                                Log::info('eFaktura status refreshed', [
                                    'invoice_id' => $record->id,
                                    'efaktura_invoice_id' => $efakturaInvoice->id,
                                    'status' => $efakturaInvoice->status,
                                    'response' => $response,
                                ]);
                            } catch (\Exception $e) {
                                Notification::make()
                                    ->title('Greška pri osvježavanju statusa')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->send();

                                Log::error('Exception during status refresh', [
                                    'invoice_id' => $record->id,
                                    'efaktura_invoice_id' => $efakturaInvoice->id,
                                    'exception' => $e->getMessage(),
                                    'trace' => $e->getTraceAsString(),
                                ]);
                            }
                        }),

                    Action::make('delete')
                        ->label('Obriši')
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Obriši fakturu')
                        ->modalDescription('Da li ste sigurni da želite da obrišete ovu fakturu? Ova akcija se ne može poništiti.')
                        ->modalSubmitActionLabel(__('actions.delete'))
                        ->action(function ($record) {
                            $record->delete();

                            Notification::make()
                                ->title('Faktura obrisana')
                                ->body("Faktura broj {$record->invoice_number} je uspešno obrisana.")
                                ->success()
                                ->send();
                        }),
                ])
                    ->label('Akcije')
                    ->icon('heroicon-o-ellipsis-vertical')
                    ->size('sm')
                    ->color('gray'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('mark_as_paid')
                        ->label('Označi kao plaćeno')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Označi fakture kao plaćene')
                        ->modalDescription('Da li sigurno želite da označite odabrane fakture kao plaćene? Datum fakture će biti korišćen kao datum plaćanja.')
                        ->modalSubmitActionLabel(__('actions.mark_as_paid'))
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records) {
                            $count = 0;
                            foreach ($records as $record) {
                                if (! $record->is_storno && $record->status !== 'charged') {
                                    $record->update(['status' => 'charged']);
                                    $count++;
                                }
                            }

                            Notification::make()
                                ->title('Fakture označene kao plaćene')
                                ->body("Uspešno je označeno {$count} faktura/e kao plaćeno.")
                                ->success()
                                ->send();
                        }),

                    DeleteBulkAction::make()
                        ->label('Obriši')
                        ->requiresConfirmation()
                        ->modalHeading('Obriši fakture')
                        ->modalDescription('Da li ste sigurni da želite da obrišete odabrane fakture? Ova akcija se ne može poništiti.')
                        ->modalSubmitActionLabel(__('actions.delete'))
                        ->deselectRecordsAfterCompletion()
                        ->successNotification(
                            Notification::make()
                                ->title('Fakture obrisane')
                                ->body('Odabrane fakture su uspešno obrisane.')
                                ->success()
                        ),
                ]),
            ]);
    }

    private static function canSendToSef(Invoice $invoice): bool
    {
        return (bool) $invoice->client?->is_domestic
            && ! $invoice->is_storno
            && $invoice->status !== 'in_preparation'
            && ($invoice->efakturaInvoice === null || $invoice->efakturaInvoice->status === 'failed');
    }

    private static function hasSuccessfulSefSubmission(Invoice $invoice): bool
    {
        return in_array($invoice->efakturaInvoice?->status, ['sent', 'delivered', 'accepted'], true);
    }

    private static function canStornoInvoice(Invoice $invoice): bool
    {
        return $invoice->invoice_document_type === 'faktura'
            && ! $invoice->is_storno
            && $invoice->status !== 'in_preparation'
            && ! self::hasSuccessfulSefSubmission($invoice)
            && $invoice->stornoInvoices()->doesntExist();
    }

    private static function canCreateCreditNote(Invoice $invoice): bool
    {
        return $invoice->invoice_document_type === 'faktura'
            && ! $invoice->is_storno
            && self::hasSuccessfulSefSubmission($invoice)
            && app(InvoiceDocumentFlowService::class)->availableCreditAmount($invoice) > 0;
    }
}
