<script setup>
import { tr } from '../locale'

import { ref, computed } from 'vue'
import { router } from '@inertiajs/vue3'
import axios from 'axios'
import Workspace from './Workspace.vue'
import RevenueChart from './RevenueChart.vue'
import Files from './Files.vue'
import UiIcon from './UiIcon.vue'
import { date as displayDate, money } from './invoiceDisplay'
import './dashboard.css'
import './business.css'
import './finance.css'
const p = defineProps({
    report: Object,
    today: String,
    year: Number,
    taxes: Array,
    files: Array,
    monthly: Array,
    projection: Object,
    date: String,
    rates: [Array, Object],
})
const title = p.taxes ? tr('Poreske obaveze') : p.projection ? tr('Analitika') : tr('Kursna lista')
const now = p.today ? new Date(p.today + 'T12:00:00') : new Date(),
    resolutions = ref(!p.taxes?.length),
    month = ref(p.year === now.getFullYear() ? now.getMonth() + 1 : 0),
    qr = ref({}),
    dates = ref({})
const period = ref(new URLSearchParams(location.search).get('period') || 'year')
const start = ref(new URLSearchParams(location.search).get('dateFrom') || '')
const end = ref(new URLSearchParams(location.search).get('dateTo') || '')
function project(date) {
    if (date)
        router.get(
            '/admin/analytics',
            { ...Object.fromEntries(new URLSearchParams(location.search)), date },
            { preserveScroll: true },
        )
}
function reportFor(date) {
    router.get('/admin/analytics', { period: period.value, dateFrom: start.value, dateTo: end.value, date })
}
const list = computed(() => p.taxes.filter((t) => !month.value || Number(t.month) === month.value))
const currency = (n) => money(n) + ' RSD'
const late = (t) => t.status !== 'paid' && t.due_date && t.due_date < p.today
const total = (filter) => currency(list.value.filter(filter).reduce((v, t) => v + Number(t.amount), 0))
const months = tr(
    'Sve Januar Februar Mart April Maj Jun Jul Avgust Septembar Oktobar Novembar Decembar',
).split(' ')
const amounts = {
    invoiced: [tr('Fakturisano'), 'bill'],
    paid: [tr('Naplaćeno'), 'check'],
    outstanding: [tr('Za naplatu'), 'wallet'],
    overdue: [tr('Kasni'), 'clock'],
}
const pending = ref(null)
async function show(id) {
    if (qr.value[id]) {
        delete qr.value[id]
        return
    }
    try {
        qr.value[id] = (await axios.get('/admin/tax-obligations/' + id + '/qr')).data
    } catch {
        qr.value[id] = 'error'
    }
}
function toggle(t) {
    if (pending.value) return
    pending.value = t.id
    router.post(
        '/admin/tax-obligations/' + t.id,
        { paid: t.status !== 'paid', date: dates.value[t.id] },
        {
            preserveScroll: true,
            onSuccess: () => {
                delete qr.value[t.id]
                delete dates.value[t.id]
            },
            onFinish: () => (pending.value = null),
        },
    )
}
</script>
<template>
    <Workspace :title="title"
        ><div class="stack">
            <div v-if="taxes" class="finance-view">
                <header class="row business-heading">
                    <div>
                        <h1>{{ title }}</h1>
                        <small
                            >{{ month ? months[month] : tr('Cela godina') }} {{ year
                            }}{{ tr('. · Pregled zaduženja i uplata') }}</small
                        >
                    </div>
                    <div class="actions">
                        <select
                            :aria-label="tr('Godina')"
                            :value="year"
                            @change="router.get('/admin/tax-obligations', { year: $event.target.value })"
                        >
                            <option v-for="i in 21" :key="i">{{ now.getFullYear() + 2 - i }}</option>
                        </select>
                        <button
                            class="primary"
                            :aria-expanded="resolutions"
                            @click="resolutions = !resolutions"
                        >
                            <UiIcon name="folder" :size="17" />{{ tr('Rešenja (') }}{{ files.length }})
                        </button>
                    </div>
                </header>
                <Files v-show="resolutions" area="tax-obligations" :rows="files" :year="year" />
                <div class="months">
                    <button
                        v-for="(name, i) in months"
                        :key="i"
                        :aria-label="name"
                        :aria-pressed="month === i"
                        @click="month = i"
                    >
                        {{ name.slice(0, 3)
                        }}<i
                            v-if="i && taxes.some((t) => Number(t.month) === i && late(t))"
                            :title="tr('Ima obaveza u kašnjenju')"
                        />
                    </button>
                </div>
                <div class="overview-strip">
                    <div>
                        <span><UiIcon name="wallet" />{{ tr('Za uplatu') }}</span
                        ><strong>{{ total((t) => t.status !== 'paid') }}</strong>
                    </div>
                    <div>
                        <span><UiIcon name="check" />{{ tr('Plaćeno') }}</span
                        ><strong>{{ total((t) => t.status === 'paid') }}</strong>
                    </div>
                    <div>
                        <span><UiIcon name="clock" />{{ tr('U kašnjenju') }}</span
                        ><strong :class="{ arrears: list.some(late) }">{{ total(late) }}</strong>
                    </div>
                </div>
                <section class="tax-list">
                    <div class="row">
                        <h2>{{ month ? months[month] : tr('Sve obaveze') }} · {{ year }}</h2>
                        <small
                            >{{ tr('Plaćeno') }} {{ list.filter((t) => t.status === 'paid').length }}
                            {{ tr('od') }} {{ list.length }}</small
                        >
                    </div>
                    <div class="empty" v-if="!list.length">{{ tr('Nema obaveza za ovaj period.') }}</div>
                    <details v-for="t in list" :key="t.id" class="tax-item">
                        <summary>
                            <div class="payment-title">
                                <UiIcon :name="t.status === 'paid' ? 'check' : 'tax'" />
                                <div>
                                    <b>{{ t.description || t.type }}</b
                                    ><small
                                        >{{ tr('Rok') }} {{ displayDate(t.due_date) }}
                                        {{
                                            t.paid_at
                                                ? ' ' + tr('· Plaćeno') + ' ' + displayDate(t.paid_at)
                                                : ''
                                        }}</small
                                    >
                                </div>
                            </div>
                            <span
                                class="payment-status"
                                :class="{ settled: t.status === 'paid', expired: late(t) }"
                                >{{
                                    t.status === 'paid'
                                        ? tr('Plaćeno')
                                        : late(t)
                                          ? tr('Kasni')
                                          : tr('Za uplatu')
                                }}</span
                            >
                            <strong>{{ currency(t.amount) }}</strong
                            ><span class="payment-open"
                                >{{ t.status === 'paid' ? tr('Detalji') : tr('Uplata') }}
                                <UiIcon name="down" :size="15"
                            /></span>
                        </summary>
                        <div class="payment-body stack">
                            <div class="payment-info">
                                <div
                                    v-for="(label, key) in {
                                        payment_recipient_account: tr('Račun primaoca'),
                                        payment_code: tr('Šifra plaćanja'),
                                        payment_model: tr('Model'),
                                        payment_reference: tr('Poziv na broj'),
                                    }"
                                    :key="key"
                                >
                                    <small>{{ label }}</small
                                    >{{ t[key] || '—' }}
                                </div>
                            </div>
                            <div class="row">
                                <button v-if="t.status !== 'paid'" @click="show(t.id)">
                                    {{ qr[t.id] ? tr('Zatvori') : 'IPS QR' }}
                                </button>
                                <div class="actions">
                                    <label v-if="t.status !== 'paid'"
                                        >{{ tr('Datum uplate') }}<input type="date" v-model="dates[t.id]"
                                    /></label>
                                    <button
                                        :disabled="pending !== null"
                                        :class="{ primary: t.status !== 'paid' }"
                                        @click="toggle(t)"
                                    >
                                        {{
                                            t.status === 'paid'
                                                ? tr('Vrati u neplaćeno')
                                                : tr('Označi kao plaćeno')
                                        }}
                                    </button>
                                </div>
                            </div>
                            <div v-if="qr[t.id] === 'error'" role="alert">
                                {{ tr('QR kod nije dostupan.') }}
                            </div>
                            <img v-else-if="qr[t.id]" :src="qr[t.id]" :alt="tr('IPS QR za plaćanje')" />
                        </div>
                    </details>
                </section>
            </div>
            <div v-else-if="projection" class="finance-view">
                <header class="row business-heading">
                    <div>
                        <h1>{{ title }}</h1>
                        <small
                            >{{ displayDate(report.from) }} – {{ displayDate(report.to) }}
                            {{ tr('· Broj faktura') }} {{ report.invoice_count }}</small
                        >
                    </div>
                    <form class="actions period-filter" @submit.prevent="reportFor(date)">
                        <select :aria-label="tr('Period fakturisanja')" v-model="period">
                            <option value="year">{{ tr('Tekuća godina') }}</option>
                            <option v-for="d in [30, 90, 365]" :key="d" :value="d + '_days'">
                                {{ tr('Poslednjih') }} {{ d }} {{ tr('dana') }}
                            </option>
                            <option value="custom">{{ tr('Prilagođeni period') }}</option>
                        </select>
                        <template v-if="period === 'custom'"
                            ><input :aria-label="tr('Od')" type="date" required v-model="start" /><input
                                :aria-label="tr('Do')"
                                type="date"
                                :min="start"
                                required
                                v-model="end"
                        /></template>
                        <button class="primary">{{ tr('Primeni') }}</button>
                    </form>
                </header>
                <div class="overview-strip report-summary">
                    <div v-for="([label, icon], k) in amounts" :key="k">
                        <span><UiIcon :name="icon" />{{ label }}</span>
                        <strong
                            v-for="(sum, index) in report[k].split(' · ')"
                            :key="index"
                            :class="{
                                arrears: k === 'overdue' && report.overdue_count,
                                secondary: index || sum === tr('Nema podataka'),
                            }"
                            >{{ sum }}</strong
                        >
                    </div>
                </div>
                <div class="report-panels">
                    <section class="rankings">
                        <h2>{{ tr('Klijenti po prometu') }}</h2>
                        <small>{{ tr('Po iznosu u RSD · izabrani period') }}</small>
                        <div class="empty" v-if="!report.clients.length">
                            {{ tr('Nema faktura za ovaj period.') }}
                        </div>
                        <div class="ranking" v-for="(client, i) in report.clients" :key="i">
                            <i class="portrait" :data-tone="i % 4">{{ i + 1 }}</i>
                            <div>
                                {{ client.name }}<small>{{ tr('Fakture ·') }} {{ client.invoices }}</small>
                            </div>
                            <b>{{ client.amount }}</b>
                        </div>
                    </section>
                    <div class="dashboard">
                        <h2>{{ tr('Domaći promet ·') }} {{ now.getFullYear() }}</h2>
                        <RevenueChart :monthly="monthly" :year="now.getFullYear()" :month="now.getMonth()" />
                    </div>
                </div>
                <section class="stack forecast">
                    <div class="row">
                        <div>
                            <h2>{{ tr('Pokretni limit · 365 dana') }}</h2>
                            <small
                                >{{ displayDate(projection.period_start) }} – {{ displayDate(date) }}</small
                            >
                        </div>
                        <label
                            >{{ tr('Datum projekcije')
                            }}<input type="date" :value="date" @change="project($event.target.value)"
                        /></label>
                    </div>
                    <div class="row">
                        <b>{{ money(projection.percentage_used) }}{{ tr('% iskorišćeno') }}</b
                        ><small>{{ tr('Limit') }} {{ currency(projection.limit) }}</small>
                    </div>
                    <progress
                        :aria-label="tr('Iskorišćenost limita')"
                        :value="projection.percentage_used"
                        max="100"
                    />
                    <div class="payment-info">
                        <div
                            v-for="(label, k) in {
                                income: tr('Domaći promet'),
                                remaining: tr('Preostalo do limita'),
                                falling_off: tr('Izlazi iz obračuna'),
                                change_from_today: tr('Promena od danas'),
                            }"
                            :key="k"
                        >
                            <small>{{ label }}</small
                            ><b>{{ currency(projection[k]) }}</b>
                        </div>
                    </div>
                </section>
            </div>
            <template v-else
                ><header>
                    <h1>{{ title }}</h1>
                </header>
                <section>
                    <h2>{{ tr('Srednji kurs') }}</h2>
                    <p v-if="!Object.keys(rates).length">{{ tr('Kursna lista trenutno nije dostupna.') }}</p>
                    <div v-for="r in rates" :key="r.currency_code" class="row line">
                        <strong>{{ r.currency_code }}</strong
                        >{{ r.currency_name }} <b>{{ r.middle_rate }}</b
                        >{{ r.date }}
                    </div>
                </section></template
            >
        </div></Workspace
    >
</template>
