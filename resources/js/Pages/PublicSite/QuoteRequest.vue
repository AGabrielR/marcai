<script setup>
import { computed, onBeforeUnmount, ref } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import PublicLayout from '@/Layouts/PublicLayout.vue'
import PhoneInput from '@/Components/PhoneInput.vue'
import { loadContact } from '@/remembered'

const props = defineProps({
    services: { type: Array, required: true },
    selectedService: { type: Number, required: true },
    selectedProfessional: { type: Number, default: null },
    weekdays: { type: Array, default: () => [] },
    maxImages: { type: Number, default: 4 },
    isOrder: { type: Boolean, default: false },
    minDate: { type: String, default: '' },
})

const remembered = loadContact()

const form = useForm({
    service_id: props.selectedService,
    professional_id: props.selectedProfessional,
    description: '',
    details: {},
    preferred_days: [],
    customer_name: remembered?.name || '',
    customer_phone: remembered?.phone || '',
    images: [],
    website: '',
})

const previews = ref([])
const service = computed(() => props.services.find((item) => item.id === form.service_id) || props.services[0])
const professionals = computed(() => service.value?.professionals || [])

function chooseService(item) {
    form.service_id = item.id
    form.details = {}

    if (!item.professionals.some((person) => person.id === form.professional_id)) {
        form.professional_id = null
    }
}

function setDetail(key, value) {
    form.details = { ...form.details, [key]: value || undefined }
}

function choose(key, value) {
    form.details = { ...form.details, [key]: form.details[key] === value ? undefined : value }
}

function toggleDay(value) {
    form.preferred_days = form.preferred_days.includes(value)
        ? form.preferred_days.filter((day) => day !== value)
        : [...form.preferred_days, value]
}

function pickImages(event) {
    const files = Array.from(event.target.files || []).slice(0, props.maxImages - form.images.length)

    for (const file of files) {
        form.images.push(file)

        try {
            previews.value.push(URL.createObjectURL(file))
        } catch {
            previews.value.push(null)
        }
    }

    event.target.value = ''
}

function removeImage(index) {
    const [url] = previews.value.splice(index, 1)
    form.images.splice(index, 1)

    try {
        if (url) {
            URL.revokeObjectURL(url)
        }
    } catch {
        return
    }
}

onBeforeUnmount(() => {
    for (const url of previews.value) {
        try {
            if (url) {
                URL.revokeObjectURL(url)
            }
        } catch {
            continue
        }
    }
})

const imageErrors = computed(() => Object.entries(form.errors)
    .filter(([key]) => key.startsWith('images'))
    .map(([, message]) => message))

function submit() {
    form
        .transform((data) => ({
            ...data,
            details: Object.fromEntries(Object.entries(data.details).filter(([, value]) => value)),
        }))
        .post('/orcamento', { forceFormData: true, preserveScroll: true })
}

function goBack() {
    router.visit('/')
}

const chip = 'min-h-[44px] px-4 rounded-full text-sm font-semibold transition-colors'
const field = 'w-full rounded-2xl bg-zinc-50 px-4 py-3.5 text-[15px] text-zinc-900 placeholder-zinc-400 focus:outline-none brand-ring'
</script>

<template>
    <Head title="Pedir orçamento" />

    <PublicLayout show-back @back="goBack">
        <template #progress>
            <div class="mt-4">
                <h1 class="text-xl font-bold text-zinc-900">Pedir orçamento</h1>
                <p class="text-sm text-zinc-500 mt-0.5">
                    {{ isOrder ? 'Conte como você quer. Você recebe o valor por aqui e escolhe o dia de retirar ou receber.' : 'Conte o que você quer. Você recebe o valor e o tempo, e escolhe o horário por aqui.' }}
                </p>
            </div>
        </template>

        <form id="quote-form" @submit.prevent="submit" class="pt-5 pb-6 space-y-7" data-quote-request>
            <section v-if="services.length > 1" class="space-y-2.5">
                <p class="text-sm font-bold text-zinc-900">O que você quer orçar?</p>
                <button
                    v-for="item in services"
                    :key="item.id"
                    type="button"
                    @click="chooseService(item)"
                    class="w-full rounded-3xl px-5 py-4 text-left transition-colors"
                    :class="form.service_id === item.id ? '' : 'bg-zinc-50'"
                    :style="form.service_id === item.id ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                >
                    <span class="block font-semibold text-[15px] break-words">{{ item.name }}</span>
                    <span v-if="item.description" class="block text-xs opacity-70 break-words">{{ item.description }}</span>
                </button>
            </section>

            <section v-if="professionals.length > 1" class="space-y-2.5">
                <p class="text-sm font-bold text-zinc-900">Com quem?</p>
                <div class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        @click="form.professional_id = null"
                        :class="[chip, form.professional_id === null ? '' : 'bg-zinc-100 text-zinc-700']"
                        :style="form.professional_id === null ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                    >
                        Tanto faz
                    </button>
                    <button
                        v-for="person in professionals"
                        :key="person.id"
                        type="button"
                        @click="form.professional_id = person.id"
                        :class="[chip, form.professional_id === person.id ? '' : 'bg-zinc-100 text-zinc-700']"
                        :style="form.professional_id === person.id ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                    >
                        {{ person.name }}
                    </button>
                </div>
            </section>

            <section class="space-y-2">
                <label for="quote-description" class="block text-sm font-bold text-zinc-900">Sua ideia</label>
                <textarea
                    id="quote-description"
                    v-model="form.description"
                    rows="4"
                    maxlength="2000"
                    :placeholder="service.placeholder || 'Conte o que você quer, com o máximo de detalhes'"
                    :class="field"
                />
                <p v-if="form.errors.description" role="alert" class="text-sm text-red-600">{{ form.errors.description }}</p>
            </section>

            <section v-for="question in service.questions" :key="question.key" class="space-y-2.5">
                <label v-if="question.type === 'date'" :for="`quote-${question.key}`" class="block text-sm font-bold text-zinc-900">{{ question.label }}</label>
                <input
                    v-if="question.type === 'date'"
                    :id="`quote-${question.key}`"
                    type="date"
                    :min="minDate"
                    :value="form.details[question.key] || ''"
                    @input="setDetail(question.key, $event.target.value)"
                    :class="field"
                    :data-detail="question.key"
                />
                <p v-else class="text-sm font-bold text-zinc-900">{{ question.label }}</p>
                <div v-if="question.type !== 'date'" class="flex flex-wrap gap-2">
                    <button
                        v-for="option in question.options"
                        :key="option"
                        type="button"
                        @click="choose(question.key, option)"
                        :class="[chip, form.details[question.key] === option ? '' : 'bg-zinc-100 text-zinc-700']"
                        :style="form.details[question.key] === option ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                        :data-detail="question.key"
                    >
                        {{ option }}
                    </button>
                </div>
            </section>

            <section class="space-y-2.5">
                <p class="text-sm font-bold text-zinc-900">Fotos de referência <span class="font-medium text-zinc-500">(até {{ maxImages }}, opcional)</span></p>
                <div class="grid grid-cols-4 gap-2">
                    <div v-for="(url, index) in previews" :key="index" class="relative aspect-square rounded-2xl overflow-hidden bg-zinc-100">
                        <img v-if="url" :src="url" alt="" class="w-full h-full object-cover" />
                        <button
                            type="button"
                            @click="removeImage(index)"
                            class="absolute top-1 right-1 w-7 h-7 rounded-full bg-black/60 text-white flex items-center justify-center"
                            :aria-label="`Tirar a foto ${index + 1}`"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18" /></svg>
                        </button>
                    </div>
                    <label
                        v-if="form.images.length < maxImages"
                        class="aspect-square rounded-2xl border-2 border-dashed border-zinc-300 flex items-center justify-center text-zinc-500 cursor-pointer active:bg-zinc-50"
                        aria-label="Adicionar foto"
                    >
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                        <input type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" @change="pickImages" data-quote-images />
                    </label>
                </div>
                <p class="text-xs text-zinc-500">Só {{ $page.props.tenant?.name }} vê as fotos.</p>
                <p v-for="message in imageErrors" :key="message" class="text-sm text-red-600">{{ message }}</p>
            </section>

            <section v-if="!isOrder" class="space-y-2.5">
                <p class="text-sm font-bold text-zinc-900">Dias que você prefere <span class="font-medium text-zinc-500">(opcional)</span></p>
                <div class="grid grid-cols-7 gap-1.5">
                    <button
                        v-for="day in weekdays"
                        :key="day.value"
                        type="button"
                        @click="toggleDay(day.value)"
                        class="min-h-[44px] rounded-xl text-xs font-semibold"
                        :class="form.preferred_days.includes(day.value) ? '' : 'bg-zinc-100 text-zinc-700'"
                        :style="form.preferred_days.includes(day.value) ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                    >
                        {{ day.label }}
                    </button>
                </div>
            </section>

            <section class="space-y-3">
                <div class="space-y-2">
                    <label for="quote-name" class="block text-sm font-bold text-zinc-900">Seu nome</label>
                    <input id="quote-name" v-model="form.customer_name" type="text" maxlength="120" autocomplete="name" placeholder="Como podemos te chamar" :class="field" />
                    <p v-if="form.errors.customer_name" role="alert" class="text-sm text-red-600">{{ form.errors.customer_name }}</p>
                </div>
                <div class="space-y-2">
                    <label for="quote-phone" class="block text-sm font-bold text-zinc-900">Seu WhatsApp</label>
                    <PhoneInput id="quote-phone" v-model="form.customer_phone" variant="public" />
                    <p v-if="form.errors.customer_phone" role="alert" class="text-sm text-red-600">{{ form.errors.customer_phone }}</p>
                </div>
            </section>

            <p v-if="form.errors.service_id" role="alert" class="text-sm text-red-600">{{ form.errors.service_id }}</p>
            <p v-if="form.errors.professional_id" role="alert" class="text-sm text-red-600">{{ form.errors.professional_id }}</p>

            <div class="absolute -left-[9999px] h-px w-px overflow-hidden" aria-hidden="true">
                <label>Site<input v-model="form.website" type="text" name="website" tabindex="-1" autocomplete="off" /></label>
            </div>
        </form>

        <template #footer>
            <div class="sticky bottom-0 glass px-5 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))]">
                <button
                    type="submit"
                    form="quote-form"
                    :disabled="form.processing"
                    class="w-full py-4 rounded-2xl text-[15px] font-bold transition-opacity active:opacity-80 disabled:opacity-40"
                    :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
                    data-quote-submit
                >
                    {{ form.processing ? 'Enviando…' : 'Enviar pedido' }}
                </button>
                <p class="text-center text-xs text-zinc-600 mt-2">
                    Seus dados vão só para {{ $page.props.tenant?.name }}. <a href="/privacidade" class="underline">Como tratamos seus dados</a>
                </p>
            </div>
        </template>
    </PublicLayout>
</template>
