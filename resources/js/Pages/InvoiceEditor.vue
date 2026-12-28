<script setup>
import { tr, formatLocale } from '../locale'

import { computed, nextTick, reactive, ref, watch, onUnmounted } from 'vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import axios from 'axios'
import InvoicePreview from './InvoicePreview.vue'
import Workspace from './Workspace.vue'
import UiIcon from './UiIcon.vue'
import './composer.css'

const props = defineProps({
    documentType: { type: String, default: 'faktura' },
    initial: Object,
    draftId: Number,
    revision: String,
    copyNumber: String,
    clients: Array,
    accounts: Array,
    today: String,
    due: String,
    company: String,
    city: String,
    limits: Array,
    allowed: Boolean,
})
const saveKey = /Mac|iPhone|iPad/.test(window.navigator.platform) ? '⌘ S' : 'Ctrl S'
const currencies = ['RSD', 'EUR', 'USD', 'GBP', 'CHF']
const units = ['kom', 'sat', 'dan', 'm', 'm2', 'm3', 'kg', 'l', 'pak', 'reč']
const preview = ref(window.innerWidth > 1120)
const previewPanel = ref()
watch(preview, async (visible) => {
    if (visible && window.innerWidth <= 1120) {
        await nextTick()
        previewPanel.value?.scrollIntoView({ block: 'start' })
    }
})
const clients = ref([...props.clients])
const query = ref(''),
    adding = ref(false),
    message = ref(''),
    saving = ref(false)
const client = reactive({})
let seq = 0
function newLine() {
    return {
        key: ++seq,
        description: '',
        type: 'service',
        unit: 'kom',
        quantity: 1,
        unit_price: '',
        discount_value: 0,
        discount_type: 'percent',
    }
}
const savedLines = props.initial?.invoice_items
const collapsed = ref([])
const removed = ref(null)
const details = ref()
const errorBox = ref()
const docForm = ref()
const confirmDelete = ref(false)
const title = props.draftId
    ? tr('Nacrt') + ' ' + props.initial.invoice_number
    : {
          profaktura: tr('Nova profaktura'),
          avansna_faktura: tr('Nova avansna faktura'),
          faktura: tr('Nova faktura'),
      }[props.documentType]
const form = useForm({
    invoice_document_type: props.documentType,
    invoice_type: 'domestic',
    client_id: null,
    invoice_number: '',
    bank_account_id:
        props.accounts.find((a) => a.currency === (props.initial?.currency || 'RSD'))?.id ?? null,
    issue_date: props.today,
    delivery_date: props.today,
    due_date: props.due,
    currency: 'RSD',
    trading_place: props.city,
    description: '',
    order_reference: '',
    contract_reference: '',
    lot_reference: '',
    ...props.initial,
    revision: props.revision,
    invoice_items: savedLines?.length ? savedLines.map((line) => ({ ...newLine(), ...line })) : [newLine()],
})
const previewData = computed(() => form.data())
const domestic = computed(() => form.invoice_type === 'domestic')
const selected = computed(() => clients.value.find((c) => c.id === form.client_id))
const results = computed(() =>
    clients.value.filter(
        (c) =>
            Boolean(Number(c.is_domestic)) === domestic.value &&
            [c.company_name, c.tax_id].join(' ').toLowerCase().includes(query.value.trim().toLowerCase()),
    ),
)
const accounts = computed(() => props.accounts.filter((a) => a.currency === form.currency))
const account = computed(() => accounts.value.find((a) => a.id === form.bank_account_id))
watch(accounts, (list) => {
    form.bank_account_id = list[0]?.id ?? null
})
const searchBox = ref()
const highlighted = ref(-1)
const days = computed(() => (Date.parse(form.due_date) - Date.parse(form.issue_date)) / 86400000)
watch([query, domestic], () => {
    highlighted.value = -1
})
function navigateClients(by) {
    const size = Math.min(results.value.length, query.value ? 40 : 3)
    if (!size) return
    highlighted.value =
        highlighted.value < 0 ? (by > 0 ? 0 : size - 1) : (highlighted.value + by + size) % size
    document.getElementById('match-' + highlighted.value)?.scrollIntoView({ block: 'nearest' })
}
function changeClient() {
    form.client_id = null
    highlighted.value = -1
    nextTick(() => searchBox.value?.focus())
}
function switchType(type) {
    if (type === form.invoice_type) return
    form.invoice_type = type
    form.currency = domestic.value ? 'RSD' : 'EUR'
    form.client_id = null
    form.trading_place = props.city
    query.value = ''
    adding.value = false
}
function selectClient(c) {
    form.client_id = c.id
    form.currency = c.currency || (domestic.value ? 'RSD' : 'EUR')
    form.trading_place = c.default_place_of_sale || props.city
    setTerm(Number(c.payment_days ?? 30))
    query.value = ''
    adding.value = false
    form.clearErrors('client_id')
}
function startClient() {
    const pib = /^[0-9]+$/.test(query.value)
    Object.assign(client, {
        company_name: pib ? '' : query.value,
        tax_id: pib ? query.value : '',
        address: '',
        registration_number: '',
        city: '',
        country: '',
        vat_number: '',
        is_domestic: domestic.value,
        currency: form.currency,
    })
    adding.value = true
    nextTick(() => docForm.value?.querySelector('fieldset input')?.focus())
    message.value = ''
}
async function saveClient(lookup) {
    saving.value = true
    message.value = ''
    try {
        const { data } = await axios.post('/workspace/invoices/' + (lookup ? 'lookup' : 'clients'), {
            draft_id: props.draftId,
            ...(lookup ? { tax_id: client.tax_id } : client),
        })
        if (lookup)
            Object.assign(client, {
                company_name: data.company_name,
                address: data.address,
                registration_number: data.registration_number,
                city: data.default_place_of_sale,
            })
        else {
            clients.value.unshift(data)
            selectClient(data)
        }
    } catch (e) {
        message.value =
            Object.values(e.response?.data?.errors || {})
                .flat()
                .join(' ') || tr('Proveri podatke i pokušaj ponovo.')
    } finally {
        saving.value = false
    }
}
// Quantity, unit price and discount all accept two decimal places.
const scaled = (value) => Math.round((Number(value) || 0) * 100)
const cents = (line) => {
    const base = scaled(line.quantity) * scaled(line.unit_price)
    const discount = scaled(line.discount_value)
    const net =
        line.discount_type === 'percent'
            ? (base * (10000 - discount)) / 1000000
            : (base - discount * 100) / 100
    return Math.max(0, Math.round(net))
}
const total = computed(() => form.invoice_items.reduce((sum, line) => sum + cents(line), 0))
const money = (value) =>
    (value / 100).toLocaleString(formatLocale, { minimumFractionDigits: 2, maximumFractionDigits: 2 })
async function addLine(copy) {
    const item = copy ? { ...copy, key: ++seq } : newLine()
    form.invoice_items.push(item)
    await nextTick()
    document.getElementById('desc-' + item.key)?.focus()
}
function submit(status) {
    if (adding.value || form.processing || !props.allowed) return
    form.clearErrors()
    if (!form.client_id) {
        form.setError('client_id', tr('Izaberi klijenta pre čuvanja fakture.'))
        searchBox.value?.focus()
        return
    }
    if (!docForm.value.checkValidity()) {
        collapsed.value = []
        details.value.open = true
        nextTick(() => docForm.value.reportValidity())
        return
    }
    const options = { preserveScroll: true, onError: focusErrors }
    form.transform((data) => ({ ...data, status }))
    if (props.draftId) form.put('/workspace/invoices/' + props.draftId, options)
    else form.post('/workspace/invoices', options)
}
function focusErrors() {
    details.value.open = true
    collapsed.value = []
    nextTick(() => errorBox.value?.scrollIntoView({ block: 'center' }))
}
function discard() {
    if (!props.draftId || form.processing) return
    form.transform(() => ({ revision: form.revision })).delete('/workspace/invoices/' + props.draftId, {
        onError: focusErrors,
    })
}
function move(index, by) {
    const lines = form.invoice_items
    lines.splice(index + by, 0, lines.splice(index, 1)[0])
    form.clearErrors()
}
function toggleLine(key) {
    collapsed.value = collapsed.value.includes(key)
        ? collapsed.value.filter((x) => x !== key)
        : [...collapsed.value, key]
}
function removeLine(index) {
    removed.value = { index, line: form.invoice_items.splice(index, 1)[0] }
    form.clearErrors()
}
function undo() {
    form.invoice_items.splice(removed.value.index, 0, removed.value.line)
    removed.value = null
}
function setTerm(days) {
    if (!form.issue_date) return
    const due = new Date(form.issue_date + 'T00:00:00Z')
    due.setUTCDate(due.getUTCDate() + days)
    form.due_date = due.toISOString().slice(0, 10)
}
function shortcut(event) {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
        event.preventDefault()
        submit('in_preparation')
    }
}
function warn(event) {
    if ((form.isDirty || adding.value) && !form.processing) {
        event.preventDefault()
        event.returnValue = ''
    }
}
const unsubscribe = router.on('before', (event) => {
    if (event.detail.visit.method === 'get' && (form.isDirty || adding.value) && !form.processing)
        return window.confirm(tr('Izmene nisu sačuvane. Napustiti stranicu?'))
})
onUnmounted(unsubscribe)
window.addEventListener('keydown', shortcut)
onUnmounted(() => window.removeEventListener('keydown', shortcut))
window.addEventListener('beforeunload', warn)
onUnmounted(() => window.removeEventListener('beforeunload', warn))
</script>

<template>
    <Workspace :title="title"
        ><div class="composer">
            <header class="row">
                <div class="composer-heading">
                    <Link
                        class="action"
                        :aria-label="tr('Nazad na listu')"
                        :href="
                            documentType === 'profaktura'
                                ? '/admin/profakturas'
                                : documentType === 'avansna_faktura'
                                  ? '/admin/avansna-fakturas'
                                  : '/workspace/invoices'
                        "
                        ><UiIcon name="back"
                    /></Link>
                    <div>
                        <h1>{{ title }}</h1>
                        <small
                            >{{ copyNumber ? tr('Kopija dokumenta') + ' ' + copyNumber : company }} ·
                            {{
                                form.isDirty || adding
                                    ? tr('Nesačuvane izmene')
                                    : draftId
                                      ? tr('Sačuvano')
                                      : tr('Novi dokument')
                            }}</small
                        >
                    </div>
                </div>
                <button v-if="allowed" type="button" :aria-pressed="preview" @click="preview = !preview">
                    <UiIcon name="eye" :size="17" />{{
                        preview ? tr('Sakrij pregled') : tr('Prikaži pregled')
                    }}
                </button>
            </header>
            <div v-if="$page.props.hasCompany === false" class="feedback">
                <Link href="/admin/company-info">{{
                    tr('Unesite podatke o kompaniji pre kreiranja fakture →')
                }}</Link>
            </div>
            <p v-if="!allowed" role="alert">
                {{ tr('Dostigli ste mesečni limit faktura.') }}
                <a href="/admin/subscription-management">{{ tr('Pogledaj planove') }}</a>
            </p>
            <form v-else class="composer-layout" ref="docForm" @submit.prevent :class="{ split: preview }">
                <div class="editor">
                    <section v-if="draftId" class="row draftbar">
                        <template v-if="!confirmDelete">
                            <strong>{{
                                form.isDirty ? tr('Nesačuvane izmene') : tr('Nacrt je sačuvan')
                            }}</strong>
                            <a
                                v-if="!form.isDirty"
                                :href="'/invoices/' + draftId + '/download'"
                                target="_blank"
                                rel="noopener"
                                >{{ tr('Preuzmi PDF ↓') }}</a
                            >
                            <button type="button" @click="confirmDelete = true">
                                {{ tr('Obriši nacrt') }}
                            </button>
                        </template>
                        <template v-else>
                            <strong>{{ tr('Trajno obrisati ovaj nacrt?') }}</strong>
                            <button type="button" @click="confirmDelete = false">{{ tr('Odustani') }}</button>
                            <button type="button" class="late" :disabled="form.processing" @click="discard">
                                {{ tr('Potvrdi brisanje') }}
                            </button>
                        </template>
                    </section>
                    <section>
                        <div class="row">
                            <h2><UiIcon name="users" :size="18" />{{ tr('Klijent') }}</h2>
                            <div class="tabs">
                                <button
                                    v-for="(title, key) in { domestic: tr('Domaći'), foreign: tr('Strani') }"
                                    :key="key"
                                    type="button"
                                    :disabled="saving"
                                    :aria-pressed="key === form.invoice_type"
                                    @click="switchType(key)"
                                >
                                    {{ title }}
                                </button>
                            </div>
                        </div>
                        <div v-if="selected" class="row chosen">
                            <div>
                                <strong>{{ selected.company_name }}</strong
                                ><small>{{ tr('PIB') }} {{ selected.tax_id }} · {{ selected.address }}</small>
                            </div>
                            <button type="button" @click="changeClient">{{ tr('Promeni') }}</button>
                        </div>
                        <template v-else-if="!adding">
                            <p v-if="form.errors.client_id" role="alert">{{ form.errors.client_id }}</p>
                            <div class="search">
                                <div class="find-client">
                                    <UiIcon name="search" />
                                    <input
                                        ref="searchBox"
                                        :aria-label="tr('Pretraži klijente')"
                                        role="combobox"
                                        aria-autocomplete="list"
                                        aria-expanded="true"
                                        aria-controls="client-matches"
                                        :aria-activedescendant="
                                            highlighted >= 0 ? 'match-' + highlighted : undefined
                                        "
                                        @keydown.down.prevent="navigateClients(1)"
                                        @keydown.up.prevent="navigateClients(-1)"
                                        @keydown.esc="query = ''"
                                        v-model="query"
                                        :placeholder="tr('Naziv ili PIB klijenta')"
                                        @keydown.enter.prevent="
                                            results.length
                                                ? selectClient(results[Math.max(0, highlighted)])
                                                : startClient()
                                        "
                                    />
                                </div>
                                <button type="button" @click="startClient">
                                    <UiIcon name="plus" :size="16" /> {{ tr('Novi klijent') }}
                                </button>
                            </div>
                            <div
                                id="client-matches"
                                role="listbox"
                                :aria-label="tr('Klijenti')"
                                class="results"
                                :class="{ suggested: !query }"
                            >
                                <button
                                    role="option"
                                    :aria-selected="i === highlighted"
                                    :id="'match-' + i"
                                    :title="c.company_name + ' · ' + c.tax_id"
                                    v-for="(c, i) in results.slice(0, query ? 40 : 3)"
                                    :key="c.id"
                                    type="button"
                                    @click="selectClient(c)"
                                >
                                    <b>{{ c.company_name }}</b> <span v-if="query">{{ c.tax_id }}</span>
                                </button>
                                <small v-if="!results.length">{{
                                    tr('Nema rezultata. Dodaj klijenta ručno ili pretraži po PIB-u.')
                                }}</small>
                                <small v-else-if="query && results.length > 40"
                                    >{{ tr('Ukupno') }} {{ results.length }}
                                    {{ tr('· Unesi deo naziva za uži izbor.') }}</small
                                >
                            </div>
                        </template>
                        <fieldset v-else :disabled="saving">
                            <div class="fields">
                                <label
                                    >{{ tr('PIB / poreski broj')
                                    }}<input
                                        v-model="client.tax_id"
                                        @keydown.enter.prevent="domestic && saveClient(true)"
                                /></label>
                                <button type="button" v-if="domestic" @click="saveClient(true)">
                                    {{ saving ? tr('Učitavam…') : tr('Preuzmi po PIB-u') }}
                                </button>
                                <label v-if="domestic"
                                    >{{ tr('Matični broj') }}<input v-model="client.registration_number"
                                /></label>
                                <label v-else
                                    >{{ tr('VAT broj') }}<input v-model="client.vat_number"
                                /></label>
                                <label class="wide"
                                    >{{ tr('Naziv klijenta') }}<input v-model="client.company_name"
                                /></label>
                                <label class="wide"
                                    >{{ tr('Adresa') }}<input v-model="client.address"
                                /></label>
                                <template v-if="!domestic"
                                    ><label>{{ tr('Grad') }}<input v-model="client.city" /></label
                                    ><label>{{ tr('Država') }}<input v-model="client.country" /></label
                                ></template>
                                <label
                                    >{{ tr('Valuta')
                                    }}<select v-model="client.currency">
                                        <option v-for="c in currencies" :key="c">{{ c }}</option>
                                    </select></label
                                >
                            </div>
                            <p role="alert" v-if="message">{{ message }}</p>
                            <div class="row">
                                <button type="button" @click="adding = false">{{ tr('Odustani') }}</button
                                ><button type="button" class="primary" @click="saveClient(false)">
                                    {{ tr('Sačuvaj i izaberi') }}
                                </button>
                            </div>
                        </fieldset>
                    </section>
                    <section class="invoice-data">
                        <h2>
                            <UiIcon name="calendar" :size="18" />{{
                                documentType === 'profaktura'
                                    ? tr('Podaci o profakturi')
                                    : tr('Podaci o fakturi')
                            }}
                        </h2>
                        <div class="fields">
                            <label
                                >{{ tr('Datum izdavanja')
                                }}<input type="date" v-model="form.issue_date" required
                            /></label>
                            <label
                                >{{ tr('Datum prometa')
                                }}<input type="date" v-model="form.delivery_date" required
                            /></label>
                            <label
                                >{{ tr('Rok plaćanja') }}<input type="date" v-model="form.due_date" required
                            /></label>
                            <label
                                >{{ tr('Valuta')
                                }}<select v-model="form.currency">
                                    <option v-for="c in currencies" :key="c">{{ c }}</option>
                                </select></label
                            >
                            <label class="double"
                                ><span class="account-label"
                                    >{{ tr('Račun') }}{{ account ? ' · ' + account.bank_name : '' }}</span
                                ><select v-model="form.bank_account_id" :aria-label="tr('Račun')">
                                    <option :value="null">
                                        {{
                                            accounts.length
                                                ? tr('Bez izbora')
                                                : tr('Nema računa za') + ' ' + form.currency
                                        }}
                                    </option>
                                    <option v-for="a in accounts" :key="a.id" :value="a.id">
                                        {{ a.id === form.bank_account_id ? '' : a.bank_name + ' · '
                                        }}{{ a.iban || a.account_number }}
                                    </option>
                                </select></label
                            >
                        </div>
                        <small
                            v-if="account && (account.iban || account.account_number || '').length > 18"
                            class="account-full"
                            >{{ account.bank_name }} · {{ account.iban || account.account_number }}</small
                        >
                        <small v-if="!account" class="late">{{ tr('Proveri račun za uplatu pre izdavanja fakture.') }}</small>
                        <div class="term">
                            <small>{{ tr('Rok od izdavanja') }}</small
                            ><button
                                v-for="n in [0, 7, 15, 30, 45, 60]"
                                :key="n"
                                type="button"
                                :aria-pressed="days === n"
                                @click="setTerm(n)"
                            >
                                {{ n ? n + (' ' + tr('dana')) : tr('Odmah') }}
                            </button>
                        </div>
                        <details ref="details">
                            <summary>{{ tr('Broj, mesto prometa i reference') }}</summary>
                            <div class="fields">
                                <label
                                    >{{ tr('Broj fakture')
                                    }}<input v-model="form.invoice_number" :placeholder="tr('Automatski')"
                                /></label>
                                <label
                                    >{{ tr('Mesto prometa') }}<input v-model="form.trading_place" required
                                /></label>
                                <label
                                    >{{ tr('Porudžbenica') }}<input v-model="form.order_reference"
                                /></label>
                                <label>{{ tr('Ugovor') }}<input v-model="form.contract_reference" /></label>
                                <label>{{ tr('Partija') }}<input v-model="form.lot_reference" /></label>
                            </div>
                        </details>
                    </section>
                    <section class="line-items">
                        <div class="row">
                            <h2>
                                <UiIcon name="bill" :size="18" />{{ tr('Stavke') }}
                                <span>{{ form.invoice_items.length }}</span>
                            </h2>
                            <button
                                type="button"
                                v-if="form.invoice_items.length > 1"
                                @click="
                                    collapsed = collapsed.length ? [] : form.invoice_items.map((l) => l.key)
                                "
                            >
                                {{ collapsed.length ? tr('Proširi sve') : tr('Skupi sve') }}
                            </button>
                        </div>
                        <article
                            v-for="(line, index) in form.invoice_items"
                            :key="line.key"
                            @keydown.ctrl.enter.prevent="addLine()"
                            @keydown.meta.enter.prevent="addLine()"
                        >
                            <div class="row">
                                <button
                                    type="button"
                                    :aria-label="tr('Stavka') + ' ' + (index + 1)"
                                    :aria-expanded="!collapsed.includes(line.key)"
                                    @click="toggleLine(line.key)"
                                >
                                    <UiIcon name="down" :size="14" /> {{ index + 1 }}
                                </button>
                                <button
                                    type="button"
                                    class="line-title"
                                    v-if="collapsed.includes(line.key)"
                                    @click="toggleLine(line.key)"
                                >
                                    {{ line.description || tr('Nova stavka') }}
                                </button>
                                <strong v-if="collapsed.includes(line.key)">{{ money(cents(line)) }}</strong>
                                <select
                                    v-show="!collapsed.includes(line.key)"
                                    v-model="line.type"
                                    :aria-label="tr('Vrsta stavke')"
                                >
                                    <option value="service">{{ tr('Usluga') }}</option>
                                    <option value="product">{{ tr('Proizvod') }}</option>
                                </select>
                                <button
                                    type="button"
                                    :disabled="!index"
                                    :aria-label="tr('Pomeri stavku gore')"
                                    @click="move(index, -1)"
                                >
                                    <UiIcon name="arrow" style="transform: rotate(-90deg)" :size="16" />
                                </button>
                                <button
                                    type="button"
                                    :disabled="index === form.invoice_items.length - 1"
                                    :aria-label="tr('Pomeri stavku dole')"
                                    @click="move(index, 1)"
                                >
                                    <UiIcon name="arrow" style="transform: rotate(90deg)" :size="16" />
                                </button>
                                <button
                                    type="button"
                                    :title="tr('Dupliraj')"
                                    :aria-label="tr('Dupliraj')"
                                    @click="addLine(line)"
                                >
                                    <UiIcon name="copy" :size="15" /><span>{{ tr('Dupliraj') }}</span>
                                </button>
                                <button
                                    type="button"
                                    :disabled="form.invoice_items.length === 1"
                                    :title="tr('Ukloni')"
                                    :aria-label="tr('Ukloni')"
                                    @click="removeLine(index)"
                                >
                                    <UiIcon name="trash" :size="15" /><span>{{ tr('Ukloni') }}</span>
                                </button>
                            </div>
                            <div v-show="!collapsed.includes(line.key)">
                                <textarea
                                    :id="'desc-' + line.key"
                                    v-model="line.description"
                                    rows="2"
                                    :placeholder="tr('Naziv i opis usluge ili proizvoda…')"
                                    maxlength="10000"
                                    :aria-label="tr('Opis stavke')"
                                    required
                                ></textarea>
                                <div class="numbers">
                                    <label
                                        >{{ tr('Jedinica')
                                        }}<select v-model="line.unit">
                                            <option v-for="u in units" :key="u" :value="u">
                                                {{ tr(u) }}
                                            </option>
                                        </select></label
                                    >
                                    <label
                                        >{{ tr('Količina')
                                        }}<input
                                            type="number"
                                            step="0.01"
                                            min="0.01"
                                            v-model="line.quantity"
                                            required
                                    /></label>
                                    <label
                                        >{{ tr('Cena')
                                        }}<input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            v-model="line.unit_price"
                                            placeholder="0,00"
                                            required
                                    /></label>
                                    <label
                                        >{{ tr('Popust')
                                        }}<input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            v-model="line.discount_value"
                                            required
                                    /></label>
                                    <label
                                        >{{ tr('Tip')
                                        }}<select v-model="line.discount_type">
                                            <option value="percent">%</option>
                                            <option value="fixed">{{ form.currency }}</option>
                                        </select></label
                                    >
                                    <strong
                                        ><small>{{ tr('Iznos ·') }} {{ form.currency }}</small
                                        >{{ money(cents(line)) }}</strong
                                    >
                                </div>
                            </div>
                            <small
                                v-for="(error, key) in form.errors"
                                :key="key"
                                v-show="key.startsWith('invoice_items.' + index + '.')"
                                class="late"
                                >{{ error }}</small
                            >
                        </article>
                        <div class="row">
                            <button type="button" @click="addLine()" class="add-item">
                                <UiIcon name="plus" :size="16" /> {{ tr('Dodaj stavku') }}
                            </button>
                            <button v-if="removed" type="button" @click="undo">
                                {{ tr('↶ Vrati uklonjenu stavku') }}
                            </button>
                            <small>{{ tr('Ctrl / ⌘ + Enter za novu stavku') }}</small>
                        </div>
                        <details>
                            <summary>{{ tr('Interna napomena') }}</summary>
                            <textarea v-model="form.description" :aria-label="tr('Napomena')"></textarea>
                        </details>
                    </section>
                    <p ref="errorBox" v-if="form.hasErrors" role="alert">
                        <span v-for="(error, key) in form.errors" :key="key">{{ error }} </span>
                    </p>
                    <footer>
                        <div>
                            <small v-if="form.invoice_items.some((l) => Number(l.discount_value) > 0)"
                                >{{ tr('Popust') }}
                                {{
                                    money(
                                        form.invoice_items.reduce(
                                            (s, l) =>
                                                s +
                                                Math.round((scaled(l.quantity) * scaled(l.unit_price)) / 100),
                                            0,
                                        ) - total,
                                    )
                                }}
                                {{ form.currency }}</small
                            ><small>{{ tr('Ukupno za uplatu') }}</small
                            ><b>{{ money(total) }} {{ form.currency }}</b>
                        </div>
                        <button
                            type="button"
                            :disabled="adding || form.processing"
                            @click="submit('in_preparation')"
                        >
                            {{ draftId ? tr('Sačuvaj izmene') : tr('Sačuvaj nacrt') }}<kbd>{{ saveKey }}</kbd>
                        </button>
                        <button
                            class="primary"
                            type="button"
                            :disabled="adding || form.processing"
                            @click="submit('issued')"
                        >
                            {{ documentType === 'profaktura' ? tr('Izdaj profakturu') : tr('Izdaj fakturu')
                            }}<UiIcon name="arrow" :size="16" />
                        </button>
                    </footer>
                </div>
                <aside v-if="preview" ref="previewPanel">
                    <section class="document-summary">
                        <div class="row">
                            <span>{{ tr('Ukupno za uplatu') }}</span
                            ><UiIcon name="bill" />
                        </div>
                        <strong
                            >{{ money(total) }} <em>{{ form.currency }}</em></strong
                        >
                        <div class="row">
                            <span>{{ tr('Rok plaćanja') }}</span
                            ><b>{{
                                form.due_date ? form.due_date.split('-').reverse().join('.') + '.' : '—'
                            }}</b>
                        </div>
                    </section>
                    <InvoicePreview :data="previewData" />
                    <section
                        class="after-issue"
                        v-if="
                            documentType === 'faktura' &&
                            selected &&
                            domestic &&
                            form.currency === 'RSD' &&
                            form.issue_date === today
                        "
                    >
                        <strong>{{ tr('Preostaje nakon izdavanja') }}</strong>
                        <div v-for="[title, period, cap, used] in limits" :key="title" class="limit">
                            <small>{{ title }} · {{ period }}</small
                            ><progress :value="Math.max(0, used + total)" :max="cap"></progress
                            ><b :class="{ late: used + total > cap }">{{ money(cap - used - total) }} RSD</b>
                        </div>
                    </section>
                </aside>
            </form>
        </div></Workspace
    >
</template>
