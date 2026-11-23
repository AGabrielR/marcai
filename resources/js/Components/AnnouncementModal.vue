<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import { closeAnnouncement, currentAnnouncement, openOnce } from '@/announcements'
import AnnouncementAttachments from '@/Components/AnnouncementAttachments.vue'

const page = usePage()
const announcement = computed(() => currentAnnouncement.value)
const inbox = computed(() => page.props.inbox || null)

const internalLink = computed(() => announcement.value?.link_url?.startsWith('/'))
const copied = ref(false)

async function copyText() {
    try {
        await navigator.clipboard.writeText(announcement.value.copy_text)
        copied.value = true
        setTimeout(() => {
            copied.value = false
        }, 2500)
    } catch {
        copied.value = false
    }
}

function lockScroll(locked) {
    try {
        document.body.style.overflow = locked ? 'hidden' : ''
    } catch {
        return
    }
}

function onKey(event) {
    if (event.key === 'Escape' && announcement.value) {
        closeAnnouncement()
    }
}

watch(announcement, (value) => lockScroll(Boolean(value)))

watch(
    () => [inbox.value?.open?.id, inbox.value?.highlight],
    () => {
        if (inbox.value?.open) {
            openOnce(inbox.value.open)

            return
        }

        if (inbox.value?.highlight) {
            openOnce((inbox.value.items || []).find((item) => item.id === inbox.value.highlight))
        }
    },
    { immediate: true }
)

onMounted(() => {
    document.addEventListener('keydown', onKey)
})

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKey)
    lockScroll(false)
})
</script>

<template>
    <Teleport to="body">
        <div
            v-if="announcement"
            class="fixed inset-0 z-[60] flex items-end sm:items-center justify-center sm:p-6"
            role="dialog"
            aria-modal="true"
            :aria-label="announcement.title"
        >
            <div class="absolute inset-0 bg-black/50" @click="closeAnnouncement" />

            <div
                class="relative w-full sm:max-w-lg bg-white shadow-2xl shadow-zinc-900/20 flex flex-col
                       rounded-t-3xl sm:rounded-3xl max-h-[88vh] overflow-hidden"
                data-announcement-modal
            >
                <div class="h-1 w-10 rounded-full bg-zinc-300 mx-auto mt-2.5 sm:hidden" />

                <div class="flex items-start gap-3 px-5 sm:px-6 pt-4 sm:pt-6 pb-3 shrink-0">
                    <div class="w-10 h-10 rounded-xl brand-soft flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 13V9a1 1 0 0 1 1-1h3l7-4v14l-7-4H5a1 1 0 0 1-1-1Zm4 1 1.5 5M19 9a3 3 0 0 1 0 4" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-semibold text-zinc-500">
                            {{ announcement.sender }} · {{ announcement.published_label }}
                        </p>
                        <h2 class="text-lg font-bold text-zinc-900 leading-snug break-words">{{ announcement.title }}</h2>
                    </div>
                    <button
                        type="button"
                        @click="closeAnnouncement"
                        class="p-2 -mr-2 -mt-1 rounded-lg text-zinc-500 hover:text-zinc-700 hover:bg-zinc-100 transition-colors shrink-0"
                        aria-label="Fechar"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" d="M6 6l12 12M18 6 6 18" />
                        </svg>
                    </button>
                </div>

                <div class="overflow-y-auto px-5 sm:px-6 pb-4">
                    <p class="text-sm text-zinc-700 leading-relaxed whitespace-pre-line break-words">{{ announcement.body }}</p>
                    <div v-if="announcement.copy_text" class="mt-4 rounded-2xl bg-zinc-50 px-4 py-3" data-announcement-copy>
                        <p class="font-mono text-xs text-zinc-600 break-all">{{ announcement.copy_text }}</p>
                        <button type="button" @click="copyText" class="mt-2 px-4 py-2 brand-solid text-xs font-semibold rounded-full">
                            {{ copied ? 'Copiado!' : (announcement.copy_label || 'Copiar') }}
                        </button>
                    </div>
                    <AnnouncementAttachments :attachments="announcement.attachments || []" class="mt-4" />
                </div>

                <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2 px-5 sm:px-6 py-4 border-t border-zinc-100 shrink-0">
                    <button
                        type="button"
                        @click="closeAnnouncement"
                        class="px-5 py-2.5 bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors"
                    >
                        Fechar
                    </button>
                    <Link
                        v-if="announcement.link_url && internalLink"
                        :href="announcement.link_url"
                        @click="closeAnnouncement"
                        class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full text-center transition-colors"
                    >
                        {{ announcement.link_label || 'Abrir' }}
                    </Link>
                    <a
                        v-else-if="announcement.link_url"
                        :href="announcement.link_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full text-center transition-colors"
                    >
                        {{ announcement.link_label || 'Saiba mais' }}
                    </a>
                </div>
            </div>
        </div>
    </Teleport>
</template>
