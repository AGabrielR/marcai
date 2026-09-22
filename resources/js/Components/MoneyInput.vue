<script setup>
import { computed } from 'vue'

const props = defineProps({
    modelValue: { type: [String, Number], default: null },
    placeholder: { type: String, default: '0,00' },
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

    const amount = Number(props.modelValue)

    if (Number.isNaN(amount)) {
        return ''
    }

    return amount.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
})

function onInput(event) {
    const digits = event.target.value.replace(/\D/g, '').slice(0, 11)

    if (!digits) {
        event.target.value = ''
        emit('update:modelValue', null)

        return
    }

    const amount = Number(digits) / 100

    event.target.value = amount.toLocaleString('pt-BR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })

    emit('update:modelValue', amount)
}
</script>

<template>
    <div class="relative">
        <span class="absolute left-4 top-1/2 -translate-y-1/2 text-sm text-zinc-400 pointer-events-none">R$</span>
        <input
            :value="display"
            type="text"
            inputmode="numeric"
            :placeholder="placeholder"
            :class="[classes, 'pl-11']"
            @input="onInput"
        />
    </div>
</template>
