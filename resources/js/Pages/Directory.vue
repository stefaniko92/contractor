<script setup>
import { tr } from '../locale'

import { computed, ref } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import axios from 'axios'
import Workspace from './Workspace.vue'
import BusinessForm from './BusinessForm.vue'
import LedgerBook from './LedgerBook.vue'
import ClientBook from './ClientBook.vue'
import UiIcon from './UiIcon.vue'
import './business.css'
const p = defineProps({
    area: String,
    fields: Object,
    selected: String,
    rows: Array,
    needsCompany: Boolean,
    webhook: String,
    banks: Array,
})
const area = p.area
const title = {
    clients: tr('Klijenti'),
    incomes: tr('Prihodi'),
    obligations: tr('Zaduženja'),
    'company-info': tr('Podaci o kompaniji'),
    'owner-info': tr('Podaci o vlasniku'),
    'bank-accounts': tr('Bankovni računi'),
    'sef-efaktura-settings': 'SEF / eFaktura',
    'kpo-entries': tr('KPO stavke'),
}[area]
const ledger = ['incomes', 'obligations', 'kpo-entries'].includes(area)
const company = area === 'company-info'
const contacts = area === 'clients'
const loading = ref(false)
const path = '/admin/' + area
const single = ['company-info', 'owner-info', 'sef-efaktura-settings'].includes(area)
const defaults = {
    year: new Date().getFullYear(),
    month: new Date().getMonth() + 1,
    type: 'tax',
    status: 'pending',
    currency: 'RSD',
    is_domestic: true,
    client_type: 'pravno_lice',
    account_type: 'domestic',
    is_primary: false,
    show_email_on_invoice: true,
    pdf_hide_brand: false,
    pdf_color: '#3255bd',
    pdf_style: 'modern',
    pdf_logo_size: 'medium',
    is_enabled: false,
    default_vat_category: 'SS',
    default_vat_exemption: 'PDV-RS-33',
}
const options = {
    pdf_language: { sr: 'Srpski', en: 'English', both: 'English / Srpski' },
    pdf_style: { modern: 'Modern', classic: 'Classic', minimal: 'Minimal' },
    pdf_logo_size: { small: tr('Mali'), medium: tr('Srednji'), large: tr('Veliki') },
    default_vat_exemption: Object.fromEntries(
        ['PDV-RS-33', 'PDV-RS-35-7', 'PDV-RS-36-5', 'PDV-RS-36b-4'].map((x) => [x, x]),
    ),
    gender: { male: tr('Muški'), female: tr('Ženski'), other: tr('Drugo') },
    type: { tax: tr('Porez'), pension: tr('PIO'), health: tr('Zdravstvo') },
    status: { paid: tr('Plaćeno'), pending: tr('Neplaćeno') },
    account_type: { domestic: tr('Domaći'), foreign: tr('Devizni') },
    client_type: {
        pravno_lice: tr('Pravno lice'),
        fizicko_lice: tr('Fizičko lice'),
        preduzetnik: tr('Preduzetnik'),
    },
}
const emptyRecord = {
    id: null,
    ...Object.fromEntries(Object.keys(p.fields).map((k) => [k, defaults[k] ?? null])),
}
const form = useForm({ ...emptyRecord })
const editing = ref(false),
    q = ref(''),
    page = ref(1)
const cols = Object.keys(p.fields).slice(0, area === 'kpo-entries' ? 6 : 5)

const filtered = computed(() =>
    p.rows.filter((row) => Object.values(row).join(' ').toLowerCase().includes(q.value.toLowerCase())),
)
function edit(row) {
    form.defaults(emptyRecord)
    form.reset()
    form.clearErrors()
    if (row)
        for (const k of Object.keys(form.data()))
            if (k in row)
                form[k] =
                    typeof defaults[k] === 'boolean'
                        ? Boolean(Number(row[k] ?? defaults[k]))
                        : (row[k] ?? defaults[k] ?? null)
    form.defaults(form.data())
    editing.value = true
    window.scrollTo(0, 0)
}
if (single) edit(p.rows[0])
else if (p.selected) {
    const selectedRow = p.rows.find((r) => r.id == p.selected)
    if (!selectedRow?.invoice_id && (selectedRow || area !== 'kpo-entries')) edit(selectedRow)
}
function save() {
    form.post(path, {
        onSuccess: () => {
            editing.value = single
            if (single) edit(p.rows[0])
        },
    })
}
function remove(row) {
    if (
        confirm(
            contacts
                ? tr('Obrisati klijenta') + ' ' + row.company_name + '?'
                : tr('Obrisati izabrani zapis?'),
        )
    )
        router.delete(path + '/' + row.id, { onSuccess: () => (page.value = 1) })
}
async function lookup() {
    if (loading.value || !String(form.tax_id || form.company_tax_id || '').trim()) return
    loading.value = true
    try {
        const { data } = await axios.post('/workspace/invoices/lookup', {
            tax_id: form.tax_id || form.company_tax_id,
        })
        form.clearErrors()
        form.company_name = data.company_name
        if (area === 'clients') {
            form.city = data.default_place_of_sale
            form.default_place_of_sale = data.default_place_of_sale
            form.address = data.address
            form.registration_number = data.registration_number
        } else {
            form.company_city = data.default_place_of_sale
            form.company_status = data.company_status
            form.company_full_name = data.company_name
            form.company_address = data.address
            form.company_registry_number = data.registration_number
        }
    } catch {
        form.setError(company ? 'company_tax_id' : 'tax_id', tr('Proveri PIB ili unesi podatke ručno.'))
    } finally {
        loading.value = false
    }
}
function pickBank() {
    const bank = p.banks.find((b) => b.id === form.bank_id)
    if (bank) {
        form.bank_name = bank.name
        form.swift = bank.swift
    }
}
function inputType(k) {
    if (k.includes('date')) return 'date'
    if (k.includes('amount') || ['year', 'month'].includes(k)) return 'number'
    return k.includes('email') ? 'email' : k === 'api_key' ? 'password' : 'text'
}
</script>
<template>
    <Workspace :title="title"
        ><div class="stack">
            <LedgerBook
                v-if="ledger"
                :area="area"
                :rows="rows"
                :options="options"
                :fields="fields"
                :form="form"
                :editing="editing"
                @edit="edit"
                @remove="remove"
                @close="editing = false"
                @save="save"
            />
            <header v-else class="row business-heading">
                <div>
                    <h1>
                        {{
                            contacts && editing
                                ? form.id
                                    ? tr('Izmena klijenta')
                                    : tr('Novi klijent')
                                : title
                        }}
                        <small v-if="!single && !contacts">{{ rows.length }}</small>
                    </h1>
                    <small v-if="company">{{ tr('Registracija, kontakt i podaci za fakture') }}</small
                    ><small v-else-if="contacts">{{
                        editing
                            ? tr('Unesi podatke ručno ili ih preuzmi po PIB-u.')
                            : tr('Kontakti, SEF i istorija fakturisanja')
                    }}</small>
                </div>
                <button
                    class="primary"
                    v-if="!single && !editing && !needsCompany && area !== 'kpo-entries'"
                    @click="edit()"
                >
                    <UiIcon name="plus" />{{ contacts ? tr('Novi klijent') : tr('Dodaj') }}
                </button>
            </header>
            <BusinessForm
                v-if="company || (contacts && editing)"
                :form="form"
                :fields="fields"
                :company="company"
                :options="options"
                :loading="loading"
                @lookup="lookup"
                @save="save"
                @reset="edit(rows[0])"
                @close="editing = false"
            />
            <ClientBook v-show="!editing" v-if="contacts" :rows="rows" @edit="edit" @remove="remove" />
            <template v-if="!ledger && !company && !contacts">
                <section v-if="needsCompany">
                    <a href="/admin/company-info">{{ tr('Prvo unesi podatke firme →') }}</a>
                </section>
                <section v-else-if="editing" class="stack">
                    <div v-if="!single" class="row">
                        <h2>{{ form.id ? tr('Izmena') : tr('Novi unos') }}</h2>
                        <button @click="editing = false">{{ tr('Zatvori') }}</button>
                    </div>
                    <form class="stack" @submit.prevent="save">
                        <div class="fields">
                            <label
                                v-for="(text, k) in fields"
                                :key="k"
                                :class="{ check: typeof defaults[k] === 'boolean' }"
                            >
                                {{ text }}
                                <input
                                    v-if="typeof defaults[k] === 'boolean'"
                                    type="checkbox"
                                    v-model="form[k]"
                                />
                                <select v-else-if="k === 'bank_id'" v-model="form.bank_id" @change="pickBank">
                                    <option :value="null">{{ tr('Ručni unos') }}</option>
                                    <option v-for="b in banks" :key="b.id" :value="b.id">{{ b.name }}</option>
                                </select>
                                <select v-else-if="options[k]" v-model="form[k]">
                                    <option v-if="k === 'gender'" :value="null">—</option>
                                    <option v-for="(label, id) in options[k]" :key="id" :value="id">
                                        {{ label }}
                                    </option>
                                </select>
                                <textarea
                                    v-else-if="k.includes('note') || k.includes('description')"
                                    rows="3"
                                    v-model="form[k]"
                                />
                                <div v-else>
                                    <input
                                        :type="inputType(k)"
                                        step="any"
                                        v-model="form[k]"
                                        :placeholder="
                                            k === 'api_key' && webhook
                                                ? tr('Ostavi prazno da zadržiš ključ')
                                                : ''
                                        "
                                    />
                                </div>
                            </label>
                        </div>
                        <div role="alert" v-if="form.hasErrors">
                            {{ Object.values(form.errors).join(' ') }}
                        </div>
                        <div class="actions">
                            <button class="primary" :disabled="form.processing">{{ tr('Sačuvaj') }}</button>
                        </div>
                    </form>
                    <div class="wrap" v-if="webhook">
                        Webhook · {{ webhook }}
                        <button @click="router.post(path + '/connect')">
                            {{ tr('Aktiviraj obaveštenja') }}
                        </button>
                    </div>
                </section>
                <section class="stack" v-if="!single && !needsCompany">
                    <div class="row">
                        <input
                            type="search"
                            v-model="q"
                            @input="page = 1"
                            :aria-label="tr('Pretraga')"
                            :placeholder="tr('Pretraži zapise…')"
                        /><small>{{ filtered.length }} {{ tr('rezultata') }}</small>
                    </div>
                    <div class="data-grid" v-if="filtered.length">
                        <table>
                            <thead>
                                <tr>
                                    <th v-for="k in cols" :key="k">{{ fields[k] }}</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in filtered.slice((page - 1) * 25, page * 25)" :key="row.id">
                                    <td v-for="k in cols" :key="k">
                                        {{ options[k]?.[row[k]] ?? row[k] ?? '—' }}
                                        {{ k === 'amount' ? row.currency || 'RSD' : '' }}
                                        <div class="muted" v-if="k === 'company_name' && row.last_invoice">
                                            {{ tr('Poslednja faktura ·') }} {{ row.last_invoice }}
                                        </div>
                                    </td>
                                    <td>
                                        <div class="actions">
                                            <a
                                                v-if="row.invoice_id"
                                                :href="'/workspace/invoices/' + row.invoice_id"
                                                >{{ tr('Faktura ↗') }}</a
                                            >
                                            <template v-else
                                                ><button @click="edit(row)">{{ tr('Izmeni') }}</button
                                                ><button @click="remove(row)">
                                                    {{ tr('Obriši') }}
                                                </button></template
                                            >
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="empty" v-else>
                        {{ q ? tr('Nema rezultata pretrage.') : tr('Još nema zapisa.') }}
                    </div>
                    <div class="actions" v-if="filtered.length > 25">
                        <button :disabled="page === 1" @click="page--">←</button>{{ page }} /
                        {{ Math.ceil(filtered.length / 25)
                        }}<button :disabled="page * 25 >= filtered.length" @click="page++">→</button>
                    </div>
                </section>
            </template>
        </div></Workspace
    >
</template>
