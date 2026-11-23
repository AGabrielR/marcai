<script setup>
import { computed } from 'vue'

const props = defineProps({
    series: { type: Array, default: () => [] },
    metric: { type: String, default: 'appointments' },
})

const dense = computed(() => props.series.length > 14)

function showLabel(index) {
    return !dense.value || index === 0 || index === props.series.length - 1 || index % 5 === 0
}

const max = computed(() => Math.max(1, ...props.series.map((item) => Number(item[props.metric]) || 0)))
</script>

<template>
    <div class="flex items-end gap-1 sm:gap-1.5 h-28">
        <div v-for="(item, index) in series" :key="item.date" class="flex-1 flex flex-col items-center gap-1 min-w-0">
            <div class="w-full flex items-end justify-center h-24">
                <div
                    class="w-full rounded-t-md transition-all"
                    :style="{
                        height: `${Math.max(3, ((Number(item[metric]) || 0) / max) * 100)}%`,
                        backgroundColor: 'var(--brand)',
                        opacity: (Number(item[metric]) || 0) === 0 ? 0.15 : 1,
                    }"
                    :title="`${item.label_full || item.label}: ${item[metric]}`"
                />
            </div>
            <span class="text-[9px] sm:text-[10px] text-zinc-400 w-full text-center leading-tight whitespace-nowrap" :class="{ invisible: !showLabel(index) }">
                <span class="sm:hidden">{{ String(item.label).split('/')[0] }}</span>
                <span class="hidden sm:inline">{{ item.label }}</span>
            </span>
        </div>
    </div>
</template>
