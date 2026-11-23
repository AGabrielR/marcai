<script setup>
import { computed, ref } from 'vue'

const props = defineProps({
    modelValue: { type: String, default: '' },
    autocomplete: { type: String, default: 'current-password' },
    placeholder: { type: String, default: '' },
    variant: { type: String, default: 'panel' },
    id: { type: String, default: null },
})

const emit = defineEmits(['update:modelValue'])

const visible = ref(false)

const classes = computed(() =>
    props.variant === 'public'
        ? 'w-full rounded-2xl bg-zinc-50 px-4 py-3.5 pr-12 text-[15px] text-zinc-900 placeholder-zinc-300 brand-ring transition'
        : 'w-full rounded-xl border border-zinc-300 px-4 py-2.5 pr-12 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition'
)
</script>

<template>
    <div class="relative">
        <input
            :id="id"
            :value="modelValue"
            :type="visible ? 'text' : 'password'"
            :autocomplete="autocomplete"
            :placeholder="placeholder"
            :class="classes"
            @input="emit('update:modelValue', $event.target.value)"
        />
        <button
            type="button"
            :title="visible ? 'Ocultar senha' : 'Mostrar senha'"
            :aria-label="visible ? 'Ocultar senha' : 'Mostrar senha'"
            :aria-pressed="visible"
            tabindex="-1"
            @click="visible = !visible"
            class="absolute right-1.5 top-1/2 -translate-y-1/2 p-2.5 rounded-lg text-zinc-500 hover:text-zinc-600 transition-colors"
        >
            <svg v-if="!visible" class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z" />
                <circle cx="12" cy="12" r="3" />
            </svg>
            <svg v-else class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4l16 16M9.9 5.8A8.5 8.5 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a16 16 0 0 1-3.3 4M6.5 8A16 16 0 0 0 2.5 12S6 18.5 12 18.5c1 0 1.9-.2 2.7-.5M9.9 9.9a3 3 0 0 0 4.2 4.2" />
            </svg>
        </button>
    </div>
</template>
