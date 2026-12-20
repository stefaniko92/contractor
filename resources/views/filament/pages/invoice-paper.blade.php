<div class="fin-paper">
    <div class="fin-row"><h2>Faktura</h2><b x-text="$wire.data.invoice_number || '—'"></b></div>
    <small>Datum izdavanja</small><span x-text="$wire.data.issue_date"></span>
    <small>Izdavalac</small>{{ auth()->user()->company_name ?: auth()->user()->name }}
    <small>Klijent</small>{{ $client?->company_name ?? '—' }}
    <template x-for="(line,index) in lines" :key="index">
        <div class="fin-entry">
            <div class="whitespace-pre-wrap" x-text="line.description || '—'"></div>
            <div class="fin-row">
                <span x-text="(line.quantity || 0)+' '+(line.unit || '')+' × '+money(line.unit_price)"></span>
                <b x-text="money(amount(line))"></b>
            </div>
        </div>
    </template>
    <div class="fin-row fin-entry">
        Ukupno
        <b x-text="money(invoiceTotal)+' '+($wire.data.currency || '')"></b>
    </div>
    <small>Rok plaćanja</small><span x-text="$wire.data.due_date"></span>
</div>
