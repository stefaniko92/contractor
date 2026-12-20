<x-filament-panels::page>
    @php
        $client = auth()->user()->clients()->find($this->data['client_id'] ?? null);
    @endphp
    <div class="finance" x-data="{
        visible: window.innerWidth > 1120,
        draftHtml: '',
        pending: false,
        failed: false,
        timer: null,
        request: null,
        init() {
            if (this.visible) this.$store.sidebar.isOpen = false
            this.$watch('$wire.data', () => this.refreshPreview())
            this.$watch('visible', () => this.refreshPreview())
            this.refreshPreview()
        },
        destroy() {
            clearTimeout(this.timer)
            this.request?.abort()
        },
        refreshPreview() {
            clearTimeout(this.timer)
            this.request?.abort()
            if (!this.visible) return
            this.pending = true
            this.failed = false
            this.timer = setTimeout(async () => {
                const controller = new AbortController()
                this.request = controller
                try {
                    const result = await fetch('{{ route('invoices.draft-preview', [], false) }}', {
                        method: 'POST',
                        signal: controller.signal,
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                        },
                        body: JSON.stringify(this.$wire.data)
                    })
                    if (!result.ok || result.redirected) throw new Error()
                    const html = await result.text()
                    if (!controller.signal.aborted) this.draftHtml = html
                } catch {
                    if (!controller.signal.aborted) {
                        this.failed = true
                        this.draftHtml = ''
                    }
                } finally {
                    if (!controller.signal.aborted) this.pending = false
                }
            }, 450)
        },
        get lines() {return Object.values($wire.data?.invoice_items ?? {}).filter(Boolean)},
        get invoiceTotal() {return this.lines.reduce((sum,line)=>sum+this.amount(line),0)},
        money(value) {return Number(value || 0).toLocaleString('sr-Latn-RS',{minimumFractionDigits:2,maximumFractionDigits:2})},
        amount(line) {
            const subtotal = Number(line.quantity || 0)*Number(line.unit_price || 0)
            const discount = Number(line.discount_value || 0)
            return Math.max(0, Math.round(100*(subtotal-(line.discount_type==='fixed'?discount:subtotal*discount/100)))) / 100
        }
    }">
        <div class="fin-row">
            <a href="{{ \App\Filament\Resources\Invoices\InvoiceResource::getUrl() }}">← Sve fakture</a>
            <button type="button" class="fin-btn" @click="visible=!visible" :aria-expanded="visible" x-text="visible?'Sakrij pregled':'Prikaži pregled'"></button>
        </div>
        <div :class="{'fin-editor':visible}">
            <form wire:submit.prevent="issueInvoice">
                {{ $this->form }}
                <p class="mt-6 text-sm text-gray-600 dark:text-gray-400">{{ __('create_invoice.actions.draft_notice') }}</p>
                <div class="flex flex-wrap justify-end gap-2">
                    @foreach($this->getFormActions() as $action)
                        {{ $action }}
                    @endforeach
                </div>
            </form>
            <aside class="fin-preview" x-show="visible" x-cloak>
                <div class="fin-row">
                    <span role="status" x-text="pending ? 'Osvežavam…' : 'Pregled nacrta'"></span>
                    <button type="button" class="fin-btn" :disabled="!draftHtml || pending" @click="$refs.large.showModal()">Uvećaj ↗</button>
                </div>
                <div x-show="failed" role="alert">
                    Pregled nije dostupan. Proveri unete podatke.
                    <button type="button" class="fin-btn" @click="refreshPreview()">Pokušaj ponovo</button>
                </div>
                @include('filament.pages.invoice-paper')
                <small x-show="draftHtml">Prelom stranica može se razlikovati u PDF-u.</small>
                @if ($client?->is_domestic && ($this->data['currency'] ?? '') === 'RSD')
                    <div class="fin-entry" style="display:block" x-show="$wire.data.issue_date === '{{ today()->toDateString() }}'">
                        <b>Procena posle izdavanja danas</b>
                        @foreach($this->previewLimits as [$name, $period, $cap, $used])
                            <div class="fin-row" x-data="{ get left(){ return ({{ $cap }} - {{ $used }})/100 - this.invoiceTotal } }">
                                <small>{{ $name }}</small>
                                <span :class="{'fin-warning': left < 0}" x-text="(left < 0 ? 'Preko ' : 'Preostaje ') + money(Math.abs(left)) + ' RSD'"></span>
                            </div>
                        @endforeach
                    </div>
                @endif
                <dialog x-ref="large">
                    <button type="button" class="fin-btn" @click="$refs.large.close()">Zatvori ×</button>
                    @include('filament.pages.invoice-paper')
                </dialog>
            </aside>
        </div>
    </div>
    <x-filament-actions::modals />
</x-filament-panels::page>
