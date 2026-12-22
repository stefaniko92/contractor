import { computed, ref, watch } from 'vue'
export function useRegister(rows) {
    const page = ref(1)
    const pages = computed(() => Math.max(1, Math.ceil(rows.value.length / 25)))
    watch(rows, () => (page.value = 1))
    const visible = computed(() => rows.value.slice((page.value - 1) * 25, page.value * 25))
    return { visible, page, pages }
}
