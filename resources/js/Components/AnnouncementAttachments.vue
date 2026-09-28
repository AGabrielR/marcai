<script setup>
defineProps({
    attachments: { type: Array, default: () => [] },
})
</script>

<template>
    <div v-if="attachments.length" class="grid gap-3" :class="attachments.length > 1 ? 'grid-cols-2' : 'grid-cols-1'" data-announcement-attachments>
        <a
            v-for="attachment in attachments"
            :key="attachment.id"
            :href="attachment.url"
            target="_blank"
            rel="noopener noreferrer"
            class="block rounded-xl overflow-hidden surface-quiet"
            :title="attachment.name"
        >
            <img
                :src="attachment.url"
                :alt="attachment.name"
                loading="lazy"
                class="w-full bg-zinc-100"
                :class="attachments.length > 1 ? 'aspect-square object-cover' : 'max-h-80 object-contain'"
            />
        </a>
    </div>
</template>
