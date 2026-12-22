<script setup>
import { router as guideRouter } from '@inertiajs/vue3'
function finishGuide() {
    guideRouter.post('/admin/preferences', { guide: true })
}
import { computed, ref, watch } from 'vue'
import Workspace from './Workspace.vue'
import RevenueChart from './RevenueChart.vue'
import UiIcon from './UiIcon.vue'
import { state, date } from './invoiceDisplay'
import './dashboard.css'
const props = defineProps({
    viewerId: Number,
    guide: Boolean,
    guideProgress: Object,
    needsFirstInvoice: Boolean,
    company: String,
    today: String,
    monthly: Array,
    limits: Array,
    tax: Object,
    billed: [Array, Object],
    issuedCount: Number,
    outstanding: [Array, Object],
    openCount: Number,
    overdue: [Array, Object],
    late: Number,
    drafts: Number,
    pending: Number,
    recent: Array,
})
const steps = computed(() => [
    { name: 'Podaci firme', done: props.guideProgress?.company, url: '/admin/company-info' },
    { name: 'Bankovni račun', done: props.guideProgress?.account, url: '/admin/bank-accounts' },
    {
        name: 'Klijent',
        done: props.guideProgress?.client,
        url: props.guideProgress?.client ? '/admin/clients' : '/admin/clients/create',
    },
    {
        name: 'Prva faktura',
        done: !props.needsFirstInvoice,
        url: props.needsFirstInvoice
            ? props.drafts
                ? '/workspace/invoices?status=draft'
                : '/workspace/invoices/new'
            : '/workspace/invoices',
    },
])
const [year, m, day] = props.today.split('-').map(Number)
const monthName = 'januar februar mart april maj jun jul avgust septembar oktobar novembar decembar'.split(
    ' ',
)[m - 1]
const monthLocative =
    'januaru februaru martu aprilu maju junu julu avgustu septembru oktobru novembru decembru'.split(' ')[
        m - 1
    ]
const monthUrl = '/workspace/invoices?month=' + props.today.slice(0, 7)
const taxUrl = '/admin/tax-obligations'
const format = (n) => Number(n).toLocaleString('sr-Latn-RS', { maximumFractionDigits: 2 })
const displays = (amounts) =>
    Object.entries(amounts)
        .map(([currency, value]) => format(value) + ' ' + currency)
        .join(' · ')
const names = {
    graph: 'Promet u ' + year + '.',
    limits: 'Limiti prometa',
    bills: 'Poslednje fakture',
    tasks: 'Za danas',
}
const storageKey = 'workspace-dashboard-' + props.viewerId
const defaults = () => ({ order: Object.keys(names), hidden: [] })
const settings = ref(defaults())
try {
    const saved = JSON.parse(
        localStorage.getItem(storageKey) ?? localStorage.getItem('finance-v6-' + props.viewerId),
    )
    if (saved && saved.order.length === 4 && new Set(saved.order).size === 4 && Array.isArray(saved.hidden)) {
        const order = saved.order.map((k) => ({ chart: 'graph', recent: 'bills' })[k] ?? k)
        if (order.every((k) => Object.hasOwn(names, k)) && new Set(order).size === 4)
            settings.value = {
                order,
                hidden: saved.hidden.map((k) => ({ chart: 'graph', recent: 'bills' })[k] ?? k),
            }
    }
} catch {}
watch(
    settings,
    (x) => {
        try {
            localStorage.setItem(storageKey, JSON.stringify(x))
        } catch {}
    },
    { deep: true },
)
const visible = computed(() => {
    const keys = settings.value.order.filter((k) => !settings.value.hidden.includes(k))
    keys.splice(keys.length < 2 ? 0 : 2, 0, 'summary')
    return keys
})
function move(index, delta) {
    const list = settings.value.order
    list.splice(index + delta, 0, list.splice(index, 1)[0])
}
const invoiceCount = (n) =>
    n + ' ' + (n % 10 >= 2 && n % 10 <= 4 && ![12, 13, 14].includes(n % 100) ? 'fakture' : 'faktura')
const summaries = [
    {
        icon: 'bill',
        title: 'Fakturisano u ' + monthLocative,
        values: props.billed,
        detail: invoiceCount(props.issuedCount),
        href: monthUrl,
    },
    {
        icon: 'clock',
        title: 'Za naplatu',
        values: props.outstanding,
        detail: 'Otvorene fakture (' + props.openCount + ')',
        href: '/workspace/invoices?status=open',
    },
    {
        icon: 'tax',
        title: 'Obaveze za ' + monthName,
        values: props.tax.due,
        empty: !props.tax.count,
        detail: props.tax.count
            ? props.tax.paid + ' od ' + props.tax.count + ' plaćeno'
            : 'Pogledaj poreski kalendar',
        href: taxUrl,
    },
]
const tasks = [
    props.late && {
        icon: 'clock',
        title: 'Kašnjenje uplate',
        text: displays(props.overdue),
        href: '/workspace/invoices?status=late',
    },
    props.tax.paid < props.tax.count && {
        icon: 'tax',
        title: 'Proveri obaveze za ' + monthName,
        text: displays(props.tax.due) + ' za uplatu',
        href: taxUrl,
    },
    props.drafts && {
        icon: 'file',
        title: 'Nastavi rad na nacrtima',
        text: 'Nacrti faktura (' + props.drafts + ')',
        href: '/workspace/invoices?status=draft',
    },
    props.pending && {
        icon: 'check',
        title: 'Otvorena zaduženja',
        text: 'Preostalo ' + props.pending,
        href: '/admin/obligations',
    },
].filter(Boolean)
const dialog = ref()
const mode = ref('')
const amount = ref(null)
function show(which) {
    mode.value = which
    if (!dialog.value.open) dialog.value.showModal()
}
const valid = computed(
    () =>
        typeof amount.value === 'number' &&
        amount.value >= 0 &&
        Number.isSafeInteger(Math.round(amount.value * 100)),
)
const delta = computed(() => (mode.value === 'simulate' && valid.value ? Math.round(amount.value * 100) : 0))
function balance(v) {
    if (v === 0) return 'Limit dostignut'
    return (v < 0 ? 'Preko limita za ' : 'Preostaje ') + format(Math.abs(v) / 100) + ' RSD'
}
</script>
<template>
    <Workspace title="Pregled finansija">
        <div class="dashboard">
            <header class="row dash-title">
                <div>
                    <h1>Pregled finansija</h1>
                    <small>{{ company }} · {{ day }}. {{ monthName }} {{ year }}.</small>
                </div>
                <div class="row">
                    <button @click="show('settings')"><UiIcon name="settings" :size="16" />Prilagodi</button>
                    <a class="action primary" href="/workspace/invoices/new"
                        ><UiIcon name="plus" />Nova faktura</a
                    >
                </div>
            </header>
            <section v-if="guide" class="dash-card first-guide">
                <div class="row">
                    <div>
                        <h2>Vodič do prve fakture</h2>
                        <small
                            >Gotovo {{ steps.filter((step) => step.done).length }} od
                            {{ steps.length }} koraka</small
                        >
                    </div>
                    <button aria-label="Zatvori vodič" title="Zatvori vodič" @click="finishGuide">
                        <UiIcon name="close" />
                    </button>
                </div>
                <div class="guide-steps">
                    <a
                        v-for="(step, i) in steps"
                        :key="step.url"
                        :href="step.url"
                        :class="{ complete: step.done }"
                        :aria-current="steps.findIndex((item) => !item.done) === i ? 'step' : null"
                        ><b
                            ><UiIcon v-if="step.done" name="check" :size="15" /><template v-else>{{
                                i + 1
                            }}</template></b
                        >{{ step.name }}<UiIcon name="arrow" :size="15"
                    /></a>
                </div>
            </section>
            <div class="dashboard-grid">
                <template v-for="key in visible" :key="key">
                    <RevenueChart v-if="key === 'graph'" :monthly="monthly" :year="year" :month="m - 1" />
                    <section class="dash-card limit-card" v-if="key === 'limits'">
                        <div class="row">
                            <h2>Limiti prometa</h2>
                            <button class="text-btn" @click="show('limits')">
                                Obračun <UiIcon name="out" :size="14" />
                            </button>
                        </div>
                        <div
                            v-for="[name, period, cap, used] in limits"
                            :key="name"
                            class="dash-limit"
                            :class="{ over: used >= cap }"
                        >
                            <div class="row">
                                <b>{{ name }}</b
                                ><small>{{ format((used / cap) * 100) }}%</small>
                            </div>
                            <div class="meter">
                                <i
                                    :style="{ width: Math.max(0, Math.min((used / cap) * 100, 100)) + '%' }"
                                ></i>
                            </div>
                            <strong
                                >{{ format(Math.abs(cap - used) / 100) }}
                                <small>RSD {{ used > cap ? 'preko limita' : 'preostalo' }}</small></strong
                            >
                            <small>{{ period }} · od {{ format(cap / 100) }} RSD</small>
                        </div>
                        <div class="row limit-bottom">
                            <small>Pre izdavanja fakture</small
                            ><button @click="show('simulate')">
                                Simuliraj iznos <UiIcon name="out" :size="13" />
                            </button>
                        </div>
                    </section>
                    <section v-if="key === 'summary'" class="dash-card dash-summary">
                        <a v-for="item in summaries" :key="item.icon" :href="item.href">
                            <small><UiIcon :name="item.icon" :size="16" />{{ item.title }}</small>
                            <strong v-if="item.empty">Nema naloga</strong>
                            <strong
                                v-else
                                v-for="(value, currency) in Object.keys(item.values).length
                                    ? item.values
                                    : { RSD: 0 }"
                                :key="currency"
                                >{{ format(value) }} <small>{{ currency }}</small></strong
                            >
                            <span>{{ item.detail }} <UiIcon name="arrow" :size="14" /></span>
                        </a>
                    </section>
                    <section v-if="key === 'bills'" class="dash-card recent">
                        <div class="row">
                            <h2>Poslednje fakture</h2>
                            <a class="text-btn" href="/workspace/invoices"
                                >Sve fakture <UiIcon name="arrow" :size="15"
                            /></a>
                        </div>
                        <a class="dash-invoice" v-for="bill in recent" :key="bill.id" :href="bill.url">
                            <span
                                >{{ bill.client || 'Bez klijenta'
                                }}<small>{{ bill.invoice_number }}</small></span
                            >
                            <span class="pill" :class="[bill.status, { late: bill.late }]">{{
                                state(bill)
                            }}</span>
                            <b>{{ format(bill.net_amount ?? bill.amount) }} {{ bill.currency }}</b>
                        </a>
                        <div v-if="!recent.length" class="dash-empty">
                            <UiIcon name="bill" :size="26" /><strong>Još nema faktura</strong
                            ><a href="/workspace/invoices/new">Napravi prvu fakturu →</a>
                        </div>
                    </section>
                    <section v-if="key === 'tasks'" class="dash-card tasks">
                        <div class="row">
                            <h2>Za danas</h2>
                            <small>{{ day }}. {{ monthName }}</small>
                        </div>
                        <a v-for="task in tasks" :key="task.icon" class="dash-task" :href="task.href">
                            <i><UiIcon :name="task.icon" /></i
                            ><span
                                >{{ task.title }}<small>{{ task.text }}</small></span
                            ><UiIcon name="arrow" :size="16" />
                        </a>
                        <div class="dash-empty" v-if="!tasks.length">
                            <UiIcon name="check" :size="26" /><strong>Sve je rešeno za danas.</strong
                            ><a href="/admin/obligations">Pogledaj zaduženja →</a>
                        </div>
                    </section>
                </template>
            </div>
            <dialog
                ref="dialog"
                class="dash-dialog"
                aria-labelledby="drawer-title"
                @click.self="dialog.close()"
            >
                <div>
                    <div class="row">
                        <h2 id="drawer-title">
                            {{
                                mode === 'settings'
                                    ? 'Prilagodi pregled'
                                    : mode === 'simulate'
                                      ? 'Simuliraj novu fakturu'
                                      : 'Obračun limita'
                            }}
                        </h2>
                        <button @click="dialog.close()" aria-label="Zatvori"><UiIcon name="close" /></button>
                    </div>
                    <template v-if="mode === 'settings'">
                        <p>Izaberi sekcije i njihov redosled. Osnovni iznosi ostaju vidljivi.</p>
                        <div v-for="(key, i) in settings.order" :key="key" class="dash-option row">
                            <label
                                ><input
                                    type="checkbox"
                                    :checked="!settings.hidden.includes(key)"
                                    @change="
                                        settings.hidden = $event.target.checked
                                            ? settings.hidden.filter((k) => k !== key)
                                            : [...settings.hidden, key]
                                    "
                                />{{ names[key] }}</label
                            >
                            <div class="row">
                                <button
                                    :disabled="i === 0"
                                    :aria-label="'Pomeri gore ' + names[key]"
                                    @click="move(i, -1)"
                                >
                                    ↑</button
                                ><button
                                    :disabled="i === 3"
                                    :aria-label="'Pomeri dole ' + names[key]"
                                    @click="move(i, 1)"
                                >
                                    ↓
                                </button>
                            </div>
                        </div>
                        <div class="row drawer-end">
                            <button @click="settings = defaults()">Vrati početni raspored</button
                            ><button class="primary" @click="dialog.close()">Gotovo</button>
                        </div>
                    </template>
                    <template v-else>
                        <p>
                            Promet domaćih klijenata prema datumu izdavanja. Nacrti nisu uključeni. Obračun za
                            {{ date(today) }}
                        </p>
                        <label v-if="mode === 'simulate'"
                            >Iznos nove fakture u RSD<input
                                type="number"
                                min="0"
                                step="0.01"
                                v-model="amount"
                                placeholder="0,00"
                            /><small>Procena za danas, bez čuvanja fakture.</small></label
                        >
                        <p v-if="mode === 'simulate' && amount && !valid" role="alert">
                            Unesi pozitivan iznos.
                        </p>
                        <div v-for="[name, period, cap, used] in limits" class="dash-option" :key="name">
                            <b>{{ name }}</b
                            ><small
                                >{{ period }} · {{ format((used + delta) / 100) }} od
                                {{ format(cap / 100) }} RSD</small
                            >
                            <strong :class="{ late: used + delta > cap }">{{
                                balance(cap - used - delta)
                            }}</strong>
                        </div>
                        <div class="row drawer-end">
                            <button v-if="mode === 'limits'" @click="show('simulate')">
                                Simuliraj iznos
                            </button>
                            <button v-else @click="show('limits')">Obračun limita</button>
                            <a class="action primary" href="/workspace/invoices/new">Nova faktura →</a>
                        </div>
                        <a href="/admin/analytics" class="text-btn">Projekcija za drugi datum ↗</a>
                    </template>
                </div>
            </dialog>
        </div>
    </Workspace>
</template>
