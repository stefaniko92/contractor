<script setup>
import { computed, nextTick, reactive, ref, watch, onUnmounted } from 'vue'
import { useForm } from '@inertiajs/vue3'
import axios from 'axios'
import InvoicePreview from './InvoicePreview.vue'
import Workspace from './Workspace.vue'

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
const savedLines = props.initial?.invoice_items
const collapsed = ref([])
const removed = ref(null)
const details = ref()
const errorBox = ref()
const docForm = ref()
const confirmDelete = ref(false)
const title = props.draftId
    ? 'Nacrt ' + props.initial.invoice_number
    : { profaktura: 'Nova profaktura', avansna_faktura: 'Nova avansna faktura', faktura: 'Nova faktura' }[
          props.documentType
      ]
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
watch(accounts, (list) => {
    form.bank_account_id = list[0]?.id ?? null
})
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
        const { data } = await axios.post('/workspace/invoices/' + (lookup ? 'lookup' : 'clients'), {
            draft_id: props.draftId,
            ...(lookup ? { tax_id: client.tax_id } : client),
        })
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
    (value / 100).toLocaleString('sr-Latn-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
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
        form.setError('client_id', 'Izaberi klijenta pre čuvanja fakture.')
        document.querySelector('.search input')?.focus()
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
window.addEventListener('keydown', shortcut)
onUnmounted(() => window.removeEventListener('keydown', shortcut))
window.addEventListener('beforeunload', warn)
onUnmounted(() => window.removeEventListener('beforeunload', warn))
</script>

<template>
    <Workspace :title="title"
        ><div v-if="$page.props.hasCompany === false" class="feedback">
            <a href="/admin/company-info">Unesite podatke o kompaniji pre kreiranja fakture →</a>
        </div>
        <header class="row">
            <div>
                <a
                    :href="
                        documentType === 'profaktura'
                            ? '/admin/profakturas'
                            : documentType === 'avansna_faktura'
                              ? '/admin/avansna-fakturas'
                              : '/workspace/invoices'
                    "
                    >← Nazad na listu</a
                >
                <h1>{{ title }}</h1>
                <small v-if="copyNumber">Kopija dokumenta {{ copyNumber }} · novi broj i datumi</small>
            </div>
            <button :aria-pressed="preview" @click="preview = !preview">
                {{ preview ? 'Sakrij pregled' : 'Prikaži pregled' }}
            </button>
        </header>
        <p v-if="!allowed" role="alert">
            Dostigli ste mesečni limit faktura.
            <a href="/admin/subscription-management">Pogledaj planove</a>
        </p>
        <form v-else ref="docForm" @submit.prevent :class="{ split: preview }">
            <div class="editor">
                <section v-if="draftId" class="row draftbar">
                    <template v-if="!confirmDelete">
                        <strong>{{ form.isDirty ? 'Nesačuvane izmene' : 'Nacrt je sačuvan' }}</strong>
                        <a
                            v-if="!form.isDirty"
                            :href="'/invoices/' + draftId + '/download'"
                            target="_blank"
                            rel="noopener"
                            >Preuzmi PDF ↓</a
                        >
                        <button type="button" @click="confirmDelete = true">Obriši nacrt</button>
                    </template>
                    <template v-else>
                        <strong>Trajno obrisati ovaj nacrt?</strong>
                        <button type="button" @click="confirmDelete = false">Odustani</button>
                        <button type="button" class="late" :disabled="form.processing" @click="discard">
                            Potvrdi brisanje
                        </button>
                    </template>
                </section>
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
                            <strong>{{ selected.company_name }}</strong><small
                                >PIB {{ selected.tax_id }} · {{ selected.address }}</small
                            >
                        </div>
                        <button type="button" @click="form.client_id = null">Promeni</button>
                    </div>
                    <template v-else-if="!adding">
                        <p v-if="form.errors.client_id" role="alert">{{ form.errors.client_id }}</p>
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
                            <label class="wide">Naziv klijenta<input v-model="client.company_name" /></label>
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
                        <label>Datum izdavanja<input type="date" v-model="form.issue_date" required /></label>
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
                                    {{ accounts.length ? 'Bez izbora' : 'Nema računa za ' + form.currency }}
                                </option>
                                <option v-for="a in accounts" :key="a.id" :value="a.id">
                                    {{ a.bank_name }} · {{ a.iban || a.account_number }}
                                </option>
                            </select></label
                        >
                    </div>
                    <div class="term">
                        <small>Rok od izdavanja</small
                        ><button
                            v-for="n in [0, 7, 15, 30, 45, 60]"
                            :key="n"
                            type="button"
                            @click="setTerm(n)"
                        >
                            {{ n ? n + ' dana' : 'Odmah' }}
                        </button>
                    </div>
                    <details ref="details">
                        <summary>Broj, mesto prometa i reference</summary>
                        <div class="fields">
                            <label
                                >Broj fakture<input v-model="form.invoice_number" placeholder="Automatski"
                            /></label>
                            <label>Mesto prometa<input v-model="form.trading_place" required /></label>
                            <label>Porudžbenica<input v-model="form.order_reference" /></label>
                            <label>Ugovor<input v-model="form.contract_reference" /></label>
                            <label>Partija<input v-model="form.lot_reference" /></label>
                        </div>
                    </details>
                </section>
                <section>
                    <div class="row">
                        <h2>Stavke · {{ form.invoice_items.length }}</h2>
                        <button
                            type="button"
                            v-if="form.invoice_items.length > 1"
                            @click="collapsed = collapsed.length ? [] : form.invoice_items.map((l) => l.key)"
                        >
                            {{ collapsed.length ? 'Proširi sve' : 'Skupi sve' }}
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
                                :aria-expanded="!collapsed.includes(line.key)"
                                @click="toggleLine(line.key)"
                            >
                                {{ collapsed.includes(line.key) ? '▸' : '▾' }} {{ index + 1 }}.
                            </button>
                            <button
                                type="button"
                                class="line-title"
                                v-if="collapsed.includes(line.key)"
                                @click="toggleLine(line.key)"
                            >
                                {{ line.description || 'Nova stavka' }}
                            </button>
                            <strong v-if="collapsed.includes(line.key)">{{ money(cents(line)) }}</strong>
                            <select
                                v-show="!collapsed.includes(line.key)"
                                v-model="line.type"
                                aria-label="Vrsta stavke"
                            >
                                <option value="service">Usluga</option>
                                <option value="product">Proizvod</option>
                            </select>
                            <button
                                type="button"
                                :disabled="!index"
                                aria-label="Pomeri stavku gore"
                                @click="move(index, -1)"
                            >
                                ↑
                            </button>
                            <button
                                type="button"
                                :disabled="index === form.invoice_items.length - 1"
                                aria-label="Pomeri stavku dole"
                                @click="move(index, 1)"
                            >
                                ↓
                            </button>
                            <button type="button" @click="addLine(line)">Dupliraj</button>
                            <button
                                type="button"
                                :disabled="form.invoice_items.length === 1"
                                @click="removeLine(index)"
                            >
                                Ukloni
                            </button>
                        </div>
                        <div v-show="!collapsed.includes(line.key)">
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
                        <button type="button" @click="addLine()">+ Dodaj stavku</button>
                        <button v-if="removed" type="button" @click="undo">↶ Vrati uklonjenu stavku</button>
                        <small>Ctrl / ⌘ + Enter za novu stavku</small>
                    </div>
                    <details>
                        <summary>Interna napomena</summary>
                        <textarea v-model="form.description" aria-label="Napomena"></textarea>
                    </details>
                </section>
                <p ref="errorBox" v-if="form.hasErrors" role="alert">
                    <span v-for="(error, key) in form.errors" :key="key">{{ error }} </span>
                </p>
                <footer>
                    <div>
                        <small v-if="form.invoice_items.some((l) => Number(l.discount_value) > 0)"
                            >Popust
                            {{
                                money(
                                    form.invoice_items.reduce(
                                        (s, l) =>
                                            s + Math.round((scaled(l.quantity) * scaled(l.unit_price)) / 100),
                                        0,
                                    ) - total,
                                )
                            }}
                            {{ form.currency }}</small
                        ><small>Ukupno za uplatu</small><b>{{ money(total) }} {{ form.currency }}</b>
                    </div>
                    <button
                        type="button"
                        :disabled="adding || form.processing"
                        @click="submit('in_preparation')"
                    >
                        {{ draftId ? 'Sačuvaj izmene' : 'Sačuvaj nacrt' }}
                    </button>
                    <button
                        class="primary"
                        type="button"
                        :disabled="adding || form.processing"
                        @click="submit('issued')"
                    >
                        {{ documentType === 'profaktura' ? 'Izdaj profakturu' : 'Izdaj fakturu' }}
                    </button>
                </footer>
            </div>
            <aside v-if="preview">
                <InvoicePreview :data="previewData" />
                <section v-if="selected && domestic && form.currency === 'RSD' && form.issue_date === today">
                    <strong>Preostaje nakon izdavanja</strong>
                    <div v-for="[title, period, cap, used] in limits" :key="title" class="limit">
                        <small>{{ title }} · {{ period }}</small
                        ><b>{{ money(cap - used - total) }} RSD</b>
                    </div>
                </section>
            </aside>
        </form>
    </Workspace>
</template>
