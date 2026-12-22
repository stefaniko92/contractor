<script setup>
import { tr } from '../locale'

import ListTools from './ListTools.vue'
import { computed, ref } from 'vue'
import { Link } from '@inertiajs/vue3'
import UiIcon from './UiIcon.vue'
import { money, date } from './invoiceDisplay'
import { useRegister } from './useRegister'
import './records.css'
const p = defineProps({
    area: String,
    rows: Array,
    options: Object,
    form: Object,
    editing: Boolean,
    fields: Object,
})
const selection = ref([])
const emit = defineEmits(['edit', 'remove', 'close', 'save'])
const income = p.area === 'incomes',
    debt = p.area === 'obligations',
    kpo = p.area === 'kpo-entries'
const months = tr('Januar Februar Mart April Maj Jun Jul Avgust Septembar Oktobar Novembar Decembar').split(
    ' ',
)
const heading = income ? tr('Prihodi') : debt ? tr('Zaduženja') : tr('Uvezene stavke')
const add = income ? tr('Novi prihod') : tr('Novo zaduženje')
const query = ref(''),
    year = ref(''),
    month = ref(''),
    source = ref(''),
    currency = ref(''),
    kind = ref(''),
    client = ref('')
const day = (r) => (debt ? r.year + '-' + String(r.month).padStart(2, '0') : r.date || '')
const currencyOf = (r) => r.currency || 'RSD'
const clientKey = (r) => (r.client_id ? 'id:' + r.client_id : 'name:' + (r.client_name || ''))
const uploads = computed(
    () => new Map(p.rows.filter((r) => r.upload_id).map((r) => [String(r.upload_id), r.upload])),
)
const clients = computed(
    () => new Map(p.rows.filter((r) => r.client_name).map((r) => [clientKey(r), r.client_name])),
)
const years = computed(() =>
    [...new Set(p.rows.map((r) => day(r).slice(0, 4)).filter(Boolean))].sort().reverse(),
)
const currencies = computed(() => [...new Set(p.rows.map(currencyOf))].sort())
const initialUpload = new URLSearchParams(location.search).get('upload')
if (kpo && uploads.value.has(initialUpload)) source.value = initialUpload
const categories = computed(() =>
    income
        ? { invoice: tr('Po fakturi'), manual: tr('Ručni unos') }
        : debt
          ? p.options.status
          : Object.fromEntries([...uploads.value].map(([key, name]) => [key, name + ' · #' + key])),
)
const origin = (r) => (income ? (r.invoice_id ? 'invoice' : 'manual') : debt ? r.status : String(r.upload_id))
const filtered = computed(() => {
    const text = query.value.trim().toLocaleLowerCase()
    return p.rows
        .filter(
            (r) =>
                (!year.value || day(r).startsWith(year.value)) &&
                (!month.value || Number(day(r).slice(5, 7)) === month.value) &&
                (!currency.value || currencyOf(r) === currency.value) &&
                (!source.value || origin(r) === source.value) &&
                (!kind.value || r.type === kind.value) &&
                (!client.value || clientKey(r) === client.value) &&
                (!text ||
                    [
                        r.description,
                        r.client_name,
                        r.invoice_number,
                        r.invoice_mark,
                        r.notes,
                        r.product_service_description,
                        r.upload,
                        r.amount,
                        p.options.type[r.type],
                    ]
                        .join(' ')
                        .toLocaleLowerCase()
                        .includes(text)),
        )
        .sort((a, b) => day(b).localeCompare(day(a)) || b.id - a.id)
})
const { visible, page, pages } = useRegister(filtered)
const metrics = computed(() => {
    const cols = income
        ? [
              [tr('Prihodi'), 'wallet'],
              [tr('Po fakturi'), 'bill'],
              [tr('Ručni unos'), 'edit'],
          ]
        : debt
          ? [
                [tr('Za uplatu'), 'clock'],
                [tr('Plaćeno'), 'check'],
                [tr('Ukupno'), 'wallet'],
            ]
          : [
                [tr('Prihodi'), 'wallet'],
                [tr('Rashodi'), 'bill'],
                [tr('Razlika'), 'chart'],
            ]
    const totals = new Map()
    for (const r of filtered.value) {
        const code = currencyOf(r),
            n = Math.round(Number(r.amount) * 100),
            a = Math.round(Number(r.income_amount) * 100),
            b = Math.round(Number(r.expense_amount) * 100)
        const values = income
            ? [n, r.invoice_id ? n : 0, r.invoice_id ? 0 : n]
            : debt
              ? [r.status === 'paid' ? 0 : n, r.status === 'paid' ? n : 0, n]
              : [a, b, a - b]
        const prev = totals.get(code) || [0, 0, 0]
        totals.set(
            code,
            prev.map((v, i) => v + values[i]),
        )
    }
    return cols.map(([label, icon], i) => ({
        label,
        icon,
        sums: [...totals].map(([code, v]) => money(v[i] / 100) + ' ' + code),
    }))
})
const active = computed(
    () =>
        query.value ||
        year.value ||
        month.value ||
        currency.value ||
        source.value ||
        client.value ||
        kind.value,
)
function reset() {
    for (const f of [query, year, month, currency, source, client, kind]) f.value = ''
}
function start(row) {
    emit('edit', row)
    if (income && !row) {
        const d = new Date()
        p.form.date = [
            d.getFullYear(),
            String(d.getMonth() + 1).padStart(2, '0'),
            String(d.getDate()).padStart(2, '0'),
        ].join('-')
    }
}
</script>
<template>
    <div class="register">
        <header class="row business-heading">
            <div>
                <h1>{{ heading }}</h1>
                <small>{{
                    income
                        ? tr('Uplate po fakturama i ručni unosi')
                        : debt
                          ? tr('Ručna evidencija obaveza po mesecima')
                          : tr('Prihodi i rashodi iz uvezenih KPO knjiga')
                }}</small>
            </div>
            <Link v-if="kpo" href="/admin/kpo-books" class="action"
                ><UiIcon name="back" />{{ tr('KPO knjiga') }}</Link
            >
            <button v-else-if="!editing" class="primary" @click="start()">
                <UiIcon name="plus" />{{ add }}
            </button>
        </header>
        <section v-if="editing" class="entry-form">
            <h2>{{ form.id ? tr('Izmena zapisa') : add }}</h2>
            <form class="stack" @submit.prevent="emit('save')">
                <div class="entry-fields">
                    <template v-for="(label, key) in fields" :key="key">
                        <label
                            v-if="key !== 'payment_date' || form.status === 'paid'"
                            :class="{
                                wide:
                                    key === 'description' ||
                                    key === 'notes' ||
                                    key === 'product_service_description',
                            }"
                            >{{ label }}{{ key === 'amount' ? ' (RSD)' : '' }}
                            <select v-if="options[key]" v-model="form[key]">
                                <option v-for="(name, id) in options[key]" :key="id" :value="id">
                                    {{ name }}
                                </option>
                            </select>
                            <select v-else-if="key === 'month'" v-model="form[key]">
                                <option v-for="(name, i) in months" :key="i" :value="i + 1">
                                    {{ name }}
                                </option>
                            </select>
                            <textarea
                                v-else-if="
                                    key === 'description' ||
                                    key === 'product_service_description' ||
                                    key === 'notes'
                                "
                                rows="2"
                                v-model="form[key]"
                                :required="income"
                            />
                            <input
                                v-else-if="key.includes('amount')"
                                type="number"
                                step="0.01"
                                :min="key === 'amount' ? 0.01 : 0"
                                v-model="form[key]"
                                required
                            />
                            <input
                                v-else-if="key === 'year'"
                                type="number"
                                min="1901"
                                max="2155"
                                v-model="form[key]"
                                required
                            />
                            <input
                                v-else
                                :type="key.includes('date') ? 'date' : 'text'"
                                v-model="form[key]"
                                :required="key === 'date' || key === 'currency'"
                            /> </label
                    ></template>
                </div>
                <div v-if="form.hasErrors" role="alert">{{ Object.values(form.errors).join(' ') }}</div>
                <div class="actions">
                    <button type="button" :disabled="form.processing" @click="emit('close')">
                        {{ tr('Odustani') }}</button
                    ><button class="primary" :disabled="form.processing">
                        <UiIcon name="check" />{{ tr('Sačuvaj') }}
                    </button>
                </div>
            </form>
        </section>
        <div class="overview-strip">
            <div v-for="metric in metrics" :key="metric.label">
                <span><UiIcon :name="metric.icon" :size="17" />{{ metric.label }}</span
                ><strong v-for="sum in metric.sums" :key="sum">{{ sum }}</strong
                ><strong v-if="!metric.sums.length">—</strong>
            </div>
        </div>
        <section class="register-panel">
            <div class="record-tools">
                <label v-if="!debt" class="find-record"
                    ><UiIcon name="search" /><input
                        type="search"
                        v-model="query"
                        :aria-label="tr('Pretraga')"
                        :placeholder="tr('Klijent, broj ili opis')"
                /></label>
                <select v-model="year" :aria-label="tr('Godina')">
                    <option value="">{{ tr('Sve godine') }}</option>
                    <option v-for="y in years" :key="y">{{ y }}</option>
                </select>
                <select v-model="month" :aria-label="tr('Mesec')">
                    <option value="">{{ tr('Svi meseci') }}</option>
                    <option v-for="(m, i) in months" :key="m" :value="i + 1">{{ m }}</option>
                </select>
                <select v-model="source" :aria-label="tr('Izvor ili status')">
                    <option value="">
                        {{ income ? tr('Svi izvori') : debt ? tr('Svi statusi') : tr('Svi uvozi') }}
                    </option>
                    <option v-for="(label, id) in categories" :key="id" :value="id">{{ label }}</option>
                </select>
                <select v-if="debt" v-model="kind" :aria-label="tr('Vrsta zaduženja')">
                    <option value="">{{ tr('Sve obaveze') }}</option>
                    <option v-for="(name, id) in options.type" :key="id" :value="id">{{ name }}</option>
                </select>
                <select v-if="kpo" v-model="client" :aria-label="tr('Klijent')">
                    <option value="">{{ tr('Svi klijenti') }}</option>
                    <option v-for="[id, name] in clients" :key="id" :value="id">{{ name }}</option>
                </select>
                <select v-if="currencies.length > 1" :aria-label="tr('Valuta')" v-model="currency">
                    <option value="">{{ tr('Sve valute') }}</option>
                    <option v-for="c in currencies" :key="c">{{ c }}</option>
                </select>
                <button v-if="active" @click="reset">{{ tr('Ukloni filtere') }}</button>
            </div>
            <ListTools
                :area="area"
                :columns="[
                    debt ? tr('Period') : tr('Datum'),
                    income ? tr('Izvor') : debt ? tr('Status') : tr('Uvoz'),
                    kpo ? tr('Prihod / rashod') : tr('Iznos'),
                ]"
                :rows="visible"
                v-model="selection"
                v-slot="{ picking }"
                ><div class="record-row record-head">
                    <span>{{
                        income ? tr('Opis i klijent') : debt ? tr('Zaduženje') : tr('Dokument i klijent')
                    }}</span
                    ><span>{{ debt ? tr('Period') : tr('Datum') }}</span
                    ><span>{{ income ? tr('Izvor') : debt ? tr('Status') : tr('Uvoz') }}</span
                    ><span>{{ kpo ? tr('Prihod / rashod') : tr('Iznos') }}</span
                    ><span />
                </div>
                <div v-for="r in visible" :key="r.id" class="record-row">
                    <div class="record-name">
                        <input
                            v-if="picking"
                            type="checkbox"
                            class="select-record"
                            :disabled="!r.removal"
                            :aria-label="
                                tr('Izaberi') +
                                ' ' +
                                (r.company_name || r.invoice_mark || r.description || r.id)
                            "
                            v-model="selection"
                            :value="r.id"
                        />
                        <i><UiIcon :name="income ? 'wallet' : debt ? 'tax' : 'file'" /></i>
                        <div>
                            <b>{{
                                debt
                                    ? options.type[r.type]
                                    : income
                                      ? r.description
                                      : r.invoice_mark || tr('Bez broja')
                            }}</b>
                            <small v-if="r.client_name">{{ r.client_name }}</small
                            ><small v-if="debt && r.payment_date && r.status === 'paid'"
                                >{{ tr('Plaćeno') }} {{ date(r.payment_date) }}</small
                            >
                            <details v-if="kpo">
                                <summary>{{ tr('Detalji stavke') }}</summary>
                                {{ r.product_service_description || tr('Bez opisa')
                                }}<small>{{ r.notes }}</small>
                            </details>
                        </div>
                    </div>
                    <span>{{ debt ? months[r.month - 1] + ' ' + r.year : date(r.date) }}</span>
                    <span
                        ><Link v-if="kpo" :href="'/admin/kpo-books'"
                            >{{ r.upload || tr('KPO knjiga') }} · #{{ r.upload_id }}</Link
                        ><b
                            v-else
                            class="record-tag"
                            :class="{ green: r.status === 'paid', amber: r.status === 'pending' }"
                            >{{ categories[origin(r)] }}</b
                        ></span
                    >
                    <div class="record-price">
                        <b>{{ money(kpo ? r.income_amount : r.amount) }} {{ currencyOf(r) }}</b
                        ><small v-if="kpo"
                            >{{ tr('Rashod') }} {{ money(r.expense_amount) }} {{ r.currency }}</small
                        >
                    </div>
                    <div class="actions">
                        <Link
                            v-if="r.invoice_id"
                            :href="'/workspace/invoices/' + r.invoice_id"
                            :title="r.invoice_number"
                            >{{ tr('Faktura') }} <UiIcon name="out" :size="13"
                        /></Link>
                        <template v-else
                            ><button :title="tr('Izmeni')" :aria-label="tr('Izmeni')" @click="start(r)">
                                <UiIcon name="edit" :size="16" /></button
                            ><button
                                :title="tr('Obriši')"
                                :aria-label="tr('Obriši')"
                                @click="emit('remove', r)"
                            >
                                <UiIcon name="trash" :size="16" /></button
                        ></template>
                    </div>
                </div>
            </ListTools>
            <div v-if="!visible.length" class="empty">
                {{
                    active
                        ? tr('Nema rezultata za ovaj izbor.')
                        : kpo
                          ? tr('Uvezi KPO knjigu za pregled stavki.')
                          : tr('Još nema zapisa.')
                }}
            </div>
            <div v-else class="row record-pages">
                <small>{{ tr('Broj zapisa ·') }} {{ filtered.length }}</small>
                <div class="actions" v-if="pages > 1">
                    <button :disabled="page === 1" @click="page--">{{ tr('Prethodna') }}</button>{{ page }} /
                    {{ pages }}<button :disabled="page === pages" @click="page++">{{ tr('Sledeća') }}</button>
                </div>
            </div>
        </section>
    </div>
</template>
