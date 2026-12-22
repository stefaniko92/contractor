<script setup>
import { computed, ref, watch } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import './records.css'
import { useRegister } from './useRegister'
import UiIcon from './UiIcon.vue'
import { date } from './invoiceDisplay'
import Workspace from './Workspace.vue'
const p = defineProps({
    users: Array,
    limit: [Number, String],
    members: Array,
    selected: String,
    subscriptions: Array,
    operations: Object,
})
const title = p.users ? 'Korisnici' : p.subscriptions ? 'Pretplate' : 'Operativni pregled'
const stats = {
    total_users: 'Korisnici',
    new_users: 'Novi za 30 dana',
    paid_users: 'Plaćeni nalozi',
    trials: 'Probni period',
    sef_failures: 'SEF greške',
    drafts_older_than_day: 'Nacrti stariji od dana',
}
const fields = {
    name: 'Ime i prezime',
    email: 'E-pošta',
    password: 'Nova lozinka',
    company_name: 'Kompanija',
    tax_id: 'PIB',
    address: 'Adresa',
    phone: 'Telefon',
    default_currency: 'Valuta',
    swift_code: 'SWIFT',
    iban: 'IBAN',
}
const form = useForm({
    id: null,
    ...Object.fromEntries(Object.keys(fields).map((k) => [k, ''])),
    default_currency: 'RSD',
    verified_at: null,
    is_admin: false,
    is_grandfathered: false,
})
const currentUser = computed(() => p.users?.find((u) => u.id === form.id))
const editing = ref(false),
    query = ref('')
const plans = { free: 'Besplatan', paid: 'Pretplata', legacy: 'Neograničen' }
const statuses = {
    active: 'Aktivna',
    trialing: 'Probni period',
    canceled: 'Otkazana',
    past_due: 'Kašnjenje',
    incomplete: 'Nepotpuna',
    incomplete_expired: 'Istekla',
    unpaid: 'Neplaćena',
    paused: 'Pauzirana',
}
const filter = ref(''),
    role = ref(''),
    sort = ref('new')
const entries = computed(() => p.users || p.subscriptions || [])
const summary = computed(() => [
    ['Ukupno', entries.value.length, ''],
    ...Object.entries(
        p.users
            ? plans
            : { active: statuses.active, trialing: statuses.trialing, past_due: statuses.past_due },
    ).map(([key, label]) => [
        label,
        entries.value.filter((r) => (r.plan || r.stripe_status) === key).length,
        key,
    ]),
])
const name = (r) => r.name || r.owner?.name || 'Bez naloga'
const shortDate = (value) => date(value?.slice(0, 10))
const filtered = computed(() => {
    const needle = query.value.trim().toLowerCase()
    const rows = entries.value.filter(
        (r) =>
            (!filter.value || (r.plan || r.stripe_status) === filter.value) &&
            (!role.value || (role.value === 'admin' ? r.is_admin : !r.is_admin)) &&
            [name(r), r.email, r.owner?.email, r.business, r.pib, r.stripe_id, r.type]
                .join(' ')
                .toLowerCase()
                .includes(needle),
    )
    if (sort.value === 'name') rows.sort((a, b) => name(a).localeCompare(name(b), 'sr-Latn'))
    if (sort.value === 'usage') rows.sort((a, b) => b.monthly_invoices - a.monthly_invoices)
    if (sort.value === 'old') rows.reverse()
    return rows
})
const { visible, page, pages } = useRegister(filtered)
const removing = ref(false)
const removal = useForm({ rows: [], confirmation: '' })
const chosen = ref([])
function cancelRemoval() {
    removing.value = false
    chosen.value = []
    removal.reset()
    removal.clearErrors()
}
watch(visible, () => {
    if (!removal.processing) cancelRemoval()
})
function deleteSelected() {
    removal.rows = visible.value
        .filter((r) => r.can_delete && chosen.value.includes(r.id))
        .map((r) => ({ id: r.id, identity: p.users ? r.email : r.stripe_id }))
    removal.post('/admin/' + (p.users ? 'users' : 'subscriptions') + '/bulk-delete', {
        onSuccess: cancelRemoval,
    })
}
function edit(user) {
    cancelRemoval()
    form.reset()
    form.clearErrors()
    if (user) for (const k of Object.keys(form.data())) if (k in user) form[k] = user[k]
    editing.value = true
    window.scrollTo(0, 0)
}
const sub = useForm({
    id: null,
    user_id: null,
    type: 'default',
    stripe_id: '',
    stripe_price: '',
    stripe_status: 'active',
    ends_at: null,
    trial_ends_at: null,
})
const managing = ref(false)
function manage(row) {
    cancelRemoval()
    sub.reset()
    sub.clearErrors()
    if (row)
        for (const k of Object.keys(sub.data()))
            sub[k] = k.endsWith('_at') ? row[k]?.slice(0, 10) || null : row[k]
    managing.value = true
    window.scrollTo(0, 0)
}
function saveSubscription() {
    sub.post('/admin/subscriptions', { onSuccess: () => (managing.value = false) })
}
function deleteAccount() {
    const email = prompt(
        'Trajno brisanje naloga i njegovih podataka. Unesi adresu e-pošte naloga za potvrdu.',
    )
    if (email)
        router.delete('/admin/users/' + form.id, {
            data: { email },
            onSuccess: () => (editing.value = false),
        })
}
function deleteSubscription() {
    if (confirm('Obrisati lokalni zapis? Stripe pretplata ostaje nepromenjena.'))
        router.delete('/admin/subscriptions/' + sub.id, { onSuccess: () => (managing.value = false) })
}
if (p.selected && p.users) edit(p.users.find((r) => r.id == p.selected))
if (p.selected && p.subscriptions) manage(p.subscriptions.find((r) => r.id == p.selected))
function save() {
    form.post('/admin/users', { onSuccess: () => (editing.value = false) })
}
</script>
<template>
    <Workspace :title="title"
        ><div class="stack register management">
            <header class="row">
                <div>
                    <h1>{{ title }}</h1>
                    <small>{{
                        operations
                            ? 'Aktivacija i poteškoće u poslednjih 30 dana'
                            : users
                              ? 'Pristup aplikaciji i potrošnja mesečnog limita'
                              : 'Lokalna evidencija pretplata'
                    }}</small>
                </div>
                <button v-if="users" class="primary" @click="edit()">+ Novi korisnik</button
                ><button v-if="subscriptions" class="primary" @click="manage()">
                    + Evidentiraj pretplatu
                </button>
            </header>
            <template v-if="operations">
                <div class="metrics">
                    <section class="stack" v-for="(text, k) in stats" :key="k">
                        <small>{{ text }}</small
                        ><strong>{{ operations.stats[k] }}</strong>
                    </section>
                </div>
                <section>
                    <h2>Aktivacija korisnika · 30 dana</h2>
                    <div class="row line funnel" v-for="r in operations.funnel" :key="r.label">
                        <span>{{ r.label }}</span
                        ><progress max="100" :value="r.rate || 0"></progress
                        ><strong>{{ r.count }} · {{ r.rate ?? 0 }}%</strong>
                    </div>
                </section>
                <section
                    v-for="(text, k) in {
                        blockers: 'Nedovršeni koraci',
                        drafts: 'Nacrti',
                        sef_failures: 'SEF greške',
                    }"
                    :key="k"
                >
                    <h2>{{ text }}</h2>
                    <p v-if="!operations[k].length" class="muted">Nema stavki za prikaz.</p>
                    <div
                        class="row line"
                        v-for="r in operations[k]"
                        :key="r.url + (r.step || r.invoice_number)"
                    >
                        <a :href="r.url">{{ r.name || r.user }}</a
                        >{{ r.step || r.invoice_number }}
                        {{ r.client || r.error || r.email }}
                        {{ r.age || r.occurred_at || r.created_at }}
                    </div>
                </section></template
            >
            <template v-else>
                <section v-if="managing">
                    <form class="stack" @submit.prevent="saveSubscription">
                        <h2>Evidencija pretplate</h2>
                        <div class="muted">
                            Izmene utiču na pristup aplikaciji. Naplata na Stripe-u se vodi odvojeno.
                        </div>
                        <div class="fields">
                            <label
                                >Nalog<select v-model="sub.user_id" :disabled="!!sub.id" required>
                                    <option v-for="m in members" :key="m.id" :value="m.id">
                                        {{ m.name }} · {{ m.email }}
                                    </option>
                                </select></label
                            >
                            <label>Tip<input v-model="sub.type" required /></label>
                            <label
                                >Stripe ID<input v-model="sub.stripe_id" required :disabled="!!sub.id"
                            /></label>
                            <label>Cena · Stripe ID<input v-model="sub.stripe_price" /></label>
                            <label
                                >Status<select v-model="sub.stripe_status">
                                    <option
                                        v-for="s in [
                                            'active',
                                            'trialing',
                                            'canceled',
                                            'past_due',
                                            'incomplete',
                                            'incomplete_expired',
                                            'unpaid',
                                            'paused',
                                        ]"
                                        :key="s"
                                    >
                                        {{ s }}
                                    </option>
                                </select></label
                            >
                            <label
                                >Kraj probnog perioda<input type="date" v-model="sub.trial_ends_at"
                            /></label>
                            <label>Kraj pretplate<input type="date" v-model="sub.ends_at" /></label>
                        </div>
                        <div role="alert" v-if="sub.hasErrors">{{ Object.values(sub.errors).join(' ') }}</div>
                        <div class="actions">
                            <button
                                v-if="sub.id && subscriptions.find((r) => r.id === sub.id)?.can_delete"
                                type="button"
                                @click="deleteSubscription"
                            >
                                Obriši zapis</button
                            ><button type="button" @click="managing = false">Zatvori</button
                            ><button class="primary" :disabled="sub.processing">Sačuvaj</button>
                        </div>
                    </form>
                </section>
                <section v-if="editing">
                    <form class="stack" @submit.prevent="save">
                        <h2>{{ form.id ? 'Izmena naloga' : 'Novi korisnik' }}</h2>
                        <div class="muted" v-if="currentUser">
                            {{ plans[currentUser.plan] }} · Fakture ovog meseca
                            {{ currentUser.monthly_invoices }}
                            <span v-if="currentUser.stripe_id"> · Stripe {{ currentUser.stripe_id }}</span>
                            <span v-if="currentUser.pm_last_four">
                                · {{ currentUser.pm_type }} •••• {{ currentUser.pm_last_four }}</span
                            >
                            <span v-if="currentUser.trial_ends_at">
                                · Proba do {{ shortDate(currentUser.trial_ends_at) }}</span
                            >
                        </div>
                        <div class="fields">
                            <label v-for="(text, k) in fields" :key="k"
                                >{{ text
                                }}<input
                                    v-model="form[k]"
                                    :type="k === 'password' ? 'password' : k === 'email' ? 'email' : 'text'"
                                    autocomplete="off"
                            /></label>
                            <label v-if="currentUser && form.email === currentUser.email"
                                >E-pošta potvrđena<input
                                    type="datetime-local"
                                    step="1"
                                    v-model="form.verified_at"
                            /></label>
                            <label class="check"
                                ><input type="checkbox" v-model="form.is_admin" />Administrator</label
                            >
                            <label class="check"
                                ><input type="checkbox" v-model="form.is_grandfathered" />Neograničen
                                pristup</label
                            >
                        </div>
                        <div v-if="form.hasErrors" role="alert">
                            {{ Object.values(form.errors).join(' ') }}
                        </div>
                        <div class="actions">
                            <button
                                type="button"
                                v-if="
                                    form.id &&
                                    form.id !== $page.props.viewerId &&
                                    users.find((r) => r.id === form.id)?.can_delete
                                "
                                @click="deleteAccount"
                            >
                                Obriši nalog
                            </button>
                            <button type="button" @click="editing = false">Zatvori</button
                            ><button class="primary" :disabled="form.processing">Sačuvaj</button>
                        </div>
                    </form>
                </section>
                <div class="admin-summary">
                    <button
                        v-for="[label, count, key] in summary"
                        :key="key"
                        :aria-pressed="filter === key"
                        @click="filter = key"
                    >
                        <span>{{ label }}</span
                        ><strong>{{ count }}</strong>
                    </button>
                </div>
                <section class="register-panel">
                    <div class="record-tools">
                        <label class="find-record"
                            ><UiIcon name="search" /><input
                                type="search"
                                aria-label="Pretraga"
                                :placeholder="
                                    users
                                        ? 'Ime, e-pošta, firma, PIB ili Stripe ID'
                                        : 'Ime, e-pošta ili Stripe ID'
                                "
                                v-model="query"
                        /></label>
                        <select aria-label="Plan ili status" v-model="filter">
                            <option value="">{{ users ? 'Svi planovi' : 'Svi statusi' }}</option>
                            <option v-for="(label, key) in users ? plans : statuses" :key="key" :value="key">
                                {{ label }}
                            </option>
                        </select>
                        <select aria-label="Uloga" v-if="users" v-model="role">
                            <option value="">Sve uloge</option>
                            <option value="admin">Administratori</option>
                            <option value="user">Korisnici</option>
                        </select>
                        <select aria-label="Redosled" v-model="sort">
                            <option value="new">Najnoviji</option>
                            <option value="old">Najstariji</option>
                            <option value="name">Po imenu</option>
                            <option v-if="users" value="usage">Najviše faktura</option>
                        </select>
                        <button
                            v-if="!editing && !managing && !removing && visible.some((r) => r.can_delete)"
                            @click="removing = true"
                        >
                            Grupno brisanje
                        </button>
                    </div>
                    <form class="record-tools" v-if="removing" @submit.prevent="deleteSelected">
                        <span
                            >{{
                                users
                                    ? 'Samo prazni nalozi bez administratorskih prava.'
                                    : 'Samo neaktivni lokalni zapisi. Stripe ostaje nepromenjen.'
                            }}
                            Za potvrdu upiši OBRIŠI.</span
                        >
                        <label
                            ><input
                                aria-label="Potvrda brisanja"
                                v-model="removal.confirmation"
                                autocomplete="off"
                        /></label>
                        <button type="button" @click="cancelRemoval">Odustani</button>
                        <button
                            :disabled="
                                !chosen.length || removal.processing || removal.confirmation !== 'OBRIŠI'
                            "
                        >
                            Obriši ({{ chosen.length }})
                        </button>
                        <div v-if="removal.hasErrors" role="alert">
                            {{ Object.values(removal.errors).join(' ') }}
                        </div>
                    </form>
                    <div class="record-row record-head">
                        <span>Nalog</span><span>{{ users ? 'Firma' : 'Pretplata' }}</span
                        ><span>{{ users ? 'Plan' : 'Status' }}</span
                        ><span>{{ users ? 'Fakture ovog meseca' : 'Kraj perioda' }}</span
                        ><span></span>
                    </div>
                    <div class="record-row" v-for="r in visible" :key="r.id">
                        <div class="record-name">
                            <input
                                v-if="removing"
                                type="checkbox"
                                :disabled="!r.can_delete"
                                :aria-label="'Izaberi ' + name(r)"
                                v-model="chosen"
                                :value="r.id"
                            />
                            <div>
                                <b>{{ name(r) }}</b
                                ><small>{{ r.email || r.owner?.email }}</small
                                ><small
                                    >{{ r.is_admin ? 'Administrator · ' : ''
                                    }}{{ shortDate(r.created_at) }}</small
                                >
                            </div>
                        </div>
                        <div>
                            {{ users ? r.business || 'Bez firme' : r.type
                            }}<small>{{ users ? r.pib : r.stripe_id }}</small>
                        </div>
                        <div>
                            <span
                                class="record-tag"
                                :class="{
                                    green: r.plan === 'paid' || r.stripe_status === 'active',
                                    red: ['unpaid', 'past_due'].includes(r.stripe_status),
                                }"
                                >{{ plans[r.plan] || statuses[r.stripe_status] || r.stripe_status }}</span
                            >
                        </div>
                        <div class="record-price" v-if="users">
                            <span class="mobile-caption">Fakture ovog meseca · </span
                            ><b>{{ r.monthly_invoices }} {{ r.plan === 'free' ? '/ ' + limit : '' }}</b
                            ><small v-if="r.plan === 'free' && r.monthly_invoices >= limit"
                                >Limit dostignut</small
                            >
                        </div>
                        <div class="record-price" v-else>
                            {{ shortDate(r.ends_at || r.trial_ends_at)
                            }}<small v-if="!r.ends_at && r.trial_ends_at">Probni period</small>
                        </div>
                        <div>
                            <button @click="users ? edit(r) : manage(r)">
                                {{ users ? 'Izmeni' : 'Detalji' }}</button
                            ><a v-if="subscriptions && r.owner" :href="'/admin/users/' + r.user_id + '/edit'"
                                >Nalog →</a
                            >
                        </div>
                    </div>
                    <div class="record-pages">
                        <span>{{
                            filtered.length ? filtered.length + ' rezultata' : 'Nema rezultata za ovaj izbor'
                        }}</span>
                        <template v-if="pages > 1"
                            ><button :disabled="page === 1" @click="page--">Prethodna</button>{{ page }} /
                            {{ pages
                            }}<button :disabled="page === pages" @click="page++">Sledeća</button></template
                        >
                    </div>
                </section>
            </template>
        </div>
    </Workspace>
</template>
<style scoped>
.management .metrics {
    grid-template-columns: repeat(3, minmax(0, 1fr));
}
.management .line.funnel {
    display: grid;
    grid-template-columns: 1fr 1fr 90px;
}
.management .funnel progress {
    width: 100%;
}
.management .funnel strong {
    text-align: right;
}
.mobile-caption {
    display: none;
}
@container (max-width:760px) {
    .mobile-caption {
        display: block;
        font-size: 11px;
        color: var(--muted);
    }
    .management .metrics {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@container (max-width:660px) {
    .management .line.funnel {
        grid-template-columns: 1fr auto;
    }
}

.admin-summary {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
}
.management .admin-summary button {
    align-items: flex-start;
    flex-direction: column;
    padding: 16px;
    background: white;
    color: var(--muted);
    border: 1px solid var(--line);
    border-radius: 14px;
}
.management .admin-summary strong {
    font-size: 24px;
    color: var(--ink);
}
.management .admin-summary button[aria-pressed='true'] {
    background: var(--tint);
    border-color: var(--accent);
    color: var(--accent);
}
.management progress {
    width: 32%;
    height: 10px;
    accent-color: var(--accent);
}
.management .record-name input {
    width: 16px;
    height: 16px;
    accent-color: var(--accent);
    flex: none;
}
.management .line {
    overflow-wrap: anywhere;
    flex-wrap: wrap;
}
@container (max-width:660px) {
    .admin-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .management progress {
        display: none;
    }
}
</style>
