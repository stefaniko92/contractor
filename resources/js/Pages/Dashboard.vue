<script setup>
import { tr, formatLocale, plural } from '../locale'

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
    { name: tr('Podaci firme'), done: props.guideProgress?.company, url: '/admin/company-info' },
    { name: tr('Bankovni račun'), done: props.guideProgress?.account, url: '/admin/bank-accounts' },
    {
        name: tr('Klijent'),
        done: props.guideProgress?.client,
        url: props.guideProgress?.client ? '/admin/clients' : '/admin/clients/create',
    },
    {
        name: tr('Prva faktura'),
        done: !props.needsFirstInvoice,
        url: props.needsFirstInvoice
            ? props.drafts
                ? '/workspace/invoices?status=draft'
                : '/workspace/invoices/new'
            : '/workspace/invoices',
    },
])
const [year, m, day] = props.today.split('-').map(Number)
const monthName = tr(
    'januar februar mart april maj jun jul avgust septembar oktobar novembar decembar',
).split(' ')[m - 1]
const monthLocative = tr(
    'januaru februaru martu aprilu maju junu julu avgustu septembru oktobru novembru decembru',
).split(' ')[m - 1]
const monthUrl = '/workspace/invoices?month=' + props.today.slice(0, 7)
const taxUrl = '/admin/tax-obligations'
const format = (n) => Number(n).toLocaleString(formatLocale, { maximumFractionDigits: 2 })
const displays = (amounts) =>
    Object.entries(amounts)
        .map(([currency, value]) => format(value) + ' ' + currency)
        .join(' · ')
const names = {
    graph: tr('Promet u') + ' ' + year + '.',
    limits: tr('Limiti prometa'),
    bills: tr('Poslednje fakture'),
    tasks: tr('Za danas'),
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
const invoiceCount = (n) => n + ' ' + plural(n, tr('jedna faktura'), tr('dve fakture'), tr('pet faktura'))
const summaries = [
    {
        icon: 'bill',
        title: tr('Fakturisano u') + ' ' + monthLocative,
        values: props.billed,
        detail: invoiceCount(props.issuedCount),
        href: monthUrl,
    },
    {
        icon: 'clock',
        title: tr('Za naplatu'),
        values: props.outstanding,
        detail: tr('Otvorene fakture (') + props.openCount + ')',
        href: '/workspace/invoices?status=open',
    },
    {
        icon: 'tax',
        title: tr('Obaveze za') + ' ' + monthName,
        values: props.tax.due,
        empty: !props.tax.count,
        detail: props.tax.count
            ? props.tax.paid + (' ' + tr('od') + ' ') + props.tax.count + (' ' + tr('plaćeno'))
            : tr('Pogledaj poreski kalendar'),
        href: taxUrl,
    },
]
const tasks = [
    props.late && {
        icon: 'clock',
        title: tr('Kašnjenje uplate'),
        text: displays(props.overdue),
        href: '/workspace/invoices?status=late',
    },
    props.tax.paid < props.tax.count && {
        icon: 'tax',
        title: tr('Proveri obaveze za') + ' ' + monthName,
        text: displays(props.tax.due) + (' ' + tr('za uplatu')),
        href: taxUrl,
    },
    props.drafts && {
        icon: 'file',
        title: tr('Nastavi rad na nacrtima'),
        text: tr('Nacrti faktura (') + props.drafts + ')',
        href: '/workspace/invoices?status=draft',
    },
    props.pending && {
        icon: 'check',
        title: tr('Otvorena zaduženja'),
        text: tr('Preostalo') + ' ' + props.pending,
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
    if (v === 0) return tr('Limit dostignut')
    return (v < 0 ? tr('Preko limita za') + ' ' : tr('Preostaje') + ' ') + format(Math.abs(v) / 100) + ' RSD'
}
</script>
<template>
    <Workspace :title="tr('Pregled finansija')">
        <div class="dashboard">
            <header class="row dash-title">
                <div>
                    <h1>{{ tr('Pregled finansija') }}</h1>
                    <small>{{ company }} · {{ day }}. {{ monthName }} {{ year }}.</small>
                </div>
                <div class="row">
                    <button @click="show('settings')">
                        <UiIcon name="settings" :size="16" />{{ tr('Prilagodi') }}
                    </button>
                    <a class="action primary" href="/workspace/invoices/new"
                        ><UiIcon name="plus" />{{ tr('Nova faktura') }}</a
                    >
                </div>
            </header>
            <section v-if="guide" class="dash-card first-guide">
                <div class="row">
                    <div>
                        <h2>{{ tr('Vodič do prve fakture') }}</h2>
                        <small
                            >{{ tr('Gotovo') }} {{ steps.filter((step) => step.done).length }} {{ tr('od') }}
                            {{ steps.length }} {{ tr('koraka') }}</small
                        >
                    </div>
                    <button
                        :aria-label="tr('Zatvori vodič')"
                        :title="tr('Zatvori vodič')"
                        @click="finishGuide"
                    >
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
                            <h2>{{ tr('Limiti prometa') }}</h2>
                            <button class="text-btn" @click="show('limits')">
                                {{ tr('Obračun') }} <UiIcon name="out" :size="14" />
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
                                <small
                                    >RSD {{ used > cap ? tr('preko limita') : tr('preostalo') }}</small
                                ></strong
                            >
                            <small>{{ period }} {{ tr('· od') }} {{ format(cap / 100) }} RSD</small>
                        </div>
                        <div class="row limit-bottom">
                            <small>{{ tr('Pre izdavanja fakture') }}</small
                            ><button @click="show('simulate')">
                                {{ tr('Simuliraj iznos') }} <UiIcon name="out" :size="13" />
                            </button>
                        </div>
                    </section>
                    <section v-if="key === 'summary'" class="dash-card dash-summary">
                        <a v-for="item in summaries" :key="item.icon" :href="item.href">
                            <small><UiIcon :name="item.icon" :size="16" />{{ item.title }}</small>
                            <strong v-if="item.empty">{{ tr('Nema naloga') }}</strong>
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
                            <h2>{{ tr('Poslednje fakture') }}</h2>
                            <a class="text-btn" href="/workspace/invoices"
                                >{{ tr('Sve fakture') }} <UiIcon name="arrow" :size="15"
                            /></a>
                        </div>
                        <a class="dash-invoice" v-for="bill in recent" :key="bill.id" :href="bill.url">
                            <span
                                >{{ bill.client || tr('Bez klijenta')
                                }}<small>{{ bill.invoice_number }}</small></span
                            >
                            <span class="pill" :class="[bill.status, { late: bill.late }]">{{
                                state(bill)
                            }}</span>
                            <b>{{ format(bill.net_amount ?? bill.amount) }} {{ bill.currency }}</b>
                        </a>
                        <div v-if="!recent.length" class="dash-empty">
                            <UiIcon name="bill" :size="26" /><strong>{{ tr('Još nema faktura') }}</strong
                            ><a href="/workspace/invoices/new">{{ tr('Napravi prvu fakturu →') }}</a>
                        </div>
                    </section>
                    <section v-if="key === 'tasks'" class="dash-card tasks">
                        <div class="row">
                            <h2>{{ tr('Za danas') }}</h2>
                            <small>{{ day }}. {{ monthName }}</small>
                        </div>
                        <a v-for="task in tasks" :key="task.icon" class="dash-task" :href="task.href">
                            <i><UiIcon :name="task.icon" /></i
                            ><span
                                >{{ task.title }}<small>{{ task.text }}</small></span
                            ><UiIcon name="arrow" :size="16" />
                        </a>
                        <div class="dash-empty" v-if="!tasks.length">
                            <UiIcon name="check" :size="26" /><strong>{{
                                tr('Sve je rešeno za danas.')
                            }}</strong
                            ><a href="/admin/obligations">{{ tr('Pogledaj zaduženja →') }}</a>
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
                                    ? tr('Prilagodi pregled')
                                    : mode === 'simulate'
                                      ? tr('Simuliraj novu fakturu')
                                      : tr('Obračun limita')
                            }}
                        </h2>
                        <button @click="dialog.close()" :aria-label="tr('Zatvori')">
                            <UiIcon name="close" />
                        </button>
                    </div>
                    <template v-if="mode === 'settings'">
                        <p>{{ tr('Izaberi sekcije i njihov redosled. Osnovni iznosi ostaju vidljivi.') }}</p>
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
                                    :aria-label="tr('Pomeri gore') + ' ' + names[key]"
                                    @click="move(i, -1)"
                                >
                                    ↑</button
                                ><button
                                    :disabled="i === 3"
                                    :aria-label="tr('Pomeri dole') + ' ' + names[key]"
                                    @click="move(i, 1)"
                                >
                                    ↓
                                </button>
                            </div>
                        </div>
                        <div class="row drawer-end">
                            <button @click="settings = defaults()">{{ tr('Vrati početni raspored') }}</button
                            ><button class="primary" @click="dialog.close()">{{ tr('Gotovo') }}</button>
                        </div>
                    </template>
                    <template v-else>
                        <p>
                            {{
                                tr(
                                    'Promet domaćih klijenata prema datumu izdavanja. Nacrti nisu uključeni. Obračun za',
                                )
                            }}
                            {{ date(today) }}
                        </p>
                        <label v-if="mode === 'simulate'"
                            >{{ tr('Iznos nove fakture u RSD')
                            }}<input
                                type="number"
                                min="0"
                                step="0.01"
                                v-model="amount"
                                placeholder="0,00"
                            /><small>{{ tr('Procena za danas, bez čuvanja fakture.') }}</small></label
                        >
                        <p v-if="mode === 'simulate' && amount && !valid" role="alert">
                            {{ tr('Unesi pozitivan iznos.') }}
                        </p>
                        <div v-for="[name, period, cap, used] in limits" class="dash-option" :key="name">
                            <b>{{ name }}</b
                            ><small
                                >{{ period }} · {{ format((used + delta) / 100) }} {{ tr('od') }}
                                {{ format(cap / 100) }} RSD</small
                            >
                            <strong :class="{ late: used + delta > cap }">{{
                                balance(cap - used - delta)
                            }}</strong>
                        </div>
                        <div class="row drawer-end">
                            <button v-if="mode === 'limits'" @click="show('simulate')">
                                {{ tr('Simuliraj iznos') }}
                            </button>
                            <button v-else @click="show('limits')">{{ tr('Obračun limita') }}</button>
                            <a class="action primary" href="/workspace/invoices/new">{{
                                tr('Nova faktura →')
                            }}</a>
                        </div>
                        <a href="/admin/analytics" class="text-btn">{{
                            tr('Projekcija za drugi datum ↗')
                        }}</a>
                    </template>
                </div>
            </dialog>
        </div>
    </Workspace>
</template>
