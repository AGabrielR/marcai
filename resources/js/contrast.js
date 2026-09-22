const FALLBACK = '#a1a1aa'

export function parseHex(value) {
    const hex = String(value || '').trim().replace('#', '')

    if (hex.length === 3) {
        return [0, 1, 2].map((i) => parseInt(hex[i] + hex[i], 16))
    }

    if (hex.length === 6) {
        return [0, 2, 4].map((i) => parseInt(hex.slice(i, i + 2), 16))
    }

    return null
}

function channel(value) {
    const ratio = value / 255

    return ratio <= 0.03928 ? ratio / 12.92 : ((ratio + 0.055) / 1.055) ** 2.4
}

export function luminance(color) {
    const rgb = parseHex(color) || parseHex(FALLBACK)
    const [r, g, b] = rgb.map(channel)

    return 0.2126 * r + 0.7152 * g + 0.0722 * b
}

export function contrastRatio(a, b) {
    const first = luminance(a)
    const second = luminance(b)
    const lighter = Math.max(first, second)
    const darker = Math.min(first, second)

    return (lighter + 0.05) / (darker + 0.05)
}

export const MIN_RATIO = 3

export function readableOn(background) {
    return contrastRatio(background, '#ffffff') >= MIN_RATIO ? '#ffffff' : '#18181b'
}

export function readableMuted(background) {
    return readableOn(background) === '#ffffff'
        ? 'rgba(255, 255, 255, 0.72)'
        : 'rgba(24, 24, 27, 0.65)'
}

export const TEXT_RATIO = 4.5

const LIGHT_SURFACE = '#ffffff'
const DARK_SURFACE = '#18181b'

function toHex(rgb) {
    return '#' + rgb.map((v) => Math.round(v).toString(16).padStart(2, '0')).join('')
}

function mix(color, target, amount) {
    const from = parseHex(color) || parseHex(FALLBACK)
    const to = parseHex(target)

    return toHex(from.map((value, i) => value + (to[i] - value) * amount))
}

function ink(color, surface, target) {
    let candidate = color

    for (let step = 0; step <= 20; step += 1) {
        if (contrastRatio(candidate, surface) >= TEXT_RATIO) {
            return candidate
        }

        candidate = mix(color, target, step / 20)
    }

    return target
}

export function readableInk(color) {
    return ink(color, LIGHT_SURFACE, DARK_SURFACE)
}

export function readableInkDark(color) {
    return ink(color, DARK_SURFACE, LIGHT_SURFACE)
}
