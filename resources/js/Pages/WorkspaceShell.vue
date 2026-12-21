<script setup>
import { computed, ref, onMounted, onUnmounted } from 'vue'
import './workspace.css'
import UiIcon from './UiIcon.vue'

const props = defineProps({
    title: String,
    viewerId: Number,
    companyName: String,
    navigation: Array,
    filament: Boolean,
    activePath: String,
})
const token = document.querySelector('meta[name="csrf-token"]')?.content
const key = 'pausal-nav-' + props.viewerId
let saved = {}
try {
    saved = JSON.parse(localStorage.getItem(key)) || {
        compact: localStorage.getItem('invoiceSidebar') === 'compact',
    }
} catch {}
const top = ref(saved.top ?? false)
const compact = ref(!!saved.compact)
const expanded = ref(Array.isArray(saved.expanded) ? saved.expanded : [])
const popup = ref('')
const mobile = ref(false)
const company = computed(() => props.companyName || 'Moj nalog')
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
    const path = props.filament ? location.pathname : props.activePath
    if (path === '/admin' || path === '/admin/classic') return '/admin'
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
    function group(label, icon, ...children) {
        return children.some(Boolean) ? { label, icon, children: children.filter(Boolean) } : null
    }
    const business = group(
        'Poslovanje',
        'bill',
        item('/workspace/invoices', 'Fakture', 'bill'),
        item('/admin/clients', 'Klijenti', 'users'),
        group(
            'Profakture i avansi',
            'file',
            item('/admin/profakturas', 'Profakture'),
            item('/admin/avansna-fakturas', 'Avansne fakture'),
        ),
    )
    const finance = group(
        'Finansije',
        'chart',
        item('/admin/tax-obligations', 'Poreske obaveze', 'tax'),
        item('/admin/incomes', 'Prihodi', 'wallet'),
        item('/admin/kpo-books', 'KPO knjiga', 'file'),
        item('/admin/analytics', 'Analitika', 'chart'),
        item('/admin/obligations', 'Zaduženja', 'clock'),
    )
    const firm = group(
        'Moja firma',
        'folder',
        item('/admin/company-info', 'Podaci o kompaniji'),
        item('/admin/owner-info', 'Podaci o vlasniku'),
        item('/admin/bank-accounts', 'Bankovni računi'),
        item('/admin/documents', 'Dokumenta'),
    )
    const settings = group(
        'Podešavanja',
        'settings',
        item('/admin/sef-efaktura-settings', 'SEF / eFaktura'),
        item('/admin/subscription-management', 'Pretplata'),
        item('/admin/change-password', 'Promena lozinke'),
    )
    const admin = group(
        'Administracija',
        'more',
        item('/admin/operations-overview', 'Operativni pregled'),
        item('/admin/users', 'Korisnici'),
        item('/admin/subscriptions', 'Pretplate'),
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
    return props.title || all.find((l) => l.href === current.value)?.label || 'Pregled'
})
function toggle(label) {
    if (label === 'top') top.value = !top.value
    else if (label === 'compact') compact.value = !compact.value
    else
        expanded.value = expanded.value.includes(label)
            ? expanded.value.filter((x) => x !== label)
            : [...expanded.value, label]
    try {
        localStorage.setItem(
            key,
            JSON.stringify({ top: top.value, compact: compact.value, expanded: expanded.value }),
        )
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
    <div
        class="workspace"
        :class="{ 'ws-horizontal': top, 'ws-narrow': compact && !top, 'ws-mobile': mobile }"
    >
        <button v-if="mobile" class="ws-shade" aria-label="Zatvori meni" @click="close"></button>
        <nav class="ws-rail" aria-label="Glavna navigacija">
            <div class="ws-brandrow">
                <a class="ws-brand" href="/admin" aria-label="Paušalci"><i></i><span>Paušalci</span></a>
                <button class="ws-dismiss" aria-label="Zatvori meni" @click="close">
                    <UiIcon name="close" />
                </button>
            </div>
            <a
                class="ws-link"
                href="/admin"
                :class="{ active: isHome }"
                :aria-current="isHome ? 'page' : null"
                title="Pregled"
                ><UiIcon name="home" /><span>Pregled</span></a
            >
            <div v-for="g in groups.main" :key="g.label">
                <div class="ws-caption">{{ g.label }}</div>
                <template v-for="l in g.children" :key="l.label">
                    <a
                        v-if="l.href"
                        class="ws-link"
                        :href="l.href"
                        :title="l.label"
                        :class="{ active: l.href === current }"
                        :aria-current="l.href === current ? 'page' : null"
                        ><UiIcon :name="l.icon" /><span>{{ l.label }}</span></a
                    >
                    <template v-else>
                        <button
                            class="ws-link"
                            :title="l.label"
                            :aria-expanded="expanded.includes(l.label)"
                            @click="toggle(l.label)"
                        >
                            <UiIcon :name="l.icon" /><span>{{ l.label }}</span
                            ><UiIcon name="down" :size="14" />
                        </button>
                        <div class="ws-sub" v-if="expanded.includes(l.label)">
                            <a
                                v-for="child in l.children"
                                :key="child.href"
                                :class="{ active: child.href === current }"
                                :href="child.href"
                                >{{ child.label }}</a
                            >
                        </div>
                    </template>
                </template>
            </div>
            <div class="ws-utilities">
                <div v-for="g in groups.extra" :key="g.label">
                    <button
                        class="ws-link"
                        :aria-expanded="expanded.includes(g.label)"
                        :title="g.label"
                        @click="toggle(g.label)"
                    >
                        <UiIcon :name="g.icon" /><span>{{ g.label }}</span
                        ><UiIcon name="down" :size="14" />
                    </button>
                    <div v-if="expanded.includes(g.label)" class="ws-sub">
                        <a
                            v-for="l in g.children"
                            :key="l.href"
                            :class="{ active: l.href === current }"
                            :href="l.href"
                            >{{ l.label }}</a
                        >
                    </div>
                </div>
            </div>
        </nav>
        <div class="ws-body">
            <div class="ws-top">
                <button
                    class="ws-mobilebtn"
                    aria-label="Otvori meni"
                    :aria-expanded="mobile"
                    @click="mobile = !mobile"
                >
                    <UiIcon name="more" :size="22" />
                </button>
                <a href="/admin" class="ws-brand"><i></i><span>Paušalci</span></a>
                <div v-if="!top" class="ws-breadcrumb">
                    <button
                        :aria-label="compact ? 'Proširi meni' : 'Skupi meni'"
                        :title="compact ? 'Proširi meni' : 'Skupi meni'"
                        @click="toggle('compact')"
                    >
                        <UiIcon name="side" />
                    </button>
                    <a href="/admin">Radni prostor</a><span>/</span
                    ><strong>{{ isHome ? 'Pregled' : crumb }}</strong>
                </div>
                <div v-else class="ws-links">
                    <a href="/admin" :class="{ active: isHome }">Pregled</a>
                    <div v-for="g in [...groups.main, ...groups.extra]" :key="g.label">
                        <button @click="pop(g.label)" :aria-expanded="popup === g.label">
                            {{ g.label }}<UiIcon name="down" :size="13" />
                        </button>
                        <div class="ws-pop" v-if="popup === g.label">
                            <a
                                v-for="l in g.children.flatMap((x) => x.children || x)"
                                :href="l.href"
                                :key="l.href"
                                >{{ l.label }}</a
                            >
                        </div>
                    </div>
                </div>
                <button class="ws-mode" @click="toggle('top')">
                    <UiIcon name="side" :size="16" />{{ top ? 'Bočni meni' : 'Gornji meni' }}
                </button>
                <div v-if="!filament" class="ws-profile">
                    <button
                        :aria-expanded="popup === 'profile'"
                        aria-label="Moj nalog"
                        @click="pop('profile')"
                    >
                        <span>{{ company }}</span
                        ><b>{{ initials }}</b
                        ><UiIcon name="down" :size="14" />
                    </button>
                    <div v-if="popup === 'profile'" class="ws-pop">
                        <strong>{{ company }}</strong>
                        <a href="/admin/classic">Klasični pregled i vodič</a>
                        <a href="/admin/subscription-management">Pretplata</a>
                        <a href="/admin/change-password">Promena lozinke</a>
                        <form method="post" action="/admin/logout">
                            <input type="hidden" name="_token" :value="token" /><button>
                                <UiIcon name="logout" :size="16" />Odjavi se
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            <main v-if="!filament"><slot /></main>
        </div>
    </div>
</template>
