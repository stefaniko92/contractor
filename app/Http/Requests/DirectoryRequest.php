<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DirectoryRequest extends FormRequest
{
    public static function fields(string $area): array
    {
        $address = ['city' => __('Grad'), 'address' => __('Adresa'), 'email' => __('E-pošta')];

        return match ($area) {
            'clients' => ['company_name' => __('Naziv'), 'tax_id' => 'PIB', 'registration_number' => __('Matični broj'), ...$address, 'phone' => __('Telefon'), 'is_domestic' => __('Domaći klijent'), 'country' => __('Država'), 'client_type' => __('Tip'), 'currency' => __('Valuta'), 'default_place_of_sale' => __('Mesto prometa'), 'payment_days' => __('Rok plaćanja u danima'), 'vat_number' => 'VAT', 'jbkjs' => 'JBKJS', 'notes' => __('Napomene')],
            'incomes' => ['date' => __('Datum'), 'description' => __('Opis'), 'amount' => __('Iznos')],
            'obligations' => ['year' => __('Godina'), 'month' => __('Mesec'), 'type' => __('Obaveza'), 'amount' => __('Iznos'), 'status' => __('Status'), 'payment_date' => __('Plaćeno dana')],
            'kpo-entries' => ['date' => __('Datum'), 'invoice_mark' => __('Broj dokumenta'), 'client_name' => __('Klijent'), 'income_amount' => __('Prihod'), 'expense_amount' => __('Rashod'), 'currency' => __('Valuta'), 'product_service_description' => __('Opis'), 'notes' => __('Napomene')],
            'company-info' => ['company_name' => __('Naziv'), 'company_tax_id' => 'PIB', 'company_registry_number' => __('Matični broj'), 'company_full_name' => __('Pun naziv'), 'company_activity_code' => __('Šifra delatnosti'), 'company_activity_desc' => __('Delatnost'), 'company_registration_date' => __('Datum registracije'), 'company_status' => __('Status'), 'company_city' => __('Grad'), 'company_postal_code' => __('Poštanski broj'), 'company_municipality' => __('Opština'), 'company_address' => __('Adresa'), 'company_address_number' => __('Broj'), 'company_phone' => __('Telefon'), 'company_email' => __('E-pošta'), 'show_email_on_invoice' => __('Prikaži e-poštu na fakturi'), 'invoice_note_domestic' => __('Napomena na domaćoj fakturi'), 'invoice_note_foreign' => __('Napomena na stranoj fakturi'), 'issue_place' => __('Mesto izdavanja'), 'pdf_style' => __('Stil fakture'), 'pdf_language' => __('Jezik fakture'), 'pdf_color' => __('Boja fakture'), 'pdf_logo_size' => __('Veličina logotipa'), 'pdf_hide_brand' => __('Sakrij potpis platforme'), 'logo' => 'Logo'],
            'owner-info' => ['first_name' => __('Ime'), 'last_name' => __('Prezime'), 'parent_name' => __('Ime roditelja'), 'nationality' => __('Državljanstvo'), 'personal_id_number' => 'JMBG', 'education_level' => __('Obrazovanje'), 'gender' => __('Pol'), ...$address, 'municipality' => __('Opština'), 'address_number' => __('Broj')],
            'bank-accounts' => ['bank_name' => __('Banka'), 'account_number' => __('Broj računa'), 'currency' => __('Valuta'), 'account_type' => __('Tip računa'), 'bank_id' => __('Izbor banke'), 'iban' => 'IBAN', 'swift' => 'SWIFT', 'is_primary' => __('Primarni račun')],
            'sef-efaktura-settings' => ['is_enabled' => __('Aktivna integracija'), 'api_key' => __('API ključ'), 'default_vat_category' => __('PDV kategorija'), 'default_vat_exemption' => __('Osnov oslobođenja')],
        };
    }

    public function rules(): array
    {
        $area = $this->route('area');
        $rules = ['id' => 'nullable|integer|min:1'];
        foreach (self::fields($area) as $key => $label) {
            $rules[$key] = match ($key) {
                'company_name','first_name','last_name','bank_name','account_number','default_vat_category','default_vat_exemption' => 'required|string|max:255',
                'email','company_email' => 'nullable|email|max:255',
                'date' => 'required|date_format:Y-m-d',
                'payment_date','company_registration_date' => 'nullable|date_format:Y-m-d',
                'amount' => 'required|numeric|min:0.01|max:99999999.99',
                'income_amount','expense_amount' => 'required|numeric|min:0|max:9999999999999',
                'year' => 'required|integer|between:1901,2155','month' => 'required|integer|between:1,12',
                'status' => 'required|in:paid,pending','type' => 'required|in:tax,pension,health',
                'gender' => 'nullable|in:male,female,other',
                'client_type' => 'required|in:pravno_lice,fizicko_lice,preduzetnik',
                'account_type' => 'required|in:foreign,domestic',
                'currency' => 'required|alpha:ascii|uppercase|size:3',
                'tax_id' => ['nullable', 'string', 'max:30', Rule::unique('clients')->where('user_id', $this->user()->id)->ignore($this->integer('id'))],
                'company_tax_id' => 'nullable|digits:9',
                'bank_id' => 'nullable|integer|exists:banks,id',
                'payment_days' => 'nullable|integer|between:0,3650',
                'issue_place' => 'nullable|string|max:120',
                'pdf_language' => 'nullable|in:en,sr,both',
                'pdf_style' => 'nullable|in:modern,minimal,classic',
                'pdf_color' => ['nullable','regex:/^#[A-Fa-f0-9]{6}$/'],
                'pdf_logo_size' => 'nullable|in:small,medium,large',
                'pdf_hide_brand' => 'sometimes|boolean',
                'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
                'is_enabled','show_email_on_invoice','is_domestic','is_primary' => 'required|boolean',
                'description' => 'required|string|max:5000',
                'notes','invoice_note_domestic','invoice_note_foreign' => 'nullable|string|max:5000',
                default => 'nullable|string|max:255',
            };
        }

        return $rules;
    }
}
