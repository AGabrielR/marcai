import { readableInk, readableInkDark, readableMuted, readableOn } from '@/contrast'

export function brandStyleFor(tenant) {
    const primary = tenant?.primary_color || '#0D9488'
    const secondary = tenant?.secondary_color || '#18181B'

    return {
        '--brand': primary,
        '--brand-dark': secondary,
        '--brand-contrast': readableOn(primary),
        '--brand-dark-contrast': readableOn(secondary),
        '--brand-dark-muted': readableMuted(secondary),
        '--brand-ink': readableInk(primary),
        '--brand-ink-dark': readableInkDark(primary),
    }
}
