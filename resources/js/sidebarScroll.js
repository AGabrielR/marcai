import { onBeforeUnmount, onMounted } from 'vue'

const positions = {}

function stored(key) {
    try {
        return Number(sessionStorage.getItem(`marcai:menu:${key}`)) || 0
    } catch {
        return 0
    }
}

function store(key, value) {
    positions[key] = value

    try {
        sessionStorage.setItem(`marcai:menu:${key}`, String(value))
    } catch {
        //
    }
}

export function useSidebarScroll(key, element) {
    function remember() {
        if (element.value) {
            store(key, element.value.scrollTop)
        }
    }

    onBeforeUnmount(remember)

    onMounted(() => {
        const nav = element.value

        if (!nav) {
            return
        }

        nav.scrollTop = positions[key] ?? stored(key)

        const active = nav.querySelector('[data-active="true"]')

        if (active) {
            const top = active.offsetTop - nav.offsetTop
            const bottom = top + active.offsetHeight

            if (top < nav.scrollTop || bottom > nav.scrollTop + nav.clientHeight) {
                active.scrollIntoView({ block: 'nearest' })
            }
        }
    })

    return { remember }
}
