import { createInertiaApp } from '@inertiajs/vue3'
import { createApp, h } from 'vue'
import './Pages/invoice-editor.css'
import './Pages/forms.css'
const pages = import.meta.glob('./Pages/*.vue')
createInertiaApp({
    resolve: (name) => pages['./Pages/' + name + '.vue']().then((m) => m.default),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el)
    },
})
