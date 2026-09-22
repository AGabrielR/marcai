<script setup>
import { ref } from 'vue'
import { router } from '@inertiajs/vue3'

const props = defineProps({
    only: { type: Array, default: () => [] },
    label: { type: String, default: 'Atualizar' },
})

const loading = ref(false)

function refresh() {
    if (loading.value) {
        return
    }

    loading.value = true

    router.reload({
        only: props.only.length ? props.only : undefined,
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            loading.value = false
        },
    })
}
</script>

<template>
    <button
        type="button"
        :title="label"
        :aria-label="label"
        :disabled="loading"
        class="inline-flex items-center gap-2 p-2 sm:px-3.5 sm:py-2 rounded-xl border border-zinc-300 text-zinc-500 brand-hover transition-colors disabled:opacity-60 shrink-0"
        @click="refresh"
    >
        <svg
            class="w-5 h-5 sm:w-4 sm:h-4"
            :class="loading ? 'animate-spin' : ''"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            viewBox="0 0 24 24"
        >
            <path stroke-linecap="round" stroke-linejoin="round" d="M20 11a8 8 0 1 0-.6 4M20 5v6h-6" />
        </svg>
        <span class="hidden sm:inline text-sm font-semibold">{{ label }}</span>
    </button>
</template>
