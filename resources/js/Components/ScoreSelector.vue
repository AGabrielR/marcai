<script setup>
defineProps({
    modelValue: { type: Number, default: null },
    label: { type: String, default: '' },
    hint: { type: String, default: '' },
})

defineEmits(['update:modelValue'])
</script>

<template>
    <div>
        <p v-if="label" class="text-sm font-semibold text-zinc-700 mb-1">{{ label }}</p>
        <p v-if="hint" class="text-xs text-zinc-400 mb-2">{{ hint }}</p>

        <div class="grid grid-cols-11 gap-1">
            <button
                v-for="score in 11"
                :key="score - 1"
                type="button"
                @click="$emit('update:modelValue', score - 1)"
                class="aspect-square rounded-lg text-xs sm:text-sm font-bold border transition-all"
                :class="modelValue === score - 1
                    ? 'brand-solid'
                    : 'bg-white text-zinc-500 border-zinc-200 hover:border-zinc-400'"
            >
                {{ score - 1 }}
            </button>
        </div>

        <div class="flex justify-between mt-1.5">
            <span class="text-[10px] text-zinc-400">Nada provável</span>
            <span class="text-[10px] text-zinc-400">Muito provável</span>
        </div>
    </div>
</template>
