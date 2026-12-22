<script setup>
import { computed, ref, watch } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import { date } from './invoiceDisplay'
import UiIcon from './UiIcon.vue'
const props = defineProps({ rows: Array })
defineEmits(['edit', 'remove'])
const query = ref(''),
    market = ref('all'),
    sort = ref('latest'),
    page = ref(1),
    verification = ref(null)
const domestic = (r) => Number(r.is_domestic) === 1
const counts = computed(() => {
    const all = props.rows.length,
        local = props.rows.filter(domestic).length
    return { all, local, foreign: all - local }
})
const clients = computed(() => {
    const text = query.value.trim().toLowerCase()
    const result = props.rows.filter(
        (r) =>
            (market.value === 'all' || domestic(r) === (market.value === 'local')) &&
            Object.values(r).join(' ').toLowerCase().includes(text),
    )
    if (sort.value === 'name') result.sort((a, b) => a.company_name.localeCompare(b.company_name, 'sr-Latn'))
    if (sort.value === 'invoice')
        result.sort((a, b) => (b.last_invoice || '').localeCompare(a.last_invoice || ''))
    return result
})
watch([market, query, sort], () => (page.value = 1))
watch(clients, (rows) => (page.value = Math.max(1, Math.min(page.value, Math.ceil(rows.length / 25)))))
function verify(row) {
    verification.value = row.id
    router.post(
        '/admin/clients/' + row.id + '/verify',
        {},
        { preserveScroll: true, onFinish: () => (verification.value = null) },
    )
}
const initials = (name) =>
    name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((w) => w[0])
        .join('')
        .toUpperCase()
</script>
<template>
    <div class="customer-book">
        <div class="overview-strip">
            <button
                v-for="(label, key) in { all: 'Svi klijenti', local: 'Domaći', foreign: 'Strani' }"
                :key="key"
                @click="market = key"
                :aria-pressed="market === key"
            >
                <span
                    ><UiIcon
                        :name="key === 'all' ? 'users' : key === 'local' ? 'tax' : 'globe'"
                        :size="17"
                    />{{ label }}</span
                ><strong>{{ counts[key] }}</strong>
            </button>
        </div>
        <section class="book-panel">
            <div class="book-tools row">
                <label
                    ><UiIcon name="search" /><input
                        type="search"
                        aria-label="Pretraga klijenata"
                        v-model="query"
                        placeholder="Naziv, PIB, grad ili e-pošta"
                /></label>
                <select v-model="sort" aria-label="Redosled klijenata">
                    <option value="latest">Najnoviji</option>
                    <option value="name">Naziv A–Ž</option>
                    <option value="invoice">Poslednja faktura</option>
                </select>
            </div>
            <div class="customer-line book-labels">
                <span>Klijent</span><span>PIB / poreski broj</span><span>Poslednja faktura</span
                ><span>SEF</span><span></span>
            </div>
            <div v-for="r in clients.slice((page - 1) * 25, page * 25)" :key="r.id" class="customer-line">
                <button class="customer-identity" @click="$emit('edit', r)">
                    <i class="portrait" :data-tone="r.company_name.charCodeAt(0) % 4">{{
                        initials(r.company_name)
                    }}</i
                    ><span
                        >{{ r.company_name
                        }}<small>{{
                            [r.city, r.country].filter(Boolean).join(', ') ||
                            r.email ||
                            (domestic(r) ? 'Srbija' : 'Inostranstvo')
                        }}</small></span
                    >
                </button>
                <span class="identity-no"
                    >{{ r.tax_id || '—' }}<small>{{ r.currency }}</small></span
                >
                <span class="last-bill">{{ r.last_invoice ? date(r.last_invoice) : 'Bez faktura' }}</span>
                <div>
                    <button
                        v-if="domestic(r) && r.tax_id"
                        class="verify-client"
                        :class="{ verified: r.verification === 'active' }"
                        :disabled="verification !== null"
                        @click="verify(r)"
                        title="Proveri na SEF-u"
                    >
                        {{
                            verification === r.id
                                ? 'Provera…'
                                : { active: 'Aktivan', not_found: 'Nije na SEF-u', error: 'Pokušaj ponovo' }[
                                      r.verification
                                  ] || 'Proveri'
                        }}</button
                    ><small v-else>—</small>
                    <small v-if="r.verifiedAt">{{ r.verifiedAt }}</small>
                    <small v-if="r.verificationError" class="late">{{ r.verificationError }}</small>
                </div>
                <div class="actions">
                    <Link :href="'/workspace/invoices/new?client=' + r.id"
                        ><UiIcon name="plus" :size="15" />Faktura</Link
                    >
                    <button @click="$emit('edit', r)" title="Izmeni" :aria-label="'Izmeni ' + r.company_name">
                        <UiIcon name="edit" :size="16" />
                    </button>
                    <button
                        @click="$emit('remove', r)"
                        title="Obriši"
                        :aria-label="'Obriši ' + r.company_name"
                    >
                        <UiIcon name="trash" :size="16" />
                    </button>
                </div>
            </div>
            <div v-if="!clients.length" class="empty">
                {{
                    rows.length ? 'Nema klijenata za ovaj izbor.' : 'Dodaj prvog klijenta ručno ili po PIB-u.'
                }}
            </div>
            <div class="row book-pagination" v-else>
                <small
                    >{{ (page - 1) * 25 + 1 }}–{{ Math.min(page * 25, clients.length) }} od
                    {{ clients.length }}</small
                >
                <div v-if="clients.length > 25" class="actions">
                    <button :disabled="page === 1" @click="page--">Prethodna</button
                    ><button :disabled="page * 25 >= clients.length" @click="page++">Sledeća</button>
                </div>
            </div>
        </section>
    </div>
</template>
