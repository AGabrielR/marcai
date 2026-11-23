<script setup>
defineProps({
    items: { type: Array, required: true },
})

const tones = {
    zinc: 'text-zinc-800',
    green: 'text-green-600',
    amber: 'text-amber-600',
    red: 'text-red-500',
}
</script>

<template>
    <div class="sm:hidden flex items-stretch gap-2 mb-4" data-kpi-strip>
        <div v-for="item in items" :key="item.label" class="surface-row flex-1 min-w-0 px-3 py-2.5">
            <p class="text-base min-[360px]:text-lg font-bold leading-tight break-words" :class="tones[item.tone || 'zinc']">{{ item.value }}</p>
            <p class="text-xs text-zinc-600 break-words">{{ item.label }}</p>
        </div>
        <div v-if="$slots.default" class="self-center shrink-0">
            <slot />
        </div>
    </div>
</template>
