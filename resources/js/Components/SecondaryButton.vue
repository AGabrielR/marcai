<script setup>
defineProps({
    type: { type: String, default: 'button' },
})
</script>

<template>
    <button
        :type="type"
        class="inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-xl border border-zinc-300 transition-colors"
    >
        <slot />
    </button>
</template>
