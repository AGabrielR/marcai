<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { brandStyleFor } from '@/brand'

const props = defineProps({
    file: { type: Object, default: null },
    title: { type: String, default: 'Ajuste a foto' },
    round: { type: Boolean, default: false },
    maxSize: { type: Number, default: 1024 },
})

const emit = defineEmits(['done', 'cancel'])

const page = usePage()
const brandStyle = computed(() => brandStyleFor(page.props.tenant))

const viewport = ref(null)
const image = ref(null)
const url = ref(null)
const failed = ref(false)
const ready = ref(false)
const saving = ref(false)
const frame = ref(280)
const scale = ref(1)
const x = ref(0)
const y = ref(0)
const background = ref({ color: '#ffffff', transparent: false })

const pointers = new Map()
let pinchStart = null

const natural = ref({ width: 1, height: 1 })
const minScale = computed(() => frame.value / Math.max(natural.value.width, natural.value.height))
const coverScale = computed(() => frame.value / Math.min(natural.value.width, natural.value.height))
const maxScale = computed(() => coverScale.value * 4)

const zoom = computed({
    get: () => scale.value,
    set: (value) => zoomTo(Number(value)),
})

const imageStyle = computed(() => ({
    width: `${natural.value.width * scale.value}px`,
    height: `${natural.value.height * scale.value}px`,
    transform: `translate(${x.value}px, ${y.value}px)`,
}))

function clampAxis(offset, size) {
    const low = Math.min(0, frame.value - size)
    const high = Math.max(0, frame.value - size)

    return Math.min(high, Math.max(low, offset))
}

function clamp() {
    x.value = clampAxis(x.value, natural.value.width * scale.value)
    y.value = clampAxis(y.value, natural.value.height * scale.value)
}

function zoomTo(value, centerX = frame.value / 2, centerY = frame.value / 2) {
    const next = Math.min(maxScale.value, Math.max(minScale.value, value))
    const ratio = next / scale.value
    x.value = centerX - (centerX - x.value) * ratio
    y.value = centerY - (centerY - y.value) * ratio
    scale.value = next
    clamp()
}

function center(value) {
    scale.value = value
    x.value = (frame.value - natural.value.width * value) / 2
    y.value = (frame.value - natural.value.height * value) / 2
}

function edgeBackground(source) {
    try {
        const size = 64
        const canvas = document.createElement('canvas')
        canvas.width = size
        canvas.height = size
        const context = canvas.getContext('2d', { willReadFrequently: true })
        context.drawImage(source, 0, 0, size, size)
        const data = context.getImageData(0, 0, size, size).data
        let red = 0
        let green = 0
        let blue = 0
        let alpha = 0
        let opaque = 0
        let count = 0

        for (let row = 0; row < size; row++) {
            for (let col = 0; col < size; col++) {
                if (row !== 0 && col !== 0 && row !== size - 1 && col !== size - 1) {
                    continue
                }

                const index = (row * size + col) * 4
                count++
                alpha += data[index + 3]

                if (data[index + 3] > 200) {
                    red += data[index]
                    green += data[index + 1]
                    blue += data[index + 2]
                    opaque++
                }
            }
        }

        if (alpha / count < 128 || opaque === 0) {
            return { color: null, transparent: true }
        }

        const hex = (value) => Math.round(value / opaque).toString(16).padStart(2, '0')

        return { color: `#${hex(red)}${hex(green)}${hex(blue)}`, transparent: false }
    } catch {
        return { color: '#ffffff', transparent: false }
    }
}

function release() {
    if (url.value) {
        URL.revokeObjectURL(url.value)
        url.value = null
    }

    try {
        document.body.style.overflow = ''
        document.removeEventListener('keydown', onKey)
    } catch {
        //
    }
}

function onKey(event) {
    if (event.key === 'Escape') {
        cancel()
    }
}

watch(
    () => props.file,
    async (file) => {
        release()
        ready.value = false
        failed.value = false
        saving.value = false

        if (!file) {
            return
        }

        try {
            document.body.style.overflow = 'hidden'
            document.addEventListener('keydown', onKey)
        } catch {
            //
        }

        url.value = URL.createObjectURL(file)
        await nextTick()
        frame.value = viewport.value?.clientWidth || 280
    },
    { immediate: true },
)

function onLoad() {
    natural.value = { width: image.value.naturalWidth || 1, height: image.value.naturalHeight || 1 }
    frame.value = viewport.value?.clientWidth || frame.value
    background.value = edgeBackground(image.value)
    center(coverScale.value)
    ready.value = true
}

function onError() {
    failed.value = true
}

function point(event) {
    const box = viewport.value.getBoundingClientRect()

    return { x: event.clientX - box.left, y: event.clientY - box.top }
}

function onPointerDown(event) {
    if (!ready.value) {
        return
    }

    viewport.value.setPointerCapture?.(event.pointerId)
    pointers.set(event.pointerId, point(event))

    if (pointers.size === 2) {
        const [a, b] = [...pointers.values()]
        pinchStart = { distance: Math.hypot(a.x - b.x, a.y - b.y), scale: scale.value }
    }
}

function onPointerMove(event) {
    if (!pointers.has(event.pointerId)) {
        return
    }

    const previous = pointers.get(event.pointerId)
    const current = point(event)
    pointers.set(event.pointerId, current)

    if (pointers.size === 1) {
        x.value += current.x - previous.x
        y.value += current.y - previous.y
        clamp()

        return
    }

    if (pointers.size === 2 && pinchStart) {
        const [a, b] = [...pointers.values()]
        const distance = Math.hypot(a.x - b.x, a.y - b.y)
        zoomTo(pinchStart.scale * (distance / pinchStart.distance), (a.x + b.x) / 2, (a.y + b.y) / 2)
    }
}

function onPointerUp(event) {
    pointers.delete(event.pointerId)

    if (pointers.size < 2) {
        pinchStart = null
    }
}

function onWheel(event) {
    if (!ready.value) {
        return
    }

    const at = point(event)
    zoomTo(scale.value * (event.deltaY < 0 ? 1.08 : 1 / 1.08), at.x, at.y)
}

function fitWhole() {
    center(minScale.value)
}

function fillFrame() {
    center(coverScale.value)
}

function cancel() {
    release()
    emit('cancel')
}

async function confirm() {
    if (!ready.value || saving.value) {
        return
    }

    saving.value = true
    const side = frame.value / scale.value
    const size = Math.max(64, Math.round(Math.min(props.maxSize, side)))
    const factor = size / frame.value
    const canvas = document.createElement('canvas')
    canvas.width = size
    canvas.height = size
    const context = canvas.getContext('2d')
    const transparent = background.value.transparent

    if (!transparent) {
        context.fillStyle = background.value.color || '#ffffff'
        context.fillRect(0, 0, size, size)
    }

    context.imageSmoothingQuality = 'high'
    context.drawImage(image.value, x.value * factor, y.value * factor, natural.value.width * scale.value * factor, natural.value.height * scale.value * factor)

    const type = transparent ? 'image/png' : 'image/jpeg'
    const blob = await new Promise((resolve) => canvas.toBlob(resolve, type, 0.9))

    if (!blob) {
        saving.value = false
        failed.value = true

        return
    }

    const file = new File([blob], transparent ? 'imagem.png' : 'imagem.jpg', { type })
    release()
    emit('done', file)
}

function sendOriginal() {
    const file = props.file
    release()
    emit('done', file)
}

onBeforeUnmount(release)
</script>

<template>
    <Teleport to="body">
        <div
            v-if="file"
            class="fixed inset-0 z-[70] flex items-end sm:items-center justify-center bg-black/60 p-0 sm:p-4"
            :style="brandStyle"
            role="dialog"
            aria-modal="true"
            data-image-cropper
        >
            <div class="w-full sm:max-w-sm bg-white rounded-t-3xl sm:rounded-3xl p-5 shadow-xl">
                <h2 class="text-base font-bold text-zinc-900">{{ title }}</h2>
                <p class="text-xs text-zinc-500 mt-1 mb-4">Arraste para posicionar e use o controle (ou dois dedos) para aproximar ou afastar.</p>

                <div
                    ref="viewport"
                    class="relative w-full aspect-square overflow-hidden rounded-2xl select-none touch-none cursor-grab active:cursor-grabbing"
                    :style="{ backgroundColor: background.transparent ? 'transparent' : background.color, backgroundImage: background.transparent ? 'repeating-conic-gradient(#e4e4e7 0 25%, #fafafa 0 50%)' : 'none', backgroundSize: '20px 20px' }"
                    @pointerdown="onPointerDown"
                    @pointermove="onPointerMove"
                    @pointerup="onPointerUp"
                    @pointercancel="onPointerUp"
                    @wheel.prevent="onWheel"
                    data-cropper-frame
                >
                    <img
                        v-if="url && !failed"
                        ref="image"
                        :src="url"
                        alt=""
                        draggable="false"
                        class="absolute left-0 top-0 max-w-none pointer-events-none"
                        :class="ready ? '' : 'opacity-0'"
                        :style="imageStyle"
                        @load="onLoad"
                        @error="onError"
                    />
                    <div
                        v-if="ready"
                        class="absolute inset-0 pointer-events-none ring-2 ring-white/80"
                        :class="round ? 'rounded-full shadow-[0_0_0_999px_rgba(0,0,0,0.35)]' : 'rounded-2xl'"
                    />
                    <p v-if="failed" class="absolute inset-0 flex items-center justify-center p-6 text-center text-sm text-zinc-500">
                        Não foi possível abrir essa imagem aqui para cortar.
                    </p>
                </div>

                <template v-if="ready">
                    <input
                        v-model="zoom"
                        type="range"
                        :min="minScale"
                        :max="maxScale"
                        step="any"
                        class="w-full mt-4 accent-[var(--brand)]"
                        aria-label="Aproximar ou afastar"
                        data-cropper-zoom
                    />
                    <div class="flex flex-wrap gap-2 mt-3">
                        <button type="button" @click="fitWhole" class="px-3 py-1.5 rounded-xl bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:bg-zinc-50">
                            Mostrar inteira
                        </button>
                        <button type="button" @click="fillFrame" class="px-3 py-1.5 rounded-xl bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:bg-zinc-50">
                            Preencher
                        </button>
                    </div>
                </template>

                <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2 mt-5">
                    <button type="button" @click="cancel" class="px-5 py-2.5 rounded-full bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50">
                        Cancelar
                    </button>
                    <button v-if="failed" type="button" @click="sendOriginal" class="px-5 py-2.5 rounded-full brand-solid text-sm font-semibold">
                        Enviar sem cortar
                    </button>
                    <button v-else type="button" :disabled="!ready || saving" @click="confirm" class="px-5 py-2.5 rounded-full brand-solid text-sm font-semibold disabled:opacity-60" data-cropper-confirm>
                        {{ saving ? 'Preparando...' : 'Usar esta foto' }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
