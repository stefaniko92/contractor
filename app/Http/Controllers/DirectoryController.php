<?php

namespace App\Http\Controllers;

use App\Http\Requests\DirectoryRequest;
use App\Models\Bank;
use App\Models\BankAccount;
use App\Models\CompanyOwner;
use App\Models\KpoEntry;
use App\Models\User;
use App\Services\Sef\RecipientResolver;
use App\Services\SefService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class DirectoryController extends Controller
{
    const AREAS = ['clients', 'incomes', 'obligations', 'company-info', 'owner-info', 'bank-accounts', 'sef-efaktura-settings', 'kpo-entries'];

    private function query(User $user, string $area)
    {
        return match ($area) {
            'clients' => $user->clients()->withExists('invoices')->withMax(['invoices as last_invoice' => fn ($q) => $q->where('invoice_document_type', 'faktura')->countsTowardsPausalIncome()], 'issue_date'),
            'incomes' => $user->incomes()->with(['invoice' => fn ($q) => $q->where('user_id', $user->id)->select(['id', 'invoice_number', 'client_id', 'currency']), 'invoice.client' => fn ($q) => $q->where('user_id', $user->id)->select(['id', 'company_name'])]),
            'obligations' => $user->obligations(),
            'company-info' => $user->userCompany(),
            'owner-info' => CompanyOwner::where('user_company_id', $user->userCompany?->id ?? -1),
            'bank-accounts' => BankAccount::where('user_company_id', $user->userCompany?->id ?? -1),
            'sef-efaktura-settings' => $user->sefEfakturaSettings(),
            'kpo-entries' => KpoEntry::where('user_id', $user->id)->with(['kpoUpload' => fn ($q) => $q->where('user_id', $user->id)->select(['id', 'file_name']), 'invoice' => fn ($q) => $q->where('user_id', $user->id)->select(['id', 'invoice_number'])]),
        };
    }

    public function index(Request $request, string $area, ?string $id = null)
    {
        $fields = DirectoryRequest::fields($area);
        $items = $this->query($request->user(), $area)->latest('id')->get();
        if ($id && $id !== 'create') {
            abort_unless($items->find($id), 404);
        }

        return Inertia::render('Directory', [
            'area' => $area,
            'banks' => $area === 'bank-accounts' ? Bank::where('hide', false)->orderBy('name')->get(['id', 'name', 'swift']) : [],
            'fields' => $fields, 'selected' => $id,
            'needsCompany' => in_array($area, ['owner-info', 'bank-accounts']) && ! $request->user()->userCompany,
            'webhook' => $area === 'sef-efaktura-settings' ? $items->first()?->generateWebhookUrl() : null,
            'rows' => $items->map(function ($item) use ($fields, $area) {
                $data = $item->only(['id', ...array_diff(array_keys($fields), ['api_key', 'logo'])]);
                foreach ($data as $key => $value) {
                    if ($value instanceof \DateTimeInterface) {
                        $data[$key] = $value->format('Y-m-d');
                    }
                }
                if ($area === 'incomes') {
                    $data += ['invoice_id' => $item->invoice?->id, 'invoice_number' => $item->invoice?->invoice_number, 'client_name' => $item->invoice?->client?->company_name, 'currency' => $item->invoice?->currency ?? 'RSD'];
                }
                if ($area === 'kpo-entries') {
                    $data += ['upload' => $item->kpoUpload?->file_name, 'upload_id' => $item->kpoUpload?->id, 'client_id' => $item->client_id, 'invoice_id' => $item->invoice?->id, 'invoice_number' => $item->invoice?->invoice_number];
                }
                if ($area === 'clients') {
                    $data += ['verification' => $item->efaktura_status, 'verifiedAt' => $item->efaktura_verified_at?->format('d.m.Y. H:i'), 'verificationError' => $item->efaktura_verification_error, 'last_invoice' => substr($item->last_invoice ?? '', 0, 10)];
                }

                if (in_array($area, ['clients', 'incomes', 'obligations', 'kpo-entries'], true)) {
                    $data['removal'] = $this->removalVersion($item, $area);
                }

                return $data;
            })]);
    }

    public function save(DirectoryRequest $request, string $area)
    {
        $user = $request->user()->unsetRelation('userCompany');
        $data = $request->safe()->except(['id', 'logo']);
        if ($area === 'obligations' && $data['status'] === 'pending') {
            $data['payment_date'] = null;
        }
        DB::transaction(function () use ($request, $user, $area, $data) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $query = $this->query($user, $area);
            $single = in_array($area, ['company-info', 'owner-info', 'sef-efaktura-settings']);
            $item = $request->filled('id') ? $query->findOrFail($request->id) : ($single ? $query->first() : null);
            abort_if($item?->invoice_id, 403);
            abort_if(! $item && $area === 'kpo-entries', 403);
            if (in_array($area, ['owner-info', 'bank-accounts'])) {
                abort_unless($user->userCompany, 403);
                $data['user_company_id'] = $user->userCompany->id;
            }
            if ($area === 'bank-accounts' && $data['is_primary']) {
                $this->query($user, $area)->when($item, fn ($q) => $q->whereKeyNot($item->id))->where('currency', $data['currency'])->update(['is_primary' => false]);
            }
            if ($area === 'sef-efaktura-settings' && empty($data['api_key'])) {
                if (! $item?->api_key) {
                    throw ValidationException::withMessages(['api_key' => __('Unesi ključ za povezivanje.')]);
                }
                unset($data['api_key']);
            }
            if ($area === 'company-info' && $request->hasFile('logo')) {
                $data['company_logo_path'] = $request->file('logo')->store("logos/$user->id", ['disk' => 's3', 'visibility' => 'private']);
                abort_unless($data['company_logo_path'], 503);
            }
            if ($item) {
                $item->fill($data);
                if ($area === 'clients' && $item->isDirty(['tax_id', 'jbkjs', 'registration_number'])) {
                    $item->fill(['efaktura_verified' => false, 'efaktura_verified_at' => null, 'efaktura_status' => null, 'efaktura_verification_error' => null, 'allow_efaktura_bypass' => false]);
                }
                $item->save();
            } else {
                $query->create($data);
            }
        });

        return redirect('/admin/'.$area)->with('notice', __('Podaci su sačuvani.'));
    }

    private function removalVersion(Model $item, string $area): ?string
    {
        if ($item->invoice_id || ($area === 'clients' && $item->invoices_exists)) {
            return null;
        }

        return hash('sha256', serialize($item->getRawOriginal()));
    }

    public function bulkDelete(Request $request, string $area)
    {
        $data = $request->validate([
            'rows' => 'required|array|min:1|max:25',
            'rows.*.id' => 'required|distinct|integer|min:1',
            'rows.*.removal' => 'required|string|size:64',
        ]);
        DB::transaction(function () use ($request, $area, $data) {
            $versions = collect($data['rows'])->pluck('removal', 'id');
            $items = $this->query($request->user(), $area)->whereKey($versions->keys()->all())->orderBy('id')->lockForUpdate()->get();
            abort_unless($items->count() === $versions->count(), 404);
            foreach ($items as $item) {
                if ($this->removalVersion($item, $area) !== $versions[$item->id]) {
                    throw ValidationException::withMessages(['rows' => __('Izbor sadrži promenjen zapis ili vezu sa fakturom. Ništa nije obrisano.')]);
                }
                $item->delete();
            }
        });

        return redirect('/admin/'.$area)->with('notice', __('Obrisano zapisa ·').' '.count($data['rows']));
    }

    public function destroy(Request $request, string $area, int $id)
    {
        abort_unless(in_array($area, ['clients', 'incomes', 'obligations', 'bank-accounts', 'kpo-entries']), 403);
        $item = $this->query($request->user(), $area)->findOrFail($id);
        if ($item->invoice_id || ($area === 'clients' && $item->invoices()->exists()) || ($area === 'bank-accounts' && $request->user()->invoices()->where('bank_account_id', $id)->exists())) {
            return back()->with('notice', __('Zapis je povezan sa fakturom i ne može se obrisati.'));
        }
        $item->delete();

        return redirect('/admin/'.$area)->with('notice', __('Zapis je obrisan.'));
    }

    public function verify(Request $request, int $id)
    {
        $client = $request->user()->clients()->findOrFail($id);
        (new RecipientResolver(SefService::forUser($request->user()->id)))->updateClientFromSef($client);

        $client->refresh();

        return back()->with('notice', match ($client->efaktura_status) {
            'active' => __('Klijent je verifikovan.'),
            'not_found' => __('Klijent nije pronađen na SEF-u.'),
            default => $client->efaktura_verification_error ?: __('Verifikacija nije uspela.'),
        });
    }

    public function connect(Request $request)
    {
        $result = SefService::forUser($request->user()->id)->subscribeToNotifications();

        return back()->with('notice', ! isset($result['error']) ? __('Obaveštenja su aktivirana.') : __('Proveri podešavanja SEF-a.'));
    }
}
