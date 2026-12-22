<script setup>
import { tr, formatLocale } from '../locale'

import ListTools from './ListTools.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { ref, computed, watch } from 'vue'
import UiIcon from './UiIcon.vue'
import { money, date } from './invoiceDisplay'
import { useRegister } from './useRegister'
import './business.css'
import './records.css'
import Workspace from './Workspace.vue'
const p = defineProps({ years: Array, area: String, rows: Array, types: Object, year: Number })
const kpo = p.area === 'kpo-books',
    tax = p.area === 'tax-obligations'
const title = kpo ? tr('KPO knjiga') : tax ? tr('Poreska rešenja') : tr('Dokumenta')
const year = ref(p.year || p.years?.[0]?.year || new Date().getFullYear())
const form = useForm({
    file: null,
    name: '',
    description: '',
    document_type: 'other',
    type: 'porez',
    year: year.value,
})
const input = ref()
const open = ref(tax || !p.rows.length)
const selected = computed(() => p.years?.find((y) => Number(y.year) === Number(year.value)))
watch(
    () => p.years,
    (years) => {
        if (kpo && years?.length && !years.some((y) => Number(y.year) === Number(year.value))) {
            year.value = years[0].year
        }
    },
)
const query = ref(''),
    filter = ref(''),
    sort = ref('latest')
const statuses = {
    pending: tr('Čeka obradu'),
    processing: tr('Obrada'),
    completed: tr('Obrađeno'),
    failed: tr('Greška'),
}
const results = computed(() => {
    const needle = query.value.trim().toLowerCase()
    const files = p.rows.filter(
        (r) =>
            (!filter.value || (kpo ? r.status : r.document_type) === filter.value) &&
            [r.name, r.file_name, r.description].join(' ').toLowerCase().includes(needle),
    )
    if (sort.value === 'name')
        files.sort((a, b) => (a.name || a.file_name).localeCompare(b.name || b.file_name, formatLocale))
    if (sort.value === 'size') files.sort((a, b) => b.file_size - a.file_size)
    return files
})
const { visible, page, pages } = useRegister(results)
const size = (n) =>
    n >= 1048576
        ? (n / 1048576).toLocaleString(formatLocale, { maximumFractionDigits: 2 }) + ' MB'
        : Math.ceil(n / 1024) + ' KB'
const bytes = computed(() => results.value.reduce((s, f) => s + Number(f.file_size || 0), 0))
const categoryCount = computed(() => new Set(results.value.map((f) => f.document_type)).size)

function upload() {
    form.post('/admin/files/' + p.area, {
        onSuccess: () => {
            form.reset()
            input.value.value = ''
            open.value = tax
            query.value = filter.value = ''
            sort.value = 'latest'
        },
    })
}
function remove(id) {
    if (confirm(tr('Trajno obrisati dokument?'))) router.delete('/admin/documents/' + id)
}
</script>
<template>
    <component :is="tax ? 'div' : Workspace" :title="title"
        ><div :class="tax ? 'stack' : 'register stack'">
            <header class="row business-heading">
                <template v-if="!tax">
                    <div>
                        <h1>{{ title }}</h1>
                        <small>{{
                            kpo
                                ? tr('Godišnji pregled, PDF izvoz i istorija uvoza')
                                : tr('Ugovori, potvrde i druga dokumenta firme')
                        }}</small>
                    </div>
                    <div class="actions">
                        <Link v-if="kpo" href="/admin/kpo-entries"
                            >{{ tr('Uvezene stavke') }} <UiIcon name="arrow" :size="15"
                        /></Link>
                        <button class="primary" :aria-expanded="open" @click="open = !open">
                            <UiIcon :name="open ? 'close' : 'plus'" />{{
                                open ? tr('Zatvori') : kpo ? tr('Uvezi KPO') : tr('Dodaj dokument')
                            }}
                        </button>
                    </div></template
                >
                <h2 v-else>{{ title }}</h2>
            </header>
            <section v-if="kpo" class="annual-book">
                <div class="year-tools">
                    <h2><UiIcon name="book" />{{ tr('Godišnja knjiga') }}</h2>
                    <select v-if="years.length" :aria-label="tr('Godina knjige')" v-model="year">
                        <option v-for="y in years" :key="y.year" :value="y.year">{{ y.year }}</option>
                    </select>
                </div>
                <div v-if="selected" class="year-tools">
                    <div>
                        <small>{{ tr('Broj dokumenata ·') }} {{ selected.count }}</small
                        ><strong v-for="(amount, code) in selected.totals" :key="code"
                            >{{ money(amount) }} {{ code }}</strong
                        >
                    </div>
                    <a class="action" :href="'/kpo/download/' + year"
                        ><UiIcon name="download" />{{ tr('Preuzmi PDF') }}</a
                    >
                </div>
                <p v-else>{{ tr('Još nema izdatih dokumenata za godišnju knjigu.') }}</p>
            </section>
            <div class="overview-strip" v-if="!tax && !kpo">
                <div>
                    <span><UiIcon name="file" />{{ tr('Dokumenti') }}</span
                    ><strong>{{ results.length }}</strong>
                </div>
                <div>
                    <span><UiIcon name="folder" />{{ tr('Kategorije') }}</span
                    ><strong>{{ categoryCount }}</strong>
                </div>
                <div>
                    <span><UiIcon name="download" />{{ tr('Veličina') }}</span
                    ><strong>{{ size(bytes) }}</strong>
                </div>
            </div>
            <section v-show="open" class="stack">
                <h2>{{ kpo ? tr('Uvezi KPO') : tax ? tr('Dodaj rešenje') : tr('Dodaj dokument') }}</h2>
                <small v-if="kpo">{{
                    tr('Izaberi PDF knjige. Pre uvoza proveri istoriju da ne bi duplirao stavke.')
                }}</small>
                <form @submit.prevent="upload" class="stack">
                    <div class="fields">
                        <template v-if="!tax && !kpo"
                            ><label>{{ tr('Naziv') }}<input required v-model="form.name" /></label>
                            <label
                                >{{ tr('Kategorija')
                                }}<select v-model="form.document_type">
                                    <option v-for="(label, id) in types" :key="id" :value="id">
                                        {{ label }}
                                    </option>
                                </select></label
                            >
                            <label>{{ tr('Opis') }}<input v-model="form.description" /></label
                        ></template>
                        <template v-if="tax"
                            ><label
                                >{{ tr('Godina') }}<input type="number" required v-model="form.year"
                            /></label>
                            <label
                                >{{ tr('Vrsta')
                                }}<select v-model="form.type">
                                    <option value="porez">{{ tr('Porez') }}</option>
                                    <option value="pio">{{ tr('PIO') }}</option>
                                </select></label
                            ></template
                        >
                        <label
                            >{{ tr('Fajl · do 10 MB')
                            }}<input
                                type="file"
                                ref="input"
                                required
                                :accept="kpo || tax ? '.pdf' : '.pdf,.jpg,.png,.jpeg,.doc,.docx,.xls,.xlsx'"
                                @change="form.file = $event.target.files[0]"
                        /></label>
                    </div>
                    <div role="alert" v-if="form.hasErrors">{{ Object.values(form.errors).join(' ') }}</div>
                    <div class="actions">
                        <button class="primary" :disabled="form.processing">
                            {{ form.processing ? tr('Slanje…') : tr('Otpremi') }}
                        </button>
                    </div>
                </form>
            </section>
            <section v-if="!tax" class="register-panel">
                <div class="record-tools">
                    <h2 v-if="kpo">{{ tr('Istorija uvoza') }}</h2>
                    <label class="find-record"
                        ><UiIcon name="search" /><input
                            type="search"
                            v-model="query"
                            :aria-label="tr('Pretraga fajlova')"
                            :placeholder="kpo ? tr('Naziv fajla') : tr('Naziv, fajl ili opis')"
                    /></label>
                    <select v-model="filter" :aria-label="kpo ? tr('Status obrade') : tr('Kategorija')">
                        <option value="">{{ kpo ? tr('Svi statusi') : tr('Sve kategorije') }}</option>
                        <option v-for="(label, key) in kpo ? statuses : types" :key="key" :value="key">
                            {{ label }}
                        </option>
                    </select>
                    <select v-model="sort" :aria-label="tr('Redosled')">
                        <option value="latest">{{ tr('Najnoviji') }}</option>
                        <option value="name">{{ tr('Naziv A–Ž') }}</option>
                        <option value="size">{{ tr('Najveći fajlovi') }}</option>
                    </select>
                    <button v-if="kpo" @click="router.reload({ only: ['rows', 'years'] })">
                        {{ tr('Osveži') }}
                    </button>
                </div>
                <ListTools
                    :area="area"
                    :columns="[
                        tr('Otpremljeno'),
                        kpo ? tr('Status') : tr('Kategorija'),
                        kpo ? tr('Stavke') : tr('Veličina'),
                    ]"
                    ><div class="record-row record-head">
                        <span>{{ kpo ? tr('Fajl') : tr('Dokument') }}</span
                        ><span>{{ tr('Otpremljeno') }}</span
                        ><span>{{ kpo ? tr('Status') : tr('Kategorija') }}</span
                        ><span>{{ kpo ? tr('Stavke') : tr('Veličina') }}</span
                        ><span />
                    </div>
                    <div class="record-row" v-for="r in visible" :key="r.id">
                        <div class="record-name">
                            <i><UiIcon name="file" /></i>
                            <div>
                                <a :href="'/admin/files/' + area + '/' + r.id">{{ r.name || r.file_name }}</a>
                                <small>{{ kpo ? '#' + r.id + ' · ' + size(r.file_size) : r.file_name }}</small
                                ><small v-if="r.description">{{ r.description }}</small>
                            </div>
                        </div>
                        <span>{{ date(r.uploaded) }}</span>
                        <span
                            ><b
                                class="record-tag"
                                :class="{
                                    green: r.status === 'completed',
                                    amber: r.status === 'pending',
                                    red: r.status === 'failed',
                                }"
                                >{{
                                    kpo
                                        ? statuses[r.status] || r.status
                                        : types[r.document_type] || r.document_type
                                }}</b
                            ></span
                        >
                        <div class="record-price">
                            <Link v-if="kpo && r.entries_count" :href="'/admin/kpo-entries?upload=' + r.id"
                                >{{ r.entries_count }} {{ tr('stavki') }} <UiIcon name="arrow" :size="14"
                            /></Link>
                            <span v-else>{{ kpo ? '—' : size(r.file_size) }}</span>
                        </div>
                        <div class="actions">
                            <a
                                class="file-download"
                                :href="'/admin/files/' + area + '/' + r.id"
                                :aria-label="tr('Preuzmi') + ' ' + r.file_name"
                                :title="tr('Preuzmi')"
                                ><UiIcon name="download" :size="16" /></a
                            ><button
                                v-if="!kpo"
                                :aria-label="tr('Obriši') + ' ' + r.name"
                                :title="tr('Obriši')"
                                @click="remove(r.id)"
                            >
                                <UiIcon name="trash" :size="16" />
                            </button>
                        </div>
                    </div>
                </ListTools>
                <div v-if="!visible.length" class="empty">
                    {{
                        rows.length
                            ? tr('Nema fajlova za ovaj izbor.')
                            : kpo
                              ? tr('Još nema uvoza.')
                              : tr('Još nema dokumenata.')
                    }}
                </div>
                <div v-if="pages > 1" class="actions record-pages">
                    <button :disabled="page === 1" @click="page--">{{ tr('Prethodna') }}</button>{{ page }} /
                    {{ pages }}<button :disabled="page === pages" @click="page++">{{ tr('Sledeća') }}</button>
                </div>
            </section>
            <section v-else-if="rows.length">
                <div class="line row" v-for="r in rows" :key="r.id">
                    <a :href="'/admin/files/' + area + '/' + r.id">{{ r.file_name }} ↓</a>
                    <span>{{ r.type }} · {{ statuses[r.status] || r.status }}</span>
                </div>
            </section>
        </div></component
    >
</template>
