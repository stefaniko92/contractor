import { createInertiaApp } from '@inertiajs/vue3'
import { createApp, h } from 'vue'
import InvoiceEditor from './Pages/InvoiceEditor.vue'

createInertiaApp({
    resolve: (name) => ({ InvoiceEditor })[name],
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el)
    },
})
