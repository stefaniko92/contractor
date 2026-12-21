<x-filament-panels::page>
    @php

        $months = ['Jan','Feb','Mar','Apr','Maj','Jun','Jul','Avg','Sep','Okt','Nov','Dec'];
        $invoiceUrl = fn ($params = []) => \App\Filament\Resources\Invoices\InvoiceResource::getUrl('index', $params);
        $monthUrls = array_map(fn ($month) => $invoiceUrl(['filters'=>['year'=>['value'=>now()->year], 'month'=>['value'=>$month]]]), range(1,12));
        $labels = ['chart'=>'Promet', 'limits'=>'Limiti prometa', 'recent'=>'Poslednje fakture', 'tasks'=>'Za danas'];
        $money = fn ($amount) => number_format($amount, 2, ',', '.');
        $statuses = ['issued'=>'Izdata','sent'=>'Poslata','charged'=>'Naplaćena','paid'=>'Plaćena','uncharged'=>'Nenaplaćena','in_preparation'=>'Nacrt','storned'=>'Stornirana'];
    @endphp
    <div class="finance" x-data="{
        settings: false, order: @js(array_keys($labels)), hidden: [], labels: @js($labels),
        key: 'finance-v6-{{ auth()->id() }}',
        init() {
            try {
                const saved = JSON.parse(localStorage.getItem(this.key))
                if (saved && Array.isArray(saved.order) && saved.order.length === this.order.length &&
                    new Set(saved.order).size === this.order.length && saved.order.every(k => this.order.includes(k)) && Array.isArray(saved.hidden)) {
                    this.order = saved.order
                    this.hidden = saved.hidden
                }
            } catch {}
        },
        save() {
            try { localStorage.setItem(this.key, JSON.stringify({order:this.order, hidden:this.hidden})) } catch {}
        },
        move(i, offset) {
            this.order.splice(i + offset, 0, this.order.splice(i, 1)[0])
            this.save()
        },
        rank(key) {
            const i = this.order.filter(k => !this.hidden.includes(k)).indexOf(key)
            return i < 2 ? i : i + 1
        },
        format(cents) { return (cents / 100).toLocaleString('sr-Latn-RS', {maximumFractionDigits:2}) + ' RSD' }
    }">
        <div class="fin-row">
            <span>{{ now()->format('d.m.Y.') }} · {{ auth()->user()->name }}</span>
            <button type="button" class="fin-btn" @click="settings = !settings" :aria-expanded="settings">Prilagodi pregled</button>
        </div>
        <div class="fin-card" x-show="settings" x-cloak>
            <template x-for="(key,i) in order" :key="key">
                <div class="fin-row fin-entry">
                    <button type="button" @click="hidden = hidden.includes(key) ? hidden.filter(k => k !== key) : [...hidden,key]; save()"
                        :aria-pressed="!hidden.includes(key)" x-text="(hidden.includes(key) ? '○ ' : '✓ ') + labels[key]"></button>
                    <span>
                        <button type="button" class="fin-btn" aria-label="Pomeri gore" :disabled="i === 0" @click="move(i,-1)">↑</button>
                        <button type="button" class="fin-btn" aria-label="Pomeri dole" :disabled="i === order.length-1" @click="move(i,1)">↓</button>
                    </span>
                </div>
            </template>
            <div class="fin-row">
                <button type="button" @click="order = Object.keys(labels); hidden = []; save()">Vrati početni raspored</button>
                <button type="button" class="fin-btn" @click="settings=false">Gotovo</button>
            </div>
        </div>
        <div class="fin-grid">
            <section class="fin-card fin-chart" x-show="!hidden.includes('chart')" :style="{order:rank('chart')}"
                x-data="{
                    index: {{ now()->month - 1 }}, cumulative:true, months:@js($monthly), urls:@js($monthUrls),
                    get series() {
                        let sum=0
                        return this.months.map(v => this.cumulative ? sum+=v : v)
                    },
                    y(v) {
                        const low=Math.min(0,...this.series), high=Math.max(0,...this.series)
                        return 138 - (v-low)*128/Math.max(1,high-low)
                    },
                    get line() { return this.series.map((v,i) => (i?'L':'M')+(25+i*50)+' '+this.y(v)).join(' ') }
                }">
                <div class="fin-row">
                    <div>
                        <button type="button" :aria-pressed="cumulative" @click="cumulative=true">Od početka godine</button>
                        <button type="button" :aria-pressed="!cumulative" @click="cumulative=false">Mesečno</button>
                    </div>
                    <span>{{ now()->year }}</span>
                </div>
                <strong x-text="format(series[index])"></strong>
                <div class="fin-plot">
                    <svg viewBox="0 0 600 144" preserveAspectRatio="none" aria-hidden="true">
                        <defs><linearGradient id="income-area" x2="0" y2="1"><stop stop-color="#afa3ff" stop-opacity=".45"/><stop offset="1" stop-color="#afa3ff" stop-opacity=".02"/></linearGradient></defs>
                        @foreach([10,52,94,138] as $y)
                            <path d="M0 {{ $y }}H600" stroke="#ffffff26" stroke-dasharray="3 5"/>
                        @endforeach
                        <path :d="line + ' L575 '+y(0)+' L25 '+y(0)+' Z'" fill="url(#income-area)"/>
                        <path :d="line" stroke="#bfb8ff" stroke-width="3" fill="none"/>
                        <circle :cx="25 + index * 50" :cy="y(series[index])" r="5" fill="white" stroke="#9385ff" stroke-width="3"/>
                    </svg>
                    @foreach($months as $i => $label)
                        <button type="button" :title="format(series[{{ $i }}])" :aria-pressed="index === {{ $i }}" @click="index={{ $i }}">{{ $label }}</button>
                    @endforeach
                </div>
                <div class="fin-row"><small>Domaći promet za limit</small><a :href="urls[index]">Fakture za mesec ↗</a></div>
            </section>
            <section class="fin-card" x-show="!hidden.includes('limits')" :style="{order:rank('limits')}" x-data="{sim:false, amount:''}">
                <div class="fin-row"><h2>Limiti prometa</h2><button type="button" class="fin-btn" @click="sim=!sim;amount='' " :aria-expanded="sim">Simuliraj iznos</button></div>
                <label x-show="sim" x-cloak>Dodatni promet za oba limita (RSD)
                    <input type="number" min="0" step="0.01" x-model="amount">
                </label>
                @foreach($limits as [$name, $period, $limit, $income])
                    <div class="fin-limit" x-data="{get value(){return {{ $income }} + Math.max(0,Math.round(Number(this.amount)*100))}, cap:{{ $limit }}}">
                        <div class="fin-row"><b>{{ $name }}</b><span x-text="(value/cap*100).toLocaleString('sr-Latn-RS',{maximumFractionDigits:2})+'%'"></span></div>
                        <div class="fin-meter"><div :style="{width: Math.max(0,Math.min(100,value/cap*100))+'%'}"></div></div>
                        <strong :class="{'fin-warning':value>cap}" x-text="format(Math.abs(cap-value))+(value>cap?' preko limita':' preostalo')"></strong>
                        <small>{{ $period }} · od {{ number_format($limit/100,0,',','.') }} RSD</small>
                    </div>
                @endforeach
            </section>
            <div class="fin-card fin-summary">
                <a href="{{ $monthUrls[now()->month-1] }}">Promet za limit ovog meseca<strong>{{ $money($monthly[now()->month-1]/100) }} RSD</strong></a>
                <a href="{{ $invoiceUrl(['tab'=>'open']) }}">Nenaplaćene fakture
                    @forelse($open as $currency => $amount)
                        <strong>{{ $money($amount) }} {{ $currency }}</strong>
                    @empty <strong>0 RSD</strong> @endforelse
                </a>
                <a href="{{ \App\Filament\Pages\TaxObligations::getUrl() }}">Poreske obaveze za {{ $months[now()->month-1] }}
                    <strong>{{ $taxes->isEmpty() ? 'Nema naloga' : $money($taxes->where('status','!=','paid')->sum('amount')).' RSD' }}</strong>
                </a>
            </div>
            <section class="fin-card" x-show="!hidden.includes('recent')" :style="{order:rank('recent')}">
                <div class="fin-row"><h2>Poslednje fakture</h2><a href="{{ route('vue.invoices') }}">Sve fakture →</a></div>
                @forelse($recent as $invoice)
                    <a class="fin-row fin-entry" href="{{ $invoice->invoice_document_type === 'faktura' ? route('vue.invoice.show',$invoice->id) : $invoiceUrl(['search'=>$invoice->invoice_number]) }}">
                        <span>{{ $invoice->client?->company_name }}<small>{{ $invoice->invoice_number }} · {{ $statuses[$invoice->status] ?? $invoice->status }}</small></span>
                        <b>{{ $money($invoice->amount) }} {{ $invoice->currency }}</b>
                    </a>
                @empty <p>Još nema faktura.</p> @endforelse
            </section>
            <section class="fin-card" x-show="!hidden.includes('tasks')" :style="{order:rank('tasks')}">
                <h2>Za danas</h2>
                @if($late)<a class="fin-entry" href="{{ $invoiceUrl(['tab'=>'late']) }}">Kasne sa uplatom ({{ $late }}) →</a>@endif
                @if($drafts)<a class="fin-entry" href="{{ $invoiceUrl(['tab'=>'drafts']) }}">Nacrti faktura ({{ $drafts }}) →</a>@endif
                @if($pending)<a class="fin-entry" href="{{ \App\Filament\Resources\Obligations\ObligationResource::getUrl() }}">Zaduženja ({{ $pending }}) →</a>@endif
                <a class="fin-entry" href="{{ \App\Filament\Pages\TaxObligations::getUrl() }}">Proveri poreske naloge →</a>
            </section>
        </div>
        <details class="fin-card">
            <summary>Projekcija pokretnog limita na izabrani datum</summary>
            @livewire(\App\Filament\Widgets\TwelveMonthIncomeProgress::class)
        </details>
    </div>
</x-filament-panels::page>
