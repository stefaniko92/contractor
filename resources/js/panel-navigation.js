import { createApp } from 'vue'
import WorkspaceShell from './Pages/WorkspaceShell.vue'
import './Pages/panel-navigation.css'

const el = document.getElementById('panel-navigation')
if (el) {
    const { company, viewerId, navigation } = JSON.parse(el.dataset.workspace)
    createApp(WorkspaceShell, { filament: true, companyName: company, viewerId, navigation }).mount(el)
}
