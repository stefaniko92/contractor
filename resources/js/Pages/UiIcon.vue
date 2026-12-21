<script setup>
defineProps({ name: String, size: { type: Number, default: 18 } })
const paths = {
    home: 'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
    bill: 'M5 21V3h14v18l-3-2-4 2-4-2z M9 8h6 M9 12h5',
    users: 'M15 21v-2a6 6 0 0 0-12 0v2 M13 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0 M17 4q5 3 0 6 M18 14q4 1 4 7',
    tax: 'M2 9l10-6 10 6z M5 12v6 M12 12v6 M19 12v6 M2 21h20',
    chart: 'M4 20v-6 M11 20V4 M18 20V9',
    file: 'M5 3h10l4 4v14H5z M14 3v6h5 M9 13h6 M9 17h4',
    side: 'M3 4h18v16H3z M9 4v16',
    plus: 'M12 5v14 M5 12h14',
    arrow: 'M5 12h14m-6-6 6 6-6 6',
    clock: 'M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0 M12 7v5l3 2',
    more: 'M3 6h18 M3 12h18 M3 18h18',
    wallet: 'M20 8V5H4v15h16V8H4 M21 12h-6v4h6z',
    folder: 'M3 6h7l2 3h9v11H3z',
    settings:
        'M3 7h5m4 0h9 M3 17h10m4 0h4 M12 7a2 2 0 1 1-4 0 2 2 0 1 1 4 0 M17 17a2 2 0 1 1-4 0 2 2 0 1 1 4 0',
    down: 'M6 9l6 6 6-6',
    close: 'M6 6l12 12M18 6L6 18',
    out: 'M5 19L19 5M6 5h13v13',
    back: 'M19 12H5m6-6-6 6 6 6',
    logout: 'M11 4H4v16h7 M10 12h11l-4-4m4 4-4 4',
    check: 'M4 12l5 5L20 6',
}
</script>
<template>
    <svg
        :width="size"
        :height="size"
        viewBox="0 0 24 24"
        aria-hidden="true"
        stroke="currentColor"
        fill="none"
        stroke-width="1.7"
        stroke-linecap="round"
        stroke-linejoin="round"
    >
        <path :d="paths[name] || paths.file" />
    </svg>
</template>
