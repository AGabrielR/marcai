<script setup>
import { computed } from 'vue'

const props = defineProps({
    title: { type: String, required: true },
    summary: { type: Object, required: true },
    aspects: { type: Object, default: null },
})

const tone = computed(() => {
    if (props.summary.enps === null) {
        return 'text-zinc-500'
    }

    if (props.summary.enps >= 50) {
        return 'text-green-600'
    }

    return props.summary.enps >= 0 ? 'text-amber-600' : 'text-red-500'
})

const bars = computed(() => {
    const total = props.summary.total || 1

    return [
        { label: 'Promotores', value: props.summary.promoters, color: 'bg-green-500' },
        { label: 'Neutros', value: props.summary.passives, color: 'bg-amber-400' },
        { label: 'Detratores', value: props.summary.detractors, color: 'bg-red-400' },
    ].map((bar) => ({ ...bar, percent: Math.round((bar.value / total) * 100) }))
})

const aspectLabels = {
    ease: 'Praticidade',
    system: 'Sistema',
    features: 'Funcionalidades',
}
</script>

<template>
    <div class="surface p-5">
        <div class="flex items-baseline justify-between gap-3 mb-4">
            <h3 class="text-sm font-bold text-zinc-800">{{ title }}</h3>
            <span class="text-xs text-zinc-600">{{ summary.total }} resposta(s)</span>
        </div>

        <div v-if="summary.total === 0" class="text-sm text-zinc-500 py-6 text-center">
            Ainda sem respostas.
        </div>

        <template v-else>
            <div class="flex items-end gap-3 mb-4">
                <p class="text-3xl font-bold leading-none" :class="tone">{{ summary.enps }}</p>
                <p class="text-xs text-zinc-600 pb-1">eNPS · nota média {{ summary.average }}</p>
            </div>

            <div class="flex h-2 rounded-full overflow-hidden bg-zinc-100 mb-3">
                <div
                    v-for="bar in bars"
                    :key="bar.label"
                    :class="bar.color"
                    :style="{ width: `${bar.percent}%` }"
                />
            </div>

            <div class="flex flex-wrap gap-x-4 gap-y-1">
                <span v-for="bar in bars" :key="bar.label" class="text-xs text-zinc-500">
                    <span class="inline-block w-2 h-2 rounded-full mr-1 align-middle" :class="bar.color" />
                    {{ bar.label }} {{ bar.value }}
                </span>
            </div>

            <div v-if="aspects" class="mt-4 pt-4 border-t border-zinc-100 grid grid-cols-1 min-[360px]:grid-cols-3 gap-1 min-[360px]:gap-3">
                <div v-for="(label, key) in aspectLabels" :key="key" class="flex flex-row-reverse items-baseline justify-between min-[360px]:block min-[360px]:text-center">
                    <p class="text-lg font-bold text-zinc-700">{{ aspects[key] ?? '—' }}</p>
                    <p class="text-[11px] text-zinc-600">{{ label }}</p>
                </div>
            </div>
        </template>
    </div>
</template>
