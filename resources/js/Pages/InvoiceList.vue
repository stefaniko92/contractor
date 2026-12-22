<script setup>
import { computed, ref, reactive, onUnmounted } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import Workspace from './Workspace.vue'
import UiIcon from './UiIcon.vue'
import { money, date, state } from './invoiceDisplay'
import './invoice-list.css'

const props = defineProps({
    kind: { type: String, default: 'invoices' },
    rows: Object,
    filters: Object,
    totals: Array,
    counts: Object,
})
const types = {
    invoices: 'Fakture',
    profakturas: 'Profakture',
    'avansna-fakturas': 'Avansne fakture',
    credits: 'Knjižna odobrenja',
    'invoices-overview': 'Svi dokumenti',
}
const titles = {
    faktura: 'Faktura',
    profaktura: 'Profaktura',
    avansna_faktura: 'Avansna faktura',
    knjizno_odobrenje: 'Knjižno odobrenje',
}
const title = types[props.kind]
const createLabel =
    { profakturas: 'Nova profaktura', 'avansna-fakturas': 'Nova avansna faktura' }[props.kind] ||
    'Nova faktura'
const createUrl =
    '/workspace/invoices/new' +
    (['profakturas', 'avansna-fakturas'].includes(props.kind) ? '?kind=' + props.kind : '')
const path = (kind) => (kind === 'invoices' ? '/workspace/invoices' : '/admin/' + kind)
const filter = reactive({ sort: '', ...props.filters })
const tabs = { '': 'Sve', open: 'Otvorene', late: 'Kasne', paid: 'Naplaćene', draft: 'Nacrti' }
const active = computed(() => filter.q || filter.currency || filter.status || filter.month)
const documentCount = computed(() => {
    const n = props.rows.total
    if (n % 100 >= 11 && n % 100 <= 14) return 'dokumenata'
    return n % 10 === 1 ? 'dokument' : [2, 3, 4].includes(n % 10) ? 'dokumenta' : 'dokumenata'
})
const search = ref()
let timer
const off = router.on('start', () => clearTimeout(timer))
function apply() {
    clearTimeout(timer)
    router.get(path(props.kind), Object.fromEntries(Object.entries(filter).filter(([, v]) => v)), {
        replace: true,
        preserveState: true,
        preserveScroll: true,
    })
}
function changeTab(status) {
    filter.status = status
    apply()
}
function debounce() {
    clearTimeout(timer)
    timer = setTimeout(apply, 320)
}
function openPicker(event) {
    if (event.target.showPicker) {
        event.preventDefault()
        event.target.showPicker()
    }
}
function hotkey(event) {
    if (
        event.key === '/' &&
        !event.metaKey &&
        !event.ctrlKey &&
        !['INPUT', 'SELECT', 'TEXTAREA'].includes(event.target.tagName)
    ) {
        event.preventDefault()
        search.value?.focus()
    }
}
window.addEventListener('keydown', hotkey)
onUnmounted(() => {
    off()
    clearTimeout(timer)
    window.removeEventListener('keydown', hotkey)
})
const initials = (name) =>
    name
        ?.trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part[0])
        .join('')
        .toUpperCase() || '—'
const share = (t) => Math.round((100 * Number(t.collected)) / Number(t.billed))
const period = computed(() =>
    /^\d{4}-(0[1-9]|1[0-2])$/.test(props.filters.month)
        ? new Date(props.filters.month + '-01T12:00:00').toLocaleDateString('sr-Latn-RS', {
              month: 'long',
              year: 'numeric',
          })
        : 'Svi periodi',
)
</script>
<template>
    <Workspace :title="title">
        <div class="ledger">
            <header class="row">
                <div>
                    <h1>{{ title }}</h1>
                    <small
                        >{{ period }} · {{ filters.currency || 'Sve valute' }} · {{ rows.total }}
                        {{ documentCount }}</small
                    >
                </div>
                <div class="row">
                    <label class="type-selector"
                        ><UiIcon name="folder" :size="16" />Dokumenti<UiIcon name="down" :size="14" /><select
                            :value="kind"
                            aria-label="Vrsta dokumenta"
                            @change="router.visit(path($event.target.value))"
                        >
                            <option v-for="(label, key) in types" :key="key" :value="key">{{ label }}</option>
                        </select></label
                    >
                    <Link class="action primary" :href="createUrl"
                        ><UiIcon name="plus" />{{ createLabel }}</Link
                    >
                </div>
            </header>
            <div class="ledger-summary" v-if="totals.length && kind !== 'invoices-overview'">
                <div v-for="t in totals" :key="t.currency" class="amounts">
                    <div>
                        <small
                            ><UiIcon name="bill" :size="16" />{{
                                kind === 'profakturas'
                                    ? 'Po profakturama'
                                    : kind === 'credits'
                                      ? 'Odobreno'
                                      : 'Fakturisano'
                            }}</small
                        ><b
                            >{{ money(t.billed) }} <em>{{ t.currency }}</em></b
                        >
                    </div>
                    <div>
                        <small><UiIcon name="wallet" :size="16" />Naplaćeno</small
                        ><b
                            >{{ money(t.collected) }} <em>{{ t.currency }}</em></b
                        >
                        <div
                            v-if="t.billed > 0 && t.collected >= 0"
                            class="paid-ring"
                            :style="{ '--paid': Math.min(100, share(t)) + '%' }"
                            :title="'Naplaćeno ' + share(t) + '%'"
                        >
                            <span>{{ share(t) }}%</span>
                        </div>
                    </div>
                    <div>
                        <small><UiIcon name="clock" :size="16" />Za naplatu</small
                        ><b
                            >{{ money(t.billed - t.collected) }} <em>{{ t.currency }}</em></b
                        >
                    </div>
                </div>
            </div>
            <section class="ledger-card">
                <div class="ledger-tabs" aria-label="Status dokumenta">
                    <button
                        v-for="(label, key) in tabs"
                        :key="key"
                        :aria-pressed="filter.status === key"
                        @click="changeTab(key)"
                    >
                        {{ label
                        }}<span v-if="counts" :class="{ over: key === 'late' && counts.late }">{{
                            counts[key || 'all']
                        }}</span>
                    </button>
                </div>
                <form @submit.prevent="apply" class="ledger-tools">
                    <label class="ledger-find"
                        ><UiIcon name="search" /><input
                            aria-label="Broj dokumenta, klijent ili PIB"
                            ref="search"
                            type="search"
                            placeholder="Pretraži po broju, klijentu ili PIB-u"
                            v-model="filter.q"
                            @input="debounce"
                        /><kbd v-if="!filter.q">/</kbd></label
                    >
                    <label class="month-picker"
                        ><UiIcon name="calendar" :size="16" /><span>{{ period }}</span
                        ><input
                            aria-label="Mesec izdavanja"
                            type="month"
                            v-model="filter.month"
                            @change="apply"
                            @click="openPicker"
                    /></label>
                    <select v-model="filter.currency" aria-label="Valuta" @change="apply">
                        <option value="">Sve valute</option>
                        <option v-for="c in ['RSD', 'EUR', 'USD', 'GBP', 'CHF']" :key="c">{{ c }}</option>
                    </select>
                    <label class="ledger-sort"
                        ><UiIcon name="sort" :size="16" /><select
                            aria-label="Redosled"
                            v-model="filter.sort"
                            @change="apply"
                        >
                            <option value="">Najnovije</option>
                            <option value="oldest">Najstarije</option>
                            <option value="due">Po dospeću</option>
                            <option value="highest">Najveći iznos</option>
                        </select></label
                    >
                    <Link v-if="active" :href="path(kind)" aria-label="Ukloni filtere" title="Ukloni filtere"
                        ><UiIcon name="close"
                    /></Link>
                </form>
                <div class="ledger-head" v-if="rows.total">
                    <span>Klijent</span><span>Broj</span><span>Izdata</span><span>Dospeće</span
                    ><span>Status</span><span>Iznos</span>
                </div>
                <div v-for="row in rows.data" :key="row.id" class="ledger-row">
                    <Link class="entry" :href="'/workspace/invoices/' + row.id">
                        <div class="ledger-name">
                            <i :data-tone="(row.client?.charCodeAt(0) || 0) % 5">{{ initials(row.client) }}</i
                            ><strong :title="row.client">{{ row.client || 'Bez klijenta' }}</strong>
                        </div>
                        <span class="ledger-no"
                            >{{ row.invoice_number
                            }}<small v-if="kind === 'invoices-overview'">{{
                                titles[row.invoice_document_type]
                            }}</small></span
                        >
                        <span class="ledger-issued">{{ date(row.issue_date) }}</span>
                        <span class="ledger-due" :class="{ late: row.late }">{{ date(row.due_date) }}</span>
                        <span class="ledger-state"
                            ><b class="pill" :class="[row.status, { late: row.late }]">{{
                                state(row)
                            }}</b></span
                        >
                        <strong class="ledger-amount"
                            >{{ money(row.net_amount ?? row.amount) }} <em>{{ row.currency }}</em></strong
                        >
                    </Link>
                    <a
                        class="quick-pdf"
                        :href="'/invoices/' + row.id + '/download'"
                        target="_blank"
                        rel="noopener"
                        :aria-label="'Preuzmi PDF ' + row.invoice_number"
                        title="Preuzmi PDF"
                        ><UiIcon name="download" :size="16"
                    /></a>
                </div>
                <div class="ledger-empty" v-if="!rows.total">
                    <UiIcon name="bill" :size="28" />
                    <h2>{{ active ? 'Nema dokumenata za ovaj izbor' : 'Još nema dokumenata' }}</h2>
                    <Link v-if="active" :href="path(kind)">Ukloni filtere</Link
                    ><Link v-else :href="createUrl">{{ createLabel }} →</Link>
                </div>
                <div class="row ledger-pages" v-else>
                    <span>{{ rows.from }}–{{ rows.to }} od {{ rows.total }}</span>
                    <div class="row">
                        <Link v-if="rows.prev_page_url" class="action" :href="rows.prev_page_url"
                            ><UiIcon name="back" :size="15" />Prethodna</Link
                        ><Link v-if="rows.next_page_url" class="action" :href="rows.next_page_url"
                            >Sledeća<UiIcon name="arrow" :size="15"
                        /></Link>
                    </div>
                </div>
            </section>
        </div>
    </Workspace>
</template>
