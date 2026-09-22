const VERSION = 'marcai-v2'
const OFFLINE_URL = '/offline.html'

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(VERSION)
            .then((cache) => cache.addAll([OFFLINE_URL]))
            .then(() => self.skipWaiting())
            .catch(() => self.skipWaiting())
    )
})

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== VERSION).map((key) => caches.delete(key))))
            .then(() => self.clients.claim())
            .catch(() => self.clients.claim())
    )
})

self.addEventListener('fetch', (event) => {
    const request = event.request

    if (request.method !== 'GET' || new URL(request.url).origin !== self.location.origin) {
        return
    }

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)))

        return
    }

    if (request.destination === 'style' || request.destination === 'script' || request.destination === 'font') {
        event.respondWith(
            caches.match(request).then((cached) => {
                const network = fetch(request)
                    .then((response) => {
                        if (response.ok) {
                            const copy = response.clone()
                            caches.open(VERSION).then((cache) => cache.put(request, copy)).catch(() => {})
                        }

                        return response
                    })
                    .catch(() => cached)

                return cached || network
            })
        )
    }
})

self.addEventListener('push', (event) => {
    let data = {}

    try {
        data = event.data ? event.data.json() : {}
    } catch (error) {
        data = { title: 'Marcaí', body: event.data ? event.data.text() : '' }
    }

    event.waitUntil(
        self.registration.showNotification(data.title || 'Marcaí', {
            body: data.body || '',
            tag: data.tag || 'marcai',
            renotify: Boolean(data.renotify),
            icon: '/app-icon-192.png',
            badge: '/app-icon-192.png',
            vibrate: [120, 60, 120],
            data: { url: data.url || '/painel/dashboard' },
        })
    )
})

self.addEventListener('notificationclick', (event) => {
    const target = (event.notification.data && event.notification.data.url) || '/painel/dashboard'

    event.notification.close()

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
            for (const client of clients) {
                if (client.url.includes(self.location.origin) && 'focus' in client) {
                    client.navigate(target)

                    return client.focus()
                }
            }

            return self.clients.openWindow(target)
        })
    )
})
