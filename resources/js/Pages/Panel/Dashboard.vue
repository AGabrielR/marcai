<script setup>
import RefreshButton from '@/Components/RefreshButton.vue'
import KpiStrip from '@/Components/KpiStrip.vue'
import { computed, nextTick, ref } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import StatusBadge from '@/Components/StatusBadge.vue'
import AppointmentDetails from '@/Components/AppointmentDetails.vue'
import HorizontalScroll from '@/Components/HorizontalScroll.vue'
import { readableOn } from '@/contrast'
import { confirmCancel } from '@/cancel'
import OnboardingSteps from './Partials/OnboardingSteps.vue'
import WeekSummary from './Partials/WeekSummary.vue'

const props = defineProps({
    agenda: { type: Object, required: true },
    metrics: { type: Object, default: () => ({}) },
    navigation: { type: Object, required: true },
    week: { type: Array, default: () => [] },
    locations: { type: Array, default: () => [] },
    selectedLocation: { type: Number, default: null },
    professionals: { type: Array, default: () => [] },
    selectedProfessional: { type: Number, default: null },
    onboarding: { type: Object, default: null },
    weekSummary: { type: Object, default: null },
})

const page = usePage()
const details = ref(null)
const labels = computed(() => page.props.tenant?.labels || {})
const isOrders = computed(() => page.props.tenant?.sells_products === true)

const weekdayNames = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb']

const openMenu = ref(null)
const menuUp = ref(true)

function menuItems(root) {
    return [...root.querySelectorAll('[role=menuitem]')]
}

async function toggleMenu(id, event) {
    const trigger = event.currentTarget

    menuUp.value = trigger.getBoundingClientRect().top > 220

    const opening = openMenu.value !== id

    openMenu.value = opening ? id : null

    if (opening) {
        await nextTick()
        menuItems(trigger.parentElement)[0]?.focus()
    }
}

function closeMenu(event) {
    const trigger = event.currentTarget.querySelector('[data-more-actions]')

    openMenu.value = null
    trigger?.focus()
}

function menuKey(event) {
    const items = menuItems(event.currentTarget)
    const index = items.indexOf(document.activeElement)
    const target = { ArrowDown: items[(index + 1) % items.length], ArrowUp: items[(index - 1 + items.length) % items.length], Home: items[0], End: items[items.length - 1] }[event.key]

    if (target) {
        event.preventDefault()
        target.focus()
    }
}

function menuFocusOut(event) {
    if (openMenu.value !== null && !event.currentTarget.contains(event.relatedTarget)) {
        openMenu.value = null
    }
}

function runFromMenu(appointment, status, event) {
    const trigger = event.currentTarget.closest('[data-more-wrapper]')?.querySelector('[data-more-actions]')

    openMenu.value = null
    trigger?.focus()
    updateStatus(appointment, status)
}

const openClasses = ref(new Set())

function toggleClass(time) {
    const next = new Set(openClasses.value)
    next.has(time) ? next.delete(time) : next.add(time)
    openClasses.value = next
}

function visibleAppointments(row) {
    return openClasses.value.has(row.time) ? row.appointments : row.appointments.filter((appointment) => !appointment.in_class)
}

function classCount(row) {
    return row.appointments.filter((appointment) => appointment.in_class).length
}

const FREE_RUN_MIN = 3
const openRuns = ref(new Set())

function toggleRun(key) {
    const next = new Set(openRuns.value)
    next.has(key) ? next.delete(key) : next.add(key)
    openRuns.value = next
}

const entries = computed(() => {
    const out = []
    let run = []

    const flush = () => {
        if (run.length >= FREE_RUN_MIN) {
            out.push({ type: 'run', key: `run-${run[0].time}`, rows: run, start: run[0].time, end: run[run.length - 1].time })
        } else {
            run.forEach((row) => out.push({ type: 'row', key: row.time, row }))
        }
        run = []
    }

    for (const row of props.agenda.rows || []) {
        if (!props.agenda.is_orders && !row.travel && !row.appointments.length) {
            run.push(row)
        } else {
            flush()
            out.push({ type: 'row', key: row.time, row })
        }
    }

    flush()

    return out
})

const shortCards = computed(() => [
    { label: 'Hoje', value: props.metrics.today ?? 0 },
    { label: 'A confirmar', value: props.metrics.pending ?? 0 },
    { label: 'Próximos', value: props.metrics.upcoming ?? 0 },
])

const cards = computed(() => [
    { label: isOrders.value ? 'Pedidos hoje' : 'Agendamentos hoje', value: props.metrics.today ?? 0 },
    { label: 'Aguardando confirmação', value: props.metrics.pending ?? 0 },
    { label: isOrders.value ? 'Próximos pedidos' : 'Próximos agendamentos', value: props.metrics.upcoming ?? 0 },
    { label: isOrders.value ? 'Produtos ativos' : 'Serviços ativos', value: props.metrics.services ?? 0 },
])

const formattedDate = computed(() => {
    const [year, month, day] = props.agenda.date.split('-')
    return `${day}/${month}/${year}`
})

function navigate(params) {
    router.get(
        '/painel/dashboard',
        {
            date: params.date ?? props.agenda.date,
            location: params.location ?? props.selectedLocation ?? undefined,
            professional: params.professional ?? props.selectedProfessional ?? undefined,
        },
        { preserveState: false }
    )
}

function goToDate(date) {
    navigate({ date })
}

function goToLocation(locationId) {
    navigate({ location: locationId, professional: null })
}

function goToProfessional(professionalId) {
    navigate({ professional: professionalId })
}

function updateStatus(appointment, status) {
    if (status === 4 && !confirmCancel(appointment.customer_name, isOrders.value ? 'pedido' : 'agendamento')) {
        return
    }

    router.patch(`/painel/agendamentos/${appointment.id}`, { status, notes: appointment.notes }, { preserveScroll: true })
}

function newAppointmentUrl(row) {
    const params = new URLSearchParams({ date: props.agenda.date, time: row.time })

    if (props.selectedLocation) {
        params.set('location', props.selectedLocation)
    }

    if (props.selectedProfessional) {
        params.set('professional', props.selectedProfessional)
    }

    return `/painel/agendamentos/novo?${params.toString()}`
}
</script>

<template>
    <Head :title="labels.agenda || 'Agenda do dia'" />

    <PanelLayout :title="labels.agenda || 'Agenda do dia'" :subtitle="formattedDate">
        <template #actions>
            <div class="hidden sm:flex items-center gap-1.5">
                <RefreshButton :only="['agenda', 'metrics']" />
            </div>
            <div class="hidden sm:flex items-center gap-1.5">
                <button
                    type="button"
                    @click="goToDate(navigation.previous)"
                    title="Dia anterior"
                    class="p-2 rounded-lg border border-zinc-300 text-zinc-500 brand-hover transition-colors"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m15 19-7-7 7-7" />
                    </svg>
                </button>
                <button
                    type="button"
                    @click="goToDate(navigation.today)"
                    class="px-4 py-2 rounded-lg border border-zinc-300 text-sm font-semibold text-zinc-600 brand-hover transition-colors"
                >
                    Hoje
                </button>
                <button
                    type="button"
                    @click="goToDate(navigation.next)"
                    title="Próximo dia"
                    class="p-2 rounded-lg border border-zinc-300 text-zinc-500 brand-hover transition-colors"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" />
                    </svg>
                </button>
            </div>
        </template>

        <OnboardingSteps v-if="onboarding" :onboarding="onboarding" />

        <KpiStrip :items="shortCards">
            <RefreshButton :only="['agenda', 'metrics']" />
        </KpiStrip>

        <div class="hidden sm:grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mb-6">
            <div v-for="card in cards" :key="card.label" class="surface-row px-4 sm:px-5 py-4">
                <p class="text-xl sm:text-2xl font-bold text-zinc-800">{{ card.value }}</p>
                <p class="text-xs text-zinc-500 mt-0.5">{{ card.label }}</p>
            </div>
        </div>

        <HorizontalScroll v-if="professionals.length" class="mb-4" inner-class="flex gap-2 pb-1">
            <button
                v-for="person in professionals"
                :key="person.id"
                type="button"
                :data-active="selectedProfessional === person.id"
                :aria-pressed="selectedProfessional === person.id"
                @click="goToProfessional(person.id)"
                class="flex items-center gap-2 px-3 py-2 rounded-xl border text-sm font-semibold transition-all whitespace-nowrap shrink-0"
                :class="selectedProfessional === person.id
                    ? 'border-transparent'
                    : 'bg-white border-zinc-200 text-zinc-600 hover:border-zinc-300'"
                :style="selectedProfessional === person.id
                    ? { backgroundColor: person.color, color: readableOn(person.color) }
                    : {}"
            >
                <img
                    v-if="person.photo_url"
                    :src="person.photo_url"
                    :alt="`Foto de ${person.name}`"
                    class="w-6 h-6 rounded-lg object-cover shrink-0"
                />
                <span
                    v-else
                    class="w-6 h-6 rounded-lg flex items-center justify-center text-xs font-bold shrink-0"
                    :style="selectedProfessional === person.id
                        ? { backgroundColor: 'color-mix(in srgb, currentColor 22%, transparent)' }
                        : { backgroundColor: person.color, color: readableOn(person.color) }"
                >
                    {{ person.name.charAt(0).toUpperCase() }}
                </span>
                {{ person.name }}
            </button>
        </HorizontalScroll>

        <HorizontalScroll v-if="locations.length" class="mb-5 w-fit max-w-full" inner-class="flex gap-1 surface-quiet p-1 rounded-full">
            <button
                v-for="item in locations"
                :key="item.id"
                type="button"
                :data-active="selectedLocation === item.id"
                :aria-pressed="selectedLocation === item.id"
                @click="goToLocation(item.id)"
                class="px-4 py-2 text-sm font-semibold rounded-full transition-all whitespace-nowrap shrink-0"
                :class="selectedLocation === item.id ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
            >
                {{ item.name }}
            </button>
        </HorizontalScroll>

        <div class="flex items-center gap-1.5 sm:gap-2 mb-6">
            <button
                type="button"
                @click="goToDate(navigation.previous)"
                title="Dia anterior"
                aria-label="Dia anterior"
                class="sm:hidden w-8 h-11 shrink-0 flex items-center justify-center rounded-xl border border-zinc-300 text-zinc-500 brand-hover transition-colors"
            >
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m15 19-7-7 7-7" />
                </svg>
            </button>
            <HorizontalScroll class="flex-1" inner-class="flex gap-1.5 sm:gap-2 py-0.5">
            <button
                v-for="day in week"
                :key="day.date"
                type="button"
                :data-active="day.date === agenda.date"
                :aria-pressed="day.date === agenda.date"
                @click="goToDate(day.date)"
                class="flex flex-col items-center gap-0.5 shrink-0 min-w-12 px-2.5 sm:min-w-16 sm:px-4 py-2.5 sm:py-3 rounded-2xl border transition-all"
                :class="day.date === agenda.date
                    ? 'border-transparent'
                    : 'bg-white border-zinc-200 text-zinc-600 hover:border-zinc-300'"
                :style="day.date === agenda.date
                    ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }
                    : {}"
            >
                <span class="text-xs font-semibold opacity-80">{{ weekdayNames[day.weekday] }}</span>
                <span class="text-lg font-bold leading-none">{{ day.day }}</span>
            </button>
            </HorizontalScroll>
            <button
                type="button"
                @click="goToDate(navigation.next)"
                title="Próximo dia"
                aria-label="Próximo dia"
                class="sm:hidden w-8 h-11 shrink-0 flex items-center justify-center rounded-xl border border-zinc-300 text-zinc-500 brand-hover transition-colors"
            >
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" />
                </svg>
            </button>
            <button
                type="button"
                @click="goToDate(navigation.today)"
                class="sm:hidden h-11 px-2.5 shrink-0 rounded-xl border border-zinc-300 text-xs font-semibold text-zinc-600 brand-hover transition-colors"
            >
                Hoje
            </button>
        </div>

        <div v-if="agenda.closed" class="text-center py-20 surface">
            <div class="w-16 h-16 brand-soft rounded-2xl flex items-center justify-center mx-auto mb-4">
                <svg class="w-8 h-8 brand-text" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                </svg>
            </div>
            <p class="text-lg font-semibold text-zinc-700">Fechado neste dia</p>
            <p class="text-sm text-zinc-500 mt-1">Configure os horários de funcionamento em Configurações.</p>
        </div>

        <div v-else class="space-y-2">
            <template v-for="entry in entries" :key="entry.key">
            <div v-if="entry.type === 'run'" class="surface-row px-4 sm:px-5 py-3" data-free-run>
                <div class="flex items-center gap-3 sm:gap-4">
                    <div class="w-14 sm:w-16 shrink-0">
                        <p class="text-sm font-bold text-zinc-700">{{ entry.start }}</p>
                    </div>
                    <button
                        type="button"
                        @click="toggleRun(entry.key)"
                        :aria-expanded="openRuns.has(entry.key)"
                        class="min-w-0 flex-1 flex items-center gap-2 text-left text-sm text-zinc-600 py-1.5"
                    >
                        <span class="break-words min-w-0">{{ entry.rows.length }} livres até {{ entry.end }}</span>
                        <svg class="w-4 h-4 shrink-0 transition-transform" :class="openRuns.has(entry.key) ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
                        </svg>
                    </button>
                    <Link
                        :href="newAppointmentUrl(entry.rows[0])"
                        class="px-3 py-2.5 sm:py-1.5 rounded-lg text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50 transition-colors shrink-0"
                    >
                        Agendar
                    </Link>
                </div>
            </div>
            <div
                v-for="row in (entry.type === 'run' ? (openRuns.has(entry.key) ? entry.rows : []) : [entry.row])"
                :key="row.time"
                class="surface-row px-4 sm:px-5 py-4"
                :class="[row.appointments.length ? 'border-zinc-200 hover:shadow-sm' : 'border-dashed border-zinc-200', row.travel ? 'travel-row' : '']"
                :data-travel-row="row.travel ? 'true' : null"
            >
                <div class="flex items-center gap-3 sm:gap-4">
                    <div class="w-14 sm:w-16 shrink-0">
                        <p class="text-sm font-bold text-zinc-700">{{ row.time }}</p>
                    </div>

                    <p v-if="row.travel" class="text-sm text-zinc-600 break-words min-w-0">
                        <span class="font-semibold">Deslocamento</span>
                        <span v-if="row.travel.area"> até {{ row.travel.area }}</span>
                        <span class="text-zinc-500"> · {{ row.travel.customer_name }} às {{ row.travel.starts_at }}</span>
                    </p>

                    <p v-else-if="!row.appointments.length && agenda.is_orders" class="text-sm text-zinc-500">Janela livre</p>

                    <div v-else-if="!row.appointments.length" class="min-w-0 flex-1 flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm text-zinc-500">Livre</p>
                        <Link
                            :href="newAppointmentUrl(row)"
                            class="px-3 py-2.5 sm:py-1.5 rounded-lg text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50 transition-colors"
                            data-book-slot
                        >
                            Agendar
                        </Link>
                    </div>

                    <p v-else-if="agenda.is_orders" class="text-sm font-semibold text-zinc-700">
                        {{ row.appointments.length }} {{ row.appointments.length === 1 ? 'pedido' : 'pedidos' }}
                    </p>

                    <div v-else-if="row.classes?.length" class="min-w-0 flex-1 flex flex-wrap items-center gap-2" data-class-row>
                        <span
                            v-for="item in row.classes"
                            :key="`${item.service}-${item.professional}-${item.location}`"
                            class="text-sm font-semibold text-zinc-700 break-words min-w-0"
                        >
                            Turma {{ item.service }}<span v-if="item.professional" class="font-normal text-zinc-500"> com {{ item.professional }}</span>
                            <span
                                class="ml-1 text-xs font-semibold px-2 py-0.5 rounded-lg"
                                :class="item.remaining === 0 ? 'bg-amber-100 text-amber-700' : 'brand-soft'"
                            >
                                {{ item.enrolled }}/{{ item.capacity }}{{ item.remaining === 0 ? ' · lotada' : '' }}
                            </span>
                        </span>
                        <button
                            type="button"
                            @click="toggleClass(row.time)"
                            class="ml-auto px-3 py-2.5 sm:py-1.5 rounded-lg text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50 shrink-0"
                            data-class-toggle
                        >
                            {{ openClasses.has(row.time) ? 'Esconder' : `Ver ${classCount(row) === 1 ? '1 pessoa' : `${classCount(row)} pessoas`}` }}
                        </button>
                    </div>

                    <span
                        v-if="agenda.is_orders && row.capacity"
                        class="ml-auto text-xs font-semibold px-2.5 py-1 rounded-lg shrink-0"
                        :class="row.remaining === 0 ? 'bg-amber-100 text-amber-700' : 'brand-soft'"
                    >
                        {{ row.remaining === 0 ? 'Lotada' : `${row.remaining} ${row.remaining === 1 ? 'vaga' : 'vagas'}` }}
                    </span>
                </div>

                <div
                    v-for="appointment in visibleAppointments(row)"
                    :key="appointment.id"
                    class="mt-3 pt-3 border-t border-zinc-100 sm:pl-[4.5rem]"
                >
                    <div class="flex items-start gap-3">
                        <div class="w-1.5 self-stretch min-h-10 rounded-full shrink-0" :style="{ backgroundColor: appointment.service?.color || '#a1a1aa' }" />

                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-x-2 gap-y-1 flex-wrap">
                                <p class="font-semibold text-zinc-800 break-words min-w-0">{{ appointment.customer_name }}</p>
                                <StatusBadge :label="appointment.status.label" :color="appointment.status.color" />
                                <button
                                    v-if="appointment.customer_unsure"
                                    type="button"
                                    @click="details = appointment"
                                    class="px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 hover:bg-amber-200"
                                    data-unsure-badge
                                >
                                    Confira para quem é
                                </button>
                                <button
                                    v-if="appointment.customer_notes"
                                    type="button"
                                    @click="details = appointment"
                                    class="px-2 py-0.5 rounded-full text-xs font-semibold brand-soft hover:opacity-80"
                                    data-notes-badge
                                >
                                    Tem observação
                                </button>
                                <span v-if="appointment.fulfillment" class="px-2 py-0.5 rounded-full text-xs font-semibold brand-soft">
                                    {{ appointment.fulfillment.label }}
                                </span>
                                <span v-if="appointment.club" class="px-2 py-0.5 rounded-full text-xs font-semibold brand-soft" :title="appointment.club.plan">
                                    Assinatura
                                </span>
                                <span v-if="appointment.at_home" class="px-2 py-0.5 rounded-full text-xs font-semibold brand-soft">
                                    Na casa do cliente
                                </span>
                            </div>

                            <p v-if="appointment.items.length" class="text-xs text-zinc-600 mt-1 break-words">
                                <span v-for="item in appointment.items" :key="item.id" class="block">{{ item.quantity }}x {{ item.name }}</span>
                            </p>
                            <p v-else class="text-xs text-zinc-600 mt-1 break-words">
                                {{ appointment.service?.name }} · {{ appointment.start_time }} às {{ appointment.end_time }}
                            </p>

                            <p class="text-xs text-zinc-500 mt-0.5">{{ appointment.customer_phone }}</p>
                            <p
                                v-if="appointment.professional || appointment.delivery_address || appointment.location"
                                class="text-xs text-zinc-600 mt-0.5 break-words"
                            >
                                <span v-if="appointment.professional">{{ appointment.professional.name }}</span>
                                <span v-if="appointment.professional && (appointment.delivery_address || appointment.location)"> · </span>
                                <span v-if="appointment.delivery_address">{{ appointment.delivery_address }}</span>
                                <span v-else-if="appointment.location">{{ appointment.location.name }}</span>
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5 mt-3 pt-3 border-t border-zinc-100 sm:pt-0 sm:border-t-0 sm:justify-end">
                        <a
                            v-if="appointment.whatsapp_url"
                            :href="appointment.whatsapp_url"
                            target="_blank"
                            rel="noopener"
                            title="Avisar no WhatsApp"
                            class="flex items-center gap-1.5 px-3 py-2.5 sm:py-1.5 rounded-lg text-xs font-semibold bg-green-50 text-green-700 hover:bg-green-100 transition-colors"
                        >
                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M17.5 14.4c-.3-.2-1.8-.9-2-1-.3-.1-.5-.2-.7.1-.2.3-.8 1-.9 1.2-.2.2-.3.2-.6.1-.3-.2-1.3-.5-2.4-1.5-.9-.8-1.5-1.8-1.7-2.1-.2-.3 0-.5.1-.6l.5-.6c.1-.2.2-.3.3-.5 0-.2 0-.4-.1-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.4s1.1 2.8 1.2 3c.2.2 2.1 3.2 5.1 4.5.7.3 1.3.5 1.7.6.7.2 1.4.2 1.9.1.6-.1 1.8-.7 2-1.5.3-.7.3-1.3.2-1.4-.1-.1-.3-.2-.6-.3ZM12 2a10 10 0 0 0-8.6 15L2 22l5.2-1.4A10 10 0 1 0 12 2Zm0 18.2c-1.6 0-3.1-.4-4.4-1.2l-.3-.2-3.1.8.8-3-.2-.3a8.2 8.2 0 1 1 7.2 3.9Z" />
                            </svg>
                            WhatsApp
                        </a>
                        <button
                            v-if="appointment.status.value === 1"
                            type="button"
                            @click="updateStatus(appointment, 2)"
                            class="px-3 py-2.5 sm:py-1.5 rounded-lg text-xs font-semibold bg-blue-50 text-blue-600 hover:bg-blue-100 transition-colors"
                        >
                            Confirmar
                        </button>
                        <button
                            v-else-if="appointment.status.value === 2"
                            type="button"
                            @click="updateStatus(appointment, 3)"
                            class="px-3 py-2.5 sm:py-1.5 rounded-lg text-xs font-semibold bg-green-50 text-green-600 hover:bg-green-100 transition-colors"
                        >
                            Concluir
                        </button>
                        <div v-if="appointment.status.value !== 4 || appointment.map_url" class="relative" data-more-wrapper @keydown.esc="closeMenu($event)" @keydown="menuKey" @focusout="menuFocusOut">
                            <button
                                type="button"
                                @click="toggleMenu(appointment.id, $event)"
                                :aria-expanded="openMenu === appointment.id"
                                aria-haspopup="menu"
                                :aria-label="`Mais ações de ${appointment.customer_name}`"
                                class="px-3 py-2.5 sm:py-1.5 rounded-lg text-xs font-semibold bg-zinc-100 text-zinc-600 hover:bg-zinc-200 transition-colors"
                                data-more-actions
                            >
                                Mais
                                <svg class="inline w-3.5 h-3.5 -mr-0.5 transition-transform" :class="openMenu === appointment.id ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
                                </svg>
                            </button>
                            <template v-if="openMenu === appointment.id">
                                <div class="fixed inset-0 z-10" @click="openMenu = null" />
                                <div role="menu" :class="menuUp ? 'bottom-full mb-1.5' : 'top-full mt-1.5'" class="absolute right-0 z-20 w-48 rounded-xl bg-white p-1 shadow-lg ring-1 ring-zinc-200" data-more-menu>
                                    <button
                                        v-if="appointment.status.value === 1"
                                        type="button"
                                        role="menuitem"
                                        @click="runFromMenu(appointment, 3, $event)"
                                        class="block w-full text-left px-3 py-2.5 min-h-10 rounded-lg text-sm text-zinc-700 hover:bg-zinc-50 focus-visible:bg-zinc-100 focus:outline-none"
                                    >
                                        Concluir
                                    </button>
                                    <a
                                        v-if="appointment.map_url"
                                        :href="appointment.map_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        role="menuitem"
                                        class="block w-full text-left px-3 py-2.5 min-h-10 rounded-lg text-sm text-zinc-700 hover:bg-zinc-50 focus-visible:bg-zinc-100 focus:outline-none"
                                        data-map-link
                                    >
                                        Abrir no mapa
                                    </a>
                                    <button
                                        v-if="appointment.status.value !== 4"
                                        type="button"
                                        role="menuitem"
                                        @click="runFromMenu(appointment, 4, $event)"
                                        class="block w-full text-left px-3 py-2.5 min-h-10 rounded-lg text-sm text-red-600 hover:bg-red-50 focus-visible:bg-red-50 focus:outline-none"
                                    >
                                        Cancelar
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
            </template>
        </div>

        <WeekSummary v-if="weekSummary" :summary="weekSummary" class="mt-6" />
        <AppointmentDetails :appointment="details" @close="details = null" />
    </PanelLayout>
</template>
