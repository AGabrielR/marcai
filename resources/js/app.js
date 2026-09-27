import '../css/app.css'

import { createApp, h } from 'vue'
import { createInertiaApp, router } from '@inertiajs/vue3'
import { initTheme } from './theme'
import { registerServiceWorker } from './pwa'
import { installSentry } from './sentry'

initTheme()
registerServiceWorker()

createInertiaApp({
    title: (title) => (title ? `${title} · Marcaí` : 'Marcaí'),
    resolve: (name) => {
        const pages = import.meta.glob('./Pages/**/*.vue', { eager: true })

        return pages[`./Pages/${name}.vue`]
    },
    setup({ el, App, props, plugin }) {
        const app = createApp({ render: () => h(App, props) }).use(plugin)

        installSentry(app, props.initialPage.props, router)
        app.mount(el)
    },
    progress: {
        color: '#0D9488',
        showSpinner: true,
    },
})
