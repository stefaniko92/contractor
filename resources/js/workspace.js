import { createInertiaApp } from '@inertiajs/vue3'
import { createApp, h } from 'vue'
import Dashboard from './Pages/Dashboard.vue'
import InvoiceEditor from './Pages/InvoiceEditor.vue'

import InvoiceList from './Pages/InvoiceList.vue'
import InvoiceDetails from './Pages/InvoiceDetails.vue'
import './Pages/invoice-editor.css'
createInertiaApp({
    resolve: (name) => ({ Dashboard, InvoiceEditor, InvoiceList, InvoiceDetails })[name],
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el)
    },
})
