<script setup>
import { onBeforeUnmount, watch } from 'vue'

const props = defineProps({
    image: { type: Object, default: null },
})

const emit = defineEmits(['close'])

function onKey(event) {
    if (event.key === 'Escape') {
        emit('close')
    }
}

watch(
    () => props.image,
    (value) => {
        try {
            if (value) {
                document.addEventListener('keydown', onKey)
                document.body.style.overflow = 'hidden'
            } else {
                document.removeEventListener('keydown', onKey)
                document.body.style.overflow = ''
            }
        } catch {
            //
        }
    }
)

onBeforeUnmount(() => {
    try {
        document.removeEventListener('keydown', onKey)
        document.body.style.overflow = ''
    } catch {
        //
    }
})
</script>

<template>
    <Teleport to="body">
        <div
            v-if="image"
            class="fixed inset-0 z-[60] flex flex-col items-center justify-center bg-black/85 px-4 py-6"
            @click="emit('close')"
        >
            <button
                type="button"
                title="Fechar"
                aria-label="Fechar"
                class="absolute top-4 right-4 p-2 rounded-full bg-white/10 text-white hover:bg-white/20 transition-colors"
            >
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" d="M6 6l12 12M18 6 6 18" />
                </svg>
            </button>

            <img
                :src="image.url"
                :alt="image.name"
                class="max-w-full max-h-[78vh] rounded-3xl object-contain"
                @click.stop
            />

            <p v-if="image.name" class="text-white text-sm font-semibold mt-4 text-center px-4">
                {{ image.name }}
            </p>
            <p v-if="image.caption" class="text-white/60 text-xs mt-1 text-center px-4">
                {{ image.caption }}
            </p>
        </div>
    </Teleport>
</template>
