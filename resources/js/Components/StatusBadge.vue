<script setup>
import { computed } from 'vue'

const props = defineProps({
    label: { type: String, required: true },
    color: { type: String, default: 'zinc' },
})

const classes = computed(() => ({
    amber: 'bg-amber-100 text-amber-700',
    blue: 'bg-blue-100 text-blue-700',
    green: 'bg-green-100 text-green-700',
    red: 'bg-red-100 text-red-700',
    zinc: 'bg-zinc-100 text-zinc-600',
    teal: 'bg-teal-100 text-teal-700',
}[props.color] || 'bg-zinc-100 text-zinc-600'))
</script>

<template>
    <span class="px-2.5 py-1 rounded-full text-xs font-semibold" :class="classes">{{ label }}</span>
</template>
