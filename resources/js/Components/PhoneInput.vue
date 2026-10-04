<script setup>
import { computed } from 'vue'

const props = defineProps({
    modelValue: { type: String, default: '' },
    variant: { type: String, default: 'panel' },
    placeholder: { type: String, default: '(00) 00000-0000' },
})

const emit = defineEmits(['update:modelValue'])

const classes = computed(() => {
    if (props.variant === 'public') {
        return 'w-full rounded-2xl bg-zinc-50 px-4 py-3.5 text-[15px] text-zinc-900 placeholder-zinc-300 brand-ring transition'
    }

    if (props.variant === 'dark') {
        return 'w-full rounded-2xl bg-white/5 border border-white/10 px-4 py-3.5 text-[15px] text-white placeholder-zinc-500 focus:outline-none focus:ring-2 focus:ring-teal-500 transition'
    }

    return 'w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition'
})

function format(digits) {
    if (!digits) {
        return ''
    }

    if (digits.length <= 2) {
        return `(${digits}`
    }

    const area = digits.slice(0, 2)
    const rest = digits.slice(2)

    if (rest.length <= 4) {
        return `(${area}) ${rest}`
    }

    const split = rest.length > 8 ? 5 : 4

    return `(${area}) ${rest.slice(0, split)}-${rest.slice(split)}`
}

function onInput(event) {
    const digits = event.target.value.replace(/\D/g, '').replace(/^0+/, '').slice(0, 11)
    const masked = format(digits)

    event.target.value = masked
    emit('update:modelValue', masked)
}
</script>

<template>
    <input
        :value="modelValue"
        type="tel"
        inputmode="numeric"
        autocomplete="tel"
        maxlength="16"
        :placeholder="placeholder"
        :class="classes"
        @input="onInput"
    />
</template>
