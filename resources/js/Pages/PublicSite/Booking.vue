<script setup>
import PhoneInput from '@/Components/PhoneInput.vue'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import ReturningShortcuts from '@/Components/ReturningShortcuts.vue'
import ClubOffer from '@/Components/ClubOffer.vue'
import { clearContact, loadContact, saveContact } from '@/remembered'
import PublicLayout from '@/Layouts/PublicLayout.vue'
import { formatMoney, formatPrice } from '@/format'
import { promotionFor, promotionPrice, quotePromotion } from '@/promotions'
import { readableOn } from '@/contrast'
import Avatar from '@/Components/Avatar.vue'

const props = defineProps({
    services: { type: Array, default: () => [] },
    locations: { type: Array, default: () => [] },
    locationsEnabled: { type: Boolean, default: false },
    professionals: { type: Array, default: () => [] },
    professionalsEnabled: { type: Boolean, default: false },
    calendar: { type: Array, default: () => [] },
    bookingNotice: { type: String, default: null },
    anyProfessional: { type: Boolean, default: false },
    slots: { type: Array, default: () => [] },
    selectedService: { type: Number, default: null },
    selectedDate: { type: String, default: '' },
    schedule: { type: Object, default: () => ({}) },
    returning: { type: Object, default: null },
    claimPending: { type: Boolean, default: false },
    clubs: { type: Array, default: () => [] },
    promotions: { type: Array, default: () => [] },
    hasCoupons: { type: Boolean, default: false },
    homeService: { type: Object, default: null },
})

const quote = ref(null)
const couponInput = ref('')
const couponOpen = ref(false)

const clubOffer = ref(null)
const clubOffered = new Set()
const businessName = computed(() => usePage().props.tenant?.name || '')

function offerClub(serviceIdToOffer) {
    if (clubOffered.has(serviceIdToOffer)) {
        return
    }

    const plans = props.clubs.filter((plan) => plan.service_ids.includes(serviceIdToOffer))

    if (plans.length) {
        clubOffered.add(serviceIdToOffer)
        clubOffer.value = plans
    }
}

const weekdayInitials = ['D', 'S', 'T', 'Q', 'Q', 'S', 'S']
const weekdayNames = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado']
const monthNames = [
    'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
    'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro',
]

const stepLabels = {
    service: 'Serviço',
    location: 'Local',
    professional: 'Profissional',
    where: 'Onde',
    date: 'Data',
    time: 'Horário',
    details: 'Seus dados',
}

const step = ref(1)
const serviceId = ref(null)
const locationId = ref(props.locationsEnabled && props.locations.length === 1 ? props.locations[0].id : null)
const professionalId = ref(props.professionalsEnabled && props.professionals.length === 1 ? props.professionals[0].id : null)
const date = ref('')
const calendar = ref(props.calendar)
const releaseNotice = ref(props.bookingNotice)
const slots = ref(props.slots)
const loading = ref(false)
const atHome = ref(false)
const choosingArea = ref(false)
const areaId = ref(null)

const form = useForm({
    service_id: null,
    location_id: props.locationsEnabled && props.locations.length === 1 ? props.locations[0].id : null,
    professional_id: props.professionalsEnabled && props.professionals.length === 1 ? props.professionals[0].id : null,
    any_professional: false,
    scheduled_date: '',
    start_time: '',
    customer_name: '',
    customer_phone: '',
    customer_email: '',
    notes: '',
    coupon: '',
    at_home: false,
    service_area_id: null,
    address: '',
    address_reference: '',
    website: '',
})

async function refreshQuote() {
    if (!form.service_id || !form.scheduled_date) {
        quote.value = null
        return
    }

    quote.value = await quotePromotion({
        service_id: form.service_id,
        scheduled_date: form.scheduled_date,
        coupon: form.coupon || null,
    })
}

function applyCoupon() {
    form.coupon = couponInput.value.trim()
    form.clearErrors('coupon')
    refreshQuote()
}

watch(() => [form.service_id, form.scheduled_date], refreshQuote)

const team = computed(() => {
    if (!props.professionalsEnabled) {
        return []
    }

    if (!locationId.value) {
        return props.professionals
    }

    return props.professionals.filter(
        (item) => !item.location_ids?.length || item.location_ids.includes(locationId.value),
    )
})

const ANYONE = 'any'
const anyoneChosen = computed(() => professionalId.value === ANYONE)
const offersAnyone = computed(() => props.anyProfessional && team.value.length > 1)

const visibleServices = computed(() => {
    if (anyoneChosen.value) {
        if (team.value.some((person) => !person.service_ids?.length)) {
            return props.services
        }

        const offered = new Set(team.value.flatMap((person) => person.service_ids))

        return props.services.filter((item) => offered.has(item.id))
    }

    const chosen = props.professionals.find((item) => item.id === professionalId.value)

    if (!chosen || !chosen.service_ids?.length) {
        return props.services
    }

    return props.services.filter((item) => chosen.service_ids.includes(item.id))
})

const flow = computed(() => {
    const steps = []

    if (props.locationsEnabled && props.locations.length > 1) {
        steps.push('location')
    }

    if (props.professionalsEnabled && team.value.length > 1) {
        steps.push('professional')
    }

    return [...steps, 'service', ...(needsWhere.value ? ['where'] : []), 'date', 'time', 'details']
})

const needsWhere = computed(() => Boolean(props.homeService) && Number(service.value?.place || 1) !== 1)
const area = computed(() => props.homeService?.areas.find((item) => item.id === areaId.value) || null)
const travelFee = computed(() => (atHome.value && area.value ? Number(area.value.fee || 0) : 0))

function placeBadge(item) {
    if (!props.homeService || Number(item.place || 1) === 1) {
        return ''
    }

    return Number(item.place) === 2 ? 'Na sua casa' : 'No local ou na sua casa'
}

const stepKey = computed(() => flow.value[step.value - 1])
const stepLabel = computed(() => stepLabels[stepKey.value])

watch(step, async () => {
    await nextTick()
    document.querySelector('[data-step-title]')?.focus()
})

const service = computed(() => props.services.find((item) => item.id === serviceId.value) || null)
const location = computed(() => props.locations.find((item) => item.id === locationId.value) || null)
const professional = computed(() => props.professionals.find((item) => item.id === professionalId.value) || null)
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

const todayKey = computed(() => calendar.value[0]?.date || '')
const noFreeDay = computed(() => calendar.value.length > 0 && calendar.value.every((day) => day.available_count === 0))
const todayFull = computed(() => calendar.value[0]?.available_count === 0)

const canContinue = computed(() => {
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

function durationLabel(minutes) {
    const hours = Math.floor(minutes / 60)
    const rest = minutes % 60

    if (hours && rest) {
        return `${hours}h${String(rest).padStart(2, '0')}`
    }

    return hours ? `${hours}h` : `${rest} min`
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

function availabilityUrl(serviceValue, dateValue) {
    const params = new URLSearchParams({ service: serviceValue, date: dateValue })

    if (locationId.value) {
        params.set('location', locationId.value)
    }

    if (professionalId.value) {
        params.set('professional', professionalId.value)
    }

    if (atHome.value && areaId.value) {
        params.set('area', areaId.value)
    }

    return `/disponibilidade?${params.toString()}`
}

async function loadCalendar(id) {
    loading.value = true

    try {
        const response = await fetch(availabilityUrl(id, props.selectedDate), {
            headers: { Accept: 'application/json' },
        })
        const data = await response.json()

        calendar.value = data.calendar || calendar.value
        releaseNotice.value = data.notice ?? releaseNotice.value
    } finally {
        loading.value = false
    }
}

async function refresh() {
    if (!serviceId.value || !date.value) {
        return
    }

    loading.value = true

    try {
        const response = await fetch(availabilityUrl(serviceId.value, date.value), {
            headers: { Accept: 'application/json' },
        })
        const data = await response.json()

        slots.value = data.slots || []
        calendar.value = data.calendar || calendar.value
        releaseNotice.value = data.notice ?? releaseNotice.value
    } finally {
        loading.value = false
    }
}

async function chooseService(item) {
    if (item.requires_quote) {
        router.visit(`/orcamento?servico=${item.id}${professionalId.value && !anyoneChosen.value ? `&profissional=${professionalId.value}` : ''}`)

        return
    }

    serviceId.value = item.id
    form.service_id = item.id
    form.start_time = ''
    date.value = ''
    form.scheduled_date = ''
    slots.value = []
    resetWhere(item)

    if (!needsWhere.value) {
        await loadCalendar(item.id)
    }

    step.value += 1
    offerClub(item.id)
}

function resetWhere(item) {
    const home = Boolean(props.homeService) && Number(item?.place || 1) === 2
    atHome.value = home
    choosingArea.value = home
    areaId.value = null
    form.at_home = home
    form.service_area_id = null
}

async function choosePlace() {
    atHome.value = false
    choosingArea.value = false
    areaId.value = null
    form.at_home = false
    form.service_area_id = null
    date.value = ''
    form.scheduled_date = ''
    form.start_time = ''

    await loadCalendar(serviceId.value)

    step.value += 1
}

function chooseHome() {
    atHome.value = true
    choosingArea.value = true
    form.at_home = true
}

async function chooseArea(item) {
    areaId.value = item.id
    form.service_area_id = item.id
    date.value = ''
    form.scheduled_date = ''
    form.start_time = ''

    await loadCalendar(serviceId.value)

    step.value += 1
}

function resetSelection() {
    serviceId.value = null
    form.service_id = null
    date.value = ''
    form.scheduled_date = ''
    form.start_time = ''
    slots.value = []
}

async function chooseLocation(item) {
    locationId.value = item.id
    form.location_id = item.id

    const available = team.value

    if (available.length === 1) {
        professionalId.value = available[0].id
        form.professional_id = available[0].id
    } else if (!(anyoneChosen.value && offersAnyone.value) && !available.some((person) => person.id === professionalId.value)) {
        professionalId.value = null
        form.professional_id = null
        form.any_professional = false
    }

    resetSelection()

    step.value += 1
}

function chooseProfessional(item) {
    professionalId.value = item.id
    form.professional_id = item.id
    form.any_professional = false
    resetSelection()

    step.value += 1
}

function chooseAnyone() {
    professionalId.value = ANYONE
    form.professional_id = null
    form.any_professional = true
    resetSelection()

    step.value += 1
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

async function applyShortcut(shortcut) {
    if (shortcut.location) {
        locationId.value = shortcut.location.id
        form.location_id = shortcut.location.id
    }

    form.any_professional = false

    if (shortcut.professional) {
        professionalId.value = shortcut.professional.id
        form.professional_id = shortcut.professional.id
    } else if (team.value.length === 1) {
        professionalId.value = team.value[0].id
        form.professional_id = team.value[0].id
    }

    serviceId.value = shortcut.service.id
    form.service_id = shortcut.service.id
    date.value = ''
    form.scheduled_date = ''
    form.start_time = ''
    slots.value = []
    resetWhere(props.services.find((item) => item.id === shortcut.service.id))

    if (!needsWhere.value) {
        await loadCalendar(shortcut.service.id)
    }

    const missing = flow.value.find((key) =>
        (key === 'location' && !locationId.value) || (key === 'professional' && !professionalId.value) || key === 'where'
    )

    step.value = flow.value.indexOf(missing || 'date') + 1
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
    form.post('/agendar', {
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
    <Head :title="businessName ? `Agendar horário em ${businessName}` : 'Agendar horário'" />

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

        <div v-if="!services.length" class="pt-20 text-center">
            <p class="text-base font-semibold text-zinc-700">Nenhum serviço disponível</p>
            <p class="text-sm text-zinc-500 mt-1">Esta agenda ainda não publicou serviços.</p>
        </div>

        <template v-else>
            <ReturningShortcuts v-if="step === 1 && returning" :returning="returning" @apply="applyShortcut" />

            <section v-if="stepKey === 'professional'" class="pt-5 space-y-2.5">
                <p class="text-sm text-zinc-500 pb-1">Com quem você quer ser atendido?</p>

                <button
                    v-if="offersAnyone"
                    type="button"
                    @click="chooseAnyone"
                    class="w-full flex items-center gap-4 rounded-3xl px-5 py-4 text-left active:scale-[0.98] transition-transform"
                    :class="anyoneChosen ? '' : 'bg-zinc-50'"
                    :style="anyoneChosen ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                    data-any-professional
                >
                    <span class="w-14 h-14 rounded-2xl flex items-center justify-center shrink-0" :class="anyoneChosen ? 'bg-black/10' : 'brand-soft'">
                        <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 0 0-5.36-1.86M17 20H7m10 0v-2c0-.66-.13-1.28-.36-1.86M7 20H2v-2a3 3 0 0 1 5.36-1.86M7 20v-2c0-.66.13-1.28.36-1.86m0 0a5 5 0 0 1 9.28 0M15 7a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2 2 0 1 1-4 0 2 2 0 0 1 4 0ZM7 10a2 2 0 1 1-4 0 2 2 0 0 1 4 0Z" />
                        </svg>
                    </span>

                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold text-[15px] break-words" :class="anyoneChosen ? '' : 'text-zinc-900'">Sem preferência</span>
                        <span class="block text-xs break-words" :class="anyoneChosen ? 'opacity-70' : 'text-zinc-600'">Mais horários livres: atende quem estiver livre</span>
                    </span>

                    <svg class="w-5 h-5 shrink-0" :class="anyoneChosen ? 'opacity-60' : 'text-zinc-300'" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" />
                    </svg>
                </button>

                <button
                    v-for="person in team"
                    :key="person.id"
                    type="button"
                    @click="chooseProfessional(person)"
                    class="w-full flex items-center gap-4 rounded-3xl px-5 py-4 text-left active:scale-[0.98] transition-transform"
                    :class="professionalId === person.id ? '' : 'bg-zinc-50'"
                    :style="professionalId === person.id ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                >
                    <Avatar :name="person.name" :photo="person.photo_url" :color="person.color" size-class="w-14 h-14" rounded-class="rounded-2xl" text-class="text-lg" />

                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold text-[15px] break-words" :class="professionalId === person.id ? '' : 'text-zinc-900'">
                            {{ person.name }}
                        </span>
                        <span v-if="person.role" class="block text-xs break-words" :class="professionalId === person.id ? 'opacity-70' : 'text-zinc-600'">
                            {{ person.role }}
                        </span>
                    </span>

                    <svg class="w-5 h-5 shrink-0" :class="professionalId === person.id ? 'opacity-60' : 'text-zinc-300'" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" />
                    </svg>
                </button>
            </section>

            <section v-if="stepKey === 'service'" class="pt-5 space-y-2.5">
                <p v-if="!visibleServices.length" class="pt-12 text-center text-sm text-zinc-500">
                    {{ professional ? `${professional.name} não tem` : 'Não há' }} serviços disponíveis no momento.
                </p>

                <button
                    v-for="item in visibleServices"
                    :key="item.id"
                    type="button"
                    @click="chooseService(item)"
                    class="w-full flex items-center gap-4 rounded-3xl bg-zinc-50 px-5 py-4 text-left active:scale-[0.98] transition-transform"
                >
                    <img
                        v-if="item.image_url"
                        :src="item.image_url"
                        alt=""
                        loading="lazy"
                        class="w-14 h-14 rounded-2xl object-cover shrink-0"
                    />
                    <span
                        v-else
                        class="w-11 h-11 rounded-2xl flex items-center justify-center font-bold shrink-0"
                        :style="{ backgroundColor: item.color, color: readableOn(item.color) }"
                    >
                        {{ item.name.charAt(0).toUpperCase() }}
                    </span>

                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold text-zinc-900 text-[15px] break-words">{{ item.name }}</span>
                        <span v-if="item.requires_quote" class="block text-xs text-zinc-500 break-words">Valor por orçamento · conte a sua ideia e mande fotos</span>
                        <span v-else-if="promotionPrice(promotionFor(promotions, item.id), item.price) !== null" class="block text-xs text-zinc-600 break-words" data-promotion-catalog-price>
                            {{ durationLabel(item.duration) }} · <s>{{ formatMoney(item.price) }}</s> <span class="font-semibold brand-text">{{ formatMoney(promotionPrice(promotionFor(promotions, item.id), item.price)) }}</span>
                        </span>
                        <span v-else class="block text-xs text-zinc-600 break-words">{{ durationLabel(item.duration) }} · {{ formatPrice(item.price) }}</span>
                        <span v-if="item.class_capacity" class="inline-block mt-1 mr-1 px-2 py-0.5 rounded-full text-xs font-bold bg-zinc-100 text-zinc-600" data-class-badge>Turma de até {{ item.class_capacity }} pessoas</span>
                        <span v-if="placeBadge(item)" class="inline-block mt-1 px-2 py-0.5 rounded-full text-xs font-bold bg-zinc-100 text-zinc-600" data-place-badge>{{ placeBadge(item) }}</span>
                        <span v-if="promotionFor(promotions, item.id)" class="inline-block mt-1 px-2 py-0.5 rounded-full text-xs font-bold brand-soft" data-promotion-badge>
                            {{ promotionFor(promotions, item.id).label }} · {{ promotionFor(promotions, item.id).period }}
                        </span>
                    </span>

                    <svg class="w-5 h-5 text-zinc-300 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" />
                    </svg>
                </button>
            </section>

            <section v-if="stepKey === 'location'" class="pt-5 space-y-2.5">
                <p class="text-sm text-zinc-500 pb-1">Escolha o local.</p>

                <button
                    v-for="item in locations"
                    :key="item.id"
                    type="button"
                    @click="chooseLocation(item)"
                    class="w-full flex items-start gap-4 rounded-3xl px-5 py-4 text-left active:scale-[0.98] transition-transform"
                    :class="locationId === item.id ? '' : 'bg-zinc-50'"
                    :style="locationId === item.id ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                >
                    <svg
                        class="w-6 h-6 shrink-0 mt-0.5"
                        :class="locationId === item.id ? 'opacity-80' : 'text-zinc-300'"
                        fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"
                    >
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 21s7-5.6 7-11a7 7 0 1 0-14 0c0 5.4 7 11 7 11Z" />
                        <circle cx="12" cy="10" r="2.5" />
                    </svg>

                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold text-[15px]" :class="locationId === item.id ? '' : 'text-zinc-900'">
                            {{ item.name }}
                        </span>
                        <span v-if="item.address" class="block text-xs" :class="locationId === item.id ? 'opacity-70' : 'text-zinc-600'">
                            {{ item.address }}
                        </span>
                        <span v-if="item.reference" class="block text-xs mt-0.5" :class="locationId === item.id ? 'opacity-60' : 'text-zinc-600'">
                            {{ item.reference }}
                        </span>
                    </span>
                </button>

                <p v-if="form.errors.location_id" role="alert" class="text-sm text-red-600 pt-1">{{ form.errors.location_id }}</p>
            </section>

            <section v-if="stepKey === 'where'" class="pt-5 space-y-5" data-where-step>
                <div v-if="Number(service?.place) === 3" class="grid grid-cols-2 gap-2.5">
                    <button
                        type="button"
                        @click="choosePlace"
                        class="rounded-3xl px-4 py-4 text-left active:scale-[0.98] transition-transform bg-zinc-50"
                        data-where-place
                    >
                        <span class="block font-semibold text-[15px] text-zinc-900">No local</span>
                        <span class="block text-xs text-zinc-600 mt-0.5 break-words">{{ homeService.place_address || 'Você vai até lá' }}</span>
                    </button>
                    <button
                        type="button"
                        @click="chooseHome"
                        class="rounded-3xl px-4 py-4 text-left active:scale-[0.98] transition-transform"
                        :class="atHome ? '' : 'bg-zinc-50'"
                        :style="atHome ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                        data-where-home
                    >
                        <span class="block font-semibold text-[15px]" :class="atHome ? '' : 'text-zinc-900'">Na minha casa</span>
                        <span class="block text-xs mt-0.5" :class="atHome ? 'opacity-70' : 'text-zinc-600'">Vamos até você</span>
                    </button>
                </div>

                <div v-if="choosingArea" class="space-y-2.5">
                    <p class="text-sm font-semibold text-zinc-900">Qual é a sua região?</p>
                    <button
                        v-for="item in homeService.areas"
                        :key="item.id"
                        type="button"
                        @click="chooseArea(item)"
                        class="w-full flex items-center justify-between gap-3 rounded-2xl px-5 min-h-[56px] text-left active:scale-[0.98] transition-transform"
                        :class="areaId === item.id ? '' : 'bg-zinc-50'"
                        :style="areaId === item.id ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                        data-area
                    >
                        <span class="font-semibold text-[15px] break-words min-w-0" :class="areaId === item.id ? '' : 'text-zinc-900'">{{ item.name }}</span>
                        <span class="text-xs font-semibold shrink-0" :class="areaId === item.id ? 'opacity-80' : 'text-zinc-500'">{{ item.fee > 0 ? `+ ${formatMoney(item.fee)}` : 'Sem taxa' }}</span>
                    </button>
                    <p class="text-xs text-zinc-600 pt-1">Os horários já contam o tempo de chegar até você. Sua região não está na lista? Chame no WhatsApp para combinar.</p>
                    <p v-if="form.errors.service_area_id" role="alert" class="text-sm text-red-600">{{ form.errors.service_area_id }}</p>
                </div>
            </section>

            <section v-if="stepKey === 'date'" class="pt-5">
                <p v-if="loading" class="text-sm text-zinc-500 text-center py-10">Carregando dias...</p>

                <div v-else class="space-y-7">
                    <p v-if="releaseNotice" class="text-sm font-semibold rounded-2xl brand-soft px-4 py-3" data-calendar-release>{{ releaseNotice }}. Os dias desse mês aparecem apagados até lá.</p>
                    <p v-if="noFreeDay" class="text-sm text-zinc-500 rounded-2xl bg-zinc-50 px-4 py-3" data-calendar-empty>
                        Nenhum horário livre nos próximos dias para essa escolha. Volte e tente outro serviço{{ professionals.length > 1 ? ' ou profissional' : '' }}.
                    </p>
                    <p v-else-if="todayFull" class="text-sm text-zinc-500" data-calendar-today-full>
                        Hoje não tem mais horário livre. Os dias em destaque têm vaga.
                    </p>

                    <div v-for="month in months" :key="month.key">
                        <p class="text-xs font-bold uppercase tracking-wider text-zinc-600 mb-3">{{ month.label }}</p>

                        <div class="grid grid-cols-7 gap-y-2 text-center">
                            <span v-for="(initial, index) in weekdayInitials" :key="index" class="text-xs font-semibold text-zinc-600 pb-1">
                                {{ initial }}
                            </span>

                            <span v-for="blank in month.lead" :key="`blank-${blank}`" />

                            <button
                                v-for="day in month.days"
                                :key="day.date"
                                type="button"
                                @click="chooseDate(day)"
                                :disabled="day.available_count === 0"
                                :aria-pressed="day.date === date"
                                :aria-label="`${weekdayNames[day.weekday]}, ${day.day} de ${month.label.split(' ')[0].toLowerCase()}${day.date === todayKey ? ', hoje' : ''}${day.closed ? ', agenda ainda fechada' : (day.available_count === 0 ? ', sem horário livre' : '')}`"
                                class="mx-auto w-10 h-10 rounded-full text-sm font-semibold transition-colors disabled:text-zinc-300"
                                :class="[day.date === date ? '' : 'text-zinc-700 enabled:active:bg-zinc-100', day.date === todayKey ? 'underline underline-offset-4' : '']"
                                :style="day.date === date ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                            >
                                {{ day.day }}
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            <section v-if="stepKey === 'time'" class="pt-5">
                <p class="text-sm text-zinc-500 mb-4">{{ longDate(date) }}</p>

                <p v-if="loading" class="text-sm text-zinc-500 text-center py-10">Carregando horários...</p>

                <div v-else-if="availableSlots.length" class="grid grid-cols-3 gap-2.5">
                    <button
                        v-for="slot in slots"
                        :key="slot.time"
                        type="button"
                        @click="chooseSlot(slot)"
                        :disabled="!slot.available"
                        :title="slot.reason || ''"
                        class="py-3 rounded-2xl text-sm font-semibold transition-colors disabled:bg-transparent disabled:text-zinc-300"
                        :class="form.start_time === slot.time ? '' : 'bg-zinc-50 text-zinc-700'"
                        :style="form.start_time === slot.time ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                    >
                        {{ slot.time }}
                        <span
                            v-if="slot.capacity && (slot.available || slot.remaining === 0)"
                            class="block text-xs font-medium mt-0.5"
                            :class="form.start_time === slot.time ? 'opacity-80' : slot.available ? 'text-zinc-500' : 'text-zinc-300'"
                            data-class-seats
                        >
                            {{ slot.remaining === 0 ? 'Lotada' : `${slot.remaining} ${slot.remaining === 1 ? 'vaga' : 'vagas'}` }}
                        </span>
                    </button>
                </div>

                <div v-else class="pt-16 text-center">
                    <p class="text-base font-semibold text-zinc-700">Sem horários livres</p>
                    <p class="text-sm text-zinc-500 mt-1">Toque em voltar e escolha outro dia.</p>
                </div>

                <p v-if="form.errors.start_time" role="alert" class="text-sm text-red-600 mt-4">{{ form.errors.start_time }}</p>
            </section>

            <section v-if="stepKey === 'details'" class="pt-5">
                <div
                    class="rounded-3xl px-5 py-4 mb-6"
                    :style="{ backgroundColor: 'var(--brand-dark)', color: 'var(--brand-dark-contrast)' }"
                >
                    <p class="font-semibold text-[15px]">{{ service?.name }}</p>
                    <p class="opacity-60 text-xs mt-0.5">
                        {{ longDate(date) }} · {{ form.start_time }} · {{ durationLabel(service?.duration || 0) }}
                    </p>
                    <p v-if="professional" class="opacity-60 text-xs mt-1">Com {{ professional.name }}</p>
                    <p v-else-if="anyoneChosen" class="opacity-60 text-xs mt-1" data-any-summary>Com quem estiver livre nesse horário. O nome aparece na confirmação.</p>
                    <p v-if="atHome && area" class="opacity-60 text-xs mt-1">Na sua casa · {{ area.name }}<span v-if="travelFee > 0"> · deslocamento {{ formatMoney(travelFee) }}</span></p>
                    <p v-if="location && !atHome" class="opacity-60 text-xs mt-1 flex items-start gap-1.5">
                        <svg class="w-3.5 h-3.5 shrink-0 mt-px" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 21s7-5.6 7-11a7 7 0 1 0-14 0c0 5.4 7 11 7 11Z" />
                            <circle cx="12" cy="10" r="2.5" />
                        </svg>
                        <span>{{ location.name }}<span v-if="location.address"> · {{ location.address }}</span></span>
                    </p>
                    <p v-if="quote && quote.discount > 0" class="mt-2" data-promotion-price>
                        <span class="text-sm line-through opacity-60 mr-1.5">{{ formatMoney(Number(service?.price || 0) + travelFee) }}</span>
                        <span class="text-lg font-bold">{{ formatMoney(Number(service?.price || 0) - quote.discount + travelFee) }}</span>
                        <span class="block text-xs opacity-80 mt-0.5">{{ quote.promotion }}: -{{ formatMoney(quote.discount) }}</span>
                    </p>
                    <p v-else class="text-lg font-bold mt-2">{{ service?.price === null || service?.price === undefined ? formatPrice(service?.price) : formatMoney(Number(service.price) + travelFee) }}</p>
                </div>

                <form id="booking-form" @submit.prevent="submit" class="space-y-4">
                    <div>
                        <label for="booking-name" class="block text-xs font-semibold text-zinc-500 mb-1.5">Nome completo</label>
                        <input
                            id="booking-name"
                            v-model="form.customer_name"
                            type="text"
                            autocomplete="name"
                            class="w-full rounded-2xl bg-zinc-50 px-4 py-3.5 text-[15px] text-zinc-900 placeholder-zinc-300 brand-ring transition"
                            placeholder="Como podemos te chamar?"
                        />
                        <p v-if="form.errors.customer_name" role="alert" class="text-sm text-red-600 mt-1.5">{{ form.errors.customer_name }}</p>
                    </div>

                    <div>
                        <label for="booking-phone" class="block text-xs font-semibold text-zinc-500 mb-1.5">Telefone / WhatsApp</label>
                        <PhoneInput id="booking-phone" v-model="form.customer_phone" variant="public" />
                        <p v-if="form.errors.customer_phone" role="alert" class="text-sm text-red-600 mt-1.5">{{ form.errors.customer_phone }}</p>
                    </div>

                    <div>
                        <label for="booking-email" class="block text-xs font-semibold text-zinc-500 mb-1.5">E-mail <span class="font-normal text-zinc-600">(opcional)</span></label>
                        <input
                            id="booking-email"
                            v-model="form.customer_email"
                            type="email"
                            autocomplete="email"
                            class="w-full rounded-2xl bg-zinc-50 px-4 py-3.5 text-[15px] text-zinc-900 placeholder-zinc-300 brand-ring transition"
                            placeholder="voce@email.com"
                        />
                        <p v-if="form.errors.customer_email" role="alert" class="text-sm text-red-600 mt-1.5">{{ form.errors.customer_email }}</p>
                    </div>

                    <template v-if="atHome">
                        <div>
                            <label for="home-address" class="block text-xs font-semibold text-zinc-500 mb-1.5">Endereço do atendimento</label>
                            <input
                                id="home-address"
                                v-model="form.address"
                                type="text"
                                maxlength="160"
                                autocomplete="street-address"
                                class="w-full rounded-2xl bg-zinc-50 px-4 py-3.5 text-[15px] text-zinc-900 placeholder-zinc-300 brand-ring transition"
                                placeholder="Rua, número e complemento"
                                data-home-address
                            />
                            <p v-if="form.errors.address" role="alert" class="text-sm text-red-600 mt-1.5">{{ form.errors.address }}</p>
                        </div>
                        <div>
                            <label for="home-reference" class="block text-xs font-semibold text-zinc-500 mb-1.5">Ponto de referência <span class="font-normal text-zinc-600">(opcional)</span></label>
                            <input
                                id="home-reference"
                                v-model="form.address_reference"
                                type="text"
                                maxlength="80"
                                class="w-full rounded-2xl bg-zinc-50 px-4 py-3.5 text-[15px] text-zinc-900 placeholder-zinc-300 brand-ring transition"
                                placeholder="Ex.: portão azul, interfone 42"
                            />
                        </div>
                    </template>

                    <div>
                        <label for="booking-notes" class="block text-xs font-semibold text-zinc-500 mb-1.5">Observações <span class="font-normal text-zinc-600">(opcional)</span></label>
                        <textarea
                            id="booking-notes"
                            v-model="form.notes"
                            rows="3"
                            class="w-full rounded-2xl bg-zinc-50 px-4 py-3.5 text-[15px] text-zinc-900 placeholder-zinc-300 brand-ring transition resize-none"
                            placeholder="Algo que a gente precise saber?"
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
                    <p v-if="form.errors.location_id" role="alert" class="text-sm text-red-600">{{ form.errors.location_id }}</p>
                    <p v-if="form.errors.service_area_id" role="alert" class="text-sm text-red-600">{{ form.errors.service_area_id }}</p>
                    <div class="absolute -left-[9999px] h-px w-px overflow-hidden" aria-hidden="true">
                        <label>Site<input v-model="form.website" type="text" name="website" tabindex="-1" autocomplete="off" /></label>
                    </div>
                </form>
            </section>
        </template>

        <template #footer>
            <div
                v-if="visibleServices.length && step > 1"
                class="sticky bottom-0 glass px-5 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))]"
            >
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
                    form="booking-form"
                    :disabled="form.processing"
                    class="w-full py-4 rounded-2xl text-[15px] font-bold transition-opacity active:opacity-80 disabled:opacity-40"
                    :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
                >
                    {{ form.processing ? 'Confirmando...' : 'Confirmar agendamento' }}
                </button>

                <p class="text-xs text-zinc-600 text-center mt-3 leading-relaxed">
                    Seus dados são usados para este atendimento, e este aparelho passa a lembrar de você.
                    <a href="/privacidade" target="_blank" rel="noopener" class="underline hover:text-zinc-600">Como tratamos seus dados</a>.
                </p>
            </div>
        </template>

        <ClubOffer :plans="clubOffer" :business-name="businessName" @close="clubOffer = null" />
    </PublicLayout>
</template>
