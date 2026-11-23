<script setup>
defineProps({
    modelValue: { type: String, default: '#0D9488' },
})

defineEmits(['update:modelValue'])

const presetColors = [
    '#0D9488', '#0EA5E9', '#6366F1', '#8B5CF6', '#EC4899',
    '#F43F5E', '#EA580C', '#F59E0B', '#22C55E', '#52525B',
]
</script>

<template>
    <div>
        <div class="flex flex-wrap gap-2 mb-2">
            <button
                v-for="color in presetColors"
                :key="color"
                type="button"
                @click="$emit('update:modelValue', color)"
                :aria-label="`Cor ${color}`"
                :aria-pressed="modelValue === color"
                class="w-9 h-9 sm:w-7 sm:h-7 rounded-lg border-2 transition-transform hover:scale-110"
                :style="{ backgroundColor: color }"
                :class="modelValue === color ? 'border-zinc-700 scale-110' : 'border-transparent'"
            />
        </div>
        <div class="flex items-center gap-2">
            <input
                :value="modelValue"
                @input="$emit('update:modelValue', $event.target.value)"
                type="color"
                aria-label="Escolher outra cor"
                class="w-10 h-10 sm:w-8 sm:h-8 rounded-lg border border-zinc-300 cursor-pointer"
            />
            <span class="text-sm text-zinc-500">{{ modelValue }}</span>
        </div>
    </div>
</template>
