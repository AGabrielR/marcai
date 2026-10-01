import { router } from '@inertiajs/vue3'

const EVERY_MS = 60000
const TAB_KEY = 'marcai_tab'

let tab = null
let timer = null
let pending = null

function tabId() {
    if (tab) {
        return tab
    }

    try {
        tab = sessionStorage.getItem(TAB_KEY)
    } catch {
        tab = null
    }

    if (!tab) {
        tab = Array.from(crypto.getRandomValues(new Uint8Array(12)), (byte) => byte.toString(16).padStart(2, '0')).join('')

        try {
            sessionStorage.setItem(TAB_KEY, tab)
        } catch {
        }
    }

    return tab
}

export function isRobot() {
    try {
        return navigator.webdriver === true || /bot|crawl|spider|slurp|preview|headless/i.test(navigator.userAgent || '')
    } catch {
        return true
    }
}

function beat() {
    try {
        fetch('/presenca', {
            method: 'POST',
            credentials: 'same-origin',
            keepalive: true,
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({
                tab: tabId(),
                path: window.location.pathname,
                visible: document.visibilityState !== 'hidden',
            }),
        }).catch(() => {})
    } catch {
    }
}

function soon() {
    clearTimeout(pending)
    pending = setTimeout(beat, 800)
}

function leave() {
    try {
        const body = new FormData()
        body.append('tab', tabId())
        navigator.sendBeacon('/presenca/sair', body)
    } catch {
    }
}

export function startPresence() {
    if (timer || isRobot()) {
        return
    }

    beat()
    timer = setInterval(beat, EVERY_MS)

    router.on('navigate', soon)
    document.addEventListener('visibilitychange', soon)
    window.addEventListener('pagehide', leave)
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            beat()
        }
    })
}
