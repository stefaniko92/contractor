<?php

namespace App\Http\Controllers;

use App\Http\Requests\RecordInvoicePaymentRequest;
use App\Http\Requests\StoreInvoiceClientRequest;
use App\Http\Requests\StoreVueInvoiceRequest;
use App\Models\EfakturaInvoice;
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

    private const CLIENT_FIELDS = ['id', 'company_name', 'tax_id', 'currency', 'is_domestic', 'default_place_of_sale', 'payment_days', 'address'];

    public function __construct(private InvoiceWorkspace $workspace) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $q = trim(mb_substr((string) $request->string('q'), 0, 150));
        $status = (string) $request->string('status');
        $currency = implode(',', array_unique(array_filter(explode(',', substr((string) $request->string('currency'), 0, 80)), fn ($code) => preg_match('/^[A-Z]{3}$/', $code))));
        $states = implode(',', array_intersect(['issued', 'sent', 'uncharged', 'charged', 'storned', 'in_preparation', 'credited'], explode(',', (string) $request->string('states'))));
        $month = $request->string('month')->toString();
        $year = $request->string('year')->toString();
        $years = $user->invoices()->whereNotNull('issue_date')->selectRaw('MIN(issue_date) as first_date, MAX(issue_date) as last_date')->first();
        $yearOptions = $years->last_date ? range((int) substr($years->last_date, 0, 4), (int) substr($years->first_date, 0, 4)) : [];
        $kind = $request->route('kind') ?? 'invoices';
        $query = $user->invoices()->withBalances($user->id)->when(isset(self::TYPES[$kind]), fn ($q) => $q->where('invoice_document_type', self::TYPES[$kind]))->with(['client' => fn ($q) => $q->where('user_id', $user->id)->select('id', 'company_name')]);
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $query->whereYear('issue_date', substr($month, 0, 4))->whereMonth('issue_date', substr($month, 5));
            $year = '';
        } elseif (preg_match('/^[0-9]{4}$/', $year)) {
            $query->whereYear('issue_date', $year);
        }
        if ($q !== '') {
            $query->where(fn ($filter) => $filter->where('invoice_number', 'like', "%$q%")
                ->orWhereHas('client', fn ($clients) => $clients->where('user_id', $user->id)->where(fn ($c) => $c->where('company_name', 'like', "%$q%")->orWhere('tax_id', 'like', "%$q%"))));
        }
        if ($currency) {
            $query->whereIn('currency', explode(',', $currency));
        }
        if ($states) {
            $chosen = explode(',', $states);
            if (in_array('charged', $chosen, true)) {
                $chosen[] = 'paid';
            }
            if (in_array('uncharged', $chosen, true)) {
                $chosen[] = 'unpaid';
            }
            $query->whereIn('balance_status', $chosen);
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
        $rows = $query->with(['efakturaInvoice' => fn ($q) => $q->where('user_id', $user->id)->select('invoice_id', 'status')])->orderBy($column, $direction)->orderBy('id', $direction)->paginate(20)->withQueryString();

        if ($rows->currentPage() > $rows->lastPage()) {
            $rows = $query->paginate(20, ['*'], 'page', $rows->lastPage())->withQueryString();
        }
        $drafts = $user->invoices()->whereKey($rows->getCollection()->where('status', 'in_preparation')->modelKeys())
            ->with('items')->doesntHave('incomes')->doesntHave('advanceApplications')->doesntHave('efakturaInvoice')
            ->whereNull('source_profaktura_id')->where('is_storno', false)->get()->keyBy('id');

        return Inertia::render('InvoiceList', [
            'kind' => $kind,
            'counts' => $counts,
            'years' => $yearOptions, 'today' => $today,
            'filters' => compact('q', 'status', 'currency', 'month', 'sort', 'year', 'states'),
            'totals' => $totals,
            'rows' => $rows->through(function (Invoice $invoice) use ($drafts) {
                $remaining = (int) round($invoice->net_amount * 100) - (int) round($invoice->paid_amount * 100);
                $payable = in_array($invoice->invoice_document_type, ['faktura', 'avansna_faktura'], true)
                    && in_array($invoice->balance_status, ['issued', 'sent', 'uncharged', 'unpaid'], true)
                    && $remaining > 0 && $remaining <= 9999999999;

                return [...$this->workspace->row($invoice),
                    'sef' => $invoice->efakturaInvoice ? EfakturaInvoice::statusLabel($invoice->efakturaInvoice->status) : null,
                    'remaining' => $payable ? $remaining : null,
                    'proforma' => $invoice->invoice_document_type === 'profaktura' && in_array($invoice->balance_status, ['issued', 'sent', 'uncharged', 'unpaid'], true) && $invoice->amount > 0 ? (int) round($invoice->amount * 100) : null,
                    'revision' => isset($drafts[$invoice->id]) ? $this->workspace->revision($drafts[$invoice->id]) : null,
                ];
            }),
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
        } elseif ($request->filled('duplicate')) {
            $copy = $user->invoices()->whereIn('invoice_document_type', ['faktura', 'profaktura', 'avansna_faktura'])
                ->where('is_storno', false)->findOrFail($request->integer('duplicate'));
            $initial = $this->workspace->fields($copy, true);
            $initial['description'] = $copy->description;
            $duplicateType = $copy->invoice_document_type;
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
            $initial = ['due_date' => today()->addDays((int) ($client->payment_days ?? 30))->toDateString(), 'client_id' => $client->id, 'invoice_type' => $client->is_domestic ? 'domestic' : 'foreign', 'currency' => $client->currency, 'trading_place' => $client->default_place_of_sale ?: ($company?->company_city ?: '')];
        }

        return Inertia::render('InvoiceEditor', [
            ...$common,
            'documentType' => $invoice?->invoice_document_type ?? $duplicateType ?? (self::TYPES[$request->string('kind')->toString()] ?? 'faktura'), 'draftId' => $id,
            'revision' => $invoice ? $this->workspace->revision($invoice) : null,
            'copyNumber' => $copy?->invoice_number,
            'initial' => $initial,
            'city' => $company?->company_city ?: '',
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
                throw ValidationException::withMessages(['limit' => __('Dostigli ste mesečni limit faktura.')]);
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
            throw ValidationException::withMessages(['revision' => __('Faktura je već izmenjena. Osveži stranicu pre nastavka.')]);
        }

        return $draft;
    }

    public function destroy(Request $request, int $id): HttpResponse
    {
        DB::transaction(fn () => $this->lockedDraft($request, $id)->delete());

        return Inertia::location(route('vue.invoices'));
    }

    public function bulk(Request $request)
    {
        $data = $request->validate([
            'action' => 'required|in:pay,delete,proforma',
            'date' => 'required_if:action,pay|nullable|date_format:Y-m-d|before_or_equal:today',
            'rows' => 'required|array|min:1|max:20',
            'rows.*.id' => 'required|integer|distinct|min:1',
            'rows.*.revision' => 'required_if:action,delete|nullable|string|size:64',
            'rows.*.remaining' => 'required_if:action,pay|nullable|integer|min:1|max:9999999999',
            'rows.*.proforma' => 'required_if:action,proforma|nullable|integer|min:1',
            'rows.*.currency' => 'required|string|size:3',
        ]);
        $user = $request->user();
        $delete = $data['action'] === 'delete';
        DB::transaction(function () use ($user, $data, $delete) {
            foreach (collect($data['rows'])->sortBy('id') as $row) {
                $invoice = $user->invoices()->lockForUpdate()->findOrFail($row['id']);
                if ($delete && $this->workspace->canEdit($invoice) && $this->workspace->revision($invoice) === $row['revision']) {
                    $invoice->delete();

                    continue;
                }
                if ($data['action'] === 'proforma' && $invoice->invoice_document_type === 'profaktura'
                    && in_array($invoice->status, ['issued', 'sent', 'uncharged', 'unpaid'], true)
                    && ! $invoice->is_storno && ! $invoice->stornoInvoices()->exists()
                    && $invoice->currency === $row['currency'] && (int) round($invoice->amount * 100) === (int) $row['proforma']) {
                    $invoice->updateQuietly(['status' => 'charged']);

                    continue;
                }
                if ($data['action'] === 'pay' && $this->workspace->canPay($invoice) && $invoice->currency === $row['currency']) {
                    $paid = (int) round($invoice->incomes()->where('user_id', $user->id)->sum('amount') * 100);
                    $remaining = $invoice->netCents() - $paid;
                    if ($remaining === (int) $row['remaining']) {
                        $this->recordReceipt($invoice, $remaining, $data['date']);
                        $invoice->updateQuietly(['status' => 'charged']);

                        continue;
                    }
                }
                throw ValidationException::withMessages(['rows' => __('Dokument je promenjen ili akcija nije dostupna. Ništa nije izmenjeno. Osveži listu.')]);
            }
        });

        $message = match ($data['action']) {
            'delete' => __('Obrisano nacrta'),
            'proforma' => __('Profakture označene kao plaćene bez knjiženja prihoda'),
            'pay' => __('Evidentirano uplata'),
        };

        return back()->with('notice', $message.' · '.count($data['rows']));
    }

    private function recordReceipt(Invoice $invoice, int $amount, string $date, ?string $description = null): void
    {
        $invoice->incomes()->create([
            'user_id' => $invoice->user_id, 'amount' => $amount / 100, 'date' => $date,
            'description' => $description ?? 'Uplata po fakturi '.$invoice->invoice_number,
        ]);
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
                throw ValidationException::withMessages(['amount' => __('Proveri preostali iznos i osveži podatke o uplatama.')]);
            }
            // A correction replaces the old entry and retains it for audit.
            $previous?->delete();
            if ($amount > 0) {
                $this->recordReceipt($invoice, $amount, $request->input('date'), $previous?->description);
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
            throw ValidationException::withMessages(['tax_id' => __('Podaci nisu dostupni. Proverite PIB ili unesite podatke ručno.')]);
        }

        return response()->json([
            ...Arr::only($lookup->transformToClientData($result), ['company_name', 'registration_number', 'address', 'default_place_of_sale']),
            'company_status' => $result['data']['status'] ?? null,
        ]);
    }
}
