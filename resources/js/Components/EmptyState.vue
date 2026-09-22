<script setup>
defineProps({
    title: { type: String, default: 'Nenhum registro encontrado' },
    description: { type: String, default: '' },
})
</script>

<template>
    <div class="text-center py-20 surface">
        <div class="w-16 h-16 brand-soft rounded-2xl flex items-center justify-center mx-auto mb-4">
            <slot name="icon">
                <svg class="w-8 h-8 brand-text" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M3 11h18M5 21h14a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2Z" />
                </svg>
            </slot>
        </div>
        <p class="text-lg font-semibold text-zinc-700">{{ title }}</p>
        <p v-if="description" class="text-sm text-zinc-500 mt-1">{{ description }}</p>
        <div class="mt-5 flex justify-center">
            <slot name="action" />
        </div>
    </div>
</template>
