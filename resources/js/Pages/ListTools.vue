<script setup>
import { tr } from '../locale'

import { computed, ref, watch } from 'vue'
import { useForm, usePage } from '@inertiajs/vue3'
const p = defineProps({ area: String, columns: Array, rows: Array })
const selection = defineModel({ type: Array, default: () => [] })
const key = 'pausalci.columns.' + usePage().props.viewerId + '.' + p.area
const hidden = ref([])
try {
    const saved = JSON.parse(localStorage.getItem(key))
    if (Array.isArray(saved))
        hidden.value = saved.filter((i) => Number.isInteger(i) && i > 1 && i <= p.columns.length + 1)
} catch {}
watch(hidden, (value) => {
    try {
        localStorage.setItem(key, JSON.stringify(value))
    } catch {}
})
const open = ref(false),
    picking = ref(false)
const eligible = computed(() => p.rows?.filter((r) => r.removal) || [])
const removal = useForm({ rows: [] })
function cancel() {
    picking.value = false
    selection.value = []
    removal.clearErrors()
}
watch(
    () => p.rows,
    () => {
        if (!removal.processing) cancel()
    },
)
function remove() {
    const selected = eligible.value.filter((r) => selection.value.includes(r.id))
    if (!selected.length || !confirm(tr('Trajno obrisati izabrane zapise?') + ' (' + selected.length + ')'))
        return
    removal.rows = selected.map(({ id, removal }) => ({ id, removal }))
    removal.post('/admin/' + p.area + '/remove-selected', { preserveScroll: true, onSuccess: cancel })
}
</script>
<template>
    <div class="column-controls">
        <slot name="tools" />
        <button type="button" :aria-expanded="open" @click="open = !open">
            {{ tr('Kolone') }}
            {{ hidden.length ? ' · ' + (columns.length - hidden.length) + '/' + columns.length : '' }}
        </button>
        <button type="button" v-if="!picking && eligible.length" @click="picking = true">
            {{ tr('Grupno brisanje') }}
        </button>
        <template v-if="picking">
            <label
                ><input
                    type="checkbox"
                    :checked="selection.length === eligible.length"
                    :indeterminate="selection.length > 0 && selection.length < eligible.length"
                    @change="selection = $event.target.checked ? eligible.map((r) => r.id) : []"
                />{{ tr('Sve dostupne na strani (') }}{{ eligible.length }})</label
            >
            <button type="button" :disabled="removal.processing" @click="cancel">{{ tr('Odustani') }}</button>
            <button
                type="button"
                :disabled="removal.processing || !selection.length"
                class="remove-selected"
                @click="remove"
            >
                {{ tr('Obriši (') }}{{ selection.length }})
            </button>
            <span role="alert" v-if="removal.hasErrors">{{ Object.values(removal.errors).join(' ') }}</span>
        </template>
        <div v-if="open" class="column-options">
            <label v-for="(label, i) in columns" :key="i"
                ><input
                    type="checkbox"
                    :checked="!hidden.includes(i + 2)"
                    @change="
                        hidden = $event.target.checked
                            ? hidden.filter((n) => n !== i + 2)
                            : [...hidden, i + 2]
                    "
                />{{ label }}</label
            >
            <button type="button" @click="hidden = []">{{ tr('Prikaži sve') }}</button>
        </div>
    </div>
    <div class="custom-list" :class="hidden.map((n) => 'hide-col-' + n)">
        <slot :picking="picking" />
    </div>
</template>
<style>
.ledger .column-controls .batch {
    padding: 0;
}
.ledger .column-controls .batch:has(.batch-currencies) {
    order: 3;
    flex-basis: 100%;
}

.column-controls,
.column-options,
.column-controls label {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}
.column-controls {
    padding: 0 20px 14px;
    font-size: 13px;
}
.column-options {
    width: 100%;
    padding: 10px 0;
}
.workspace .column-controls label {
    flex-direction: row;
    gap: 6px;
}
.workspace .column-controls button {
    font-size: 12px;
    padding: 6px 10px;
    min-height: 32px;
}
.workspace .column-controls .remove-selected {
    color: #ad2238;
}
.workspace .column-controls input,
.workspace .custom-list .select-record {
    flex: none;
    width: 16px;
    height: 16px;
    accent-color: var(--accent);
}
.custom-list .select-record {
    margin-right: 8px;
}
.custom-list.hide-col-2 :is(.customer-line, .record-row, .ledger-head, .entry) > :nth-child(2),
.custom-list.hide-col-3 :is(.customer-line, .record-row, .ledger-head, .entry) > :nth-child(3),
.custom-list.hide-col-4 :is(.customer-line, .record-row, .ledger-head, .entry) > :nth-child(4),
.custom-list.hide-col-5 :is(.ledger-head, .entry) > :nth-child(5) {
    display: none;
}
@container (min-width:761px) {
    .custom-list[class*='hide-col-'] :is(.record-row, .customer-line, .ledger-head, .entry) {
        grid-template-columns: minmax(140px, 1.6fr);
        grid-auto-flow: column;
        grid-auto-columns: minmax(96px, 1fr);
    }
    .custom-list[class*='hide-col-'] .customer-line .actions {
        min-width: 172px;
        justify-self: end;
    }
}
</style>
