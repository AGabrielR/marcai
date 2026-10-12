<script setup>
import { computed } from 'vue'
import { readableOn } from '@/contrast'

const props = defineProps({
    name: { type: String, default: '' },
    photo: { type: String, default: null },
    color: { type: String, default: null },
    sizeClass: { type: String, default: 'w-10 h-10' },
    roundedClass: { type: String, default: 'rounded-2xl' },
    textClass: { type: String, default: 'text-sm' },
})

const background = computed(() => props.color || '#a1a1aa')
const initial = computed(() => (props.name || '?').trim().charAt(0).toUpperCase() || '?')
</script>

<template>
    <img
        v-if="photo"
        :src="photo"
        :alt="name ? `Foto de ${name}` : 'Foto'"
        class="object-cover shrink-0 bg-zinc-100"
        :class="[sizeClass, roundedClass]"
        loading="lazy"
        data-avatar-photo
    />
    <span
        v-else
        class="inline-flex items-center justify-center font-bold shrink-0"
        :class="[sizeClass, roundedClass, textClass]"
        :style="{ backgroundColor: background, color: readableOn(background) }"
        aria-hidden="true"
    >
        {{ initial }}
    </span>
</template>
