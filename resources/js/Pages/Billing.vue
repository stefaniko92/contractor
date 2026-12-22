<script setup>
import { tr } from '../locale'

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
    <Workspace :title="tr('Pretplata')"
        ><div class="stack">
            <header>
                <h1>{{ tr('Pretplata') }}</h1>
            </header>
            <section class="stack">
                <div class="row">
                    <h2>
                        {{
                            paid
                                ? tr('Aktivna pretplata')
                                : unlimited
                                  ? tr('Neograničen pristup')
                                  : tr('Besplatan plan')
                        }}
                    </h2>
                    <button v-if="paid" @click="checkout('portal')" :disabled="form.processing">
                        {{ tr('Upravljaj pretplatom ↗') }}
                    </button>
                </div>
                <div>
                    {{ tr('Fakture ovog meseca ·') }} {{ usage }} /
                    {{ unlimited ? tr('bez ograničenja') : limit }}
                </div>
                <progress v-if="!unlimited" :value="usage" :max="limit" />
            </section>
            <div v-if="!unlimited" class="metrics">
                <section v-for="(plan, i) in ['basic_monthly', 'basic_yearly']" :key="plan" class="stack">
                    <h2>{{ i ? tr('Godišnje') : tr('Mesečno') }}</h2>
                    <strong>{{ prices[i + 1] }} RSD</strong><span>{{ tr('Neograničen broj faktura') }}</span
                    ><button class="primary" @click="checkout(plan)" :disabled="form.processing">
                        {{ tr('Nastavi na Stripe ↗') }}
                    </button>
                </section>
            </div>
        </div></Workspace
    >
</template>
