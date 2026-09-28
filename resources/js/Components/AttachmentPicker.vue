<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import InputError from '@/Components/InputError.vue'

const props = defineProps({
    modelValue: { type: Array, default: () => [] },
    errors: { type: Object, default: () => ({}) },
    max: { type: Number, default: 4 },
    maxMb: { type: Number, default: 4 },
})

const emit = defineEmits(['update:modelValue'])

const TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif']

const input = ref(null)
const localError = ref('')
const previews = ref([])

watch(
    () => props.modelValue,
    (files) => {
        const known = new Map(previews.value.map((preview) => [preview.file, preview.url]))

        for (const preview of previews.value) {
            if (!files.includes(preview.file)) {
                URL.revokeObjectURL(preview.url)
            }
        }

        previews.value = files.map((file) => ({ file, url: known.get(file) ?? URL.createObjectURL(file) }))
    },
    { immediate: true }
)

onBeforeUnmount(() => {
    previews.value.forEach((preview) => URL.revokeObjectURL(preview.url))
})

const serverError = computed(() => {
    const entry = Object.entries(props.errors).find(([key]) => key === 'attachments' || key.startsWith('attachments.'))

    return entry ? entry[1] : ''
})

const full = computed(() => props.modelValue.length >= props.max)

function pick(event) {
    localError.value = ''

    const chosen = Array.from(event.target.files || [])
    const accepted = []

    event.target.value = ''

    for (const file of chosen) {
        if (!TYPES.includes(file.type)) {
            localError.value = 'Anexe só imagens: JPG, PNG, WEBP ou GIF.'
            continue
        }

        if (file.size > props.maxMb * 1024 * 1024) {
            localError.value = `Cada imagem pode ter até ${props.maxMb} MB.`
            continue
        }

        accepted.push(file)
    }

    const all = [...props.modelValue, ...accepted]

    if (all.length > props.max) {
        localError.value = `Anexe no máximo ${props.max} imagens.`
    }

    emit('update:modelValue', all.slice(0, props.max))
}

function remove(index) {
    localError.value = ''
    emit('update:modelValue', props.modelValue.filter((_, position) => position !== index))
}
</script>

<template>
    <div>
        <div v-if="previews.length" class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-3">
            <div
                v-for="(preview, index) in previews"
                :key="preview.url"
                class="relative aspect-square rounded-xl overflow-hidden surface-quiet"
                data-attachment-preview
            >
                <img :src="preview.url" :alt="preview.file.name" class="w-full h-full object-cover" />
                <button
                    type="button"
                    @click="remove(index)"
                    class="absolute top-1.5 right-1.5 w-7 h-7 rounded-full bg-black/60 text-white flex items-center justify-center hover:bg-black/80 transition-colors"
                    :aria-label="`Remover ${preview.file.name}`"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>

        <input
            ref="input"
            type="file"
            multiple
            accept="image/jpeg,image/png,image/webp,image/gif"
            class="hidden"
            data-attachment-input
            @change="pick"
        />

        <button
            v-if="!full"
            type="button"
            @click="input?.click()"
            class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50 text-sm font-semibold rounded-full transition-colors"
        >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="m18.4 11.1-6.3 6.3a4.5 4.5 0 0 1-6.4-6.4l7.1-7.1a3 3 0 0 1 4.2 4.2l-7.1 7.1a1.5 1.5 0 0 1-2.1-2.1l6.3-6.3" />
            </svg>
            Anexar imagem
        </button>

        <p class="mt-2 text-xs text-zinc-500">
            Até {{ max }} imagens (JPG, PNG, WEBP ou GIF), {{ maxMb }} MB cada. Print de tela e GIF animado valem.
        </p>
        <InputError :message="localError || serverError" />
    </div>
</template>
