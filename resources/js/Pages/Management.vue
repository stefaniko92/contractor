<script setup>
import { computed, ref } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import Workspace from './Workspace.vue'
const p = defineProps({
    users: Array,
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
    is_admin: false,
    is_grandfathered: false,
})
const editing = ref(false),
    query = ref('')
const filtered = computed(() =>
    (p.users || p.subscriptions).filter((r) =>
        JSON.stringify(r).toLowerCase().includes(query.value.toLowerCase()),
    ),
)
function edit(user) {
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
        ><div class="stack">
            <header class="row">
                <h1>{{ title }}</h1>
                <button v-if="users" class="primary" @click="edit()">+ Novi korisnik</button
                ><button v-if="subscriptions" class="primary" @click="manage()">
                    + Evidentiraj pretplatu
                </button>
            </header>
            <template v-if="operations">
                <div class="metrics">
                    <section class="stack" v-for="(text, k) in stats" :key="k">
                        <small>{{ text }}</small><strong>{{ operations.stats[k] }}</strong>
                    </section>
                </div>
                <section>
                    <h2>Aktivacija korisnika</h2>
                    <div class="row line" v-for="r in operations.funnel" :key="r.label">
                        {{ r.label }}<strong>{{ r.count }} · {{ r.rate ?? 0 }}%</strong>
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
                    <div class="row line" v-for="r in operations[k]" :key="r.url + r.invoice_number">
                        <a :href="r.url">{{ r.name || r.user }}</a>{{ r.step || r.invoice_number }}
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
                            <button v-if="sub.id" type="button" @click="deleteSubscription">
                                Obriši zapis</button
                            ><button type="button" @click="managing = false">Zatvori</button
                            ><button class="primary" :disabled="sub.processing">Sačuvaj</button>
                        </div>
                    </form>
                </section>
                <section v-if="editing">
                    <form class="stack" @submit.prevent="save">
                        <div class="fields">
                            <label v-for="(text, k) in fields" :key="k"
                                >{{ text
                                }}<input
                                    v-model="form[k]"
                                    :type="k === 'password' ? 'password' : k === 'email' ? 'email' : 'text'"
                                    autocomplete="off"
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
                                v-if="form.id && form.id !== $page.props.viewerId"
                                @click="deleteAccount"
                            >
                                Obriši nalog
                            </button>
                            <button type="button" @click="editing = false">Zatvori</button
                            ><button class="primary" :disabled="form.processing">Sačuvaj</button>
                        </div>
                    </form>
                </section>
                <section class="stack">
                    <div class="row">
                        <input
                            type="search"
                            aria-label="Pretraga"
                            placeholder="Pretraži naloge…"
                            v-model="query"
                        />{{ filtered.length }} rezultata
                    </div>
                    <div class="data-grid">
                        <table>
                            <thead>
                                <tr>
                                    <th>Ime</th>
                                    <th>E-pošta</th>
                                    <th>Status</th>
                                    <th>{{ users ? 'Kompanija' : 'Kraj perioda' }}</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="r in filtered" :key="r.id">
                                    <td>{{ r.name || r.owner?.name }}</td>
                                    <td>{{ r.email || r.owner?.email }}</td>
                                    <td>
                                        {{ r.stripe_status || (r.is_admin ? 'Administrator' : 'Korisnik') }}
                                    </td>
                                    <td>
                                        {{
                                            r.company_name ||
                                            r.ends_at?.slice(0, 10) ||
                                            r.trial_ends_at?.slice(0, 10)
                                        }}
                                    </td>
                                    <td>
                                        <button v-if="users" @click="edit(r)">Izmeni</button
                                        ><button v-else @click="manage(r)">Detalji</button>
                                        <a v-if="subscriptions" :href="'/admin/users/' + r.user_id + '/edit'"
                                            >Nalog →</a
                                        >
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section></template
            >
        </div></Workspace
    >
</template>
