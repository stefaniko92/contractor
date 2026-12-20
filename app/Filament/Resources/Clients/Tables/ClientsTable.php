<?php

namespace App\Filament\Resources\Clients\Tables;

use App\Filament\Pages\CreateInvoicePage;
use App\Models\Client;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class ClientsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->where('user_id', Auth::id())
                ->withMax(['invoices as last_invoice_date' => fn (Builder $query) => $query
                    ->where('user_id', Auth::id())
                    ->where('invoice_document_type', 'faktura')
                    ->countsTowardsPausalIncome()], 'issue_date'))
            ->columns([
                TextColumn::make('company_name')
                    ->label('Klijent')
                    ->wrap()
                    ->weight('medium')
                    ->description(fn (Client $record): ?string => $record->is_domestic
                        ? ($record->tax_id ? 'PIB '.$record->tax_id : null)
                        : ($record->vat_number ?: $record->country))
                    ->searchable(['company_name', 'tax_id', 'vat_number', 'registration_number', 'phone'])
                    ->sortable(),
                TextColumn::make('tax_id')
                    ->label('PIB')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('address')
                    ->label('Adresa')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->searchable()
                    ->limit(50)
                    ->tooltip(function (TextColumn $column): ?string {
                        $state = $column->getState();
                        if (strlen($state) <= 50) {
                            return null;
                        }

                        return $state;
                    }),
                TextColumn::make('city')
                    ->label('Grad')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('country')
                    ->label('Zemlja')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('client_type')
                    ->label('Tip klijenta')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pravno_lice' => 'success',
                        'fizicko_lice' => 'info',
                        'javno_preduzece' => 'warning',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pravno_lice' => 'Pravno lice',
                        'fizicko_lice' => 'Fizičko lice',
                        'javno_preduzece' => 'Javno preduzeće',
                        default => $state,
                    })
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('is_domestic')
                    ->label('Lokacija')
                    ->badge()
                    ->color(fn ($state): string => $state ? 'success' : 'info')
                    ->formatStateUsing(fn ($state): string => $state ? 'Domaći' : 'Strani')
                    ->toggleable(),
                TextColumn::make('currency')
                    ->label('Valuta')
                    ->badge()
                    ->color('gray')
                    ->toggleable()
                    ->placeholder('—'),
                TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->copyable()
                    ->toggleable(),
                TextColumn::make('last_invoice_date')
                    ->label('Poslednja faktura')
                    ->date('d.m.Y.')
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('phone')
                    ->label('Telefon')
                    ->searchable()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('registration_number')
                    ->label('Matični broj')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('vat_number')
                    ->label('VAT/EIB')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->placeholder('—'),
                TextColumn::make('default_place_of_sale')
                    ->label('Mesto prometa')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('notes')
                    ->label('Napomene')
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
                    ->label('Kreiran')
                    ->dateTime('d.m.Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label('Ažuriran')
                    ->dateTime('d.m.Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('is_domestic')
                    ->label('Lokacija')
                    ->placeholder('Svi klijenti')
                    ->trueLabel('Domaći')
                    ->falseLabel('Strani'),
            ])
            ->recordActions([
                Action::make('newInvoice')
                    ->label('Nova faktura')
                    ->icon('heroicon-o-document-plus')
                    ->url(fn ($record) => CreateInvoicePage::getUrl(['client' => $record->id])),
                EditAction::make()
                    ->label('Uredi'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('Obriši odabrane'),
                ]),
            ])
            ->emptyStateHeading('Nema klijenata')
            ->emptyStateDescription('Dodajte prvog klijenta da biste počeli sa kreiranjem faktura.')
            ->defaultSort('created_at', 'desc');
    }
}
