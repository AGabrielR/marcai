import { ref } from 'vue'

export const installPrompt = ref(null)
export const isStandalone = ref(false)
export const isIos = ref(false)

export function registerServiceWorker() {
    try {
        isStandalone.value =
            window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true

        isIos.value = /iphone|ipad|ipod/i.test(window.navigator.userAgent)

        window.addEventListener('beforeinstallprompt', (event) => {
            event.preventDefault()
            installPrompt.value = event
        })

        window.addEventListener('appinstalled', () => {
            installPrompt.value = null
            isStandalone.value = true
        })

        if ('serviceWorker' in navigator && window.location.protocol === 'https:') {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('/sw.js').catch(() => {})
            })
        }
    } catch {
        /* PWA é um extra: nada aqui pode derrubar a aplicação */
    }
}

export async function promptInstall() {
    if (!installPrompt.value) {
        return false
    }

    try {
        installPrompt.value.prompt()
        await installPrompt.value.userChoice
    } catch {
        /* usuário fechou o diálogo */
    }

    installPrompt.value = null

    return true
}

function urlBase64ToUint8Array(value) {
    const padding = '='.repeat((4 - (value.length % 4)) % 4)
    const base64 = (value + padding).replace(/-/g, '+').replace(/_/g, '/')
    const raw = window.atob(base64)

    return Uint8Array.from([...raw].map((char) => char.charCodeAt(0)))
}

async function csrf() {
    const meta = document.querySelector('meta[name="csrf-token"]')

    return meta ? meta.getAttribute('content') : ''
}

export async function subscribeToPush(publicKey) {
    if (!publicKey || !('serviceWorker' in navigator) || !('PushManager' in window)) {
        return false
    }

    try {
        const registration = await navigator.serviceWorker.ready

        const subscription =
            (await registration.pushManager.getSubscription()) ||
            (await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlBase64ToUint8Array(publicKey),
            }))

        const payload = subscription.toJSON()

        const response = await fetch('/painel/push/inscrever', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': await csrf(),
                Accept: 'application/json',
            },
            body: JSON.stringify({
                endpoint: payload.endpoint,
                keys: payload.keys,
                content_encoding: (PushManager.supportedContentEncodings || ['aesgcm'])[0],
            }),
        })

        return response.ok
    } catch {
        return false
    }
}

export async function unsubscribeFromPush() {
    if (!('serviceWorker' in navigator)) {
        return false
    }

    try {
        const registration = await navigator.serviceWorker.ready
        const subscription = await registration.pushManager.getSubscription()

        if (!subscription) {
            return true
        }

        await fetch('/painel/push/cancelar', {
            method: 'DELETE',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': await csrf(),
                Accept: 'application/json',
            },
            body: JSON.stringify({ endpoint: subscription.endpoint }),
        })

        await subscription.unsubscribe()

        return true
    } catch {
        return false
    }
}

export async function pushSubscribed() {
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
        return false
    }

    try {
        const registration = await navigator.serviceWorker.ready

        return Boolean(await registration.pushManager.getSubscription())
    } catch {
        return false
    }
}
