import { ref } from 'vue'
import { router } from '@inertiajs/vue3'

export const currentAnnouncement = ref(null)

const autoOpened = new Set()

export function openAnnouncement(item) {
    if (!item) {
        return
    }

    currentAnnouncement.value = item
    autoOpened.add(item.id)

    if (!item.read) {
        router.post(item.read_url || `/painel/avisos/${item.id}/lido`, {}, {
            preserveScroll: true,
            preserveState: true,
            only: ['inbox'],
        })
    }
}

export function openAnnouncementById(id, items = []) {
    const item = items.find((entry) => entry.id === id)

    if (item) {
        openAnnouncement(item)

        return
    }

    router.visit(`/painel/avisos/${id}`)
}

export function openOnce(item) {
    if (!item || autoOpened.has(item.id)) {
        return
    }

    openAnnouncement(item)
}

export function closeAnnouncement() {
    currentAnnouncement.value = null
}
