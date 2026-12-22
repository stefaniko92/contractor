<?php

namespace App\Services;

use App\Models\Invoice;
use App\PausalIncomeAnalytics;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class WorkspaceAnalytics
{
    public static function periodBounds(string $period, string $dateFrom = '', string $dateTo = ''): array
    {
        $end = now()->endOfDay();

        if ($period === 'custom') {
            validator(['dateFrom' => $dateFrom, 'dateTo' => $dateTo], [
                'dateFrom' => ['required', 'date_format:Y-m-d'],
                'dateTo' => ['required', 'date_format:Y-m-d', 'after_or_equal:dateFrom'],
            ])->validate();

            return [
                'label' => __('Prilagođeni period'),
                'start' => Carbon::parse($dateFrom)->startOfDay(),
                'end' => Carbon::parse($dateTo)->endOfDay(),
            ];
        }

        return match ($period) {
            '30_days' => ['label' => __('Poslednjih 30 dana'), 'start' => $end->copy()->subDays(29)->startOfDay(), 'end' => $end],
            '90_days' => ['label' => __('Poslednjih 90 dana'), 'start' => $end->copy()->subDays(89)->startOfDay(), 'end' => $end],
            '365_days' => ['label' => __('Poslednjih 365 dana'), 'start' => $end->copy()->subDays(364)->startOfDay(), 'end' => $end],
            default => ['label' => __('Tekuća godina'), 'start' => $end->copy()->startOfYear(), 'end' => $end],
        };
    }

    /**
     * @return array{
     *     period: array{label: string, start: Carbon, end: Carbon},
     *     invoiced: string,
     *     paid: string,
     *     outstanding: string,
     *     invoice_count: int,
     *     overdue_count: int,
     *     overdue: string,
     *     currencies: Collection<int, array{currency: string, amount: float, invoices: int}>,
     *     clients: Collection<int, array{name: string, invoices: int, amount: string}>,
     *     pausal_6m: array{income: float, remaining: float, percentage: float},
     *     pausal_8m: array{income: float, remaining: float, percentage: float}
     * }
     */
    public function getAnalytics(array $period): array
    {

        $invoices = Invoice::query()
            ->with('client:id,company_name')
            ->withBalances(auth()->id())
            ->where('user_id', auth()->id())
            ->whereIn('invoice_document_type', ['faktura', 'knjizno_odobrenje'])->countsTowardsPausalIncome()
            ->whereBetween('issue_date', [$period['start'], $period['end']])
            ->orderBy('issue_date')
            ->get();

        $paidInvoices = $invoices->where('paid_amount', '>', 0);
        $remaining = fn (Invoice $invoice) => $invoice->net_amount - $invoice->paid_amount;
        $outstandingInvoices = $invoices->where('invoice_document_type', 'faktura')->whereIn('balance_status', ['issued', 'sent', 'uncharged', 'unpaid']);
        $overdueInvoices = $outstandingInvoices->filter(fn (Invoice $invoice): bool => $invoice->due_date?->lt(today()) ?? false);
        $currencyTotals = $this->currencyTotals($invoices);

        $clients = $invoices
            ->groupBy('client_id')
            ->map(function (Collection $clientInvoices): array {
                return [
                    'name' => $clientInvoices->first()->client?->company_name ?? __('Obrisan klijent'),
                    'invoices' => $clientInvoices->count(),
                    'amount' => $this->formatCurrencyTotals($this->currencyTotals($clientInvoices)),
                    'sort_amount' => (float) $clientInvoices->where('currency', 'RSD')->sum('amount'),
                ];
            })
            ->sortByDesc('sort_amount')
            ->take(5)
            ->values()
            ->map(fn (array $client): array => collect($client)->except('sort_amount')->all());

        $currentYearDomesticIncome = Invoice::query()
            ->where('invoices.user_id', auth()->id())
            ->whereIn('invoice_document_type', ['faktura', 'knjizno_odobrenje'])->countsTowardsPausalIncome()
            ->join('clients', 'invoices.client_id', '=', 'clients.id')
            ->where('clients.is_domestic', true)
            ->whereBetween('invoices.issue_date', [now()->startOfYear(), now()->endOfDay()])
            ->sum('invoices.amount');
        $pausal8m = app(PausalIncomeAnalytics::class)->forDate(auth()->id(), now());

        return [
            'period' => $period, 'from' => $period['start']->toDateString(), 'to' => $period['end']->toDateString(),
            'invoiced' => $this->formatCurrencyTotals($currencyTotals),
            'paid' => $this->formatCurrencyTotals($this->currencyTotals($paidInvoices, fn (Invoice $invoice) => $invoice->paid_amount)),
            'outstanding' => $this->formatCurrencyTotals($this->currencyTotals($outstandingInvoices, $remaining)),
            'invoice_count' => $invoices->count(),
            'overdue_count' => $overdueInvoices->count(),
            'overdue' => $this->formatCurrencyTotals($this->currencyTotals($overdueInvoices, $remaining)),
            'currencies' => $currencyTotals->sortByDesc('amount')->values(),
            'clients' => $clients,
            'pausal_6m' => [
                'income' => (float) $currentYearDomesticIncome,
                'remaining' => 6_000_000 - (float) $currentYearDomesticIncome,
                'percentage' => ((float) $currentYearDomesticIncome / 6_000_000) * 100,
            ],
            'pausal_8m' => [
                'income' => $pausal8m['income'],
                'remaining' => $pausal8m['remaining'],
                'percentage' => $pausal8m['percentage_used'],
            ],
        ];
    }

    /**
     * @param  Collection<int, Invoice>  $invoices
     * @return Collection<int, array{currency: string, amount: float, invoices: int}>
     */
    private function currencyTotals(Collection $invoices, ?callable $amount = null): Collection
    {
        return $invoices
            ->groupBy('currency')
            ->map(fn (Collection $currencyInvoices, string $currency): array => [
                'currency' => $currency,
                'amount' => (float) $currencyInvoices->sum($amount ?? 'amount'),
                'invoices' => $currencyInvoices->count(),
            ])
            ->values();
    }

    /**
     * @param  Collection<int, array{currency: string, amount: float, invoices: int}>  $totals
     */
    private function formatCurrencyTotals(Collection $totals): string
    {
        if ($totals->isEmpty()) {
            return __('Nema podataka');
        }

        [$decimal,$thousands] = match (app()->getLocale()) {
            'en' => ['.', ','],
            'ru' => [',', "\u{00A0}"],
            default => [',', '.'],
        };

        return $totals
            ->sortByDesc('amount')
            ->map(fn (array $total): string => number_format($total['amount'], round($total['amount'], 2) == round($total['amount']) ? 0 : 2, $decimal, $thousands).' '.$total['currency'])
            ->implode(' · ');
    }
}
