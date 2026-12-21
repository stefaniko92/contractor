<script setup>
import { computed } from 'vue'
import { Link, useForm } from '@inertiajs/vue3'
import Workspace from './Workspace.vue'
import InvoicePreview from './InvoicePreview.vue'
import { money, date, state } from './invoiceDisplay'
const props = defineProps({ record: Object, today: String })
const remaining = computed(() => (Math.round(props.record.amount * 100) - props.record.paid) / 100)
const payment = useForm({ date: props.today, amount: remaining.value, paid: props.record.paid })
const admin = '/admin/invoices/' + props.record.id + '/edit'
function save() {
    if (!payment.processing)
        payment.post('/workspace/invoices/' + props.record.id + '/payments', { preserveScroll: true })
}
</script>
<template>
    <Workspace :title="'Faktura ' + record.invoice_number">
        <header class="row">
            <div>
                <Link href="/workspace/invoices">← Sve fakture</Link>
                <h1>Faktura {{ record.invoice_number }}</h1>
            </div>
            <div class="row">
                <Link
                    v-if="!record.is_storno"
                    class="action"
                    :href="'/workspace/invoices/new?copy_from_invoice=' + record.id"
                    >Kopiraj</Link
                >
                <a class="action" :href="'/invoices/' + record.id + '/print'" target="_blank" rel="noopener"
                    >Štampaj</a
                >
                <a
                    class="action primary"
                    :href="'/invoices/' + record.id + '/download'"
                    target="_blank"
                    rel="noopener"
                    >Preuzmi PDF ↓</a
                >
            </div>
        </header>
        <div class="detailgrid">
            <InvoicePreview :invoice-id="record.id" />
            <div class="info">
                <section>
                    <div class="row">
                        <b class="pill" :class="[record.status, { late: record.late }]">{{
                            state(record)
                        }}</b><small>{{ date(record.issue_date) }}</small>
                    </div>
                    <h2>{{ record.client }}</h2>
                    <div class="amount">{{ money(record.amount) }} {{ record.currency }}</div>
                    <small>Dospeće {{ date(record.due_date) }}</small>
                    <p v-if="record.description" class="note">{{ record.description }}</p>
                </section>
                <section v-if="record.canPay || record.payments.length">
                    <h2>Uplate</h2>
                    <div class="payrow row" v-for="p in record.payments" :key="p.id">
                        <small>{{ date(p.date) }}</small><b>{{ money(p.amount) }} {{ record.currency }}</b>
                    </div>
                    <form v-if="record.canPay && remaining > 0" @submit.prevent="save">
                        <div class="payrow row">
                            <span>Preostalo</span
                            ><strong>{{ money(remaining) }} {{ record.currency }}</strong>
                        </div>
                        <label
                            >Datum uplate<input v-model="payment.date" type="date" :max="today" required
                        /></label>
                        <label
                            >Iznos uplate<input
                                v-model="payment.amount"
                                type="number"
                                min="0.01"
                                step="0.01"
                                :max="remaining"
                                required
                        /></label>
                        <p role="alert" v-if="payment.hasErrors">
                            {{ Object.values(payment.errors).join(' ') }}
                        </p>
                        <button class="primary" :disabled="payment.processing">Evidentiraj uplatu</button>
                    </form>
                </section>
                <section class="advanced">
                    <h2>Rad sa dokumentom</h2>
                    <small v-if="record.sef">SEF · {{ record.sef }}</small>
                    <a v-for="(label, key) in record.actions" :href="admin + '?action=' + key" :key="key"
                        >{{ label }} ↗</a
                    >
                    <a :href="admin">Sve opcije u Filamentu ↗</a>
                </section>
            </div>
        </div>
    </Workspace>
</template>
