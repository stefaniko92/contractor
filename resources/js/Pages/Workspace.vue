<script setup>
import { Head, usePage } from '@inertiajs/vue3'
import WorkspaceShell from './WorkspaceShell.vue'
defineProps({ title: String })
const page = usePage()
</script>
<template>
    <Head :title="title + ' · Paušalci'" />
    <WorkspaceShell
        :title="title"
        :active-path="page.url.split('?')[0]"
        :viewer-id="page.props.viewerId"
        :company-name="page.props.company"
        :navigation="page.props.navigation"
    >
        <slot />
    </WorkspaceShell>
</template>
