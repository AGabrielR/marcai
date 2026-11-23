<script setup>
import { computed, ref } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { openAnnouncement } from '@/announcements'

const page = usePage()
const open = ref(false)
const items = computed(() => page.props.inbox?.items || [])
const unread = computed(() => page.props.inbox?.unread || 0)

function pick(item) {
    open.value = false
    openAnnouncement(item)
}
</script>

<template>
    <div class="relative" data-seller-inbox>
        <button
            type="button"
            @click="open = !open"
            class="relative p-2 rounded-lg text-zinc-500 hover:text-zinc-700 hover:bg-zinc-100 transition-colors"
            :aria-label="unread ? `Avisos: ${unread} sem ler` : 'Avisos'"
            title="Avisos"
        >
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
            </svg>
            <span
                v-if="unread"
                class="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 rounded-full bg-red-500 text-white text-[10px] font-bold flex items-center justify-center"
            >{{ unread }}</span>
        </button>

        <div v-if="open" class="fixed inset-0 z-30" @click="open = false" />
        <div
            v-if="open"
            class="absolute right-0 mt-2 w-[min(20rem,calc(100vw-2rem))] surface p-2 z-40"
        >
            <p class="px-3 pt-2 pb-1 text-xs font-bold uppercase tracking-wider text-zinc-600">Avisos do Marcaí</p>
            <button
                v-for="item in items"
                :key="item.id"
                type="button"
                @click="pick(item)"
                class="w-full text-left px-3 py-2.5 rounded-xl hover:bg-zinc-50 flex items-start gap-2"
            >
                <span class="w-2 h-2 rounded-full mt-1.5 shrink-0" :class="item.read ? 'bg-transparent' : 'bg-teal-500'" />
                <span class="min-w-0">
                    <span class="block text-sm font-semibold text-zinc-800 break-words">{{ item.title }}</span>
                    <span class="block text-xs text-zinc-600">{{ item.published_label }}</span>
                </span>
            </button>
            <p v-if="!items.length" class="px-3 py-4 text-sm text-zinc-500">Nenhum aviso por enquanto.</p>
        </div>
    </div>
</template>
