<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DirectoryRequest extends FormRequest
{
    public static function fields(string $area): array
    {
        $address = ['city' => 'Grad', 'address' => 'Adresa', 'email' => 'E-pošta'];

        return match ($area) {
            'clients' => ['company_name' => 'Naziv', 'tax_id' => 'PIB', 'registration_number' => 'Matični broj', ...$address, 'phone' => 'Telefon', 'is_domestic' => 'Domaći klijent', 'country' => 'Država', 'client_type' => 'Tip', 'currency' => 'Valuta', 'default_place_of_sale' => 'Mesto prometa', 'vat_number' => 'VAT', 'jbkjs' => 'JBKJS', 'notes' => 'Napomene'],
            'incomes' => ['date' => 'Datum', 'description' => 'Opis', 'amount' => 'Iznos'],
            'obligations' => ['year' => 'Godina', 'month' => 'Mesec', 'type' => 'Obaveza', 'amount' => 'Iznos', 'status' => 'Status', 'payment_date' => 'Plaćeno dana'],
            'kpo-entries' => ['date' => 'Datum', 'invoice_mark' => 'Broj dokumenta', 'client_name' => 'Klijent', 'income_amount' => 'Prihod', 'expense_amount' => 'Rashod', 'currency' => 'Valuta', 'product_service_description' => 'Opis', 'notes' => 'Napomene'],
            'company-info' => ['company_name' => 'Naziv', 'company_tax_id' => 'PIB', 'company_registry_number' => 'Matični broj', 'company_full_name' => 'Pun naziv', 'company_activity_code' => 'Šifra delatnosti', 'company_activity_desc' => 'Delatnost', 'company_registration_date' => 'Datum registracije', 'company_status' => 'Status', 'company_city' => 'Grad', 'company_postal_code' => 'Poštanski broj', 'company_municipality' => 'Opština', 'company_address' => 'Adresa', 'company_address_number' => 'Broj', 'company_phone' => 'Telefon', 'company_email' => 'E-pošta', 'show_email_on_invoice' => 'Prikaži e-poštu na fakturi', 'invoice_note_domestic' => 'Napomena na domaćoj fakturi', 'invoice_note_foreign' => 'Napomena na stranoj fakturi', 'logo' => 'Logo'],
            'owner-info' => ['first_name' => 'Ime', 'last_name' => 'Prezime', 'parent_name' => 'Ime roditelja', 'nationality' => 'Državljanstvo', 'personal_id_number' => 'JMBG', 'education_level' => 'Obrazovanje', 'gender' => 'Pol', ...$address, 'municipality' => 'Opština', 'address_number' => 'Broj'],
            'bank-accounts' => ['bank_name' => 'Banka', 'account_number' => 'Broj računa', 'currency' => 'Valuta', 'account_type' => 'Tip računa', 'bank_id' => 'Izbor banke', 'iban' => 'IBAN', 'swift' => 'SWIFT', 'is_primary' => 'Primarni račun'],
            'sef-efaktura-settings' => ['is_enabled' => 'Aktivna integracija', 'api_key' => 'API ključ', 'default_vat_category' => 'PDV kategorija', 'default_vat_exemption' => 'Osnov oslobođenja'],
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
