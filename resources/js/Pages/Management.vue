<script setup>
import { tr, formatLocale } from '../locale'

import ListTools from './ListTools.vue'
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
const title = p.users ? tr('Korisnici') : p.subscriptions ? tr('Pretplate') : tr('Operativni pregled')
const stats = {
    total_users: tr('Korisnici'),
    new_users: tr('Novi za 30 dana'),
    paid_users: tr('Plaćeni nalozi'),
    trials: tr('Probni period'),
    sef_failures: tr('SEF greške'),
    drafts_older_than_day: tr('Nacrti stariji od dana'),
}
const fields = {
    name: tr('Ime i prezime'),
    email: tr('E-pošta'),
    password: tr('Nova lozinka'),
    company_name: tr('Kompanija'),
    tax_id: tr('PIB'),
    address: tr('Adresa'),
    phone: tr('Telefon'),
    default_currency: tr('Valuta'),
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
const plans = { free: tr('Besplatan'), paid: tr('Pretplata'), legacy: tr('Neograničen') }
const statuses = {
    active: tr('Aktivna'),
    trialing: tr('Probni period'),
    canceled: tr('Otkazana'),
    past_due: tr('Kašnjenje'),
    incomplete: tr('Nepotpuna'),
    incomplete_expired: tr('Istekla'),
    unpaid: tr('Neplaćena'),
    paused: tr('Pauzirana'),
}
const filter = ref(''),
    role = ref(''),
    sort = ref('new')
const entries = computed(() => p.users || p.subscriptions || [])
const summary = computed(() => [
    [tr('Ukupno'), entries.value.length, ''],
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
const name = (r) => r.name || r.owner?.name || tr('Bez naloga')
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
    if (sort.value === 'name') rows.sort((a, b) => name(a).localeCompare(name(b), formatLocale))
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
        tr('Trajno brisanje naloga i njegovih podataka. Unesi adresu e-pošte naloga za potvrdu.'),
    )
    if (email)
        router.delete('/admin/users/' + form.id, {
            data: { email },
            onSuccess: () => (editing.value = false),
        })
}
function deleteSubscription() {
    if (confirm(tr('Obrisati lokalni zapis? Stripe pretplata ostaje nepromenjena.')))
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
                            ? tr('Aktivacija i poteškoće u poslednjih 30 dana')
                            : users
                              ? tr('Pristup aplikaciji i potrošnja mesečnog limita')
                              : tr('Lokalna evidencija pretplata')
                    }}</small>
                </div>
                <button v-if="users" class="primary" @click="edit()">{{ tr('+ Novi korisnik') }}</button
                ><button v-if="subscriptions" class="primary" @click="manage()">
                    {{ tr('+ Evidentiraj pretplatu') }}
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
                    <h2>{{ tr('Aktivacija korisnika · 30 dana') }}</h2>
                    <div class="row line funnel" v-for="r in operations.funnel" :key="r.label">
                        <span>{{ r.label }}</span
                        ><progress max="100" :value="r.rate || 0"></progress
                        ><strong>{{ r.count }} · {{ r.rate ?? 0 }}%</strong>
                    </div>
                </section>
                <section
                    v-for="(text, k) in {
                        blockers: tr('Nedovršeni koraci'),
                        drafts: tr('Nacrti'),
                        sef_failures: tr('SEF greške'),
                    }"
                    :key="k"
                >
                    <h2>{{ text }}</h2>
                    <p v-if="!operations[k].length" class="muted">{{ tr('Nema stavki za prikaz.') }}</p>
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
                        <h2>{{ tr('Evidencija pretplate') }}</h2>
                        <div class="muted">
                            {{
                                tr(
                                    'Izmene utiču na pristup aplikaciji. Naplata na Stripe-u se vodi odvojeno.',
                                )
                            }}
                        </div>
                        <div class="fields">
                            <label
                                >{{ tr('Nalog')
                                }}<select v-model="sub.user_id" :disabled="!!sub.id" required>
                                    <option v-for="m in members" :key="m.id" :value="m.id">
                                        {{ m.name }} · {{ m.email }}
                                    </option>
                                </select></label
                            >
                            <label>{{ tr('Tip') }}<input v-model="sub.type" required /></label>
                            <label
                                >Stripe ID<input v-model="sub.stripe_id" required :disabled="!!sub.id"
                            /></label>
                            <label>{{ tr('Cena · Stripe ID') }}<input v-model="sub.stripe_price" /></label>
                            <label
                                >{{ tr('Status')
                                }}<select v-model="sub.stripe_status">
                                    <option v-for="(label, id) in statuses" :key="id" :value="id">
                                        {{ label }}
                                    </option>
                                </select></label
                            >
                            <label
                                >{{ tr('Kraj probnog perioda')
                                }}<input type="date" v-model="sub.trial_ends_at"
                            /></label>
                            <label
                                >{{ tr('Kraj pretplate') }}<input type="date" v-model="sub.ends_at"
                            /></label>
                        </div>
                        <div role="alert" v-if="sub.hasErrors">{{ Object.values(sub.errors).join(' ') }}</div>
                        <div class="actions">
                            <button
                                v-if="sub.id && subscriptions.find((r) => r.id === sub.id)?.can_delete"
                                type="button"
                                @click="deleteSubscription"
                            >
                                {{ tr('Obriši zapis') }}</button
                            ><button type="button" @click="managing = false">{{ tr('Zatvori') }}</button
                            ><button class="primary" :disabled="sub.processing">{{ tr('Sačuvaj') }}</button>
                        </div>
                    </form>
                </section>
                <section v-if="editing">
                    <form class="stack" @submit.prevent="save">
                        <h2>{{ form.id ? tr('Izmena naloga') : tr('Novi korisnik') }}</h2>
                        <div class="muted" v-if="currentUser">
                            {{ plans[currentUser.plan] }} {{ tr('· Fakture ovog meseca') }}
                            {{ currentUser.monthly_invoices }}
                            <span v-if="currentUser.stripe_id"> · Stripe {{ currentUser.stripe_id }}</span>
                            <span v-if="currentUser.pm_last_four">
                                · {{ currentUser.pm_type }} •••• {{ currentUser.pm_last_four }}</span
                            >
                            <span v-if="currentUser.trial_ends_at">
                                {{ tr('· Proba do') }} {{ shortDate(currentUser.trial_ends_at) }}</span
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
                                >{{ tr('E-pošta potvrđena')
                                }}<input type="datetime-local" step="1" v-model="form.verified_at"
                            /></label>
                            <label class="check"
                                ><input type="checkbox" v-model="form.is_admin" />{{
                                    tr('Administrator')
                                }}</label
                            >
                            <label class="check"
                                ><input type="checkbox" v-model="form.is_grandfathered" />{{
                                    tr('Neograničen pristup')
                                }}</label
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
                                {{ tr('Obriši nalog') }}
                            </button>
                            <button type="button" @click="editing = false">{{ tr('Zatvori') }}</button
                            ><button class="primary" :disabled="form.processing">{{ tr('Sačuvaj') }}</button>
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
                                :aria-label="tr('Pretraga')"
                                :placeholder="
                                    users
                                        ? tr('Ime, e-pošta, firma, PIB ili Stripe ID')
                                        : tr('Ime, e-pošta ili Stripe ID')
                                "
                                v-model="query"
                        /></label>
                        <select :aria-label="tr('Plan ili status')" v-model="filter">
                            <option value="">{{ users ? tr('Svi planovi') : tr('Svi statusi') }}</option>
                            <option v-for="(label, key) in users ? plans : statuses" :key="key" :value="key">
                                {{ label }}
                            </option>
                        </select>
                        <select :aria-label="tr('Uloga')" v-if="users" v-model="role">
                            <option value="">{{ tr('Sve uloge') }}</option>
                            <option value="admin">{{ tr('Administratori') }}</option>
                            <option value="user">{{ tr('Korisnici') }}</option>
                        </select>
                        <select :aria-label="tr('Redosled')" v-model="sort">
                            <option value="new">{{ tr('Najnoviji') }}</option>
                            <option value="old">{{ tr('Najstariji') }}</option>
                            <option value="name">{{ tr('Po imenu') }}</option>
                            <option v-if="users" value="usage">{{ tr('Najviše faktura') }}</option>
                        </select>
                        <button
                            v-if="!editing && !managing && !removing && visible.some((r) => r.can_delete)"
                            @click="removing = true"
                        >
                            {{ tr('Grupno brisanje') }}
                        </button>
                    </div>
                    <form class="record-tools" v-if="removing" @submit.prevent="deleteSelected">
                        <span
                            >{{
                                users
                                    ? tr('Samo prazni nalozi bez administratorskih prava.')
                                    : tr('Samo neaktivni lokalni zapisi. Stripe ostaje nepromenjen.')
                            }}
                            {{ tr('Za potvrdu upiši OBRIŠI.') }}</span
                        >
                        <label
                            ><input
                                :aria-label="tr('Potvrda brisanja')"
                                v-model="removal.confirmation"
                                autocomplete="off"
                        /></label>
                        <button type="button" @click="cancelRemoval">{{ tr('Odustani') }}</button>
                        <button
                            :disabled="
                                !chosen.length || removal.processing || removal.confirmation !== 'OBRIŠI'
                            "
                        >
                            {{ tr('Obriši (') }}{{ chosen.length }})
                        </button>
                        <div v-if="removal.hasErrors" role="alert">
                            {{ Object.values(removal.errors).join(' ') }}
                        </div>
                    </form>
                    <ListTools
                        :area="users ? 'users' : 'subscriptions'"
                        :columns="[
                            users ? tr('Firma') : tr('Pretplata'),
                            users ? tr('Plan') : tr('Status'),
                            users ? tr('Fakture ovog meseca') : tr('Kraj perioda'),
                        ]"
                        ><div class="record-row record-head">
                            <span>{{ tr('Nalog') }}</span
                            ><span>{{ users ? tr('Firma') : tr('Pretplata') }}</span
                            ><span>{{ users ? tr('Plan') : tr('Status') }}</span
                            ><span>{{ users ? tr('Fakture ovog meseca') : tr('Kraj perioda') }}</span
                            ><span></span>
                        </div>
                        <div class="record-row" v-for="r in visible" :key="r.id">
                            <div class="record-name">
                                <input
                                    v-if="removing"
                                    type="checkbox"
                                    :disabled="!r.can_delete"
                                    :aria-label="tr('Izaberi') + ' ' + name(r)"
                                    v-model="chosen"
                                    :value="r.id"
                                />
                                <div>
                                    <b>{{ name(r) }}</b
                                    ><small>{{ r.email || r.owner?.email }}</small
                                    ><small
                                        >{{ r.is_admin ? tr('Administrator ·') + ' ' : ''
                                        }}{{ shortDate(r.created_at) }}</small
                                    >
                                </div>
                            </div>
                            <div>
                                {{ users ? r.business || tr('Bez firme') : r.type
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
                                <span class="mobile-caption">{{ tr('Fakture ovog meseca ·') }} </span
                                ><b>{{ r.monthly_invoices }} {{ r.plan === 'free' ? '/ ' + limit : '' }}</b
                                ><small v-if="r.plan === 'free' && r.monthly_invoices >= limit">{{
                                    tr('Limit dostignut')
                                }}</small>
                            </div>
                            <div class="record-price" v-else>
                                {{ shortDate(r.ends_at || r.trial_ends_at)
                                }}<small v-if="!r.ends_at && r.trial_ends_at">{{
                                    tr('Probni period')
                                }}</small>
                            </div>
                            <div>
                                <button @click="users ? edit(r) : manage(r)">
                                    {{ users ? tr('Izmeni') : tr('Detalji') }}</button
                                ><a
                                    v-if="subscriptions && r.owner"
                                    :href="'/admin/users/' + r.user_id + '/edit'"
                                    >{{ tr('Nalog →') }}</a
                                >
                            </div>
                        </div>
                    </ListTools>
                    <div class="record-pages">
                        <span>{{
                            filtered.length
                                ? filtered.length + (' ' + tr('rezultata'))
                                : tr('Nema rezultata za ovaj izbor')
                        }}</span>
                        <template v-if="pages > 1"
                            ><button :disabled="page === 1" @click="page--">{{ tr('Prethodna') }}</button
                            >{{ page }} / {{ pages
                            }}<button :disabled="page === pages" @click="page++">
                                {{ tr('Sledeća') }}
                            </button></template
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
