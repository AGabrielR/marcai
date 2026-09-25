import Echo from 'laravel-echo'
import Pusher from 'pusher-js'

window.Pusher = Pusher

let echo = null

export function createEcho(config) {
    if (echo) {
        return echo
    }

    if (!config?.key) {
        return null
    }

    const scheme = config.scheme || window.location.protocol.replace(':', '')
    const host = config.host || window.location.hostname
    const port = Number(config.port) || (scheme === 'https' ? 443 : 80)

    echo = new Echo({
        broadcaster: 'reverb',
        key: config.key,
        wsHost: host,
        wsPort: port,
        wssPort: port,
        forceTLS: scheme === 'https',
        enabledTransports: ['ws', 'wss'],
    })

    window.Echo = echo

    return echo
}
