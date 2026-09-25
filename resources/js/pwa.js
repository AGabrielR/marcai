import { ref } from 'vue'

export const installPrompt = ref(null)
export const isStandalone = ref(false)
export const isIos = ref(false)
export const pushDiagnostic = ref(null)

const READY_TIMEOUT = 8000

function note(reason) {
    pushDiagnostic.value = reason

    return reason
}

async function readyRegistration() {
    if (!('serviceWorker' in navigator)) {
        throw new Error('Este navegador não tem service worker.')
    }

    const timeout = new Promise((_, reject) => {
        setTimeout(() => reject(new Error('O service worker não ficou pronto em 8s. Recarregue a página e tente de novo.')), READY_TIMEOUT)
    })

    return Promise.race([navigator.serviceWorker.ready, timeout])
}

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
                navigator.serviceWorker
                    .register('/sw.js')
                    .catch((error) => note(`Falha ao registrar o service worker: ${error?.message || error}`))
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
    if (!publicKey) {
        return { ok: false, reason: note('O servidor não enviou a chave pública (VAPID não configurado).') }
    }

    if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
        return { ok: false, reason: note('Este navegador não suporta notificações com o app fechado.') }
    }

    if (window.location.protocol !== 'https:') {
        return { ok: false, reason: note('O push só funciona em https.') }
    }

    let subscription = null

    try {
        const registration = await readyRegistration()

        subscription =
            (await registration.pushManager.getSubscription()) ||
            (await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlBase64ToUint8Array(publicKey),
            }))
    } catch (error) {
        return { ok: false, reason: note(`O navegador recusou a inscrição: ${error?.message || error}`) }
    }

    try {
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
                content_encoding: (window.PushManager.supportedContentEncodings || ['aesgcm'])[0],
            }),
        })

        if (!response.ok) {
            return {
                ok: false,
                reason: note(
                    response.status === 419
                        ? 'A sessão expirou ao salvar a inscrição. Recarregue a página e tente de novo.'
                        : `O servidor recusou a inscrição (HTTP ${response.status}).`
                ),
            }
        }

        pushDiagnostic.value = null

        return { ok: true, reason: null }
    } catch (error) {
        return { ok: false, reason: note(`Não deu para falar com o servidor: ${error?.message || error}`) }
    }
}

export async function unsubscribeFromPush() {
    if (!('serviceWorker' in navigator)) {
        return false
    }

    try {
        const registration = await readyRegistration()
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

export async function syncPushSubscription(publicKey) {
    if (!publicKey || !('serviceWorker' in navigator) || !('PushManager' in window)) {
        return false
    }

    if (window.location.protocol !== 'https:') {
        return false
    }

    try {
        const registration = await readyRegistration()
        const subscription = await registration.pushManager.getSubscription()

        if (!subscription) {
            return false
        }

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
                content_encoding: (window.PushManager.supportedContentEncodings || ['aesgcm'])[0],
            }),
        })

        if (!response.ok) {
            note(`O servidor nao reconheceu a inscricao deste aparelho (HTTP ${response.status}).`)

            return false
        }

        return true
    } catch (error) {
        note(`Nao deu para sincronizar a inscricao: ${error?.message || error}`)

        return false
    }
}

export async function pushSubscribed() {
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
        return false
    }

    try {
        const registration = await readyRegistration()

        return Boolean(await registration.pushManager.getSubscription())
    } catch (error) {
        note(`Não deu para consultar a inscrição: ${error?.message || error}`)

        return false
    }
}
