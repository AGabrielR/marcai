<script setup>
import PhoneInput from '@/Components/PhoneInput.vue'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import ReturningShortcuts from '@/Components/ReturningShortcuts.vue'
import { clearContact, loadContact, saveContact } from '@/remembered'
import PublicLayout from '@/Layouts/PublicLayout.vue'
import { formatMoney as money } from '@/format'
import { promotionFor, promotionPrice, quotePromotion } from '@/promotions'
import { readableOn } from '@/contrast'
import ImageLightbox from '@/Components/ImageLightbox.vue'
import ClubOffer from '@/Components/ClubOffer.vue'

const props = defineProps({
    products: { type: Array, default: () => [] },
    locations: { type: Array, default: () => [] },
    locationsEnabled: { type: Boolean, default: false },
    fulfillments: { type: Array, default: () => [] },
    deliveryFee: { type: Number, default: null },
    calendar: { type: Array, default: () => [] },
    bookingNotice: { type: String, default: null },
    slots: { type: Array, default: () => [] },
    selectedDate: { type: String, default: '' },
    schedule: { type: Object, default: () => ({}) },
    returning: { type: Object, default: null },
    claimPending: { type: Boolean, default: false },
    promotions: { type: Array, default: () => [] },
    hasCoupons: { type: Boolean, default: false },
    clubs: { type: Array, default: () => [] },
})

const clubOffer = ref(null)
const clubOffered = new Set()
const businessName = computed(() => usePage().props.tenant?.name || '')

function offerClub(productId) {
    if (clubOffered.has(productId)) {
        return
    }

    const plans = props.clubs.filter((plan) => plan.service_ids.includes(productId))

    if (plans.length) {
        clubOffered.add(productId)
        clubOffer.value = plans
    }
}

const quote = ref(null)
const couponInput = ref('')
const couponOpen = ref(false)

const weekdayInitials = ['D', 'S', 'T', 'Q', 'Q', 'S', 'S']
const weekdayNames = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado']
const monthNames = [
    'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
    'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro',
]

const stepLabels = {
    cart: 'Seu pedido',
    fulfillment: 'Como receber',
    date: 'Data',
    time: 'Janela',
    details: 'Seus dados',
}

const zoom = ref(null)

const step = ref(1)
const cart = ref({})
const locationId = ref(props.locationsEnabled && props.locations.length === 1 ? props.locations[0].id : null)
const date = ref('')
const calendar = ref(props.calendar)
const releaseNotice = ref(props.bookingNotice)
const slots = ref(props.slots)
const loading = ref(false)

const hasDelivery = computed(() => props.fulfillments.some((item) => item.value === 2))

const form = useForm({
    items: [],
    fulfillment: props.fulfillments[0]?.value ?? 1,
    delivery_address: '',
    location_id: locationId.value,
    scheduled_date: '',
    start_time: '',
    customer_name: '',
    customer_phone: '',
    customer_email: '',
    notes: '',
    coupon: '',
    website: '',
})

const flow = computed(() => {
    const steps = ['cart']

    if (hasDelivery.value) {
        steps.push('fulfillment')
    }

    return [...steps, 'date', 'time', 'details']
})

const stepKey = computed(() => flow.value[step.value - 1])
const stepLabel = computed(() => stepLabels[stepKey.value])

watch(step, async () => {
    await nextTick()
    document.querySelector('[data-step-title]')?.focus()
})

const lines = computed(() =>
    props.products
        .filter((product) => (cart.value[product.id] || 0) > 0)
        .map((product) => ({
            ...product,
            quantity: cart.value[product.id],
            total: Number(product.price || 0) * cart.value[product.id],
        }))
)

const itemCount = computed(() => lines.value.reduce((sum, line) => sum + line.quantity, 0))
const subtotal = computed(() => lines.value.reduce((sum, line) => sum + line.total, 0))
const isDelivery = computed(() => form.fulfillment === 2)
const shipping = computed(() => (isDelivery.value ? Number(props.deliveryFee || 0) : 0))
const discount = computed(() => Number(quote.value?.discount || 0))
const total = computed(() => subtotal.value + shipping.value - discount.value)

async function refreshQuote() {
    if (!lines.value.length || !form.scheduled_date) {
        quote.value = null
        return
    }

    quote.value = await quotePromotion({
        items: lines.value.map((line) => ({ service_id: line.id, quantity: line.quantity })),
        scheduled_date: form.scheduled_date,
        coupon: form.coupon || null,
    })
}

function applyCoupon() {
    form.coupon = couponInput.value.trim()
    form.clearErrors('coupon')
    refreshQuote()
}

watch(() => [JSON.stringify(cart.value), form.scheduled_date], refreshQuote)

const availableSlots = computed(() => slots.value.filter((slot) => slot.available))

const months = computed(() => {
    const groups = []

    for (const day of calendar.value) {
        const key = day.date.slice(0, 7)
        let group = groups.find((item) => item.key === key)

        if (!group) {
            group = { key, label: monthLabel(key), lead: day.weekday, days: [] }
            groups.push(group)
        }

        group.days.push(day)
    }

    return groups
})

const canContinue = computed(() => {
    if (stepKey.value === 'cart') {
        return itemCount.value > 0
    }

    if (stepKey.value === 'fulfillment') {
        return !isDelivery.value || form.delivery_address.trim().length > 3
    }

    if (stepKey.value === 'date') {
        return date.value !== ''
    }

    if (stepKey.value === 'time') {
        return form.start_time !== ''
    }

    return false
})

function monthLabel(key) {
    const [year, month] = key.split('-')

    return `${monthNames[Number(month) - 1]} de ${year}`
}


function longDate(value) {
    if (!value) {
        return ''
    }

    const day = calendar.value.find((item) => item.date === value)
    const [, month, dayNumber] = value.split('-')
    const label = `${weekdayNames[day ? day.weekday : 0]}, ${dayNumber} de ${monthNames[Number(month) - 1].toLowerCase()}`

    return label.charAt(0).toUpperCase() + label.slice(1)
}

function add(product) {
    cart.value = { ...cart.value, [product.id]: (cart.value[product.id] || 0) + 1 }
    offerClub(product.id)
}

function remove(product) {
    const next = Math.max(0, (cart.value[product.id] || 0) - 1)
    cart.value = { ...cart.value, [product.id]: next }
}

function availabilityUrl(dateValue) {
    const reference = lines.value[0]?.id || props.products.find((product) => !product.requires_quote)?.id || props.products[0]?.id
    const params = new URLSearchParams({ service: reference, date: dateValue })

    if (locationId.value) {
        params.set('location', locationId.value)
    }

    return `/disponibilidade?${params.toString()}`
}

async function refresh() {
    if (!date.value) {
        return
    }

    loading.value = true

    try {
        const response = await fetch(availabilityUrl(date.value), { headers: { Accept: 'application/json' } })
        const data = await response.json()

        slots.value = data.slots || []
        calendar.value = data.calendar || calendar.value
        releaseNotice.value = data.notice ?? releaseNotice.value
    } finally {
        loading.value = false
    }
}

async function chooseDate(day) {
    if (day.available_count === 0) {
        return
    }

    date.value = day.date
    form.scheduled_date = day.date
    form.start_time = ''

    await refresh()
}

function chooseSlot(slot) {
    if (!slot.available) {
        return
    }

    form.start_time = slot.time
}

function goBack() {
    if (step.value > 1) {
        step.value -= 1
    }
}

function goNext() {
    if (canContinue.value) {
        step.value += 1
    }
}

watch(date, (value) => {
    if (value && stepKey.value === 'date') {
        step.value += 1
    }
})

function applyShortcut(shortcut) {
    cart.value = Object.fromEntries(
        shortcut.items
            .filter((item) => props.products.some((product) => product.id === item.id))
            .map((item) => [item.id, item.quantity])
    )

    if (shortcut.location) {
        locationId.value = shortcut.location.id
    }

    date.value = ''
    form.scheduled_date = ''
    form.start_time = ''
    slots.value = []

    step.value = flow.value.indexOf(hasDelivery.value ? 'fulfillment' : 'date') + 1
}

function prefillContact() {
    if (!props.returning) {
        clearContact()

        return
    }

    const contact = loadContact()

    if (contact) {
        form.customer_name = contact.name
        form.customer_phone = contact.phone
        form.customer_email = contact.email
    }
}

onMounted(() => {
    prefillContact()

    if (props.claimPending) {
        router.post('/atalho/confirmar', {}, { preserveScroll: true, onSuccess: prefillContact })
    }
})

function submit() {
    form.items = lines.value.map((line) => ({ service_id: line.id, quantity: line.quantity }))
    form.location_id = isDelivery.value ? null : locationId.value
    form.post('/pedido', {
        preserveScroll: true,
        onSuccess: () => saveContact({
            name: form.customer_name,
            phone: form.customer_phone,
            email: form.customer_email,
        }),
    })
}
</script>

<template>
    <Head :title="businessName ? `Fazer pedido em ${businessName}` : 'Fazer pedido'" />

    <PublicLayout :show-back="step > 1" @back="goBack">
        <template #progress>
            <div class="mt-4">
                <div class="flex items-center justify-between mb-2">
                    <h1 class="text-lg font-bold text-zinc-900 focus:outline-none" tabindex="-1" data-step-title>{{ stepLabel }}</h1>
                    <p class="text-xs font-semibold text-zinc-600">{{ step }} de {{ flow.length }}</p>
                </div>
                <div class="h-1 rounded-full bg-zinc-100 overflow-hidden">
                    <div
                        class="h-full rounded-full transition-all duration-300"
                        :style="{ width: `${(step / flow.length) * 100}%`, backgroundColor: 'var(--brand)' }"
                    />
                </div>
            </div>
        </template>

        <div v-if="!products.length" class="pt-20 text-center">
            <p class="text-base font-semibold text-zinc-700">Nenhum produto disponível</p>
            <p class="text-sm text-zinc-500 mt-1">Este negócio ainda não publicou produtos.</p>
        </div>

        <template v-else>
            <ReturningShortcuts v-if="step === 1 && returning" :returning="returning" @apply="applyShortcut" />

            <section v-if="stepKey === 'cart'" class="pt-5 space-y-2.5">
                <div
                    v-for="product in products"
                    :key="product.id"
                    class="rounded-3xl bg-zinc-50 px-4 py-4"
                    data-product-card
                >
                    <div class="flex items-start gap-4">
                        <button
                            v-if="product.image_url"
                            type="button"
                            :title="`Ampliar a foto de ${product.name}`"
                            :aria-label="`Ampliar a foto de ${product.name}`"
                            @click="zoom = {
                                url: product.image_url,
                                name: product.name,
                                caption: product.description,
                            }"
                            class="relative w-14 h-14 rounded-2xl overflow-hidden shrink-0 active:scale-95 transition-transform"
                        >
                            <img
                                :src="product.image_url"
                                alt=""
                                loading="lazy"
                                class="w-full h-full object-cover"
                            />
                            <span class="absolute bottom-0 inset-x-0 flex justify-center pb-0.5 pt-2 bg-gradient-to-t from-black/55 to-transparent">
                                <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                    <circle cx="11" cy="11" r="7" />
                                    <path stroke-linecap="round" d="M20 20l-3.5-3.5M11 8.5v5M8.5 11h5" />
                                </svg>
                            </span>
                        </button>
                        <span
                            v-else
                            class="w-11 h-11 rounded-2xl flex items-center justify-center font-bold shrink-0"
                            :style="{ backgroundColor: product.color, color: readableOn(product.color) }"
                        >
                            {{ product.name.charAt(0).toUpperCase() }}
                        </span>

                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-zinc-900 text-[15px] break-words">{{ product.name }}</p>
                            <p v-if="product.description" class="text-xs text-zinc-600 break-words mt-0.5">{{ product.description }}</p>
                        </div>
                    </div>

                    <div v-if="product.requires_quote" class="mt-3 flex flex-wrap items-center justify-between gap-x-3 gap-y-2" data-quote-product>
                        <p class="text-sm text-zinc-500 min-w-0">Valor por orçamento · conte como quer e mande fotos</p>
                        <Link
                            :href="`/orcamento?servico=${product.id}`"
                            class="shrink-0 px-4 py-2 rounded-full text-sm font-bold active:scale-95 transition-transform"
                            :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
                        >
                            Pedir orçamento
                        </Link>
                    </div>

                    <div v-else class="mt-3 flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
                        <div class="min-w-0">
                            <p v-if="promotionPrice(promotionFor(promotions, product.id), product.price) !== null" class="text-sm font-semibold text-zinc-700" data-promotion-catalog-price>
                                <s class="font-normal text-zinc-500">{{ money(product.price) }}</s> <span class="brand-text">{{ money(promotionPrice(promotionFor(promotions, product.id), product.price)) }}</span>
                            </p>
                            <p v-else class="text-sm font-semibold text-zinc-700">{{ money(product.price) }}</p>
                            <span v-if="promotionFor(promotions, product.id)" class="inline-block mt-1 px-2 py-0.5 rounded-full text-xs font-bold brand-soft" data-promotion-badge>
                                {{ promotionFor(promotions, product.id).label }} · {{ promotionFor(promotions, product.id).period }}
                            </span>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <button
                                type="button"
                                @click="remove(product)"
                                :disabled="!cart[product.id]"
                                class="w-9 h-9 rounded-full bg-white text-zinc-500 font-bold text-lg leading-none disabled:opacity-30 active:scale-95 transition-transform"
                                aria-label="Remover um"
                            >
                                −
                            </button>
                            <span class="w-6 text-center text-sm font-bold text-zinc-800">{{ cart[product.id] || 0 }}</span>
                            <button
                                type="button"
                                @click="add(product)"
                                class="w-9 h-9 rounded-full font-bold text-lg leading-none active:scale-95 transition-transform"
                                :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
                                aria-label="Adicionar um"
                            >
                                +
                            </button>
                        </div>
                    </div>
                </div>

                <p v-if="form.errors.items" role="alert" class="text-sm text-red-600 pt-1">{{ form.errors.items }}</p>
            </section>

            <section v-if="stepKey === 'fulfillment'" class="pt-5 space-y-2.5">
                <button
                    v-for="option in fulfillments"
                    :key="option.value"
                    type="button"
                    @click="form.fulfillment = option.value"
                    class="w-full flex items-start gap-4 rounded-3xl px-5 py-4 text-left active:scale-[0.98] transition-transform"
                    :class="form.fulfillment === option.value ? '' : 'bg-zinc-50'"
                    :style="form.fulfillment === option.value ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                >
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold text-[15px]" :class="form.fulfillment === option.value ? '' : 'text-zinc-900'">
                            {{ option.label }}
                        </span>
                        <span class="block text-xs" :class="form.fulfillment === option.value ? 'opacity-70' : 'text-zinc-600'">
                            {{ option.description }}
                            <template v-if="option.value === 2 && deliveryFee"> · {{ money(deliveryFee) }}</template>
                        </span>
                    </span>
                </button>

                <div v-if="isDelivery" class="pt-3">
                    <label class="block text-xs font-semibold text-zinc-500 mb-1.5">Endereço de entrega</label>
                    <textarea
                        v-model="form.delivery_address"
                        rows="3"
                        placeholder="Rua, número, complemento e bairro"
                        class="w-full rounded-2xl bg-zinc-50 px-4 py-3.5 text-[15px] text-zinc-900 placeholder-zinc-300 brand-ring transition resize-none"
                    />
                    <p v-if="form.errors.delivery_address" role="alert" class="text-sm text-red-600 mt-1.5">{{ form.errors.delivery_address }}</p>
                </div>

                <div v-if="locationsEnabled && !isDelivery && locations.length > 1" class="pt-3">
                    <label class="block text-xs font-semibold text-zinc-500 mb-2">Onde retirar</label>
                    <div class="space-y-2">
                        <button
                            v-for="place in locations"
                            :key="place.id"
                            type="button"
                            @click="locationId = place.id"
                            class="w-full text-left rounded-2xl px-4 py-3"
                            :class="locationId === place.id ? '' : 'bg-zinc-50 text-zinc-700'"
                            :style="locationId === place.id ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                        >
                            <span class="block text-sm font-semibold">{{ place.name }}</span>
                            <span v-if="place.address" class="block text-xs opacity-70">{{ place.address }}</span>
                        </button>
                    </div>
                </div>
            </section>

            <section v-if="stepKey === 'date'" class="pt-5">
                <p v-if="loading" class="text-sm text-zinc-500 text-center py-10">Carregando dias...</p>

                <div v-else class="space-y-7">
                    <p v-if="releaseNotice" class="text-sm font-semibold rounded-2xl brand-soft px-4 py-3" data-calendar-release>{{ releaseNotice }}. Os dias desse mês aparecem apagados até lá.</p>

                    <div v-for="month in months" :key="month.key">
                        <p class="text-xs font-bold uppercase tracking-wider text-zinc-600 mb-3">{{ month.label }}</p>

                        <div class="grid grid-cols-7 gap-y-2 text-center">
                            <span v-for="(initial, index) in weekdayInitials" :key="index" class="text-xs font-semibold text-zinc-300 pb-1">
                                {{ initial }}
                            </span>

                            <span v-for="blank in month.lead" :key="`blank-${blank}`" />

                            <button
                                v-for="day in month.days"
                                :key="day.date"
                                type="button"
                                @click="chooseDate(day)"
                                :disabled="day.available_count === 0"
                                class="mx-auto w-10 h-10 rounded-full text-sm font-semibold transition-colors disabled:text-zinc-300"
                                :class="day.date === date ? '' : 'text-zinc-700 enabled:active:bg-zinc-100'"
                                :style="day.date === date ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                            >
                                {{ day.day }}
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            <section v-if="stepKey === 'time'" class="pt-5">
                <p class="text-sm text-zinc-500 mb-1">{{ longDate(date) }}</p>
                <p class="text-xs text-zinc-600 mb-4">Escolha o período em que prefere receber.</p>

                <p v-if="loading" class="text-sm text-zinc-500 text-center py-10">Carregando janelas...</p>

                <div v-else-if="availableSlots.length" class="grid grid-cols-3 gap-2.5">
                    <button
                        v-for="slot in slots"
                        :key="slot.time"
                        type="button"
                        @click="chooseSlot(slot)"
                        :disabled="!slot.available"
                        :title="slot.reason || ''"
                        class="py-3 rounded-2xl text-sm font-semibold transition-colors disabled:bg-transparent disabled:text-zinc-300 flex flex-col items-center leading-tight"
                        :class="form.start_time === slot.time ? '' : 'bg-zinc-50 text-zinc-700'"
                        :style="form.start_time === slot.time ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                    >
                        <span>{{ slot.time }}</span>
                        <span
                            v-if="slot.remaining !== null && slot.remaining !== undefined && slot.available"
                            class="text-xs font-normal opacity-60"
                        >
                            {{ slot.remaining }} {{ slot.remaining === 1 ? 'vaga' : 'vagas' }}
                        </span>
                    </button>
                </div>

                <div v-else class="pt-16 text-center">
                    <p class="text-base font-semibold text-zinc-700">Sem janelas livres</p>
                    <p class="text-sm text-zinc-500 mt-1">Toque em voltar e escolha outro dia.</p>
                </div>

                <p v-if="form.errors.start_time" role="alert" class="text-sm text-red-600 mt-4">{{ form.errors.start_time }}</p>
            </section>

            <section v-if="stepKey === 'details'" class="pt-5">
                <div class="rounded-3xl px-5 py-4 mb-6" :style="{ backgroundColor: 'var(--brand-dark)', color: 'var(--brand-dark-contrast)' }">
                    <p v-for="line in lines" :key="line.id" class="text-sm flex justify-between gap-3">
                        <span>{{ line.quantity }}x {{ line.name }}</span>
                        <span class="opacity-70">{{ money(line.total) }}</span>
                    </p>

                    <p v-if="shipping" class="opacity-70 text-xs flex justify-between gap-3 mt-2">
                        <span>Entrega</span>
                        <span>{{ money(shipping) }}</span>
                    </p>

                    <p v-if="discount > 0" class="text-xs font-semibold flex justify-between gap-3 mt-2" data-promotion-price>
                        <span class="break-words min-w-0">{{ quote.promotion }}</span>
                        <span class="shrink-0">-{{ money(discount) }}</span>
                    </p>

                    <p class="opacity-60 text-xs mt-3">
                        {{ longDate(date) }} · {{ form.start_time }} ·
                        {{ isDelivery ? 'Entrega' : 'Retirada' }}
                    </p>
                    <p class="text-lg font-bold mt-1">{{ money(total) }}</p>
                </div>

                <form id="order-form" @submit.prevent="submit" class="space-y-4">
                    <div>
                        <label for="order-name" class="block text-xs font-semibold text-zinc-500 mb-1.5">Nome completo</label>
                        <input
                            id="order-name"
                            v-model="form.customer_name"
                            type="text"
                            autocomplete="name"
                            class="w-full rounded-2xl bg-zinc-50 px-4 py-3.5 text-[15px] text-zinc-900 placeholder-zinc-300 brand-ring transition"
                            placeholder="Como podemos te chamar?"
                        />
                        <p v-if="form.errors.customer_name" role="alert" class="text-sm text-red-600 mt-1.5">{{ form.errors.customer_name }}</p>
                    </div>

                    <div>
                        <label for="order-phone" class="block text-xs font-semibold text-zinc-500 mb-1.5">Telefone / WhatsApp</label>
                        <PhoneInput id="order-phone" v-model="form.customer_phone" variant="public" />
                        <p v-if="form.errors.customer_phone" role="alert" class="text-sm text-red-600 mt-1.5">{{ form.errors.customer_phone }}</p>
                    </div>

                    <div>
                        <label for="order-email" class="block text-xs font-semibold text-zinc-500 mb-1.5">E-mail <span class="font-normal text-zinc-600">(opcional)</span></label>
                        <input
                            id="order-email"
                            v-model="form.customer_email"
                            type="email"
                            autocomplete="email"
                            class="w-full rounded-2xl bg-zinc-50 px-4 py-3.5 text-[15px] text-zinc-900 placeholder-zinc-300 brand-ring transition"
                            placeholder="voce@email.com"
                        />
                        <p v-if="form.errors.customer_email" role="alert" class="text-sm text-red-600 mt-1.5">{{ form.errors.customer_email }}</p>
                    </div>

                    <div>
                        <label for="order-notes" class="block text-xs font-semibold text-zinc-500 mb-1.5">Observações <span class="font-normal text-zinc-600">(opcional)</span></label>
                        <textarea
                            id="order-notes"
                            v-model="form.notes"
                            rows="3"
                            placeholder="Alguma preferência ou recado?"
                            class="w-full rounded-2xl bg-zinc-50 px-4 py-3.5 text-[15px] text-zinc-900 placeholder-zinc-300 brand-ring transition resize-none"
                        />
                        <p v-if="form.errors.notes" role="alert" class="text-sm text-red-600 mt-1.5">{{ form.errors.notes }}</p>
                    </div>

                    <div v-if="hasCoupons" data-coupon>
                        <button v-if="!couponOpen" type="button" @click="couponOpen = true" class="px-4 py-2 rounded-2xl bg-zinc-100 text-sm font-semibold brand-text active:opacity-70">
                            Tem cupom?
                        </button>
                        <template v-else>
                            <label class="block text-xs font-semibold text-zinc-500 mb-1.5">Cupom</label>
                            <div class="flex gap-2">
                                <input
                                    v-model="couponInput"
                                    type="text"
                                    autocapitalize="characters"
                                    class="min-w-0 flex-1 rounded-2xl bg-zinc-50 px-4 py-3.5 text-[15px] uppercase text-zinc-900 placeholder-zinc-300 brand-ring transition"
                                    placeholder="Digite o código"
                                />
                                <button type="button" @click="applyCoupon" class="shrink-0 px-4 rounded-2xl text-sm font-bold brand-soft">Aplicar</button>
                            </div>
                            <p v-if="quote?.code_valid === true" class="text-sm font-semibold text-green-700 mt-1.5">Cupom aplicado.</p>
                            <p v-else-if="quote?.code_valid === false" class="text-sm text-red-600 mt-1.5">{{ quote.message }}</p>
                            <p v-if="form.errors.coupon" role="alert" class="text-sm text-red-600 mt-1.5">{{ form.errors.coupon }}</p>
                        </template>
                    </div>

                    <p v-if="form.errors.start_time" role="alert" class="text-sm text-red-600">{{ form.errors.start_time }}</p>
                    <p v-if="form.errors.fulfillment" role="alert" class="text-sm text-red-600">{{ form.errors.fulfillment }}</p>
                    <div class="absolute -left-[9999px] h-px w-px overflow-hidden" aria-hidden="true">
                        <label>Site<input v-model="form.website" type="text" name="website" tabindex="-1" autocomplete="off" /></label>
                    </div>
                </form>
            </section>
        </template>

        <template #footer>
            <div
                v-if="products.length"
                class="sticky bottom-0 glass px-5 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))]"
            >
                <div v-if="stepKey === 'cart' && itemCount" class="flex items-baseline justify-between mb-2">
                    <span class="text-xs text-zinc-600">{{ itemCount }} {{ itemCount === 1 ? 'item' : 'itens' }}</span>
                    <span class="text-sm font-bold text-zinc-800">{{ money(subtotal) }}</span>
                </div>

                <button
                    v-if="stepKey !== 'details'"
                    type="button"
                    @click="goNext"
                    :disabled="!canContinue"
                    class="w-full py-4 rounded-2xl text-[15px] font-bold transition-opacity active:opacity-80 disabled:opacity-30"
                    :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
                >
                    Continuar
                </button>

                <button
                    v-else
                    type="submit"
                    form="order-form"
                    :disabled="form.processing"
                    class="w-full py-4 rounded-2xl text-[15px] font-bold transition-opacity active:opacity-80 disabled:opacity-40"
                    :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
                >
                    {{ form.processing ? 'Enviando...' : `Confirmar pedido · ${money(total)}` }}
                </button>

                <p class="text-xs text-zinc-600 text-center mt-3 leading-relaxed">
                    Seus dados são usados para este pedido, e este aparelho passa a lembrar de você.
                    <a href="/privacidade" target="_blank" rel="noopener" class="underline hover:text-zinc-600">Como tratamos seus dados</a>.
                </p>
            </div>
        </template>
        <ImageLightbox :image="zoom" @close="zoom = null" />
        <ClubOffer :plans="clubOffer" :business-name="businessName" products @close="clubOffer = null" />
    </PublicLayout>
</template>
