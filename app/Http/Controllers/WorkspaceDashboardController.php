<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\FinanceOverview;
use App\Services\InvoiceWorkspace;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceDashboardController extends Controller
{
    public function __invoke(Request $request, FinanceOverview $overview, InvoiceWorkspace $workspace): Response
    {
        $user = $request->user();
        $today = today();
        $finance = $overview->forUser($user, invoicesOnly: true);
        $issued = $workspace->invoices($user)->withBalances($user->id)->countsTowardsPausalIncome()
            ->whereYear('issue_date', $today->year)->whereMonth('issue_date', $today->month);
        $open = $workspace->invoices($user)->withBalances($user->id)->whereIn('balance_status', ['issued', 'sent', 'uncharged', 'unpaid']);
        $late = (clone $open)->whereDate('due_date', '<', $today);
        $taxes = $finance['taxes'];
        $unpaid = $taxes->where('status', '!=', 'paid');

        $needsFirstInvoice = $workspace->needsFirstInvoice($user);
        $guide = $request->boolean('guide') || (! $user->onboarding_seen_at && $needsFirstInvoice);

        return Inertia::render('Dashboard', [
            'needsFirstInvoice' => $needsFirstInvoice,
            'guide' => $guide,
            'guideProgress' => $guide ? [
                'company' => (bool) $user->userCompany,
                'account' => $user->userCompany?->bankAccounts()->exists() ?? false,
                'client' => $user->clients()->exists(),
            ] : null,

            'today' => $today->toDateString(),
            'monthly' => $finance['monthly'],
            'limits' => $finance['limits'],
            'billed' => (clone $issued)->totalsByCurrency($user->id)->get()->pluck('billed', 'currency'),
            'issuedCount' => $issued->count(),
            'outstanding' => $finance['open'],
            'openCount' => $open->count(),
            'overdue' => ! $finance['late'] ? [] : $late->totalsByCurrency($user->id)->get()->mapWithKeys(fn (Invoice $row) => [$row->currency => round($row->billed - $row->collected, 2)]),
            'late' => $finance['late'],
            'drafts' => $finance['drafts'],
            'pending' => $finance['pending'],
            'tax' => [
                'count' => $taxes->count(),
                'paid' => $taxes->count() - $unpaid->count(),
                'due' => $unpaid->groupBy(fn ($tax) => $tax->currency ?: 'RSD')->map(fn ($rows) => round($rows->sum('amount'), 2)),
            ],
            'recent' => $finance['recent']->map(fn (Invoice $invoice) => [
                ...$workspace->row($invoice),
                'url' => route('vue.invoice.show', $invoice->id, false),
            ]),
        ]);
    }
}
