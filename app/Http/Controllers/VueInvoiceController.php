<?php

namespace App\Http\Controllers;

use App\Http\Requests\RecordInvoicePaymentRequest;
use App\Http\Requests\StoreInvoiceClientRequest;
use App\Http\Requests\StoreVueInvoiceRequest;
use App\Models\Invoice;
use App\Services\CreateInvoice;
use App\Services\FinanceOverview;
use App\Services\InvoiceWorkspace;
use App\Services\PibLookupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class VueInvoiceController extends Controller
{
    private const TYPES = ['invoices' => 'faktura', 'profakturas' => 'profaktura', 'avansna-fakturas' => 'avansna_faktura', 'credits' => 'knjizno_odobrenje'];

    private const CLIENT_FIELDS = ['id', 'company_name', 'tax_id', 'currency', 'is_domestic', 'default_place_of_sale', 'address'];

    public function __construct(private InvoiceWorkspace $workspace) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $q = trim(mb_substr((string) $request->string('q'), 0, 150));
        $status = (string) $request->string('status');
        $currency = (string) $request->string('currency');
        $month = $request->string('month')->toString();
        $kind = $request->route('kind') ?? 'invoices';
        $query = $user->invoices()->withBalances($user->id)->when(isset(self::TYPES[$kind]), fn ($q) => $q->where('invoice_document_type', self::TYPES[$kind]))->with(['client' => fn ($q) => $q->where('user_id', $user->id)->select('id', 'company_name')]);
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $query->whereYear('issue_date', substr($month, 0, 4))->whereMonth('issue_date', substr($month, 5));
        }
        if ($q !== '') {
            $query->where(fn ($filter) => $filter->where('invoice_number', 'like', "%$q%")
                ->orWhereHas('client', fn ($clients) => $clients->where('user_id', $user->id)->where(fn ($c) => $c->where('company_name', 'like', "%$q%")->orWhere('tax_id', 'like', "%$q%"))));
        }
        if ($currency) {
            $query->where('currency', $currency);
        }
        // All tabs share the same search, period and currency.
        $groups = [
            'open' => ['issued', 'sent', 'unpaid', 'uncharged'],
            'paid' => ['charged', 'paid'],
            'draft' => ['in_preparation'],
        ];
        $today = today()->toDateString();
        $breakdown = (clone $query)->without('client')->select('balance_status as status')
            ->selectRaw('COUNT(*) as records, SUM(CASE WHEN due_date < ? THEN 1 ELSE 0 END) as overdue', [$today])
            ->groupBy('balance_status')->get();
        $counts = ['all' => $breakdown->sum('records')];
        foreach ($groups as $name => $statuses) {
            $counts[$name] = $breakdown->whereIn('status', $statuses)->sum('records');
        }
        $counts['late'] = $breakdown->whereIn('status', $groups['open'])->sum('overdue');
        if ($status === 'late') {
            $query->whereIn('balance_status', $groups['open'])->where('due_date', '<', $today);
        } elseif (isset($groups[$status])) {
            $query->whereIn('balance_status', $groups[$status]);
        } else {
            $status = '';
        }
        $sort = $request->string('sort')->toString();
        [$column, $direction] = match ($sort) {
            'oldest' => ['issue_date', 'asc'],
            'due' => ['due_date', 'asc'],
            'highest' => ['amount', 'desc'],
            default => ['issue_date', 'desc'],
        };
        $totals = (clone $query)->without('client')->totalsByCurrency($user->id)
            ->orderBy('invoices.currency')->get()->map->only(['currency', 'billed', 'collected']);
        $rows = $query->orderBy($column, $direction)->orderBy('id', $direction)->paginate(20)->withQueryString();

        return Inertia::render('InvoiceList', [
            'kind' => $kind,
            'counts' => $counts,
            'filters' => compact('q', 'status', 'currency', 'month', 'sort'),
            'totals' => $totals,
            'rows' => $rows->through(fn ($invoice) => $this->workspace->row($invoice)),
        ]);
    }

    public function create(Request $request, FinanceOverview $overview, ?int $id = null): Response
    {
        $user = $request->user();
        $company = $user->userCompany;
        $common = ['today' => today()->toDateString()];
        $initial = [];
        $invoice = null;
        $copy = null;
        if ($id) {
            $invoice = $user->invoices()->findOrFail($id);
            if (! $this->workspace->canEdit($invoice)) {
                return Inertia::render('InvoiceDetails', [...$common, 'record' => $this->workspace->details($invoice)]);
            }
            $initial = $this->workspace->fields($invoice, false);
        } elseif ($request->filled('copy_from_invoice') || $request->filled('copy_from_profaktura')) {
            $proforma = $request->filled('copy_from_profaktura');
            $copy = $user->invoices()->where('invoice_document_type', $proforma ? 'profaktura' : 'faktura')
                ->where('is_storno', false)->findOrFail($request->integer($proforma ? 'copy_from_profaktura' : 'copy_from_invoice'));
            $initial = $this->workspace->fields($copy, true);
            if ($proforma) {
                $initial['description'] = 'Faktura na osnovu profakture '.$copy->invoice_number.' od '.$copy->issue_date?->format('d.m.Y');
            }
        } elseif ($request->filled('client')) {
            $client = $user->clients()->findOrFail($request->integer('client'));
            $initial = ['client_id' => $client->id, 'invoice_type' => $client->is_domestic ? 'domestic' : 'foreign', 'currency' => $client->currency, 'trading_place' => $client->default_place_of_sale ?: ($company?->company_city ?: 'Beograd')];
        }

        return Inertia::render('InvoiceEditor', [
            ...$common,
            'documentType' => $invoice?->invoice_document_type ?? (self::TYPES[$request->string('kind')->toString()] ?? 'faktura'), 'draftId' => $id,
            'revision' => $invoice ? $this->workspace->revision($invoice) : null,
            'copyNumber' => $copy?->invoice_number,
            'initial' => $initial,
            'city' => $company?->company_city ?: 'Beograd',
            'clients' => $user->clients()->orderBy('company_name')->get(self::CLIENT_FIELDS),
            'accounts' => $company?->bankAccounts()->orderByDesc('is_primary')->get(['id', 'bank_name', 'account_number', 'iban', 'currency']) ?? [],
            'today' => today()->toDateString(),
            'due' => today()->addDays(30)->toDateString(),
            'limits' => $overview->income($user)['limits'],
            'hasCompany' => (bool) $company, 'allowed' => $id !== null || in_array($request->query('kind'), ['profakturas', 'avansna-fakturas'], true) || $user->canCreateInvoice(),
        ]);
    }

    public function store(StoreVueInvoiceRequest $request, CreateInvoice $create, ?int $id = null): HttpResponse
    {
        $invoice = DB::transaction(function () use ($request, $create, $id) {
            $user = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
            $data = $request->validated();
            $draft = $id ? $this->lockedDraft($request, $id) : null;
            if ($draft) {
                abort_unless($draft->invoice_document_type === ($data['invoice_document_type'] ?? 'faktura'), 403);
            }
            if (! $draft && ($data['invoice_document_type'] ?? 'faktura') === 'faktura' && ! $user->canCreateInvoice()) {
                throw ValidationException::withMessages(['limit' => 'Dostigli ste mesečni limit faktura.']);
            }
            $client = $user->clients()->findOrFail($data['client_id']);
            $data['invoice_type'] = $client->is_domestic ? 'domestic' : 'foreign';

            return $create->handle($user, $data, $data['status'], $draft);
        });

        return Inertia::location(route('vue.invoice.show', $invoice->id));
    }

    private function lockedDraft(Request $request, int $id): Invoice
    {
        $draft = $request->user()->invoices()->lockForUpdate()->findOrFail($id);
        if (! $this->workspace->canEdit($draft) || $this->workspace->revision($draft) !== $request->input('revision')) {
            throw ValidationException::withMessages(['revision' => 'Faktura je već izmenjena. Osveži stranicu pre nastavka.']);
        }

        return $draft;
    }

    public function destroy(Request $request, int $id): HttpResponse
    {
        DB::transaction(fn () => $this->lockedDraft($request, $id)->delete());

        return Inertia::location(route('vue.invoices'));
    }

    public function payment(RecordInvoicePaymentRequest $request, int $id, ?int $payment = null): HttpResponse
    {
        DB::transaction(function () use ($request, $id, $payment) {
            $user = $request->user();
            $invoice = $user->invoices()->lockForUpdate()->findOrFail($id);
            $payments = $invoice->incomes()->where('user_id', $user->id);
            $previous = $payment ? (clone $payments)->lockForUpdate()->findOrFail($payment) : null;
            $paid = (int) round($payments->sum('amount') * 100);
            $net = $invoice->netCents();
            $amount = $request->isMethod('delete') ? 0 : (int) round($request->float('amount') * 100);
            $next = $paid - (int) round(($previous?->amount ?? 0) * 100) + $amount;
            $allowed = $previous ? $this->workspace->canCorrect($invoice) : $this->workspace->canPay($invoice);
            if (! $allowed || $paid !== $request->integer('paid') || ($amount > 0 && $next > $net)) {
                throw ValidationException::withMessages(['amount' => 'Proveri preostali iznos i osveži podatke o uplatama.']);
            }
            // A correction replaces the old entry and retains it for audit.
            $previous?->delete();
            if ($amount > 0) {
                $invoice->incomes()->create([
                    'user_id' => $user->id, 'amount' => $amount / 100, 'date' => $request->input('date'),
                    'description' => $previous?->description ?? 'Uplata po fakturi '.$invoice->invoice_number,
                ]);
            }
            $invoice->updateQuietly(['status' => $next > 0 && $next >= $net ? 'charged' : ($next > 0 ? 'uncharged' : 'issued')]);
        });

        return Inertia::location(route('vue.invoice.show', $id));
    }

    private function authorizeClientEntry(Request $request): void
    {
        if (! $request->user()->canCreateInvoice()) {
            $draft = $request->user()->invoices()->find($request->integer('draft_id'));
            abort_unless($draft && $this->workspace->canEdit($draft), 403);
        }
    }

    public function client(StoreInvoiceClientRequest $request): JsonResponse
    {
        $this->authorizeClientEntry($request);

        return response()->json($request->user()->clients()->create($request->validated())->only(self::CLIENT_FIELDS), 201);
    }

    public function lookup(Request $request, PibLookupService $lookup): JsonResponse
    {
        $data = $request->validate(['tax_id' => 'required|digits:9']);
        $result = $lookup->fetchByPib($data['tax_id']);
        if (! $result['success']) {
            throw ValidationException::withMessages(['tax_id' => 'Podaci nisu dostupni. Proverite PIB ili unesite podatke ručno.']);
        }

        return response()->json([
            ...Arr::only($lookup->transformToClientData($result), ['company_name', 'registration_number', 'address', 'default_place_of_sale']),
            'company_status' => $result['data']['status'] ?? null,
        ]);
    }
}
