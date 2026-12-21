<script setup>
import { reactive } from 'vue'
import { router, Link } from '@inertiajs/vue3'
import Workspace from './Workspace.vue'
import { money, date, state } from './invoiceDisplay'
const props = defineProps({ rows: Object, filters: Object, totals: Array })
const filter = reactive({ ...props.filters })
const tabs = { '': 'Sve', open: 'Nenaplaćene', late: 'Kasne', paid: 'Naplaćene', draft: 'Nacrti' }
function apply(status = filter.status) {
    filter.status = status
    router.get('/workspace/invoices', { ...filter }, { replace: true })
}
</script>
<template>
    <Workspace title="Fakture">
        <header class="row">
            <div>
                <small>Fakturisanje</small>
                <h1>
                    Fakture <span class="count">{{ rows.total }}</span>
                </h1>
            </div>
            <div class="row">
                <a href="/admin/invoices">Sve vrste dokumenata ↗</a
                ><Link class="action primary" href="/workspace/invoices/new">+ Nova faktura</Link>
            </div>
        </header>
        <section class="register">
            <div class="tabs row">
                <button
                    type="button"
                    v-for="(name, key) in tabs"
                    :key="key"
                    :aria-pressed="filter.status === key"
                    @click="apply(key)"
                >
                    {{ name }}
                </button>
            </div>
            <form class="search" @submit.prevent="apply()">
                <input
                    type="search"
                    aria-label="Broj fakture, klijent ili PIB"
                    v-model.trim="filter.q"
                    placeholder="Broj fakture, klijent ili PIB"
                    @search="!filter.q && apply()"
                />
                <input type="month" v-model="filter.month" aria-label="Mesec izdavanja" @change="apply()" />
                <select v-model="filter.currency" aria-label="Valuta" @change="apply()">
                    <option value="">Sve valute</option>
                    <option v-for="c in ['RSD', 'EUR', 'USD', 'GBP', 'CHF']" :key="c">{{ c }}</option>
                </select>
                <button>Pretraži</button>
            </form>
            <div class="amounts" v-for="t in totals" :key="t.currency">
                <div>
                    <small>Fakturisano</small><b>{{ money(t.billed) }} {{ t.currency }}</b>
                </div>
                <div>
                    <small>Naplaćeno</small><b>{{ money(t.collected) }} {{ t.currency }}</b>
                </div>
                <div>
                    <small>Za naplatu</small><b>{{ money(t.billed - t.collected) }} {{ t.currency }}</b>
                </div>
            </div>
            <div class="entries">
                <div class="entry headings">
                    <span>Broj / klijent</span><span>Izdata</span><span>Dospeće</span><span>Status</span
                    ><span>Iznos</span>
                </div>
                <Link
                    class="entry"
                    v-for="row in rows.data"
                    :key="row.id"
                    :href="'/workspace/invoices/' + row.id"
                >
                    <div>
                        <strong>{{ row.invoice_number }}</strong><small>{{ row.client }}</small>
                    </div>
                    <span>{{ date(row.issue_date) }}</span>
                    <span :class="{ late: row.late }">{{ date(row.due_date) }}</span>
                    <span
                        ><b class="pill" :class="[row.status, { late: row.late }]">{{ state(row) }}</b></span
                    >
                    <strong>{{ money(row.amount) }} {{ row.currency }}</strong>
                </Link>
            </div>
            <div class="empty" v-if="!rows.total">
                <h2>Nema faktura za ovaj izbor</h2>
                <Link href="/workspace/invoices">Prikaži sve fakture</Link>
            </div>
            <div v-if="rows.total" class="row pager">
                <span>{{ rows.from }}–{{ rows.to }} od {{ rows.total }}</span>
                <div class="row">
                    <Link v-if="rows.prev_page_url" class="action" :href="rows.prev_page_url"
                        >← Prethodna</Link
                    >
                    <Link v-if="rows.next_page_url" class="action" :href="rows.next_page_url">Sledeća →</Link>
                </div>
            </div>
        </section>
    </Workspace>
</template>
