<script setup>
import { ref } from 'vue'

const props = defineProps({
    accept: { type: String, default: 'image/jpeg,image/png,image/webp' },
    label: { type: String, default: 'Escolher imagem' },
    empty: { type: String, default: 'Nenhuma imagem escolhida' },
})

const emit = defineEmits(['picked'])

const input = ref(null)
const name = ref('')

function pick(event) {
    const file = event.target.files?.[0] || null
    name.value = file?.name || ''
    emit('picked', file)
}
</script>

<template>
    <div class="flex items-center gap-3 min-w-0">
        <input ref="input" type="file" :accept="props.accept" class="hidden" @change="pick" />
        <button
            type="button"
            @click="input?.click()"
            class="px-4 py-2 rounded-xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50 shrink-0"
            data-file-picker
        >
            {{ name ? 'Trocar' : props.label }}
        </button>
        <span class="text-xs text-zinc-500 min-w-0 break-all">{{ name || props.empty }}</span>
    </div>
</template>
