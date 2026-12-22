<script setup>
import { tr } from '../locale'

import { Link, router } from '@inertiajs/vue3'
import { computed, ref, onMounted, onUnmounted } from 'vue'
import './workspace.css'
import HelpChat from './HelpChat.vue'
import UiIcon from './UiIcon.vue'

const props = defineProps({
    title: String,
    viewerId: Number,
    companyName: String,
    navigation: Array,
    activePath: String,
})

const key = 'pausal-nav-' + props.viewerId
let saved = {}
try {
    saved = JSON.parse(localStorage.getItem(key)) || {
        compact: localStorage.getItem('invoiceSidebar') === 'compact',
    }
} catch {}
const compact = ref(!!saved.compact)
const expanded = ref(Array.isArray(saved.expanded) ? saved.expanded : [])
const popup = ref('')
const mobile = ref(false)
const company = computed(() => props.companyName || tr('Moj nalog'))
const initials = computed(() =>
    company.value
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((w) => w[0])
        .join('')
        .toUpperCase(),
)

const current = computed(() => {
    const path = props.activePath
    if (path === '/admin/kpo-entries') return '/admin/kpo-books'
    if (path === '/admin/credits') return '/workspace/invoices'
    if (path === '/admin') return '/admin'
    if (
        path.startsWith('/workspace/invoices') ||
        path.startsWith('/admin/invoices') ||
        path === '/admin/create-invoice-page'
    )
        return '/workspace/invoices'
    return '/' + path.split('/').slice(1, 3).join('/')
})
const isHome = computed(() => current.value === '/admin')
const groups = computed(() => {
    const links = new Map(
        (props.navigation || [])
            .flatMap((g) => g.links)
            .map((l) => [new URL(l.href, location.href).pathname, l]),
    )
    links.delete('/admin')
    links.delete('/workspace/invoices/new')
    function item(path, label, icon) {
        if (!links.delete(path)) return null
        return { href: path, label, icon }
    }
    function group(id, icon, ...children) {
        return children.some(Boolean) ? { id, label: tr(id), icon, children: children.filter(Boolean) } : null
    }
    const business = group(
        'Poslovanje',
        'bill',
        item('/workspace/invoices', tr('Fakture'), 'bill'),
        item('/admin/clients', tr('Klijenti'), 'users'),
        group(
            'Profakture i avansi',
            'file',
            item('/admin/profakturas', tr('Profakture')),
            item('/admin/avansna-fakturas', tr('Avansne fakture')),
        ),
    )
    const finance = group(
        'Finansije',
        'chart',
        item('/admin/tax-obligations', tr('Poreske obaveze'), 'tax'),
        item('/admin/incomes', tr('Prihodi'), 'wallet'),
        item('/admin/kpo-books', tr('KPO knjiga'), 'file'),
        item('/admin/analytics', tr('Analitika'), 'chart'),
        item('/admin/obligations', tr('Zaduženja'), 'clock'),
    )
    const firm = group(
        'Moja firma',
        'folder',
        item('/admin/company-info', tr('Podaci o kompaniji')),
        item('/admin/owner-info', tr('Podaci o vlasniku')),
        item('/admin/bank-accounts', tr('Bankovni računi')),
        item('/admin/documents', tr('Dokumenta')),
    )
    const settings = group(
        'Podešavanja',
        'settings',
        item('/admin/sef-efaktura-settings', 'SEF / eFaktura'),
        item('/admin/subscription-management', tr('Pretplata')),
        item('/admin/change-password', tr('Promena lozinke')),
    )
    const admin = group(
        'Administracija',
        'more',
        item('/admin/operations-overview', tr('Operativni pregled')),
        item('/admin/users', tr('Korisnici')),
        item('/admin/subscriptions', tr('Pretplate')),
    )
    const extra = group('Ostalo', 'folder', ...links.values())
    return {
        main: [business, finance].filter(Boolean),
        extra: [firm, settings, admin, extra].filter(Boolean),
    }
})
const crumb = computed(() => {
    const all = [...groups.value.main, ...groups.value.extra].flatMap((g) =>
        g.children.flatMap((l) => l.children || l),
    )
    return props.title || all.find((l) => l.href === current.value)?.label || tr('Pregled')
})
function toggle(label) {
    if (label === 'compact') compact.value = !compact.value
    else
        expanded.value = expanded.value.includes(label)
            ? expanded.value.filter((x) => x !== label)
            : [...expanded.value, label]
    try {
        localStorage.setItem(key, JSON.stringify({ compact: compact.value, expanded: expanded.value }))
    } catch {}
    popup.value = ''
}
function pop(name) {
    popup.value = popup.value === name ? '' : name
}
function close() {
    mobile.value = false
    popup.value = ''
}
function onKey(e) {
    if (e.key === 'Escape') close()
}
function outside(e) {
    if (!e.target.closest('.ws-top,.ws-rail')) close()
}
onMounted(() => {
    document.addEventListener('keydown', onKey)
    document.addEventListener('click', outside)
})
onUnmounted(() => {
    document.removeEventListener('keydown', onKey)
    document.removeEventListener('click', outside)
})
</script>

<template>
    <div class="workspace" :class="{ 'ws-narrow': compact, 'ws-mobile': mobile }">
        <button v-if="mobile" class="ws-shade" :aria-label="tr('Zatvori meni')" @click="close"></button>
        <nav class="ws-rail" :aria-label="tr('Glavna navigacija')">
            <div class="ws-brandrow">
                <Link class="ws-brand" href="/admin" aria-label="Paušalci"
                    ><img :src="'/images/pausalci-small.png'" alt="" width="36" height="36" /><span
                        >Paušalci</span
                    ></Link
                >
                <button class="ws-dismiss" :aria-label="tr('Zatvori meni')" @click="close">
                    <UiIcon name="close" />
                </button>
            </div>
            <Link
                class="ws-link"
                href="/admin"
                :class="{ active: isHome }"
                :aria-current="isHome ? 'page' : null"
                :title="tr('Pregled')"
                ><UiIcon name="home" /><span>{{ tr('Pregled') }}</span></Link
            >
            <div v-for="g in groups.main" :key="g.label">
                <div class="ws-caption">{{ g.label }}</div>
                <template v-for="l in g.children" :key="l.label">
                    <Link
                        v-if="l.href"
                        class="ws-link"
                        :href="l.href"
                        :title="l.label"
                        :class="{ active: l.href === current }"
                        :aria-current="l.href === current ? 'page' : null"
                        ><UiIcon :name="l.icon" /><span>{{ l.label }}</span></Link
                    >
                    <template v-else>
                        <button
                            class="ws-link"
                            :title="l.label"
                            :aria-expanded="expanded.includes(l.id)"
                            @click="toggle(l.id)"
                        >
                            <UiIcon :name="l.icon" /><span>{{ l.label }}</span
                            ><UiIcon name="down" :size="14" />
                        </button>
                        <div class="ws-sub" v-if="expanded.includes(l.id)">
                            <Link
                                v-for="child in l.children"
                                :key="child.href"
                                :class="{ active: child.href === current }"
                                :href="child.href"
                                >{{ child.label }}</Link
                            >
                        </div>
                    </template>
                </template>
            </div>
            <div class="ws-utilities">
                <div v-for="g in groups.extra" :key="g.label">
                    <button
                        class="ws-link"
                        :aria-expanded="expanded.includes(g.id)"
                        :title="g.label"
                        @click="toggle(g.id)"
                    >
                        <UiIcon :name="g.icon" /><span>{{ g.label }}</span
                        ><UiIcon name="down" :size="14" />
                    </button>
                    <div v-if="expanded.includes(g.id)" class="ws-sub">
                        <Link
                            v-for="l in g.children"
                            :key="l.href"
                            :class="{ active: l.href === current }"
                            :href="l.href"
                            >{{ l.label }}</Link
                        >
                    </div>
                </div>
            </div>
        </nav>
        <div class="ws-body">
            <div class="ws-top">
                <button
                    class="ws-mobilebtn"
                    :aria-label="tr('Otvori meni')"
                    :aria-expanded="mobile"
                    @click="mobile = !mobile"
                >
                    <UiIcon name="more" :size="22" />
                </button>
                <Link href="/admin" class="ws-brand"
                    ><img :src="'/images/pausalci-small.png'" alt="" width="36" height="36" /><span
                        >Paušalci</span
                    ></Link
                >
                <div class="ws-breadcrumb">
                    <button
                        :aria-label="compact ? tr('Proširi meni') : tr('Skupi meni')"
                        :title="compact ? tr('Proširi meni') : tr('Skupi meni')"
                        @click="toggle('compact')"
                    >
                        <UiIcon name="side" />
                    </button>
                    <Link href="/admin">{{ tr('Radni prostor') }}</Link
                    ><span>/</span><strong>{{ isHome ? tr('Pregled') : crumb }}</strong>
                </div>
                <div class="ws-tools">
                    <Link
                        v-if="$page.props.needsFirstInvoice"
                        href="/admin?guide=1"
                        class="ws-guide"
                        :aria-label="tr('Vodič za početak')"
                        ><UiIcon name="book" :size="16" />{{ tr('Vodič') }}</Link
                    >
                    <HelpChat v-if="$page.props.chatAgent" :agent="$page.props.chatAgent" />
                </div>
                <div class="ws-profile">
                    <button
                        :aria-expanded="popup === 'profile'"
                        :aria-label="tr('Moj nalog')"
                        @click="pop('profile')"
                    >
                        <span>{{ company }}</span
                        ><b>{{ initials }}</b
                        ><UiIcon name="down" :size="14" />
                    </button>
                    <div v-if="popup === 'profile'" class="ws-pop">
                        <strong>{{ company }}</strong>
                        <Link href="/admin?guide=1">{{ tr('Vodič za početak') }}</Link
                        ><Link href="/admin/rates">{{ tr('Kursna lista') }}</Link>
                        <Link href="/admin/subscription-management">{{ tr('Pretplata') }}</Link>
                        <Link href="/admin/change-password">{{ tr('Promena lozinke') }}</Link>
                        <label
                            >{{ tr('Jezik')
                            }}<select
                                :value="$page.props.locale"
                                @change="
                                    router.post(
                                        '/admin/preferences',
                                        { language: $event.target.value },
                                        { preserveState: false },
                                    )
                                "
                            >
                                <option value="sr">Srpski</option>
                                <option value="en">English</option>
                                <option value="ru">Русский</option>
                            </select></label
                        >
                        <form @submit.prevent="router.post('/admin/logout')">
                            <button><UiIcon name="logout" :size="16" />{{ tr('Odjavi se') }}</button>
                        </form>
                    </div>
                </div>
            </div>
            <main><slot /></main>
        </div>
    </div>
</template>
