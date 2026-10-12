<script setup>
import { computed, onBeforeUnmount, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import Avatar from '@/Components/Avatar.vue'
import InputError from '@/Components/InputError.vue'
import ImageCropper from '@/Components/ImageCropper.vue'

const props = defineProps({
    name: { type: String, default: '' },
    color: { type: String, default: null },
    photo: { type: String, default: null },
    action: { type: String, default: null },
    error: { type: String, default: null },
})

const emit = defineEmits(['picked'])

const input = ref(null)
const preview = ref(null)
const busy = ref(false)
const uploadError = ref(null)
const pending = ref(null)

const shown = computed(() => preview.value || props.photo)
const message = computed(() => uploadError.value || props.error)

function clearPreview() {
    if (preview.value) {
        URL.revokeObjectURL(preview.value)
        preview.value = null
    }
}

function pick(event) {
    const file = event.target.files?.[0]
    event.target.value = ''
    uploadError.value = null
    pending.value = file || null
}

function cropped(photo) {
    pending.value = null
    busy.value = true

    if (!props.action) {
        clearPreview()
        preview.value = URL.createObjectURL(photo)
        busy.value = false
        emit('picked', photo)

        return
    }

    router.post(props.action, { photo }, {
        forceFormData: true,
        preserveScroll: true,
        preserveState: true,
        onError: (errors) => { uploadError.value = errors.photo || 'Não foi possível salvar a foto.' },
        onFinish: () => { busy.value = false },
    })
}

function remove() {
    uploadError.value = null

    if (!props.action) {
        clearPreview()
        emit('picked', null)

        return
    }

    busy.value = true
    router.delete(props.action, {
        preserveScroll: true,
        preserveState: true,
        onFinish: () => { busy.value = false },
    })
}

onBeforeUnmount(clearPreview)
</script>

<template>
    <div class="flex items-center gap-4" data-photo-picker>
        <Avatar :name="name" :color="color" :photo="shown" size-class="w-20 h-20" rounded-class="rounded-3xl" text-class="text-2xl" />

        <div class="min-w-0">
            <input ref="input" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="pick" />
            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    :disabled="busy"
                    @click="input?.click()"
                    class="px-4 py-2 rounded-xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50 disabled:opacity-60"
                    data-photo-choose
                >
                    {{ busy ? 'Enviando...' : shown ? 'Trocar foto' : 'Escolher foto' }}
                </button>
                <button
                    v-if="shown"
                    type="button"
                    :disabled="busy"
                    @click="remove"
                    class="px-4 py-2 rounded-xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50 disabled:opacity-60"
                >
                    Remover
                </button>
            </div>
            <p class="text-xs text-zinc-500 mt-2"><slot>JPG, PNG ou WEBP. Você escolhe a parte da foto que aparece.</slot></p>
            <InputError :message="message" />
        </div>

        <ImageCropper :file="pending" title="Ajuste a foto de perfil" round @done="cropped" @cancel="pending = null" />
    </div>
</template>
