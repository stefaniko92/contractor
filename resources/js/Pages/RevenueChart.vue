<script setup>
import { tr, formatLocale } from '../locale'

import { computed, ref } from 'vue'
import UiIcon from './UiIcon.vue'
const props = defineProps({ monthly: Array, year: Number, month: Number })
const cumulative = ref(true)
const chosen = ref(props.month)
const hover = ref(null)
function chooseMonth(month) {
    chosen.value = month
    hover.value = null
}
const index = computed(() => hover.value ?? chosen.value)
const months = tr('Januar Februar Mart April Maj Jun Jul Avgust Septembar Oktobar Novembar Decembar').split(
    ' ',
)
const values = computed(() =>
    props.monthly.map((v, i) =>
        cumulative.value ? props.monthly.slice(0, i + 1).reduce((a, b) => a + b, 0) : v,
    ),
)
const end = computed(() =>
    props.monthly.reduce((last, value, i) => (value !== 0 ? Math.max(i, last) : last), props.month),
)
const graph = computed(() => {
    const min = Math.min(0, ...values.value)
    const max = Math.max(0, ...values.value)
    const y = (v) => 137 - ((v - min) / (max - min || 1)) * 122
    const pts = values.value.map((v, i) => [25 + i * 50, y(v)])
    const path =
        'M0 ' +
        y(cumulative.value ? 0 : values.value[0]) +
        ' L' +
        pts
            .slice(0, end.value + 1)
            .map((p) => p.join(' '))
            .join(' L')
    return { path, area: path + ' V' + y(0) + ' H0Z', pts, zero: y(0) }
})
const format = (v) => (v / 100).toLocaleString(formatLocale, { maximumFractionDigits: 2 })
const href = computed(
    () => '/workspace/invoices?month=' + props.year + '-' + String(chosen.value + 1).padStart(2, '0'),
)
</script>
<template>
    <section class="dash-card revenue" :aria-label="tr('Promet po mesecima')">
        <div class="row">
            <div class="trend-switch">
                <button @click="cumulative = true" :aria-pressed="cumulative">
                    {{ tr('Od početka godine') }}
                </button>
                <button @click="cumulative = false" :aria-pressed="!cumulative">{{ tr('Mesečno') }}</button>
            </div>
            <a class="period-link" :href="href" :aria-label="tr('Fakture za') + ' ' + months[chosen]"
                >{{ months[chosen] }} <UiIcon name="out" :size="13"
            /></a>
        </div>
        <div class="revenue-total">{{ format(values[index]) }} <small>RSD</small></div>
        <div class="plot" @mouseleave="hover = null">
            <svg viewBox="0 0 600 150" preserveAspectRatio="none" aria-hidden="true">
                <defs>
                    <linearGradient id="revenue-gradient" x1="0" y1="0" x2="0" y2="1">
                        <stop stop-color="#aaa0ff" stop-opacity=".45" />
                        <stop offset="1" stop-color="#aca2ff" stop-opacity=".03" />
                    </linearGradient>
                </defs>
                <path
                    v-for="y in [15, 56, 97, 137]"
                    :key="y"
                    :d="'M0 ' + y + 'H600'"
                    stroke="#ffffff20"
                    stroke-dasharray="3 5"
                />
                <path :d="graph.area" fill="url(#revenue-gradient)" />
                <path
                    :d="graph.path"
                    fill="none"
                    stroke="#bfb8ff"
                    stroke-width="2.6"
                    stroke-linejoin="round"
                    vector-effect="non-scaling-stroke"
                />
                <path
                    :d="'M' + graph.pts[index].join(' ') + ' V' + graph.zero"
                    stroke="#ddd8ff"
                    stroke-dasharray="4 4"
                />
            </svg>
            <button
                v-for="(m, j) in months"
                :key="m"
                :disabled="j > end"
                :aria-pressed="j === index"
                :aria-label="m + ' ' + format(values[j]) + ' RSD'"
                @mouseenter="hover = j <= end ? j : null"
                @focus="hover = j"
                @blur="hover = null"
                @click="chooseMonth(j)"
            >
                <span>{{ m.slice(0, 3) }}</span>
                <i v-if="j === index" :style="{ top: graph.pts[j][1] / 1.5 + '%' }"></i>
            </button>
        </div>
        <div class="chart-foot">
            <small>{{
                cumulative ? tr('Promet od januara do izabranog meseca') : tr('Promet u izabranom mesecu')
            }}</small>
            <a :href="href"
                >{{ months[index].slice(0, 3) }} ·
                {{ cumulative ? format(monthly[index]) + ' RSD' : tr('Otvori fakture') }}
                <UiIcon name="out" :size="13"
            /></a>
        </div>
    </section>
</template>
