<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Obligation;
use App\Models\TaxObligation;
use App\Models\User;
use App\PausalIncomeAnalytics;

class FinanceOverview
{
    public function __construct(private PausalIncomeAnalytics $analytics) {}

    public function income(User $user): array
    {
        $today = now();
        $year = $today->year;
        $monthly = array_fill(0, 12, 0);
        $daily = Invoice::query()
            ->where('invoices.user_id', $user->id)
            ->whereIn('invoice_document_type', ['faktura', 'knjizno_odobrenje'])->countsTowardsPausalIncome()
            ->join('clients', 'invoices.client_id', '=', 'clients.id')
            ->where('clients.is_domestic', true)
            ->whereYear('invoices.issue_date', $year)
            ->select('invoices.issue_date')
            ->selectRaw('SUM(invoices.amount) as revenue')
            ->groupBy('invoices.issue_date')
            ->get();

        foreach ($daily as $row) {
            $monthly[$row->issue_date->month - 1] += (int) round($row->revenue * 100);
        }

        $rolling = $this->analytics->forDate($user->id, $today);

        return [
            'monthly' => $monthly,
            'limits' => [
                [__('Godišnji limit'), (string) $year, 600000000, array_sum($monthly)],
                [__('Pokretni limit'), __('Poslednjih 365 dana'), $rolling['limit'] * 100, (int) round($rolling['income'] * 100)],
            ],
        ];
    }

    public function forUser(User $user, bool $invoicesOnly = false): array
    {
        $today = now();
        $year = $today->year;
        $invoices = $user->invoices()->withBalances($user->id)->whereIn('invoice_document_type', $invoicesOnly ? ['faktura'] : ['faktura', 'knjizno_odobrenje']);
        $open = (clone $invoices)->where('invoice_document_type', 'faktura')->whereIn('balance_status', ['issued', 'sent', 'uncharged', 'unpaid']);
        $taxes = TaxObligation::query()->where('user_id', $user->id)
            ->where('year', $year)->where('month', $today->month)->get();

        return [
            ...$this->income($user),
            'recent' => (clone $invoices)->with(['client' => fn ($query) => $query->where('user_id', $user->id)])
                ->latest('issue_date')->latest('id')->limit(4)->get(),
            'open' => $open->totalsByCurrency($user->id)->get()->mapWithKeys(fn (Invoice $row) => [$row->currency => round($row->billed - $row->collected, 2)]),
            'late' => (clone $invoices)->where('invoice_document_type', 'faktura')->whereIn('balance_status', ['issued', 'sent', 'uncharged', 'unpaid'])->whereDate('due_date', '<', $today)->count(),
            'drafts' => (clone $invoices)->where('status', 'in_preparation')->count(),
            'taxes' => $taxes,
            'pending' => Obligation::query()->where('user_id', $user->id)->where('status', 'pending')->count(),
        ];
    }
}
