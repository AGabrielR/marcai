<script setup>
defineProps({
    modelValue: { type: Boolean, default: true },
    activeLabel: { type: String, default: 'Ativo' },
    inactiveLabel: { type: String, default: 'Inativo' },
})

defineEmits(['update:modelValue'])
</script>

<template>
    <button
        type="button"
        @click="$emit('update:modelValue', !modelValue)"
        class="flex items-center gap-3 px-4 py-2.5 rounded-xl border transition-all w-full"
        :class="modelValue ? 'border-green-300 bg-green-50 text-green-700' : 'border-zinc-300 bg-zinc-50 text-zinc-600'"
    >
        <div class="w-10 h-6 rounded-full transition-colors relative" :class="modelValue ? 'bg-green-500' : 'bg-zinc-300'">
            <div class="absolute top-1 w-4 h-4 bg-white rounded-full shadow transition-all" :class="modelValue ? 'left-5' : 'left-1'" />
        </div>
        <span class="text-sm font-medium">{{ modelValue ? activeLabel : inactiveLabel }}</span>
    </button>
</template>
