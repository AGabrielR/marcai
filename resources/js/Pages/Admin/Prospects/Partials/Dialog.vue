<script setup>
defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
    wide: { type: Boolean, default: false },
})

defineEmits(['close'])
</script>

<template>
    <Teleport to="body">
        <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/50 p-0 sm:p-4" @click.self="$emit('close')">
            <div
                class="w-full max-h-[92vh] overflow-y-auto bg-white rounded-t-3xl sm:rounded-3xl shadow-xl p-5 sm:p-6"
                :class="wide ? 'sm:max-w-2xl' : 'sm:max-w-lg'"
                role="dialog"
                aria-modal="true"
            >
                <div class="flex items-start gap-3 mb-4">
                    <div class="flex-1 min-w-0">
                        <h2 class="text-lg font-bold text-zinc-800 break-words">{{ title }}</h2>
                        <p v-if="subtitle" class="text-sm text-zinc-500 mt-0.5 break-words">{{ subtitle }}</p>
                    </div>
                    <button type="button" @click="$emit('close')" class="p-2 -mr-2 -mt-1 rounded-full text-zinc-500 hover:text-zinc-700 hover:bg-zinc-100" aria-label="Fechar">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
                <slot />
            </div>
        </div>
    </Teleport>
</template>
