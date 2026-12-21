<script setup>
import { computed, ref } from 'vue'
import { Head, usePage } from '@inertiajs/vue3'
const page = usePage()
defineProps({ title: String })
const open = ref(false)
const compact = ref(localStorage.getItem('invoiceSidebar') === 'compact')
const toggle = () => {
    compact.value = !compact.value
    localStorage.setItem('invoiceSidebar', compact.value ? 'compact' : 'full')
}
const links = computed(() => page.props.navigation ?? [])
const collapsed = ref(JSON.parse(localStorage.getItem('invoiceGroups') || '[]'))
function flip(label) {
    collapsed.value = collapsed.value.includes(label)
        ? collapsed.value.filter((x) => x !== label)
        : [...collapsed.value, label]
    localStorage.setItem('invoiceGroups', JSON.stringify(collapsed.value))
}
</script>
<template>
    <Head :title="title + ' · Paušalci'" />
    <div class="workspace" :class="{ compact }">
        <div class="mobilebar">
            <a href="/admin">Paušalci</a
            ><button type="button" @click="open = !open" :aria-expanded="open">
                {{ open ? 'Zatvori ×' : 'Meni ☰' }}
            </button>
        </div>
        <nav :class="{ open }" aria-label="Glavna navigacija">
            <div class="row brandbar">
                <a class="brand" href="/admin"><i>P</i> Paušalci</a>
                <button
                    class="fold"
                    type="button"
                    @click="toggle"
                    :aria-label="compact ? 'Proširi meni' : 'Skupi meni'"
                >
                    {{ compact ? '☰' : '‹' }}
                </button>
            </div>
            <div class="sections">
                <div v-for="group in links" :key="group.label">
                    <button
                        class="group"
                        v-if="group.label"
                        type="button"
                        @click="flip(group.label)"
                        :aria-expanded="!collapsed.includes(group.label)"
                    >
                        {{ group.label }} <span>{{ collapsed.includes(group.label) ? '+' : '−' }}</span>
                    </button>
                    <div v-show="!collapsed.includes(group.label)">
                        <a
                            v-for="item in group.links"
                            :key="item.href"
                            :href="item.href"
                            :class="{ active: item.href === '/workspace/invoices' }"
                            >{{ item.label }}</a
                        >
                    </div>
                </div>
            </div>
            <small>{{ page.props.company }}</small>
        </nav>
        <main><slot /></main>
    </div>
</template>
