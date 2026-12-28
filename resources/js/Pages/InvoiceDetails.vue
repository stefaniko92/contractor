<script setup>
import { tr } from '../locale'

import { computed, ref } from 'vue'
import { Link, useForm } from '@inertiajs/vue3'
import Workspace from './Workspace.vue'
import UiIcon from './UiIcon.vue'
import InvoicePreview from './InvoicePreview.vue'
import { money, date, state } from './invoiceDisplay'
const props = defineProps({ record: Object, today: String })
const net = computed(() => props.record.net ?? Math.round(props.record.amount * 100))
const remaining = computed(() => (net.value - props.record.paid) / 100)
const editing = ref(null)
const language = ref('')
const languageQuery = computed(() => language.value ? '?language=' + language.value : '')
const correction = useForm({ amount: null, date: '', paid: props.record.paid })
function editPayment(entry) {
    correction.clearErrors()
    editing.value = entry
    correction.amount = entry.amount
    correction.date = entry.date
}
function correct(cancel = false) {
    if (correction.processing || !editing.value) return
    const url = '/workspace/invoices/' + props.record.id + '/payments/' + editing.value.id
    if (cancel) {
        if (
            confirm(
                tr('Poništi evidenciju uplate od') +
                    ' ' +
                    money(editing.value.amount) +
                    ' ' +
                    props.record.currency +
                    tr('? Ovo ne menja transakciju u banci.'),
            )
        )
            correction.delete(url)
    } else correction.put(url)
}
const payment = useForm({ date: props.today, amount: remaining.value, paid: props.record.paid })
const active = ref('')
const action = useForm({
    amount: null,
    reason: '',
    advances: [],
    due_date: props.record.due_date || props.today,
})
const label =
    {
        profaktura: tr('Profaktura'),
        avansna_faktura: tr('Avansna faktura'),
        knjizno_odobrenje: tr('Knjižno odobrenje'),
    }[props.record.invoice_document_type] || tr('Faktura')
function chooseAction(key) {
    action.reset()
    action.clearErrors()
    active.value = key
}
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
                    ><UiIcon name="back" :size="14" /> {{ tr('Nazad na listu') }}</Link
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
                        record.invoice_document_type === 'profaktura' ? tr('Kreiraj fakturu') : tr('Kopiraj')
                    }}</Link
                >
                <Link
                    v-if="
                        !record.is_storno &&
                        ['avansna_faktura', 'profaktura'].includes(record.invoice_document_type)
                    "
                    class="action"
                    :href="'/workspace/invoices/new?duplicate=' + record.id"
                    ><UiIcon name="copy" :size="16" />{{ tr('Kopiraj') }}</Link
                >
                <select class="action" v-model="language" :aria-label="tr('Jezik PDF-a')">
                    <option value="">{{ tr('Jezik PDF-a') }}</option>
                    <option value="sr">Srpski</option>
                    <option value="en">English</option>
                    <option value="both">English / Srpski</option>
                </select>
                <a
                    class="action"
                    :href="'/invoices/' + record.id + '/print' + languageQuery"
                    target="_blank"
                    rel="noopener"
                    >{{ tr('Štampaj') }}</a
                >
                <a
                    class="action primary"
                    :href="'/invoices/' + record.id + '/download' + languageQuery"
                    target="_blank"
                    rel="noopener"
                    ><UiIcon name="download" :size="16" />{{ tr('Preuzmi PDF') }}</a
                >
            </div>
        </header>
        <div class="detailgrid">
            <InvoicePreview :invoice-id="record.id" :language="language" />
            <div class="info">
                <section>
                    <div class="row">
                        <b class="pill" :class="[record.status, { late: record.late }]">{{ state(record) }}</b
                        ><small>{{ date(record.issue_date) }}</small>
                    </div>
                    <h2>{{ record.client }}</h2>
                    <div class="amount">{{ money(record.amount) }} {{ record.currency }}</div>
                    <div class="balance-box" v-if="net < Math.round(record.amount * 100)">
                        <div>
                            {{ tr('Odobreno ·') }} {{ money(record.amount - net / 100) }}
                            {{ record.currency }}
                        </div>
                        <b>{{ tr('Posle odobrenja ·') }} {{ money(net / 100) }} {{ record.currency }}</b>
                    </div>
                    <small>{{ tr('Dospeće') }} {{ date(record.due_date) }}</small>
                    <p v-if="record.description" class="note">{{ record.description }}</p>
                </section>
                <section v-if="record.canPay || record.payments.length">
                    <h2><UiIcon name="wallet" /> {{ tr('Uplate') }}</h2>
                    <div class="payrow row" v-for="p in record.payments" :key="p.id">
                        <small>{{ date(p.date) }}</small
                        ><b>{{ money(p.amount) }} {{ record.currency }}</b>
                        <button
                            v-if="record.editablePayments"
                            :disabled="correction.processing || payment.processing"
                            @click="editPayment(p)"
                        >
                            {{ tr('Ispravi') }}
                        </button>
                    </div>
                    <p class="balance-box" v-if="remaining < 0 && net >= 0 && record.paid">
                        {{ tr('Više uplaćeno ·') }} {{ money(-remaining) }} {{ record.currency }}
                    </p>
                    <form v-if="editing" class="balance-box" @submit.prevent="correct()">
                        <strong>{{ tr('Ispravka uplate od') }} {{ date(editing.date) }}</strong>
                        <label
                            >{{ tr('Datum uplate')
                            }}<input type="date" :max="today" required v-model="correction.date"
                        /></label>
                        <label
                            >{{ tr('Iznos uplate (') }}{{ record.currency }})<input
                                type="number"
                                min="0.01"
                                step="0.01"
                                :max="(net - record.paid + Math.round(editing.amount * 100)) / 100"
                                required
                                v-model="correction.amount"
                        /></label>
                        <p v-if="correction.hasErrors" role="alert">
                            {{ Object.values(correction.errors).join(' ') }}
                        </p>
                        <button class="primary" :disabled="correction.processing">
                            {{ tr('Sačuvaj ispravku') }}
                        </button>
                        <div class="row">
                            <button type="button" :disabled="correction.processing" @click="editing = null">
                                {{ tr('Odustani') }}</button
                            ><button
                                type="button"
                                class="cancel-payment"
                                :disabled="correction.processing"
                                @click="correct(true)"
                            >
                                {{ tr('Poništi uplatu') }}
                            </button>
                        </div>
                        <small>{{ tr('Menja se samo evidencija u aplikaciji.') }}</small>
                    </form>
                    <form v-else-if="record.canPay && remaining > 0" @submit.prevent="save">
                        <div class="payrow row">
                            <span>{{ tr('Preostalo') }}</span
                            ><strong>{{ money(remaining) }} {{ record.currency }}</strong>
                        </div>
                        <label
                            >{{ tr('Datum uplate')
                            }}<input v-model="payment.date" type="date" :max="today" required
                        /></label>
                        <label
                            >{{ tr('Iznos uplate')
                            }}<input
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
                        <button class="primary" :disabled="payment.processing">
                            {{ tr('Evidentiraj uplatu') }}
                        </button>
                    </form>
                </section>
                <section class="advanced" v-if="record.sef || Object.keys(record.actions).length">
                    <h2>{{ tr('Rad sa dokumentom') }}</h2>
                    <small v-if="record.sef">SEF · {{ record.sefLabel || record.sef }}</small>
                    <p v-if="record.sefError" role="alert">{{ record.sefError }}</p>

                    <button
                        v-for="(text, key) in record.actions"
                        :key="key"
                        :disabled="action.processing"
                        @click="chooseAction(key)"
                    >
                        {{ text }}
                    </button>
                    <form class="stack" v-if="active" @submit.prevent="submit">
                        <strong>{{ record.actions[active] }}</strong>
                        <template v-if="active === 'send_to_efaktura'">
                            <div>{{ label }} {{ record.invoice_number }} · {{ record.client }}</div>
                            <b>{{ money(record.amount) }} {{ record.currency }}</b>
                            <label v-if="record.invoice_document_type !== 'knjizno_odobrenje'"
                                >{{ tr('Datum dospeća')
                                }}<input
                                    type="date"
                                    required
                                    :min="record.issue_date"
                                    v-model="action.due_date"
                            /></label>
                            <small>{{
                                tr('Proveri primaoca i iznos. Potvrda šalje dokument na SEF.')
                            }}</small>
                        </template>
                        <small v-if="active === 'storno'">{{
                            tr(
                                'Potvrda kreira storno dokument i zatvara original. Proveri broj i iznos pre nastavka.',
                            )
                        }}</small>
                        <label v-if="['advance', 'create_credit_note'].includes(active)"
                            >{{ tr('Iznos')
                            }}<input type="number" step="0.01" min="0.01" required v-model="action.amount"
                        /></label>
                        <label v-if="active === 'create_credit_note'"
                            >{{ tr('Razlog') }}<textarea required v-model="action.reason" />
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
                        <button class="primary" :disabled="action.processing">
                            {{
                                action.processing
                                    ? tr('Obrada…')
                                    : active === 'send_to_efaktura'
                                      ? tr('Potvrdi slanje na SEF')
                                      : tr('Potvrdi')
                            }}</button
                        ><button type="button" @click="active = ''">{{ tr('Odustani') }}</button>
                    </form>
                </section>
            </div>
        </div>
    </Workspace>
</template>
<style scoped>
.balance-box {
    background: #f4f3ff;
    color: #41378c;
    padding: 14px;
    border-radius: 10px;
    margin: 12px 0;
    line-height: 1.5;
    font-size: 13px;
}
.payrow button,
.balance-box button {
    font-size: 12px;
    padding: 7px 10px;
}
.cancel-payment {
    color: #a43229;
}
.info [role='alert'] {
    overflow-wrap: anywhere;
}
</style>
