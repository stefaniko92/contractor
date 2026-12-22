<script setup>
import { tr, formatLocale, plural } from '../locale'

import ListTools from './ListTools.vue'
import { computed, ref, reactive, onUnmounted, watch } from 'vue'
import { Link, router, useForm } from '@inertiajs/vue3'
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
    years: Array,
    today: String,
})
const types = {
    invoices: tr('Fakture'),
    profakturas: tr('Profakture'),
    'avansna-fakturas': tr('Avansne fakture'),
    credits: tr('Knjižna odobrenja'),
    'invoices-overview': tr('Svi dokumenti'),
}
const titles = {
    faktura: tr('Faktura'),
    profaktura: tr('Profaktura'),
    avansna_faktura: tr('Avansna faktura'),
    knjizno_odobrenje: tr('Knjižno odobrenje'),
}
const title = types[props.kind]
const createLabel =
    { profakturas: tr('Nova profaktura'), 'avansna-fakturas': tr('Nova avansna faktura') }[props.kind] ||
    tr('Nova faktura')
const createUrl =
    '/workspace/invoices/new' +
    (['profakturas', 'avansna-fakturas'].includes(props.kind) ? '?kind=' + props.kind : '')
const path = (kind) => (kind === 'invoices' ? '/workspace/invoices' : '/admin/' + kind)
const filter = reactive({ sort: '', ...props.filters })
const advanced = ref(Boolean(filter.states || filter.currency?.includes(',')))
const currencies = ['RSD', 'EUR', 'USD', 'GBP', 'CHF']
const states = {
    issued: tr('Izdata'),
    sent: tr('Poslata'),
    uncharged: tr('Nenaplaćena'),
    charged: tr('Naplaćena'),
    in_preparation: tr('Nacrt'),
    storned: tr('Stornirana'),
    credited: tr('Odobrena u celosti'),
}
function toggle(key, value) {
    const values = new Set((filter[key] || '').split(',').filter(Boolean))
    if (values.has(value)) values.delete(value)
    else values.add(value)
    filter[key] = [...values].join(',')
    if (key === 'states') filter.status = ''
    apply()
}
const tabs = {
    '': tr('Sve'),
    open: tr('Otvorene'),
    late: tr('Kasne'),
    paid: tr('Naplaćene'),
    draft: tr('Nacrti'),
}
const active = computed(
    () => filter.q || filter.currency || filter.status || filter.month || filter.year || filter.states,
)
const documentCount = computed(() =>
    plural(props.rows.total, tr('dokument'), tr('dokumenta'), tr('dokumenata')),
)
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
function clearPeriod(key) {
    filter[key] = ''
    apply()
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
        ? new Date(props.filters.month + '-01T12:00:00').toLocaleDateString(formatLocale, {
              month: 'long',
              year: 'numeric',
          })
        : props.filters.year || tr('Svi periodi'),
)
const bulk = useForm({ action: '', date: props.today, rows: [] })
const checked = ref([])
const modes = {
    pay: tr('Evidentiraj uplate'),
    proforma: tr('Označi kao plaćene'),
    delete: tr('Obriši nacrte'),
}
const eligible = computed(() =>
    props.rows.data.filter((r) =>
        bulk.action === 'pay' ? r.remaining : bulk.action === 'proforma' ? r.proforma : r.revision,
    ),
)
const selected = computed(() => eligible.value.filter((r) => checked.value.includes(r.id)))
const sums = computed(() => {
    const result = {}
    for (const row of selected.value) result[row.currency] = (result[row.currency] || 0) + row.remaining
    return Object.entries(result)
        .map(([currency, amount]) => money(amount / 100) + ' ' + currency)
        .join(' · ')
})
function resetSelection() {
    checked.value = []
    bulk.reset()
    bulk.clearErrors()
}
watch(
    () => props.rows,
    () => {
        if (!bulk.processing) resetSelection()
    },
)
function submitBulk() {
    const message =
        bulk.action === 'pay'
            ? tr('Evidentirati uplate za') +
              ' ' +
              date(bulk.date) +
              (' ' + tr('u iznosu od') + ' ') +
              sums +
              '?'
            : bulk.action === 'proforma'
              ? tr('Označiti izabrane profakture kao plaćene bez knjiženja prihoda?')
              : tr('Obrisati izabrane nacrte?')
    if (!selected.value.length || !confirm(message)) return
    bulk.rows = selected.value.map(({ id, remaining, currency, revision, proforma }) => ({
        proforma,
        id,
        remaining,
        currency,
        revision,
    }))
    bulk.post('/workspace/invoices/bulk', { preserveScroll: true, onSuccess: resetSelection })
}
</script>
<template>
    <Workspace :title="title">
        <div class="ledger">
            <header class="row">
                <div>
                    <h1>{{ title }}</h1>
                    <small
                        >{{ period }} · {{ filters.currency || tr('Sve valute') }} · {{ rows.total }}
                        {{ documentCount }}</small
                    >
                </div>
                <div class="row">
                    <label class="type-selector"
                        ><UiIcon name="folder" :size="16" />{{ tr('Dokumenti')
                        }}<UiIcon name="down" :size="14" /><select
                            :value="kind"
                            :aria-label="tr('Vrsta dokumenta')"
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
                                    ? tr('Po profakturama')
                                    : kind === 'credits'
                                      ? tr('Odobreno')
                                      : tr('Fakturisano')
                            }}</small
                        ><b
                            >{{ money(t.billed) }} <em>{{ t.currency }}</em></b
                        >
                    </div>
                    <div>
                        <small><UiIcon name="wallet" :size="16" />{{ tr('Naplaćeno') }}</small
                        ><b
                            >{{ money(t.collected) }} <em>{{ t.currency }}</em></b
                        >
                        <div
                            v-if="t.billed > 0 && t.collected >= 0"
                            class="paid-ring"
                            :style="{ '--paid': Math.min(100, share(t)) + '%' }"
                            :title="tr('Naplaćeno') + ' ' + share(t) + '%'"
                        >
                            <span>{{ share(t) }}%</span>
                        </div>
                    </div>
                    <div>
                        <small><UiIcon name="clock" :size="16" />{{ tr('Za naplatu') }}</small
                        ><b
                            >{{ money(t.billed - t.collected) }} <em>{{ t.currency }}</em></b
                        >
                    </div>
                </div>
            </div>
            <section class="ledger-card">
                <div class="ledger-tabs" :aria-label="tr('Status dokumenta')">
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
                            :aria-label="tr('Broj dokumenta, klijent ili PIB')"
                            ref="search"
                            type="search"
                            :placeholder="tr('Pretraži po broju, klijentu ili PIB-u')"
                            v-model="filter.q"
                            @input="debounce"
                        /><kbd v-if="!filter.q">/</kbd></label
                    >
                    <label class="month-picker"
                        ><UiIcon name="calendar" :size="16" /><span>{{ period }}</span
                        ><input
                            :aria-label="tr('Mesec izdavanja')"
                            type="month"
                            v-model="filter.month"
                            @change="clearPeriod('year')"
                            @click="openPicker"
                    /></label>
                    <select
                        :aria-label="tr('Godina izdavanja')"
                        v-model="filter.year"
                        @change="clearPeriod('month')"
                    >
                        <option value="">{{ tr('Sve godine') }}</option>
                        <option v-for="y in years" :key="y" :value="String(y)">{{ y }}</option>
                    </select>
                    <select v-model="filter.currency" :aria-label="tr('Valuta')" @change="apply">
                        <option value="">{{ tr('Sve valute') }}</option>
                        <option v-if="filter.currency?.includes(',')" :value="filter.currency">
                            {{ filter.currency.replaceAll(',', ' · ') }}
                        </option>
                        <option v-for="c in currencies" :key="c">{{ c }}</option>
                    </select>
                    <label class="ledger-sort"
                        ><UiIcon name="sort" :size="16" /><select
                            :aria-label="tr('Redosled')"
                            v-model="filter.sort"
                            @change="apply"
                        >
                            <option value="">{{ tr('Najnovije') }}</option>
                            <option value="oldest">{{ tr('Najstarije') }}</option>
                            <option value="due">{{ tr('Po dospeću') }}</option>
                            <option value="highest">{{ tr('Najveći iznos') }}</option>
                        </select></label
                    >
                    <Link
                        v-if="active"
                        :href="path(kind)"
                        :aria-label="tr('Ukloni filtere')"
                        :title="tr('Ukloni filtere')"
                        :data-label="tr('Ukloni filtere')"
                        ><UiIcon name="close"
                    /></Link>
                </form>
                <ListTools :area="kind" :columns="[tr('Broj'), tr('Izdata'), tr('Dospeće'), tr('Status')]">
                    <template #tools>
                        <div class="batch">
                            <button
                                v-if="!bulk.action"
                                :aria-expanded="advanced"
                                @click="advanced = !advanced"
                            >
                                {{ tr('Dodatni filteri') }} {{ advanced ? '−' : '+' }}
                            </button>
                            <template v-if="!bulk.action">
                                <button
                                    v-if="rows.data.some((r) => r.remaining)"
                                    @click="bulk.action = 'pay'"
                                >
                                    {{ tr('Grupna naplata') }}
                                </button>
                                <button
                                    v-if="rows.data.some((r) => r.proforma)"
                                    @click="bulk.action = 'proforma'"
                                >
                                    {{ tr('Plaćene profakture') }}
                                </button>
                                <button
                                    v-if="rows.data.some((r) => r.revision)"
                                    @click="bulk.action = 'delete'"
                                >
                                    {{ tr('Brisanje nacrta') }}
                                </button>
                            </template>
                            <template v-else>
                                <label
                                    ><input
                                        type="checkbox"
                                        :checked="checked.length === eligible.length"
                                        :indeterminate="!!checked.length && checked.length < eligible.length"
                                        @change="
                                            checked = $event.target.checked ? eligible.map((r) => r.id) : []
                                        "
                                    />
                                    {{ tr('Sve dostupne na strani (') }}{{ eligible.length }})</label
                                >
                                <template v-if="bulk.action === 'pay'">
                                    <label
                                        >{{ tr('Datum uplate') }}
                                        <input type="date" :max="today" v-model="bulk.date"
                                    /></label>
                                    <strong>{{ sums }}</strong>
                                </template>
                                <strong v-if="bulk.action === 'proforma'">{{
                                    tr('Samo promena statusa, bez knjiženja prihoda.')
                                }}</strong>
                                <button @click="resetSelection" :disabled="bulk.processing">
                                    {{ tr('Odustani') }}
                                </button>
                                <button
                                    :class="bulk.action === 'delete' ? 'danger' : 'primary'"
                                    :disabled="
                                        bulk.processing ||
                                        !checked.length ||
                                        (bulk.action === 'pay' && (!bulk.date || bulk.date > today))
                                    "
                                    @click="submitBulk"
                                >
                                    {{ modes[bulk.action] }} ({{ checked.length }})
                                </button>
                                <div role="alert" v-if="bulk.hasErrors">
                                    {{ Object.values(bulk.errors).join(' ') }}
                                </div>
                            </template>
                        </div>
                        <div v-if="advanced && !bulk.action" class="batch">
                            <strong>{{ tr('Status') }}</strong>
                            <label v-for="(text, key) in states" :key="key"
                                ><input
                                    type="checkbox"
                                    :checked="filter.states?.split(',').includes(key)"
                                    @change="toggle('states', key)"
                                />{{ text }}</label
                            >
                            <div class="batch-currencies">
                                <strong>{{ tr('Valute') }}</strong
                                ><label v-for="c in currencies" :key="c"
                                    ><input
                                        type="checkbox"
                                        :checked="filter.currency?.split(',').includes(c)"
                                        @change="toggle('currency', c)"
                                    />{{ c }}</label
                                >
                            </div>
                        </div>
                    </template>
                    <div class="ledger-head" :class="{ picking: bulk.action }" v-if="rows.total">
                        <span>{{ tr('Klijent') }}</span
                        ><span>{{ tr('Broj') }}</span
                        ><span>{{ tr('Izdata') }}</span
                        ><span>{{ tr('Dospeće') }}</span
                        ><span>{{ tr('Status') }}</span
                        ><span>{{ bulk.action === 'pay' ? tr('Preostalo') : tr('Iznos') }}</span>
                    </div>
                    <div v-for="row in rows.data" :key="row.id" class="ledger-row">
                        <input
                            v-if="bulk.action"
                            class="pick"
                            type="checkbox"
                            :aria-label="tr('Izaberi') + ' ' + row.invoice_number"
                            :disabled="!eligible.includes(row) || bulk.processing"
                            :value="row.id"
                            v-model="checked"
                        />
                        <Link class="entry" :href="'/workspace/invoices/' + row.id">
                            <div class="ledger-name">
                                <i :data-tone="(row.client?.charCodeAt(0) || 0) % 5">{{
                                    initials(row.client)
                                }}</i
                                ><strong :title="row.client">{{ row.client || tr('Bez klijenta') }}</strong>
                            </div>
                            <span class="ledger-no"
                                >{{ row.invoice_number
                                }}<small v-if="kind === 'invoices-overview'">{{
                                    titles[row.invoice_document_type]
                                }}</small
                                ><small v-if="row.sef">SEF · {{ row.sef }}</small></span
                            >
                            <span class="ledger-issued">{{ date(row.issue_date) }}</span>
                            <span
                                class="ledger-due"
                                :data-label="tr('Dospeće') + ' · '"
                                :class="{ late: row.late }"
                                >{{ date(row.due_date) }}</span
                            >
                            <span class="ledger-state"
                                ><b class="pill" :class="[row.status, { late: row.late }]">{{
                                    state(row)
                                }}</b></span
                            >
                            <strong class="ledger-amount"
                                >{{
                                    money(
                                        bulk.action === 'pay' && row.remaining
                                            ? row.remaining / 100
                                            : (row.net_amount ?? row.amount),
                                    )
                                }}
                                <em>{{ row.currency }}</em></strong
                            >
                        </Link>
                        <a
                            class="quick-pdf"
                            :href="'/invoices/' + row.id + '/download'"
                            target="_blank"
                            rel="noopener"
                            :aria-label="tr('Preuzmi PDF') + ' ' + row.invoice_number"
                            :title="tr('Preuzmi PDF')"
                            ><UiIcon name="download" :size="16"
                        /></a>
                    </div>
                </ListTools>
                <div class="ledger-empty" v-if="!rows.total">
                    <UiIcon name="bill" :size="28" />
                    <h2>{{ active ? tr('Nema dokumenata za ovaj izbor') : tr('Još nema dokumenata') }}</h2>
                    <Link v-if="active" :href="path(kind)">{{ tr('Ukloni filtere') }}</Link
                    ><Link v-else :href="createUrl">{{ createLabel }} →</Link>
                </div>
                <div class="row ledger-pages" v-else>
                    <span>{{ rows.from }}–{{ rows.to }} {{ tr('od') }} {{ rows.total }}</span>
                    <div class="row">
                        <Link v-if="rows.prev_page_url" class="action" :href="rows.prev_page_url"
                            ><UiIcon name="back" :size="15" />{{ tr('Prethodna') }}</Link
                        ><Link v-if="rows.next_page_url" class="action" :href="rows.next_page_url"
                            >{{ tr('Sledeća') }}<UiIcon name="arrow" :size="15"
                        /></Link>
                    </div>
                </div>
            </section>
        </div>
    </Workspace>
</template>
