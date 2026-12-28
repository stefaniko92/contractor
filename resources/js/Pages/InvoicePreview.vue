<script setup>
import { tr } from '../locale'

import { ref, watch, onMounted, onUnmounted } from 'vue'
import axios from 'axios'
import UiIcon from './UiIcon.vue'

const props = defineProps({ data: Object, invoiceId: Number, language: String })
const html = ref(''),
    busy = ref(false),
    error = ref(false),
    retry = ref(0)
const sheet = ref(),
    frame = ref(),
    expanded = ref(false),
    width = ref(0),
    height = ref(1123)
let resizeFrame
const observer = new ResizeObserver(([entry]) => {
    if (entry.contentRect.width === width.value) return
    cancelAnimationFrame(resizeFrame)
    resizeFrame = requestAnimationFrame(() => {
        width.value = entry.contentRect.width
    })
})
const close = (event) => {
    if (event.key === 'Escape') expanded.value = false
}
onMounted(() => {
    observer.observe(sheet.value)
    window.addEventListener('keydown', close)
})
onUnmounted(() => {
    observer.disconnect()
    cancelAnimationFrame(resizeFrame)
    window.removeEventListener('keydown', close)
})
function measure() {
    height.value = Math.max(1123, frame.value.contentDocument?.body?.scrollHeight || 0)
}
watch(
    [() => props.data, () => props.language, retry],
    (_, __, cleanup) => {
        busy.value = true
        error.value = false
        const controller = new AbortController()
        const timer = setTimeout(
            async () => {
                try {
                    const response = props.invoiceId
                        ? await axios.get('/invoices/' + props.invoiceId + '/preview', {
                              params: { language: props.language || undefined },
                              signal: controller.signal,
                          })
                        : await axios.post('/invoices/draft-preview', props.data, {
                              signal: controller.signal,
                              headers: { Accept: 'application/json' },
                          })
                    if (!response.data.includes('invoice-container')) throw new Error()
                    html.value = response.data
                } catch {
                    if (!controller.signal.aborted) error.value = true
                } finally {
                    if (!controller.signal.aborted) busy.value = false
                }
            },
            props.invoiceId ? 0 : 420,
        )
        cleanup(() => {
            clearTimeout(timer)
            controller.abort()
        })
    },
    { deep: true, immediate: true },
)
</script>

<template>
    <section
        class="proof"
        :class="{ expanded }"
        :role="expanded ? 'dialog' : undefined"
        :aria-label="tr('Pregled dokumenta')"
    >
        <div class="row">
            <strong aria-live="polite">{{ busy ? tr('Osvežavam…') : tr('Pregled fakture') }}</strong>
            <button type="button" :aria-expanded="expanded" @click="expanded = !expanded">
                <UiIcon :name="expanded ? 'close' : 'expand'" :size="14" />
                {{ expanded ? tr('Zatvori') : tr('Uvećaj') }}
            </button>
        </div>
        <p v-if="error" role="alert">
            {{ tr('Pregled nije dostupan.') }}
            <button type="button" @click="retry++">{{ tr('Pokušaj ponovo') }}</button>
        </p>
        <div ref="sheet" class="sheet" :style="{ height: (height * width) / 794 + 'px' }">
            <button
                v-if="!expanded"
                class="zoom-document"
                type="button"
                :aria-label="tr('Uvećaj dokument')"
                @click="expanded = true"
            ></button>
            <iframe
                :tabindex="expanded ? 0 : -1"
                ref="frame"
                :title="tr('Pregled fakture')"
                sandbox="allow-same-origin"
                :srcdoc="error ? '' : html"
                @load="measure"
                :style="{ height: height + 'px', transform: 'scale(' + width / 794 + ')' }"
            ></iframe>
        </div>
        <small>{{ tr('Prelom stranica može se razlikovati u PDF-u.') }}</small>
    </section>
</template>
