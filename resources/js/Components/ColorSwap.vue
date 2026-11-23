<script setup>
const props = defineProps({
    primary: { type: String, default: '' },
    secondary: { type: String, default: '' },
})

const emit = defineEmits(['update:primary', 'update:secondary'])

function swap() {
    const from = props.primary
    const to = props.secondary

    emit('update:primary', to)
    emit('update:secondary', from)
}
</script>

<template>
    <div class="relative flex items-center justify-center py-1">
        <span class="absolute inset-x-0 top-1/2 h-px bg-zinc-200" aria-hidden="true" />

        <button
            type="button"
            title="Trocar a cor principal pela secundária"
            aria-label="Trocar a cor principal pela secundária"
            @click="swap"
            class="relative flex items-center gap-2 pl-2 pr-3 py-2.5 sm:py-1.5 rounded-full bg-white ring-1 ring-zinc-200 text-xs font-semibold text-zinc-500 hover:brand-text hover:brand-border transition-colors"
        >
            <span class="flex items-center gap-1 shrink-0">
                <span class="w-4 h-4 rounded-full ring-1 ring-black/5" :style="{ backgroundColor: primary || '#a1a1aa' }" />
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 16H4m0 0 3-3m-3 3 3 3M17 8h3m0 0-3-3m3 3-3 3" />
                </svg>
                <span class="w-4 h-4 rounded-full ring-1 ring-black/5" :style="{ backgroundColor: secondary || '#a1a1aa' }" />
            </span>
            Trocar
        </button>
    </div>
</template>
