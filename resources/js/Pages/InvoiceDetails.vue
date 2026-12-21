<script setup>
import { computed, ref } from 'vue'
import { Link, useForm } from '@inertiajs/vue3'
import Workspace from './Workspace.vue'
import UiIcon from './UiIcon.vue'
import InvoicePreview from './InvoicePreview.vue'
import { money, date, state } from './invoiceDisplay'
const props = defineProps({ record: Object, today: String })
const remaining = computed(() => (Math.round(props.record.amount * 100) - props.record.paid) / 100)
const payment = useForm({ date: props.today, amount: remaining.value, paid: props.record.paid })
const active = ref('')
const action = useForm({ amount: null, reason: '', advances: [] })
const label =
    { profaktura: 'Profaktura', avansna_faktura: 'Avansna faktura', knjizno_odobrenje: 'Knjižno odobrenje' }[
        props.record.invoice_document_type
    ] || 'Faktura'
function submit() {
    action.post('/workspace/invoices/' + props.record.id + '/actions/' + active.value)
}
function save() {
    if (!payment.processing)
        payment.post('/workspace/invoices/' + props.record.id + '/payments', { preserveScroll: true })
}
</script>
<template>
    <Workspace :title="label + ' ' + record.invoice_number">
        <header class="row document-heading">
            <div>
                <Link
                    :href="
                        record.invoice_document_type === 'profaktura'
                            ? '/admin/profakturas'
                            : record.invoice_document_type === 'avansna_faktura'
                              ? '/admin/avansna-fakturas'
                              : '/workspace/invoices'
                    "
                    ><UiIcon name="back" :size="14" /> Nazad na listu</Link
                >
                <h1>{{ label }} {{ record.invoice_number }}</h1>
            </div>
            <div class="row">
                <Link
                    v-if="
                        !record.is_storno && ['profaktura', 'faktura'].includes(record.invoice_document_type)
                    "
                    class="action"
                    :href="
                        '/workspace/invoices/new?copy_from_' +
                        (record.invoice_document_type === 'profaktura' ? 'profaktura' : 'invoice') +
                        '=' +
                        record.id
                    "
                    ><UiIcon name="copy" :size="16" />{{
                        record.invoice_document_type === 'profaktura' ? 'Kreiraj fakturu' : 'Kopiraj'
                    }}</Link
                >
                <a class="action" :href="'/invoices/' + record.id + '/print'" target="_blank" rel="noopener"
                    >Štampaj</a
                >
                <a
                    class="action primary"
                    :href="'/invoices/' + record.id + '/download'"
                    target="_blank"
                    rel="noopener"
                    ><UiIcon name="download" :size="16" />Preuzmi PDF</a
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
                    <h2><UiIcon name="wallet" /> Uplate</h2>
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
                <section class="advanced" v-if="record.sef || Object.keys(record.actions).length">
                    <h2>Rad sa dokumentom</h2>
                    <small v-if="record.sef">SEF · {{ record.sef }}</small>

                    <button v-for="(text, key) in record.actions" :key="key" @click="active = key">
                        {{ text }}
                    </button>
                    <form class="stack" v-if="active" @submit.prevent="submit">
                        <strong>{{ record.actions[active] }}</strong>
                        <label v-if="['advance', 'create_credit_note'].includes(active)"
                            >Iznos<input
                                type="number"
                                step="0.01"
                                min="0.01"
                                required
                                v-model="action.amount"
                        /></label>
                        <label v-if="active === 'create_credit_note'"
                            >Razlog<textarea required v-model="action.reason" />
                        </label>
                        <template v-if="active === 'final'"
                            ><label v-for="a in record.advances" :key="a.id"
                                ><input type="checkbox" v-model="action.advances" :value="a.id" />{{
                                    a.invoice_number
                                }}
                                · {{ a.amount }}</label
                            ></template
                        >
                        <p role="alert">{{ Object.values(action.errors).join(' ') }}</p>
                        <button class="primary" :disabled="action.processing">Potvrdi</button
                        ><button type="button" @click="active = ''">Odustani</button>
                    </form>
                </section>
            </div>
        </div>
    </Workspace>
</template>
