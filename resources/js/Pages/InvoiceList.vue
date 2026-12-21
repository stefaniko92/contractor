<script setup>
import { reactive } from 'vue'
import { router, Link } from '@inertiajs/vue3'
import Workspace from './Workspace.vue'
import { money, date, state } from './invoiceDisplay'
const props = defineProps({
    kind: { type: String, default: 'invoices' },
    rows: Object,
    filters: Object,
    totals: Array,
})
const title = {
    invoices: 'Fakture',
    profakturas: 'Profakture',
    'avansna-fakturas': 'Avansne fakture',
    credits: 'Knjižna odobrenja',
    'invoices-overview': 'Svi dokumenti',
}[props.kind]
const path = props.kind === 'invoices' ? '/workspace/invoices' : '/admin/' + props.kind
const filter = reactive({ ...props.filters })
const tabs = { '': 'Sve', open: 'Nenaplaćene', late: 'Kasne', paid: 'Naplaćene', draft: 'Nacrti' }
function apply(status = filter.status) {
    filter.status = status
    router.get(path, { ...filter }, { replace: true })
}
</script>
<template>
    <Workspace :title="title">
        <header class="row">
            <div>
                <small>Fakturisanje</small>
                <h1>
                    {{ title }} <span class="count">{{ rows.total }}</span>
                </h1>
            </div>
            <div class="row">
                <Link href="/admin/credits">Odobrenja</Link
                ><Link href="/admin/invoices-overview">Svi dokumenti</Link
                ><Link class="action primary" :href="'/workspace/invoices/new?kind=' + kind"
                    >+
                    {{
                        kind === 'profakturas'
                            ? 'Nova profaktura'
                            : kind === 'avansna-fakturas'
                              ? 'Nova avansna faktura'
                              : 'Nova faktura'
                    }}</Link
                >
            </div>
        </header>
        <section class="register">
            <div class="tabs row">
                <button
                    type="button"
                    v-for="(name, key) in tabs"
                    :key="key"
                    :aria-pressed="filter.status === key"
                    @click="apply(key)"
                >
                    {{ name }}
                </button>
            </div>
            <form class="search" @submit.prevent="apply()">
                <input
                    type="search"
                    aria-label="Broj fakture, klijent ili PIB"
                    v-model.trim="filter.q"
                    placeholder="Broj fakture, klijent ili PIB"
                    @search="!filter.q && apply()"
                />
                <input type="month" v-model="filter.month" aria-label="Mesec izdavanja" @change="apply()" />
                <select v-model="filter.currency" aria-label="Valuta" @change="apply()">
                    <option value="">Sve valute</option>
                    <option v-for="c in ['RSD', 'EUR', 'USD', 'GBP', 'CHF']" :key="c">{{ c }}</option>
                </select>
                <button>Pretraži</button>
            </form>
            <div class="amounts" v-for="t in totals" :key="t.currency">
                <div>
                    <small>Fakturisano</small><b>{{ money(t.billed) }} {{ t.currency }}</b>
                </div>
                <div>
                    <small>Naplaćeno</small><b>{{ money(t.collected) }} {{ t.currency }}</b>
                </div>
                <div>
                    <small>Za naplatu</small><b>{{ money(t.billed - t.collected) }} {{ t.currency }}</b>
                </div>
            </div>
            <div class="entries">
                <div class="entry headings">
                    <span>Broj / klijent</span><span>Izdata</span><span>Dospeće</span><span>Status</span
                    ><span>Iznos</span>
                </div>
                <Link
                    class="entry"
                    v-for="row in rows.data"
                    :key="row.id"
                    :href="'/workspace/invoices/' + row.id"
                >
                    <div>
                        <strong>{{ row.invoice_number }}</strong><small v-if="kind === 'invoices-overview'">{{
                            {
                                faktura: 'Faktura',
                                profaktura: 'Profaktura',
                                avansna_faktura: 'Avansna faktura',
                                knjizno_odobrenje: 'Knjižno odobrenje',
                            }[row.invoice_document_type]
                        }}</small
                        ><small>{{ row.client }}</small>
                    </div>
                    <span>{{ date(row.issue_date) }}</span>
                    <span :class="{ late: row.late }">{{ date(row.due_date) }}</span>
                    <span
                        ><b class="pill" :class="[row.status, { late: row.late }]">{{ state(row) }}</b></span
                    >
                    <strong>{{ money(row.amount) }} {{ row.currency }}</strong>
                </Link>
            </div>
            <div class="empty" v-if="!rows.total">
                <h2>Nema faktura za ovaj izbor</h2>
                <Link :href="path">Prikaži sve</Link>
            </div>
            <div v-if="rows.total" class="row pager">
                <span>{{ rows.from }}–{{ rows.to }} od {{ rows.total }}</span>
                <div class="row">
                    <Link v-if="rows.prev_page_url" class="action" :href="rows.prev_page_url"
                        >← Prethodna</Link
                    >
                    <Link v-if="rows.next_page_url" class="action" :href="rows.next_page_url">Sledeća →</Link>
                </div>
            </div>
        </section>
    </Workspace>
</template>
