<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Filament\Resources\Invoices\InvoiceResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListInvoices extends ListRecords
{
    protected static string $resource = InvoiceResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Sve'),
            'open' => Tab::make('Nenaplaćene')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['issued', 'sent', 'uncharged', 'unpaid'])),
            'late' => Tab::make('Kasne')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['issued', 'sent', 'uncharged', 'unpaid'])->whereDate('due_date', '<', today())),
            'paid' => Tab::make('Naplaćene')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['charged', 'paid'])),
            'drafts' => Tab::make('Nacrti')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'in_preparation')),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('vue-create')
                ->label('Nova faktura · Vue')
                ->url(route('vue.invoice'))
                ->color('gray'),
            Action::make('custom-create')
                ->label('Nova faktura')
                ->url(fn (): string => '/admin/create-invoice-page')
                ->icon('heroicon-o-plus')
                ->color('primary'),
        ];
    }
}
