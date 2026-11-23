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
    <dl class="sm:hidden flex items-stretch gap-2 mb-4" data-kpi-strip>
        <div v-for="item in items" :key="item.label" class="surface-row flex-1 min-w-0 px-3 py-2.5 flex flex-col">
            <dt class="order-2 text-xs text-zinc-600 break-words">{{ item.label }}</dt>
            <dd class="order-1 text-base min-[360px]:text-lg font-bold leading-tight break-words" :class="tones[item.tone || 'zinc']">{{ item.value }}</dd>
        </div>
        <div v-if="$slots.default" class="self-center shrink-0">
            <slot />
        </div>
    </dl>
</template>
