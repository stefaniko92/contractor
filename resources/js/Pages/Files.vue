<script setup>
import { router, useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import Workspace from './Workspace.vue'
const p = defineProps({ years: Array, area: String, rows: Array, types: Object, year: Number })
const kpo = p.area === 'kpo-books',
    tax = p.area === 'tax-obligations'
const title = kpo ? 'KPO knjiga' : tax ? 'Poreska rešenja' : 'Dokumenta'
const year = ref(p.year || new Date().getFullYear())
const form = useForm({
    file: null,
    name: '',
    description: '',
    document_type: 'other',
    type: 'porez',
    year: year.value,
})
const input = ref()
function upload() {
    form.post('/admin/files/' + p.area, {
        onSuccess: () => {
            form.reset()
            input.value.value = ''
        },
    })
}
function remove(id) {
    if (confirm('Trajno obrisati dokument?')) router.delete('/admin/documents/' + id)
}
</script>
<template>
    <component :is="tax ? 'div' : Workspace" :title="title"
        ><div class="stack">
            <header class="row">
                <h1 v-if="!tax">{{ title }}</h1>
                <h2 v-else>{{ title }}</h2>
                <a v-if="kpo" href="/admin/kpo-entries">Uvezene stavke →</a>
            </header>
            <section v-if="kpo" class="row">
                <h2>Godišnja knjiga</h2>
                <div class="actions">
                    <label>Godina<input type="number" min="2000" max="2100" v-model="year" /></label
                    ><a class="action primary" :href="'/kpo/download/' + year">Preuzmi PDF ↓</a>
                </div>
            </section>
            <section v-if="kpo && years?.length">
                <h2>Promet po godinama</h2>
                <div class="line row" v-for="r in years" :key="r.year">
                    <a :href="'/kpo/download/' + r.year">{{ r.year }} · PDF ↓</a>{{ r.count }} dokumenata
                    <b v-for="(n, c) in r.totals" :key="c"
                        >{{ Number(n).toLocaleString('sr-Latn-RS') }} {{ c }}</b
                    >
                </div>
            </section>
            <section class="stack">
                <h2>{{ kpo ? 'Uvezi KPO' : tax ? 'Dodaj rešenje' : 'Dodaj dokument' }}</h2>
                <form @submit.prevent="upload" class="stack">
                    <div class="fields">
                        <template v-if="!tax && !kpo"
                            ><label>Naziv<input required v-model="form.name" /></label>
                            <label
                                >Kategorija<select v-model="form.document_type">
                                    <option v-for="(label, id) in types" :key="id" :value="id">
                                        {{ label }}
                                    </option>
                                </select></label
                            >
                            <label>Opis<input v-model="form.description" /></label
                        ></template>
                        <template v-if="tax"
                            ><label>Godina<input type="number" required v-model="form.year" /></label>
                            <label
                                >Vrsta<select v-model="form.type">
                                    <option value="porez">Porez</option>
                                    <option value="pio">PIO</option>
                                </select></label
                            ></template
                        >
                        <label
                            >Fajl · do 10 MB<input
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
                            {{ form.processing ? 'Slanje…' : 'Otpremi' }}
                        </button>
                    </div>
                </form>
                <div class="line row" v-for="r in rows" :key="r.id">
                    <div>
                        <a :href="'/admin/files/' + area + '/' + r.id">{{ r.name || r.file_name }} ↓</a>
                        <div class="muted">{{ types?.[r.document_type] || r.type }} {{ r.description }}</div>
                    </div>
                    <span v-if="r.status"
                        >{{
                            {
                                pending: 'Čeka obradu',
                                processing: 'Obrada',
                                completed: 'Obrađeno',
                                failed: 'Greška',
                            }[r.status] || r.status
                        }}
                        {{ r.processed_entries }}</span
                    ><button v-else @click="remove(r.id)">Obriši</button>
                </div>
            </section>
        </div></component
    >
</template>
