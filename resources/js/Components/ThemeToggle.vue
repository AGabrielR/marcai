<script setup>
import { useTheme } from '@/theme'

defineProps({
    variant: { type: String, default: 'panel' },
})

const { theme, toggleTheme } = useTheme()
</script>

<template>
    <button
        type="button"
        :title="theme === 'dark' ? 'Voltar para o tema claro' : 'Usar o tema escuro'"
        :aria-label="theme === 'dark' ? 'Voltar para o tema claro' : 'Usar o tema escuro'"
        class="p-2 rounded-xl transition-colors shrink-0"
        :class="variant === 'dock'
            ? 'text-white/70 hover:text-white hover:bg-white/10'
            : 'text-zinc-400 hover:text-zinc-700 hover:bg-zinc-100'"
        @click="toggleTheme"
    >
        <svg v-if="theme === 'dark'" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
            <circle cx="12" cy="12" r="4" />
            <path stroke-linecap="round" d="M12 2v2m0 16v2M2 12h2m16 0h2M4.9 4.9l1.4 1.4m11.4 11.4 1.4 1.4M19.1 4.9l-1.4 1.4M6.3 17.7l-1.4 1.4" />
        </svg>
        <svg v-else class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z" />
        </svg>
    </button>
</template>
