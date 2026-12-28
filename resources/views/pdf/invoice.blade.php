@php
    $draftPreview = $draftPreview ?? false;
    $language = request()->query('language');
    $pdf = new \App\Services\InvoicePrint($invoice, is_string($language) ? $language : null);
    $t = $pdf->label(...);
    $company = $invoice->user->userCompany;
    $client = $invoice->client;
    $account = $pdf->account;
    $name = $company?->company_name ?: ($invoice->user->company_name ?: $invoice->user->name);
    $logo = app(\App\Services\InvoiceLogoResolver::class)->forUser($invoice->user);
    $initials = collect(explode(' ', $name))->filter()->take(2)->map(fn($word) => mb_substr($word,0,1))->implode('');
    $title = $t($invoice->is_storno ? 'reversal' : match ($invoice->invoice_document_type) {
        'profaktura' => 'proforma', 'avansna_faktura' => 'advance_invoice',
        'knjizno_odobrenje' => 'credit', default => 'invoice',
    });
    $color = preg_match('/^#[a-f0-9]{6}$/i', $company?->pdf_color ?? '') ? $company->pdf_color : '#3255bd';
    $logoSize = match ($company?->pdf_logo_size) { 'small' => 34, 'large' => 66, default => 48 };
    $note = $client->is_domestic ? $company?->invoice_note_domestic : $company?->invoice_note_foreign;
    $issuePlace = $company?->issue_place ?: $company?->company_city;
    $qr = $draftPreview ? null : $pdf->qr($name);
    $showDiscount = $pdf->lines->contains(fn ($line) => (float) $line->item->discount_value > 0);
    $number = $invoice->invoice_number;
    $brand = $company?->pdf_hide_brand ? '' : $t('footer', ['platform' => 'Paušalci']);
@endphp
<!doctype html>
<html lang="{{ $pdf->language === 'sr' ? 'sr' : 'en' }}">
<head>
<meta charset="utf-8">
<title>{{ $title }} {{ $number }}</title>
<style>
    @page {
        size: A4;
        margin: 14mm 15mm 17mm;
        @bottom-left { content: "{{ $brand }}"; font: 9px Arial,sans-serif; color: #667085; }
        @bottom-right { content: counter(page) " / " counter(pages); font: 10px Arial,sans-serif; color: #475467; }
    }
    * { box-sizing:border-box }
    body { margin:0; font:13px/1.45 Arial,sans-serif; color:#202b3b; overflow-wrap:anywhere; print-color-adjust:exact; --accent:{{ $color }} }
    @media screen { body { max-width:210mm; margin:auto; padding:14mm 15mm } }
    .invoice-header,.parties,.dates,.settlement { display:flex; justify-content:space-between; gap:18px; break-inside:avoid }
    .invoice-header { align-items:center; border-bottom:3px solid var(--accent); padding-bottom:18px }
    img { display:block }
    .logo { max-width:230px; max-height:{{ $logoSize }}px }
    .mark { color:var(--accent); font-size:28px; font-weight:bold; letter-spacing:-1px }
    h1 { margin:0; text-align:right; font-size:26px; line-height:1.2; letter-spacing:-.6px }
    h1 small { display:block; margin-bottom:4px }
    small,th { display:block; font: bold 10.5px/1.4 Arial,sans-serif; text-transform:uppercase; letter-spacing:.45px; color:#526075 }
    .dates { padding:16px 0; border-bottom:1px solid #dfe4ec }
    .dates b { display:block; margin-top:4px; font-size:14px }
    .dates div:last-child { text-align:right }
    .parties { padding:22px 0; color:#465266 }
    .parties section { width:48% }
    h2 { color:#172132; font-size:16px; margin:4px 0 }
    table { width:100%; border-collapse:collapse; font-variant-numeric:tabular-nums }
    thead { display:table-header-group; break-after:avoid }
    tr { break-inside:avoid }
    th,td { display:table-cell; text-align:right; vertical-align:top; border-bottom:1px solid #dfe4ec; padding:10px 6px }
    th { overflow-wrap:normal; background:#eff3f8; letter-spacing:0 }
    th:first-child,td:first-child { text-align:left; width:100%; padding-left:10px }
    th:not(:first-child) { min-width:65px }
    th:last-child { min-width:82px }
    td:first-child { min-width:135px; white-space:pre-wrap }
    td:not(:first-child) { white-space:nowrap; font-size:12px }
    td:nth-child(2) { white-space:normal; min-width:60px; max-width:80px }
    td:last-child { font-weight:bold }
    .settlement { margin-top:18px; align-items:flex-start; border-bottom:1px solid #dfe4ec; padding-bottom:20px }
    .bank { flex:1; min-width:0; font-size:12px; line-height:1.6 }
    .bank small { margin-bottom:6px }
    .qr { font-size:10px; color:#526075; text-align:center }
    .qr div { border:1px dashed #9ca3af; line-height:100px }
    .qr img,.qr div { width:100px; height:100px; margin-bottom:4px }
    .amount { text-align:right; min-width:30%; font-variant-numeric:tabular-nums }
    .amount small { margin:6px 0 1px }
    .amount strong { font-size:23px; letter-spacing:-.5px }
    .fine { color:#515f73; font-size:11.5px; margin-top:14px; orphans:3; widows:3 }
    .note { white-space:pre-line }
    .legal { break-inside:avoid }
    .legal b { display:block; margin-bottom:3px }
    .minimal .invoice-header { border:0; padding-bottom:6px }
    .minimal th { background:white; border-block:1px solid #8993a2 }
    .minimal .mark { color:#202b3b }
    .classic { font-family:Georgia,serif; color:black }
    .classic th,.classic td { border:1px solid #a5adba; background:white }
    .classic .invoice-header { border-bottom:3px double var(--accent) }
</style>
</head>
<body class="invoice-container {{ $company?->pdf_style ?: 'modern' }}">
<header class="invoice-header">
    @if($logo)
        <img class="logo" src="{{ $logo }}" alt="{{ $name }}">
    @else
        <div class="mark">{{ mb_strtoupper($initials) }}</div>
    @endif
    <h1><small>{{ $title }}</small>{{ $number }}</h1>
</header>
<div class="dates">
    <div><small>{{ $t('invoice_date') }}</small><b>{{ $invoice->issue_date?->format('d.m.Y') ?? '—' }}</b></div>
    <div><small>{{ $t('transaction_date') }}</small><b>{{ $invoice->delivery_date?->format('d.m.Y') ?? '—' }}</b></div>
    <div><small>{{ $t('trade_place') }}</small><b>{{ $invoice->trading_place ?: '—' }}</b></div>
    <div><small>{{ $t('due_date') }}</small><b>{{ $invoice->due_date?->format('d.m.Y') ?? '—' }}</b></div>
</div>
<div class="parties">
    <section>
        <small>{{ $t('from') }}</small>
        <h2>{{ $name }}</h2>
        @if($company?->company_full_name && $company->company_full_name !== $name)
            <div>{{ $company->company_full_name }}</div>
        @endif
        <div>{{ $company?->company_address ?: $invoice->user->address }} {{ $company?->company_address_number }}</div>
        <div>{{ $company?->company_postal_code }} {{ $company?->company_city }}</div>
        @if($tax = $company?->company_tax_id ?: $invoice->user->tax_id)
            <div>{{ $t('pib') }}: {{ $tax }}</div>
        @endif
        @if($company?->company_registry_number)
            <div>{{ $t('reg_number') }}: {{ $company->company_registry_number }}</div>
        @endif
        @if($company?->show_email_on_invoice)
            <div>{{ $company->company_email ?: $invoice->user->email }}</div>
        @endif
    </section>
    <section>
        <small>{{ $t('to') }}</small>
        <h2>{{ $client->company_name }}</h2>
        <div>{{ $client->address }}</div>
        <div>{{ implode(', ',array_filter([$client->city,$client->country])) }}</div>
        @if($client->tax_id)<div>{{ $t('pib') }}: {{ $client->tax_id }}</div>@endif
        @if($client->registration_number)<div>{{ $t('reg_number') }}: {{ $client->registration_number }}</div>@endif
    </section>
</div>
<table>
    <thead><tr>
        <th>{{ $t('table.service_description') }}</th>
        <th>{{ $t('table.unit') }}</th>
        <th>{{ $t('table.quantity') }}</th>
        <th>{{ $t('table.price') }}</th>
        @if($showDiscount)<th>{{ $t('discount') }}</th>@endif
        <th>{{ $t('table.total') }} ({{ $pdf->currency }})</th>
    </tr></thead>
    <tbody>
    @foreach($pdf->lines as $line)
        <tr>
            <td>{{ $line->title }}</td>
            <td>{{ $pdf->unit($line->item->unit) }}</td>
            <td>{{ number_format($line->item->quantity, 2) }}</td>
            <td>{{ number_format($line->item->unit_price, 2) }}</td>
            @if($showDiscount)<td>{{ $line->discount }}</td>@endif
            <td>{{ number_format($line->amount, 2) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
<div class="settlement">
    <div class="bank">
        <small>{{ $t('payment.title') }}</small>
        @if($account?->bank_name)<b>{{ $account->bank_name }}</b>@endif
        @if($account?->account_type === 'foreign' && $account->iban)
            <div>IBAN: {{ $account->iban }}</div>
            @if($account->swift)<div>SWIFT: {{ $account->swift }}</div>@endif
        @elseif($account?->account_number)
            <div>{{ $t('bank_account') }}: {{ $account->account_number }}</div>
        @else
            <div>{{ $t('missing_account') }}</div>
        @endif
        <div>{{ $t('payment.reference') }}: <b>{{ $number }}</b></div>
    </div>
    @if($qr)
        <div class="qr"><img src="{{ $qr }}" alt="QR Code for Payment">NBS IPS QR</div>
    @elseif($draftPreview && $pdf->canShowQr())
        <div class="qr"><div class="draft-qr">QR</div>{{ $t('after_issue') }}</div>
    @endif
    <div class="amount">
        @if($showDiscount && $pdf->discount != 0)
            <div>{{ $t('totals.subtotal') }} · {{ number_format($pdf->subtotal, 2) }}</div>
            <div>{{ $t('discount') }} · {{ number_format($pdf->discount, 2) }}</div>
        @endif
        <small>{{ $t('totals.total_amount') }}</small>
        <strong><span>{{ number_format($pdf->total, 2) }}</span> {{ $pdf->currency }}</strong>
    </div>
</div>
@if($note)<div class="note fine">{{ $note }}</div>@endif
<div class="fine legal">
    <b>{{ $t('tax_notice.title') }}</b>
    {!! $t('tax_notice.message') !!}
    <div>{{ $t('payment.valid_without_signature') }}</div>
    @if($issuePlace)<div>{{ $t('payment.issue_place') }}: {{ $issuePlace }}</div>@endif
</div>
</body>
</html>
