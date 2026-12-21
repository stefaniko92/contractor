<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreInvoiceClientRequest;
use App\Http\Requests\StoreVueInvoiceRequest;
use App\Services\CreateInvoice;
use App\Services\FinanceOverview;
use App\Services\PibLookupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class VueInvoiceController extends Controller
{
    private const CLIENT_FIELDS = ['id', 'company_name', 'tax_id', 'currency', 'is_domestic', 'default_place_of_sale', 'address'];

    public function create(Request $request, FinanceOverview $overview): Response
    {
        $user = $request->user();
        $company = $user->userCompany;

        return Inertia::render('InvoiceEditor', [
            'company' => $company?->company_name ?: $user->name,
            'city' => $company?->company_city ?: 'Beograd',
            'clients' => $user->clients()->orderBy('company_name')->get(self::CLIENT_FIELDS),
            'accounts' => $company?->bankAccounts()->orderByDesc('is_primary')->get(['id', 'bank_name', 'account_number', 'iban', 'currency']) ?? [],
            'today' => today()->toDateString(),
            'due' => today()->addDays(30)->toDateString(),
            'limits' => $overview->income($user)['limits'],
            'allowed' => $user->canCreateInvoice(),
        ]);
    }

    public function store(StoreVueInvoiceRequest $request, CreateInvoice $create): HttpResponse
    {
        $user = $request->user();
        if (! $user->canCreateInvoice()) {
            throw ValidationException::withMessages(['limit' => 'Dostigli ste mesečni limit faktura.']);
        }

        $data = $request->validated();
        $client = $user->clients()->findOrFail($data['client_id']);
        $data['invoice_type'] = $client->is_domestic ? 'domestic' : 'foreign';
        $invoice = $create->handle($user, $data, $data['status']);

        return Inertia::location(url('/admin/invoices/'.$invoice->id.'/edit'));
    }

    public function client(StoreInvoiceClientRequest $request): JsonResponse
    {
        abort_unless($request->user()->canCreateInvoice(), 403);

        return response()->json($request->user()->clients()->create($request->validated())->only(self::CLIENT_FIELDS), 201);
    }

    public function lookup(Request $request, PibLookupService $lookup): JsonResponse
    {
        abort_unless($request->user()->canCreateInvoice(), 403);
        $data = $request->validate(['tax_id' => 'required|digits:9']);
        $result = $lookup->fetchByPib($data['tax_id']);
        if (! $result['success']) {
            throw ValidationException::withMessages(['tax_id' => 'Podaci nisu dostupni. Proverite PIB ili unesite podatke ručno.']);
        }

        return response()->json(Arr::only($lookup->transformToClientData($result), ['company_name', 'registration_number', 'address']));
    }
}
