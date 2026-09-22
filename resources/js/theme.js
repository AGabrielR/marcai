import { ref } from 'vue'

const STORAGE_KEY = 'marcai:theme'

export const theme = ref('light')

function read() {
    try {
        return localStorage.getItem(STORAGE_KEY)
    } catch {
        return null
    }
}

function write(value) {
    try {
        localStorage.setItem(STORAGE_KEY, value)
    } catch {
        /* aba anônima ou storage bloqueado */
    }
}

function prefersDark() {
    try {
        return window.matchMedia('(prefers-color-scheme: dark)').matches
    } catch {
        return false
    }
}

function paint(value) {
    theme.value = value

    try {
        document.documentElement.classList.toggle('dark', value === 'dark')

        const meta = document.querySelector('meta[name="theme-color"]')

        if (meta) {
            meta.setAttribute('content', value === 'dark' ? '#0B0B0E' : '#F4F4F6')
        }
    } catch {
        /* nada a fazer: o tema é cosmético */
    }
}

export function initTheme() {
    paint(read() || (prefersDark() ? 'dark' : 'light'))

    try {
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', (event) => {
            if (!read()) {
                paint(event.matches ? 'dark' : 'light')
            }
        })
    } catch {
        /* navegador antigo, segue no tema atual */
    }
}

export function toggleTheme() {
    const next = theme.value === 'dark' ? 'light' : 'dark'

    write(next)
    paint(next)
}

export function useTheme() {
    return { theme, toggleTheme }
}
