<script setup>
import { tr } from '../locale'

import { useForm, Head, usePage } from '@inertiajs/vue3'
import Workspace from './Workspace.vue'
const p = defineProps({ screen: String, email: String, token: String, plan: String })
const screen = p.screen.slice(6)
const title = {
    login: tr('Prijava'),
    register: tr('Novi nalog'),
    'password-reset/request': tr('Zaboravljena lozinka'),
    'password-reset/reset': tr('Nova lozinka'),
    'change-password': tr('Promena lozinke'),
}[screen]
const change = screen === 'change-password'
const form = useForm({
    name: '',
    email: p.email,
    password: '',
    password_confirmation: '',
    current_password: '',
    token: p.token,
    remember: false,
    language: usePage().props.locale || 'sr',
    citizenship: 'Srbija',
    plan: p.plan,
})
function switchLocale(event) {
    const url = new URL(window.location.href)
    url.searchParams.set('lang', event.target.value)
    window.location.assign(url)
}
function submit() {
    form.post('/' + p.screen, {
        onFinish: () => form.reset('password', 'password_confirmation', 'current_password'),
    })
}
</script>
<template>
    <component :is="change ? Workspace : 'div'" :title="title" :class="{ 'auth-page': !change }">
        <Head :title="title" />
        <section class="stack">
            <div class="auth-brand" v-if="!change">
                <img :src="'/images/pausalci-small.png'" width="38" height="38" alt="" />Paušalci
            </div>
            <h1>{{ title }}</h1>
            <select
                v-if="!change"
                :aria-label="tr('Jezik')"
                :value="$page.props.locale"
                @change="switchLocale"
            >
                <option value="sr">Srpski</option>
                <option value="en">English</option>
                <option value="ru">Русский</option>
            </select>
            <div class="feedback" v-if="!change && $page.props.notice">{{ $page.props.notice }}</div>
            <form class="stack" @submit.prevent="submit">
                <template v-if="screen === 'register'"
                    ><label
                        >{{ tr('Ime i prezime') }}<input autocomplete="name" required v-model="form.name"
                    /></label>
                    <label>{{ tr('Državljanstvo') }}<input required v-model="form.citizenship" /></label>
                </template>
                <label v-if="!change"
                    >{{ tr('E-pošta')
                    }}<input required type="email" autocomplete="username" v-model="form.email"
                /></label>
                <label v-else
                    >{{ tr('Trenutna lozinka')
                    }}<input
                        required
                        type="password"
                        autocomplete="current-password"
                        v-model="form.current_password"
                /></label>
                <template v-if="screen !== 'password-reset/request'"
                    ><label
                        >{{ tr('Lozinka')
                        }}<input
                            required
                            type="password"
                            :autocomplete="screen === 'login' ? 'current-password' : 'new-password'"
                            v-model="form.password"
                    /></label>
                    <label v-if="screen !== 'login'"
                        >{{ tr('Ponovi lozinku')
                        }}<input
                            required
                            autocomplete="new-password"
                            type="password"
                            v-model="form.password_confirmation"
                    /></label>
                    <div class="row" v-else>
                        <label class="check"
                            ><input type="checkbox" v-model="form.remember" />{{ tr('Zapamti me') }}</label
                        ><a href="/admin/password-reset/request">{{ tr('Zaboravljena lozinka?') }}</a>
                    </div></template
                >
                <div v-if="form.hasErrors" role="alert">{{ Object.values(form.errors).join(' ') }}</div>
                <button class="primary" :disabled="form.processing">
                    {{
                        screen === 'login'
                            ? tr('Prijavi se')
                            : screen === 'register'
                              ? tr('Kreiraj nalog')
                              : screen === 'password-reset/request'
                                ? tr('Pošalji link')
                                : tr('Sačuvaj lozinku')
                    }}
                </button>
            </form>
            <a v-if="screen === 'login'" href="/admin/register">{{ tr('Otvori novi nalog →') }}</a
            ><a v-else-if="!change" href="/admin/login">{{ tr('← Nazad na prijavu') }}</a>
        </section>
    </component>
</template>
