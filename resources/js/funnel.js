import { isRobot } from './presence'

const SOURCE_KEY = 'marcai_origem'

function stored() {
    try {
        return sessionStorage.getItem(SOURCE_KEY)
    } catch {
        return null
    }
}

function store(source) {
    try {
        sessionStorage.setItem(SOURCE_KEY, source)
    } catch {
    }
}

function originFromUrl() {
    try {
        const params = new URLSearchParams(window.location.search)

        return params.get('origem') || params.get('utm_source') || ''
    } catch {
        return ''
    }
}

export function currentSource() {
    return stored() || ''
}

export async function trackVisit() {
    if (isRobot()) {
        return currentSource()
    }

    try {
        const response = await fetch('/funil', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({
                event: 'visita',
                origin: stored() || originFromUrl(),
                referrer: document.referrer || '',
            }),
        })
        const data = await response.json()

        if (data?.source) {
            store(data.source)
        }
    } catch {
    }

    return currentSource()
}

export function trackClick(event) {
    if (isRobot()) {
        return
    }

    try {
        const body = new Blob([JSON.stringify({ event, origin: currentSource() || originFromUrl() })], { type: 'application/json' })

        if (!navigator.sendBeacon?.('/funil', body)) {
            fetch('/funil', { method: 'POST', credentials: 'same-origin', keepalive: true, body, headers: { 'Content-Type': 'application/json' } }).catch(() => {})
        }
    } catch {
    }
}

export function withSource(url, source) {
    if (!url || !source) {
        return url
    }

    try {
        const target = new URL(url)
        target.searchParams.set('origem', source)

        return target.toString()
    } catch {
        return url
    }
}
