import { setLocale } from './locale'
import { createInertiaApp, usePage } from '@inertiajs/vue3'
import { createApp, h, watch } from 'vue'
import './Pages/invoice-editor.css'
import './Pages/forms.css'
const pages = import.meta.glob('./Pages/*.vue')
createInertiaApp({
    resolve: (name) => pages['./Pages/' + name + '.vue']().then((m) => m.default),
    setup({ el, App, props, plugin }) {
        createApp({
            setup() {
                const page = usePage()
                // Set the locale before the next page computes its setup-time labels.
                watch(() => page.props?.locale || page.props?.language, setLocale, {
                    flush: 'sync',
                    immediate: true,
                })
                return () => h(App, props)
            },
        })
            .use(plugin)
            .mount(el)
    },
})
