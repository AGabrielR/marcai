<script setup>
import { computed } from 'vue'

const props = defineProps({
    modelValue: { type: [String, Number], default: null },
    placeholder: { type: String, default: '' },
    suffix: { type: String, default: '' },
    maxDigits: { type: Number, default: 4 },
    variant: { type: String, default: 'panel' },
})

const emit = defineEmits(['update:modelValue'])

const classes = computed(() =>
    props.variant === 'public'
        ? 'w-full rounded-2xl bg-zinc-50 px-4 py-3.5 text-[15px] text-zinc-900 placeholder-zinc-300 brand-ring transition'
        : 'w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition'
)

const display = computed(() => {
    if (props.modelValue === null || props.modelValue === '' || props.modelValue === undefined) {
        return ''
    }

    return String(props.modelValue).replace(/\D/g, '')
})

function onInput(event) {
    const digits = event.target.value.replace(/\D/g, '').slice(0, props.maxDigits)

    event.target.value = digits
    emit('update:modelValue', digits === '' ? null : Number(digits))
}
</script>

<template>
    <div class="relative">
        <input
            :value="display"
            type="text"
            inputmode="numeric"
            :placeholder="placeholder"
            :class="[classes, suffix ? 'pr-16' : '']"
            @input="onInput"
        />
        <span
            v-if="suffix"
            class="absolute right-4 top-1/2 -translate-y-1/2 text-xs text-zinc-600 pointer-events-none"
        >
            {{ suffix }}
        </span>
    </div>
</template>
