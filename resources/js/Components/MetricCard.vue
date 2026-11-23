<script setup>
defineProps({
    label: { type: String, required: true },
    value: { type: [String, Number], required: true },
    hint: { type: String, default: '' },
    tone: { type: String, default: 'zinc' },
})
</script>

<template>
    <div class="surface-row px-4 sm:px-5 py-4">
        <p
            class="text-base min-[360px]:text-xl sm:text-2xl font-bold break-words"
            :class="{
                'text-zinc-800': tone === 'zinc',
                'text-green-600': tone === 'green',
                'text-red-500': tone === 'red',
            }"
        >
            {{ value }}
        </p>
        <p class="text-xs text-zinc-500 mt-0.5">{{ label }}</p>
        <p v-if="hint" class="text-[11px] text-zinc-600 mt-1">{{ hint }}</p>
    </div>
</template>
