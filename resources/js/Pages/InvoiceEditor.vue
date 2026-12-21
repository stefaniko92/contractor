<script setup>
import { computed, nextTick, reactive, ref, watch, onUnmounted } from 'vue'
import { useForm } from '@inertiajs/vue3'
import axios from 'axios'
import InvoicePreview from './InvoicePreview.vue'
import './invoice-editor.css'

const props = defineProps({
    clients: Array,
    accounts: Array,
    today: String,
    due: String,
    company: String,
    city: String,
    limits: Array,
    allowed: Boolean,
})
const currencies = ['RSD', 'EUR', 'USD', 'GBP', 'CHF']
const units = ['kom', 'sat', 'dan', 'm', 'm2', 'm3', 'kg', 'l', 'pak', 'reč']
const preview = ref(window.innerWidth > 1120)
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
const form = useForm({
    invoice_type: 'domestic',
    client_id: null,
    invoice_number: '',
    bank_account_id: null,
    issue_date: props.today,
    delivery_date: props.today,
    due_date: props.due,
    currency: 'RSD',
    trading_place: props.city,
    description: '',
    order_reference: '',
    contract_reference: '',
    lot_reference: '',
    invoice_items: [newLine()],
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
watch(
    accounts,
    (list) => {
        form.bank_account_id = list[0]?.id ?? null
    },
    { immediate: true },
)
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
    message.value = ''
}
async function saveClient(lookup) {
    saving.value = true
    message.value = ''
    try {
        const { data } = await axios.post(
            '/workspace/invoices/' + (lookup ? 'lookup' : 'clients'),
            lookup ? { tax_id: client.tax_id } : client,
        )
        if (lookup) Object.assign(client, data)
        else {
            clients.value.unshift(data)
            selectClient(data)
        }
    } catch (e) {
        message.value =
            Object.values(e.response?.data?.errors || {})
                .flat()
                .join(' ') || 'Proveri podatke i pokušaj ponovo.'
    } finally {
        saving.value = false
    }
}
const cents = (line) => {
    const base = line.quantity * line.unit_price
    return Math.max(
        0,
        Math.round(
            (base -
                (line.discount_type === 'percent'
                    ? (base * line.discount_value) / 100
                    : line.discount_value)) *
                100,
        ),
    )
}
const total = computed(() => form.invoice_items.reduce((sum, line) => sum + cents(line), 0))
const money = (value) =>
    (value / 100).toLocaleString('sr-Latn-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
async function addLine(copy) {
    const item = copy ? { ...copy, key: ++seq } : newLine()
    form.invoice_items.push(item)
    await nextTick()
    document.getElementById('desc-' + item.key)?.focus()
}
function submit(status) {
    if (adding.value || form.processing || !props.allowed) return
    if (!form.client_id) {
        form.setError('client_id', 'Izaberi klijenta pre čuvanja fakture.')
        return
    }
    if (!document.querySelector('form').reportValidity()) return
    form.transform((data) => ({ ...data, status })).post('/workspace/invoices', { preserveScroll: true })
}
function warn(event) {
    if ((form.isDirty || adding.value) && !form.processing) {
        event.preventDefault()
        event.returnValue = ''
    }
}
window.addEventListener('beforeunload', warn)
onUnmounted(() => window.removeEventListener('beforeunload', warn))
</script>

<template>
    <div class="workspace">
        <nav>
            <a class="brand" href="/admin"><i>P</i> Paušalci</a>
            <a href="/admin">Pregled</a>
            <a class="active" href="/admin/invoices">Fakture</a>
            <a href="/admin/clients">Klijenti</a>
            <a href="/admin/tax-obligations">Poreske obaveze</a>
            <a href="/admin">Sve stranice ↗</a>
            <small>{{ company }}</small>
        </nav>
        <main>
            <header class="row">
                <div>
                    <a href="/admin/invoices">← Sve fakture</a>
                    <h1>Nova faktura</h1>
                </div>
                <button :aria-pressed="preview" @click="preview = !preview">
                    {{ preview ? 'Sakrij pregled' : 'Prikaži pregled' }}
                </button>
            </header>
            <p v-if="!allowed" role="alert">
                Dostigli ste mesečni limit faktura.
                <a href="/admin/subscription-management">Pogledaj planove</a>
            </p>
            <form v-else @submit.prevent :class="{ split: preview }">
                <div class="editor">
                    <section>
                        <div class="row">
                            <h2>Klijent</h2>
                            <div class="tabs">
                                <button
                                    v-for="(title, key) in { domestic: 'Domaći', foreign: 'Strani' }"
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
                                ><small>PIB {{ selected.tax_id }} · {{ selected.address }}</small>
                            </div>
                            <button type="button" @click="form.client_id = null">Promeni</button>
                        </div>
                        <template v-else-if="!adding">
                            <div class="search">
                                <input
                                    aria-label="Pretraži klijente"
                                    v-model="query"
                                    placeholder="Naziv ili PIB klijenta"
                                    @keydown.enter.prevent="results.length && selectClient(results[0])"
                                />
                                <button type="button" @click="startClient">+ Novi klijent</button>
                            </div>
                            <div class="results">
                                <button
                                    v-for="c in results.slice(0, query ? 40 : 3)"
                                    :key="c.id"
                                    type="button"
                                    @click="selectClient(c)"
                                >
                                    {{ c.company_name }} <span>{{ c.tax_id }}</span>
                                </button>
                                <small v-if="!results.length"
                                    >Nema rezultata. Dodaj klijenta ručno ili pretraži po PIB-u.</small
                                >
                                <small v-else-if="results.length > (query ? 40 : 3)"
                                    >Ukupno {{ results.length }} · Unesi deo naziva za uži izbor.</small
                                >
                            </div>
                        </template>
                        <fieldset v-else :disabled="saving">
                            <div class="fields">
                                <label>PIB / poreski broj<input v-model="client.tax_id" /></label>
                                <button type="button" v-if="domestic" @click="saveClient(true)">
                                    Preuzmi po PIB-u
                                </button>
                                <label v-if="domestic"
                                    >Matični broj<input v-model="client.registration_number"
                                /></label>
                                <label v-else>VAT broj<input v-model="client.vat_number" /></label>
                                <label class="wide"
                                    >Naziv klijenta<input v-model="client.company_name"
                                /></label>
                                <label class="wide">Adresa<input v-model="client.address" /></label>
                                <template v-if="!domestic"
                                    ><label>Grad<input v-model="client.city" /></label
                                    ><label>Država<input v-model="client.country" /></label
                                ></template>
                                <label
                                    >Valuta<select v-model="client.currency">
                                        <option v-for="c in currencies" :key="c">{{ c }}</option>
                                    </select></label
                                >
                            </div>
                            <p role="alert" v-if="message">{{ message }}</p>
                            <div class="row">
                                <button type="button" @click="adding = false">Odustani</button
                                ><button type="button" class="primary" @click="saveClient(false)">
                                    Sačuvaj i izaberi
                                </button>
                            </div>
                        </fieldset>
                    </section>
                    <section>
                        <h2>Podaci o fakturi</h2>
                        <div class="fields">
                            <label
                                >Datum izdavanja<input type="date" v-model="form.issue_date" required
                            /></label>
                            <label
                                >Datum prometa<input type="date" v-model="form.delivery_date" required
                            /></label>
                            <label>Rok plaćanja<input type="date" v-model="form.due_date" required /></label>
                            <label
                                >Valuta<select v-model="form.currency">
                                    <option v-for="c in currencies" :key="c">{{ c }}</option>
                                </select></label
                            >
                            <label class="double"
                                >Račun<select v-model="form.bank_account_id">
                                    <option :value="null">
                                        {{
                                            accounts.length ? 'Bez izbora' : 'Nema računa za ' + form.currency
                                        }}
                                    </option>
                                    <option v-for="a in accounts" :key="a.id" :value="a.id">
                                        {{ a.bank_name }} · {{ a.iban || a.account_number }}
                                    </option>
                                </select></label
                            >
                        </div>
                        <details>
                            <summary>Broj, mesto prometa i reference</summary>
                            <div class="fields">
                                <label
                                    >Broj fakture<input
                                        v-model="form.invoice_number"
                                        placeholder="Automatski"
                                /></label>
                                <label>Mesto prometa<input v-model="form.trading_place" /></label>
                                <label>Porudžbenica<input v-model="form.order_reference" /></label>
                                <label>Ugovor<input v-model="form.contract_reference" /></label>
                                <label>Partija<input v-model="form.lot_reference" /></label>
                            </div>
                        </details>
                    </section>
                    <section>
                        <div class="row">
                            <h2>Stavke · {{ form.invoice_items.length }}</h2>
                            <small>Ctrl / ⌘ + Enter za novu stavku</small>
                        </div>
                        <article
                            v-for="(line, index) in form.invoice_items"
                            :key="line.key"
                            @keydown.ctrl.enter.prevent="addLine()"
                            @keydown.meta.enter.prevent="addLine()"
                        >
                            <div class="row">
                                <strong>{{ index + 1 }}.</strong>
                                <select v-model="line.type" aria-label="Vrsta stavke">
                                    <option value="service">Usluga</option>
                                    <option value="product">Proizvod</option>
                                </select>
                                <button type="button" @click="addLine(line)">Dupliraj</button>
                                <button
                                    type="button"
                                    :disabled="form.invoice_items.length === 1"
                                    @click="form.invoice_items.splice(index, 1)"
                                >
                                    Ukloni
                                </button>
                            </div>
                            <textarea
                                :id="'desc-' + line.key"
                                v-model="line.description"
                                rows="2"
                                placeholder="Unesi naziv i detaljan opis stavke…"
                                aria-label="Opis stavke"
                                required
                            ></textarea>
                            <div class="numbers">
                                <label
                                    >Jedinica<select v-model="line.unit">
                                        <option v-for="u in units" :key="u">{{ u }}</option>
                                    </select></label
                                >
                                <label
                                    >Količina<input
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        v-model="line.quantity"
                                        required
                                /></label>
                                <label
                                    >Cena<input
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        v-model="line.unit_price"
                                        placeholder="0,00"
                                        required
                                /></label>
                                <label
                                    >Popust<input
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        v-model="line.discount_value"
                                        required
                                /></label>
                                <label
                                    >Tip<select v-model="line.discount_type">
                                        <option value="percent">%</option>
                                        <option value="fixed">{{ form.currency }}</option>
                                    </select></label
                                >
                                <strong>{{ money(cents(line)) }}</strong>
                            </div>
                        </article>
                        <button type="button" @click="addLine()">+ Dodaj stavku</button>
                        <details>
                            <summary>Interna napomena</summary>
                            <textarea v-model="form.description" aria-label="Napomena"></textarea>
                        </details>
                    </section>
                    <p v-if="form.hasErrors" role="alert">
                        <span v-for="(error, key) in form.errors" :key="key">{{ error }} </span>
                    </p>
                    <footer>
                        <div>
                            <small>Ukupno za uplatu</small><b>{{ money(total) }} {{ form.currency }}</b>
                        </div>
                        <button
                            type="button"
                            :disabled="adding || form.processing"
                            @click="submit('in_preparation')"
                        >
                            Sačuvaj nacrt
                        </button>
                        <button
                            class="primary"
                            type="button"
                            :disabled="adding || form.processing"
                            @click="submit('issued')"
                        >
                            Izdaj fakturu
                        </button>
                    </footer>
                </div>
                <aside v-if="preview">
                    <InvoicePreview :data="previewData" />
                    <section
                        v-if="selected && domestic && form.currency === 'RSD' && form.issue_date === today"
                    >
                        <strong>Preostaje nakon izdavanja</strong>
                        <div v-for="[title, period, cap, used] in limits" :key="title" class="limit">
                            <small>{{ title }} · {{ period }}</small
                            ><b>{{ money(cap - used - total) }} RSD</b>
                        </div>
                    </section>
                </aside>
            </form>
        </main>
    </div>
</template>
