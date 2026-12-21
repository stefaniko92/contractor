<script setup>
import { ref, computed } from 'vue'
import { router } from '@inertiajs/vue3'
import axios from 'axios'
import Workspace from './Workspace.vue'
import RevenueChart from './RevenueChart.vue'
import Files from './Files.vue'
import './dashboard.css'
const p = defineProps({
    report: Object,
    year: Number,
    taxes: Array,
    files: Array,
    monthly: Array,
    projection: Object,
    date: String,
    rates: [Array, Object],
})
const title = p.taxes ? 'Poreske obaveze' : p.projection ? 'Analitika' : 'Kursna lista'
const now = new Date(),
    month = ref(now.getMonth() + 1),
    qr = ref({}),
    dates = ref({})
const period = ref(new URLSearchParams(location.search).get('period') || 'year')
const start = ref(new URLSearchParams(location.search).get('dateFrom') || '')
const end = ref(new URLSearchParams(location.search).get('dateTo') || '')
function reportFor(date) {
    router.get('/admin/analytics', { period: period.value, dateFrom: start.value, dateTo: end.value, date })
}
const list = computed(() => p.taxes.filter((t) => !month.value || Number(t.month) === month.value))
const currency = (n) =>
    Number(n).toLocaleString('sr-Latn-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' RSD'
const total = (paid) =>
    currency(
        list.value.filter((t) => (t.status === 'paid') === paid).reduce((v, t) => v + Number(t.amount), 0),
    )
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
    router.post(
        '/admin/tax-obligations/' + t.id,
        { paid: t.status !== 'paid', date: dates.value[t.id] },
        { preserveScroll: true },
    )
}
</script>
<template>
    <Workspace :title="title"
        ><div class="stack">
            <header class="row">
                <h1>{{ title }}</h1>
                <label v-if="taxes"
                    >Godina<select
                        :value="year"
                        @change="router.get('/admin/tax-obligations', { year: $event.target.value })"
                    >
                        <option v-for="i in 21" :key="i">{{ now.getFullYear() + 2 - i }}</option>
                    </select></label
                >
                <label v-if="projection"
                    >Datum projekcije<input
                        type="date"
                        :value="date"
                        @change="reportFor($event.target.value)"
                /></label>
            </header>
            <template v-if="taxes">
                <div class="months">
                    <button
                        v-for="(name, i) in 'Sve Jan Feb Mar Apr Maj Jun Jul Avg Sep Okt Nov Dec'.split(' ')"
                        :key="i"
                        :aria-pressed="month === i"
                        @click="month = i"
                    >
                        {{ name }}
                    </button>
                </div>
                <div class="metrics">
                    <section class="stack">
                        <small>Preostalo za uplatu</small><strong>{{ total(false) }}</strong>
                    </section>
                    <section class="stack">
                        <small>Plaćeno</small><strong>{{ total(true) }}</strong>
                    </section>
                </div>
                <section>
                    <h2>Obaveze za izabrani period</h2>
                    <div class="empty" v-if="!list.length">Nema obaveza za ovaj period.</div>
                    <div v-for="t in list" :key="t.id" class="line stack">
                        <div class="row">
                            <div>
                                <b>{{ t.description || t.type }}</b>
                                <div class="muted">
                                    Rok · {{ t.due_date?.slice(0, 10) }}
                                    {{ t.paid_at ? ' · Plaćeno ' + t.paid_at.slice(0, 10) : '' }}
                                </div>
                            </div>
                            <strong>{{ currency(t.amount) }}</strong>
                        </div>
                        <div class="row">
                            <span
                                >{{ t.payment_recipient_account }} · {{ t.payment_code }} ·
                                {{ t.payment_model }} {{ t.payment_reference }}</span
                            >
                            <div class="actions">
                                <template v-if="t.status !== 'paid'"
                                    ><button @click="show(t.id)">IPS QR</button
                                    ><label>Datum uplate<input type="date" v-model="dates[t.id]" /></label
                                ></template>
                                <button :class="{ primary: t.status !== 'paid' }" @click="toggle(t)">
                                    {{ t.status === 'paid' ? 'Vrati u neplaćeno' : 'Označi kao plaćeno' }}
                                </button>
                            </div>
                        </div>
                        <div v-if="qr[t.id] === 'error'" role="alert">QR kod nije dostupan.</div>
                        <img v-else-if="qr[t.id]" :src="qr[t.id]" alt="IPS QR za plaćanje" />
                    </div>
                </section>
                <Files area="tax-obligations" :rows="files" :year="year" />
            </template>
            <template v-else-if="projection">
                <section class="stack">
                    <form class="row" @submit.prevent="reportFor(date)">
                        <h2>Analitika fakturisanja</h2>
                        <div class="actions">
                            <select v-model="period">
                                <option value="year">Tekuća godina</option>
                                <option v-for="d in [30, 90, 365]" :key="d" :value="d + '_days'">
                                    Poslednjih {{ d }} dana
                                </option>
                                <option value="custom">Prilagođeni period</option>
                            </select>
                            <template v-if="period === 'custom'"
                                ><input type="date" required v-model="start" /><input
                                    type="date"
                                    :min="start"
                                    required
                                    v-model="end" /></template
                            ><button>Primeni</button>
                        </div>
                    </form>
                    <div class="metrics">
                        <div
                            v-for="(text, k) in {
                                invoiced: 'Fakturisano',
                                paid: 'Naplaćeno',
                                outstanding: 'Za naplatu',
                                overdue: 'Kasni',
                            }"
                            :key="k"
                        >
                            <small>{{ text }}</small>
                            <h2>{{ report[k] }}</h2>
                        </div>
                    </div>
                    <div v-for="c in report.clients" :key="c.name" class="line row">
                        {{ c.name }} · {{ c.invoices }} <b>{{ c.amount }}</b>
                    </div>
                </section>
                <h2>Projekcija po datumu · pokretni limit</h2>
                <div class="metrics">
                    <section
                        class="stack"
                        v-for="(label, k) in {
                            income: 'Domaći promet za 365 dana',
                            remaining: 'Preostalo do limita',
                            falling_off: 'Izlazi iz obračuna',
                            change_from_today: 'Promena od danas',
                        }"
                        :key="k"
                    >
                        <small>{{ label }}</small
                        ><strong>{{ currency(projection[k]) }}</strong>
                    </section>
                </div>
                <section class="stack">
                    <div class="row">
                        <b>{{ projection.period_start.slice(0, 10) }} – {{ date }}</b
                        >{{ projection.percentage_used.toFixed(2) }}%
                    </div>
                    <progress :value="projection.percentage_used" max="100" />
                </section>
                <div class="dashboard">
                    <RevenueChart :monthly="monthly" :year="now.getFullYear()" :month="now.getMonth()" />
                </div>
            </template>
            <section v-else>
                <h2>Srednji kurs</h2>
                <p v-if="!Object.keys(rates).length">Kursna lista trenutno nije dostupna.</p>
                <div v-for="r in rates" :key="r.currency_code" class="row line">
                    <strong>{{ r.currency_code }}</strong
                    >{{ r.currency_name }} <b>{{ r.middle_rate }}</b>{{ r.date }}
                </div>
            </section>
        </div></Workspace
    >
</template>
