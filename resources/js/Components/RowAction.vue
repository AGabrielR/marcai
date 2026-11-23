<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'

const props = defineProps({
    kind: { type: String, required: true },
    label: { type: String, required: true },
    href: { type: String, default: null },
})

const paths = {
    power: 'M18.36 6.64A9 9 0 1 1 5.64 6.64M12 2v10',
    edit: 'm16.9 3.9 3.2 3.2L8 19.2l-4.2 1 1-4.2L16.9 3.9Z',
    trash: 'M4 7h16M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2m2 0v12a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2V7',
}

const text = computed(() => props.label.split(' ')[0])
</script>

<template>
    <component
        :is="href ? Link : 'button'"
        :href="href || undefined"
        :type="href ? undefined : 'button'"
        :title="label"
        :aria-label="label"
        data-row-action
        class="inline-flex items-center justify-center gap-1.5 p-2 max-sm:px-2 max-sm:py-2.5 max-sm:mx-0.5 rounded-lg transition-colors max-sm:border max-sm:border-zinc-200 max-sm:bg-white"
        :class="kind === 'trash' ? 'text-zinc-500 max-sm:text-red-600 hover:text-red-500 hover:bg-red-50' : 'text-zinc-500 brand-hover'"
    >
        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" :d="paths[kind]" />
        </svg>
        <span class="hidden min-[340px]:inline sm:hidden text-xs font-semibold">{{ text }}</span>
    </component>
</template>
