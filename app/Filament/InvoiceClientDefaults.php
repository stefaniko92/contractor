<?php

namespace App\Filament;

use App\Models\Client;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

final class InvoiceClientDefaults
{
    public static function apply(int|string $id, Get $get, Set $set): void
    {
        $client = Client::where('user_id', Auth::id())->find($id);
        if (! $client) {
            return;
        }

        $set('trading_place', $client->default_place_of_sale ?: (Auth::user()->userCompany?->company_city ?? ''));
        if (filled($get('issue_date'))) {
            $set('due_date', Carbon::parse($get('issue_date'))->addDays((int) ($client->payment_days ?? 30))->toDateString());
        }
        if ($client->currency) {
            $set('currency', $client->currency, shouldCallUpdatedHooks: true);
        }
    }
}
