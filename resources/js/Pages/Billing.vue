<script setup>
import Workspace from './Workspace.vue'
import { useForm } from '@inertiajs/vue3'
defineProps({
    paid: Boolean,
    unlimited: Boolean,
    limit: Number,
    usage: Number,
    status: String,
    prices: Array,
})
const form = useForm({})
function checkout(plan) {
    form.post('/admin/subscription-management/' + plan)
}
</script>
<template>
    <Workspace title="Pretplata"
        ><div class="stack">
            <header><h1>Pretplata</h1></header>
            <section class="stack">
                <div class="row">
                    <h2>
                        {{
                            paid ? 'Aktivna pretplata' : unlimited ? 'Neograničen pristup' : 'Besplatan plan'
                        }}
                    </h2>
                    <button v-if="paid" @click="checkout('portal')" :disabled="form.processing">
                        Upravljaj pretplatom ↗
                    </button>
                </div>
                <div>Fakture ovog meseca · {{ usage }} / {{ unlimited ? 'bez ograničenja' : limit }}</div>
                <progress v-if="!unlimited" :value="usage" :max="limit" />
            </section>
            <div v-if="!unlimited" class="metrics">
                <section v-for="(plan, i) in ['basic_monthly', 'basic_yearly']" :key="plan" class="stack">
                    <h2>{{ i ? 'Godišnje' : 'Mesečno' }}</h2>
                    <strong>{{ prices[i + 1] }} RSD</strong><span>Neograničen broj faktura</span
                    ><button class="primary" @click="checkout(plan)" :disabled="form.processing">
                        Nastavi na Stripe ↗
                    </button>
                </section>
            </div>
        </div></Workspace
    >
</template>
