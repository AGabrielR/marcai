import { router } from '@inertiajs/vue3'
import { buildReport, reportKey } from './error-scrub'

const ENDPOINT = '/erros-do-navegador'
const MAX_REPORTS = 10

const RELOAD_KEY = 'marcai_preload_reload'

const sent = new Set()
let installed = false
let reloading = false

function currentUrl() {
    try {
        return window.location.href
    } catch {
        return null
    }
}

function environment() {
    try {
        const html = document.documentElement
        const lang = (html.getAttribute('lang') || '').toLowerCase()

        return {
            viewport: `${Math.round(window.innerWidth)}x${Math.round(window.innerHeight)}`,
            translated: html.classList.contains('translated-ltr')
                || html.classList.contains('translated-rtl')
                || (lang !== '' && !lang.startsWith('pt')),
        }
    } catch {
        return {}
    }
}

export function reportError(error, context = {}) {
    try {
        if (reloading) {
            return
        }

        const report = buildReport(error, { url: currentUrl(), ...context })
        const key = reportKey(report)

        if (sent.has(key) || sent.size >= MAX_REPORTS) {
            return
        }

        sent.add(key)

        fetch(ENDPOINT, {
            method: 'POST',
            keepalive: true,
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ ...report, ...environment() }),
        }).catch(() => {})
    } catch {
    }
}

export function installErrorReporter() {
    if (installed || typeof window === 'undefined') {
        return
    }

    installed = true

    window.addEventListener('error', (event) => {
        if (!event.error && (!event.message || event.message === 'Script error.')) {
            return
        }

        reportError(event.error ?? event.message, { file: event.filename, line: event.lineno })
    })

    window.addEventListener('unhandledrejection', (event) => {
        reportError(event.reason, { name: 'UnhandledRejection' })
    })

    window.addEventListener('vite:preloadError', (event) => {
        try {
            if (Date.now() - Number(sessionStorage.getItem(RELOAD_KEY) || 0) < 60000) {
                return
            }

            sessionStorage.setItem(RELOAD_KEY, String(Date.now()))
            reloading = true
            event.preventDefault()
            window.location.reload()
        } catch {
        }
    })
}

export function attachErrorReporter(app) {
    app.config.errorHandler = (error, instance, info) => {
        reportError(error, { name: 'VueError' })
        console.error(error, info)
    }
}

function isBackgroundNetworkFailure(error) {
    try {
        const headers = error?.config?.headers || {}
        const partial = Boolean(headers['X-Inertia-Partial-Data'] || headers['x-inertia-partial-data'])

        return error?.name === 'AxiosError' && !error.response && partial
    } catch {
        return false
    }
}

export function ignoreBackgroundNetworkFailures() {
    try {
        router.on('exception', (event) => {
            if (isBackgroundNetworkFailure(event.detail?.exception)) {
                event.preventDefault()
            }
        })
    } catch {
    }
}
