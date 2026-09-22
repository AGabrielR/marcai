const SOUND_KEY = 'agenda.notify.sound'

let audioContext = null

export function soundEnabled() {
    try {
        return localStorage.getItem(SOUND_KEY) !== 'off'
    } catch {
        return true
    }
}

export function setSoundEnabled(enabled) {
    try {
        localStorage.setItem(SOUND_KEY, enabled ? 'on' : 'off')
    } catch {
        // ambiente sem storage: mantém só em memória
    }
}

export function unlockAudio() {
    try {
        const Context = window.AudioContext || window.webkitAudioContext

        if (!Context) {
            return false
        }

        audioContext = audioContext || new Context()

        if (audioContext.state === 'suspended') {
            audioContext.resume()
        }

        return true
    } catch {
        return false
    }
}

export function playChime() {
    if (!soundEnabled() || !unlockAudio() || !audioContext) {
        return
    }

    try {
        const now = audioContext.currentTime
        const gain = audioContext.createGain()

        gain.connect(audioContext.destination)
        gain.gain.setValueAtTime(0.0001, now)
        gain.gain.exponentialRampToValueAtTime(0.28, now + 0.02)
        gain.gain.exponentialRampToValueAtTime(0.0001, now + 0.75)

        for (const [frequency, offset] of [[880, 0], [1318.5, 0.14]]) {
            const oscillator = audioContext.createOscillator()

            oscillator.type = 'sine'
            oscillator.frequency.setValueAtTime(frequency, now + offset)
            oscillator.connect(gain)
            oscillator.start(now + offset)
            oscillator.stop(now + offset + 0.5)
        }
    } catch {
        // sem áudio disponível: notificação visual já cobre
    }
}

export function notificationStatus() {
    if (typeof Notification === 'undefined') {
        return 'unsupported'
    }

    return Notification.permission
}

export async function requestNotificationPermission() {
    if (typeof Notification === 'undefined') {
        return 'unsupported'
    }

    unlockAudio()

    if (Notification.permission === 'granted' || Notification.permission === 'denied') {
        return Notification.permission
    }

    try {
        return await Notification.requestPermission()
    } catch {
        return Notification.permission
    }
}

export function showNotification(title, body, tag) {
    if (typeof Notification === 'undefined' || Notification.permission !== 'granted') {
        return
    }

    try {
        const notification = new Notification(title, {
            body,
            tag,
            renotify: false,
            silent: true,
        })

        notification.onclick = () => {
            window.focus()
            notification.close()
        }
    } catch {
        // alguns navegadores exigem service worker: o toast na tela já cobre
    }
}
