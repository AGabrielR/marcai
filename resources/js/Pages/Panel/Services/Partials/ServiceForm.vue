<script setup>
import ImageCropper from '@/Components/ImageCropper.vue'
import { computed, ref } from 'vue'
import { usePage } from '@inertiajs/vue3'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import TextInput from '@/Components/TextInput.vue'
import NumberInput from '@/Components/NumberInput.vue'
import MoneyInput from '@/Components/MoneyInput.vue'
import ColorPicker from '@/Components/ColorPicker.vue'
import StatusToggle from '@/Components/StatusToggle.vue'
import { readableOn } from '@/contrast'

const props = defineProps({
    form: { type: Object, required: true },
    slotInterval: { type: Number, default: 30 },
    currentImage: { type: String, default: null },
    quoteForms: { type: Array, default: () => [] },
    places: { type: Array, default: () => [] },
})

const page = usePage()
const labels = computed(() => page.props.tenant?.labels || {})
const isProduct = computed(() => page.props.tenant?.sells_products)

const localPreview = ref(null)

const imagePreview = computed(() => {
    if (props.form.remove_image) {
        return null
    }

    return localPreview.value || props.currentImage
})

const pendingImage = ref(null)

function pickImage(event) {
    pendingImage.value = event.target.files?.[0] || null
    event.target.value = ''
}

function useImage(file) {
    pendingImage.value = null
    props.form.image = file
    props.form.remove_image = false

    try {
        localPreview.value = URL.createObjectURL(file)
    } catch {
        localPreview.value = null
    }
}

function clearImage() {
    props.form.image = null
    props.form.remove_image = true
    localPreview.value = null
}

const duration = computed(() => (props.form.slots || 1) * props.slotInterval)

const isClass = computed(() => Number(props.form.capacity) > 1)
const canBeClass = computed(() => !isProduct.value && !props.form.quote_form && Number(props.form.place || 1) === 1)

function setClass(value) {
    props.form.capacity = value ? (Number(props.form.capacity) > 1 ? props.form.capacity : 10) : null
}

const durationLabel = computed(() => {
    const total = duration.value
    const hours = Math.floor(total / 60)
    const minutes = total % 60

    if (hours && minutes) {
        return `${hours}h${String(minutes).padStart(2, '0')}`
    }

    if (hours) {
        return `${hours}h`
    }

    return `${minutes} min`
})
</script>

<template>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2 space-y-6">
            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-5">Dados do serviço</h2>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <InputLabel value="Nome do serviço" required />
                        <TextInput v-model="form.name" />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="sm:col-span-2">
                        <InputLabel value="Descrição" />
                        <textarea
                            v-model="form.description"
                            rows="3"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        />
                        <InputError :message="form.errors.description" />
                    </div>

                    <div>
                        <InputLabel value="Preço (R$)" />
                        <MoneyInput v-model="form.price" />
                        <InputError :message="form.errors.price" />
                    </div>

                    <div>
                        <InputLabel value="Ordem de exibição" />
                        <NumberInput v-model="form.sort_order" placeholder="0" />
                        <p class="text-xs text-zinc-500 mt-1.5" data-order-hint>No catálogo, o menor número aparece primeiro (0 vem antes de 1). Com o mesmo número, vale a ordem alfabética.</p>
                        <InputError :message="form.errors.sort_order" />
                    </div>
                </div>
            </section>

            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Horários consumidos</h2>
                <p class="text-xs text-zinc-500 mb-5">
                    Cada horário da sua agenda tem {{ slotInterval }} minutos. Um serviço que ocupa mais de um horário reserva blocos seguidos.
                </p>

                <div class="flex flex-wrap gap-2 mb-4">
                    <button
                        v-for="option in [1, 2, 3, 4, 5, 6]"
                        :key="option"
                        type="button"
                        @click="form.slots = option"
                        class="px-4 py-2 rounded-xl text-sm font-semibold border transition-all"
                        :class="form.slots === option
                            ? 'brand-solid'
                            : 'bg-white text-zinc-500 border-zinc-300 hover:border-zinc-400'"
                    >
                        {{ option }} {{ option === 1 ? 'horário' : 'horários' }}
                    </button>
                </div>

                <div class="surface-sunken border-0 px-4 py-3">
                    <p class="text-sm text-zinc-600">
                        Duração total: <span class="font-bold text-zinc-800">{{ durationLabel }}</span>
                    </p>
                </div>
                <InputError :message="form.errors.slots" />
            </section>

            <section v-if="canBeClass" class="surface p-5 sm:p-6" data-service-class>
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Quantas pessoas por horário?</h2>
                <p class="text-xs text-zinc-500 mb-4">
                    Para aula em grupo, como crossfit, funcional ou beach tennis: várias pessoas marcam o mesmo horário até acabarem as vagas.
                    Enquanto a turma acontece, quem dá a aula fica ocupado para os outros serviços.
                </p>
                <div class="flex flex-col gap-2">
                    <label class="flex items-start gap-3 rounded-xl px-4 py-3 cursor-pointer" :class="!isClass ? 'brand-soft' : 'bg-zinc-50'">
                        <input type="radio" :checked="!isClass" @change="setClass(false)" class="mt-1" />
                        <span class="text-sm text-zinc-700">Uma pessoa por vez</span>
                    </label>
                    <label class="flex items-start gap-3 rounded-xl px-4 py-3 cursor-pointer" :class="isClass ? 'brand-soft' : 'bg-zinc-50'">
                        <input type="radio" :checked="isClass" @change="setClass(true)" class="mt-1" />
                        <span class="text-sm text-zinc-700">Turma: várias pessoas no mesmo horário</span>
                    </label>
                </div>
                <div v-if="isClass" class="mt-4 max-w-xs">
                    <InputLabel value="Vagas por turma" required />
                    <NumberInput v-model="form.capacity" suffix="pessoas" :max-digits="3" placeholder="Ex.: 12" />
                    <p class="text-xs text-zinc-500 mt-1.5">Na página, cada horário mostra quantas vagas ainda restam.</p>
                </div>
                <InputError :message="form.errors.capacity" />
            </section>

            <section v-if="quoteForms.length" class="surface p-5 sm:p-6" data-quote-form>
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Pede orçamento antes?</h2>
                <p v-if="isProduct" class="text-xs text-zinc-500 mb-4">
                    Para encomenda que muda de tamanho e de valor, como um bolo personalizado: em vez de ir para o carrinho, o cliente conta
                    como quer, a data e manda fotos de referência. Você responde com o valor (e o sinal, se quiser), e ele escolhe o dia de
                    retirar ou receber.
                </p>
                <p v-else class="text-xs text-zinc-500 mb-4">
                    Para trabalho que muda de tamanho e de valor, como uma tatuagem: em vez de escolher o horário, o cliente conta o que quer
                    e manda fotos. Você responde com o valor e a duração, e ele escolhe um horário em que cabe.
                </p>
                <div class="flex flex-col gap-2">
                    <label class="flex items-start gap-3 rounded-xl px-4 py-3 cursor-pointer" :class="form.quote_form === null ? 'brand-soft' : 'bg-zinc-50'">
                        <input v-model="form.quote_form" type="radio" :value="null" class="mt-1" />
                        <span class="text-sm text-zinc-700">{{ isProduct ? 'Não, vai direto para o carrinho' : 'Não, o cliente agenda direto' }}</span>
                    </label>
                    <label v-for="option in quoteForms" :key="option.value" class="flex items-start gap-3 rounded-xl px-4 py-3 cursor-pointer" :class="form.quote_form === option.value ? 'brand-soft' : 'bg-zinc-50'">
                        <input v-model="form.quote_form" type="radio" :value="option.value" class="mt-1" />
                        <span class="text-sm text-zinc-700">{{ option.label }}</span>
                    </label>
                </div>
                <InputError :message="form.errors.quote_form" />
            </section>

            <section v-if="!isProduct && places.length && !form.quote_form" class="surface p-5 sm:p-6" data-service-place>
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Onde é feito?</h2>
                <p class="text-xs text-zinc-500 mb-4">
                    A domicílio, a página pede a região e o endereço, e só oferece horários em que dá tempo de chegar.
                </p>
                <div class="flex flex-col gap-2">
                    <label v-for="option in places" :key="option.value" class="flex items-start gap-3 rounded-xl px-4 py-3 cursor-pointer" :class="Number(form.place || 1) === option.value ? 'brand-soft' : 'bg-zinc-50'">
                        <input v-model="form.place" type="radio" :value="option.value" class="mt-1" />
                        <span class="min-w-0">
                            <span class="block text-sm font-semibold text-zinc-800">{{ option.label }}</span>
                            <span class="block text-xs text-zinc-500 mt-0.5">{{ option.hint }}</span>
                        </span>
                    </label>
                </div>
                <InputError :message="form.errors.place" />
            </section>
        </div>

        <div class="space-y-6">
            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-5">Situação</h2>
                <StatusToggle v-model="form.active" />
            </section>

            <section class="surface p-5 sm:p-6 space-y-4">
                <div>
                    <h2 class="text-sm font-bold text-zinc-800">Foto</h2>
                    <p class="text-xs text-zinc-500 mt-0.5">
                        {{ isProduct ? 'Aparece no catálogo, na hora do pedido.' : 'Opcional, aparece na escolha do serviço.' }}
                    </p>
                </div>

                <div
                    v-if="imagePreview"
                    class="relative rounded-2xl overflow-hidden surface-sunken border-0 aspect-[4/3]"
                >
                    <img :src="imagePreview" alt="" class="w-full h-full object-cover" />
                    <button
                        type="button"
                        @click="clearImage"
                        title="Remover foto"
                        class="absolute top-2 right-2 p-1.5 rounded-lg bg-black/60 text-white hover:bg-black/80 transition-colors"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" d="M6 6l12 12M18 6 6 18" />
                        </svg>
                    </button>
                </div>

                <label
                    class="flex flex-col items-center justify-center gap-2 py-7 rounded-2xl border border-dashed border-zinc-300 cursor-pointer hover:border-zinc-400 transition-colors"
                >
                    <svg class="w-6 h-6 text-zinc-400" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5 8 12l3.5 3.5L15 12l6 6M5 21h14a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2Zm10.5-12a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" />
                    </svg>
                    <span class="text-xs font-semibold text-zinc-600">
                        {{ imagePreview ? 'Trocar foto' : 'Escolher uma foto' }}
                    </span>
                    <span class="text-[11px] text-zinc-400">JPG, PNG ou WEBP, até 4 MB</span>
                    <input type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="pickImage" />
                </label>

                <InputError :message="form.errors.image" />
                <ImageCropper :file="pendingImage" title="Ajuste a foto" @done="useImage" @cancel="pendingImage = null" />
            </section>

            <section class="surface p-5 sm:p-6 space-y-5">
                <h2 class="text-sm font-bold text-zinc-800">Cor do serviço</h2>

                <div>
                    <ColorPicker v-model="form.color" />
                    <InputError :message="form.errors.color" />
                </div>

                <div class="surface-sunken border-0 p-4">
                    <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-2">Pré-visualização</p>
                    <div class="flex items-center gap-3">
                        <img
                            v-if="imagePreview"
                            :src="imagePreview"
                            alt=""
                            class="w-10 h-10 rounded-xl object-cover shrink-0"
                        />
                        <div
                            v-else
                            class="w-10 h-10 rounded-xl flex items-center justify-center font-bold shrink-0"
                            :style="{ backgroundColor: form.color || '#a1a1aa', color: readableOn(form.color || '#a1a1aa') }"
                        >
                            <span v-if="form.name">{{ form.name.charAt(0).toUpperCase() }}</span>
                            <span v-else>?</span>
                        </div>
                        <div class="min-w-0">
                            <p class="font-semibold text-zinc-800 text-sm break-words">{{ form.name || 'Nome do serviço' }}</p>
                            <p class="text-xs text-zinc-500 break-words">{{ durationLabel }} · {{ form.description || 'Sem descrição' }}</p>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
