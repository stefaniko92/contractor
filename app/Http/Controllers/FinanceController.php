<?php

namespace App\Http\Controllers;

use App\Helpers\NbsQrCodeHelper;
use App\Models\TaxObligation;
use App\Models\TaxResolution;
use App\PausalIncomeAnalytics;
use App\Services\ExchangeRateService;
use App\Services\FinanceOverview;
use App\Services\WorkspaceAnalytics;
use Illuminate\Http\Request;
use Inertia\Inertia;

class FinanceController extends Controller
{
    public function taxes(Request $request)
    {
        $request->validate(['year' => 'sometimes|integer|between:2000,2100']);
        $year = $request->integer('year', today()->year);
        $user = $request->user();

        return Inertia::render('Finance', ['year' => $year, 'today' => today()->toDateString(),
            'taxes' => TaxObligation::where('user_id', $user->id)->where('year', $year)->orderBy('due_date')->get()
                ->map(fn (TaxObligation $tax) => [...$tax->only(['id', 'type', 'month', 'amount', 'status', 'description', 'payment_recipient_account', 'payment_code', 'payment_model', 'payment_reference']), 'due_date' => $tax->due_date?->toDateString(), 'paid_at' => $tax->paid_at?->toDateString()]),
            'files' => TaxResolution::where('user_id', $user->id)->where('year', $year)->latest()->get(['id', 'type', 'file_name', 'status'])]);
    }

    public function mark(Request $request, int $id)
    {
        $request->validate(['paid' => 'required|boolean', 'date' => 'nullable|date_format:Y-m-d']);
        $tax = TaxObligation::where('user_id', $request->user()->id)->findOrFail($id);
        if ($request->boolean('paid')) {
            $tax->markAsPaid($request->date('date') ?? now());
        } else {
            $tax->update(['status' => 'pending', 'paid_at' => null]);
        }

        return back()->with('notice', __('Status je ažuriran.'));
    }

    public function analytics(Request $request, PausalIncomeAnalytics $analytics, FinanceOverview $finance)
    {
        $request->validate(['date' => 'nullable|date_format:Y-m-d']);
        $date = $request->date('date') ?? today();

        return Inertia::render('Finance', ['today' => today()->toDateString(), 'report' => app(WorkspaceAnalytics::class)->getAnalytics(WorkspaceAnalytics::periodBounds($request->string('period')->toString(), $request->string('dateFrom')->toString(), $request->string('dateTo')->toString())), 'date' => $date->toDateString(), 'projection' => [...$analytics->forDate($request->user()->id, $date), 'period_start' => $date->copy()->subDays(364)->toDateString()], ...$finance->income($request->user())]);
    }

    public function rates(ExchangeRateService $service)
    {
        $rates = $service->fetchCurrentExchangeRates();

        return Inertia::render('Finance', ['rates' => isset($rates['error']) ? [] : $rates]);
    }

    public function qr(int $obligationId)
    {
        $obligation = TaxObligation::where('user_id', auth()->id())
            ->findOrFail($obligationId);

        $user = auth()->user();

        $qrData = [
            'recipient_account' => $obligation->payment_recipient_account,
            'recipient_name' => $obligation->type === 'pio'
                ? 'REPUBLIČKOG FONDA ZA PENZIJSKO I INVALIDSKO OSIGURANJE'
                : 'PORESKA UPRAVA',
            'amount' => $obligation->amount,
            'payment_code' => $obligation->payment_code ?? '253',
            'purpose' => $obligation->description,
            'model' => $obligation->payment_model,
            'reference_number' => $obligation->payment_reference,
            'payer_name' => $user->company_name ?? $user->name,
        ];

        return response()->json(NbsQrCodeHelper::generateQrCodeBase64($qrData, 250));
    }
}
