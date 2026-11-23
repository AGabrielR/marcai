<script setup>
import ImageCropper from '@/Components/ImageCropper.vue'
import OnlinePaymentSettings from './Partials/OnlinePaymentSettings.vue'
import HorizontalScroll from '@/Components/HorizontalScroll.vue'
import PasswordForm from '@/Components/PasswordForm.vue'
import ProfilePhotoForm from '@/Components/ProfilePhotoForm.vue'
import { computed, ref } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import TextInput from '@/Components/TextInput.vue'
import NumberInput from '@/Components/NumberInput.vue'
import MoneyInput from '@/Components/MoneyInput.vue'
import ColorPicker from '@/Components/ColorPicker.vue'
import ColorSwap from '@/Components/ColorSwap.vue'
import { readableOn } from '@/contrast'
import { formatMoney } from '@/format'

const props = defineProps({
    settings: { type: Object, required: true },
    appearance: { type: Object, required: true },
    businessHours: { type: Array, default: () => [] },
    timezones: { type: Array, default: () => [] },
    whatsappPlaceholders: { type: Array, default: () => [] },
    whatsappExample: { type: Object, default: () => ({}) },
    whatsappMessages: { type: Array, default: () => [] },
    locationsCount: { type: Number, default: 0 },
    professionalsCount: { type: Number, default: 0 },
    modules: { type: Array, default: () => [] },
    deposit: { type: Object, default: null },
    anyProfessionalRules: { type: Array, default: () => [] },
    bookingWindows: { type: Array, default: () => [] },
    bookingRelease: { type: Object, default: () => ({}) },
    homeService: { type: Object, default: null },
    onlinePayment: { type: Object, default: null },
})

const page = usePage()
const businessName = computed(() => page.props.tenant?.name || 'seu negócio')

const requestedTab = (() => {
    try {
        return new URL(page.url, window.location.origin).searchParams.get('aba')
    } catch {
        return null
    }
})()

const activeTab = ref(['hours', 'schedule', 'home', 'payments', 'whatsapp', 'appearance', 'modules', 'password'].includes(requestedTab) ? requestedTab : 'hours')

const tabs = computed(() => [
    { key: 'hours', label: 'Horários', count: props.businessHours.filter((day) => day.active).length },
    { key: 'schedule', label: 'Agendamento', count: props.settings.slot_interval_minutes },
    ...(props.homeService ? [{ key: 'home', label: 'A domicílio', count: props.homeService.enabled ? props.homeService.areas.length : null }] : []),
    ...(props.onlinePayment ? [{ key: 'payments', label: 'Pagamento online', count: null }] : []),
    { key: 'whatsapp', label: 'WhatsApp', count: null },
    { key: 'appearance', label: 'Aparência', count: null },
    { key: 'modules', label: 'Módulos', count: null },
    { key: 'password', label: 'Foto e senha', count: null },
])

const whatsappPreview = computed(() => {
    const values = { ...props.whatsappExample, '{negocio}': businessName.value }

    return Object.entries(values)
        .reduce((text, [token, value]) => text.split(token).join(value), settingsForm.whatsapp_template || '')
        .replace(/[ \t]{2,}/g, ' ')
        .trim()
})

const areaForm = useForm({ name: '', travel_minutes: '', fee: '' })
const editingArea = ref(null)
const editAreaForm = useForm({ name: '', travel_minutes: '', fee: '' })

function toggleHomeService() {
    router.put('/painel/configuracoes/domicilio', { enabled: !props.homeService.enabled }, { preserveScroll: true })
}

function addArea() {
    areaForm.post('/painel/configuracoes/domicilio/regioes', { preserveScroll: true, onSuccess: () => areaForm.reset() })
}

function startEditArea(area) {
    editingArea.value = area.id
    editAreaForm.clearErrors()
    editAreaForm.name = area.name
    editAreaForm.travel_minutes = area.travel_minutes
    editAreaForm.fee = area.fee ?? ''
}

function saveArea(area) {
    editAreaForm.put(`/painel/configuracoes/domicilio/regioes/${area.id}`, { preserveScroll: true, onSuccess: () => { editingArea.value = null } })
}

function removeArea(area) {
    if (!confirm(`Remover a região ${area.name}? Os agendamentos já marcados continuam como estão.`)) {
        return
    }

    router.delete(`/painel/configuracoes/domicilio/regioes/${area.id}`, { preserveScroll: true })
}

function insertToken(token) {
    settingsForm.whatsapp_template = `${settingsForm.whatsapp_template || ''} ${token}`.trim()
}

const openMessage = ref(null)

function insertMessageToken(key, token) {
    settingsForm.whatsapp_templates[key] = `${settingsForm.whatsapp_templates[key] || ''} ${token}`.trim()
}

function messagePreview(message) {
    const values = { ...message.example, '{negocio}': businessName.value }

    return Object.entries(values).reduce((text, [token, value]) => text.split(token).join(value), settingsForm.whatsapp_templates[message.key] || '')
}

function restoreMessage(message) {
    settingsForm.whatsapp_templates[message.key] = message.default
}

const hoursForm = useForm({
    days: props.businessHours.map((day) => ({
        weekday: day.weekday,
        label: day.label,
        short_label: day.short_label,
        active: day.active,
        ranges: day.ranges.length ? day.ranges.map((range) => ({ ...range })) : [{ opens_at: '09:00', closes_at: '18:00' }],
    })),
})

function openAgendaNow() {
    if (!confirm(`Abrir a agenda de ${props.bookingRelease.month} para os clientes agora?`)) {
        return
    }

    router.post('/painel/configuracoes/abrir-agenda', {}, { preserveScroll: true })
}

const settingsForm = useForm({
    slot_interval_minutes: props.settings.slot_interval_minutes,
    min_notice_minutes: props.settings.min_notice_minutes,
    max_advance_days: props.settings.max_advance_days,
    booking_window: props.settings.booking_window ?? 1,
    release_day: props.settings.release_day ?? 20,
    release_time: props.settings.release_time ?? '09:00',
    release_confirmation: props.settings.release_confirmation ?? false,
    reminder_minutes_before: props.settings.reminder_minutes_before,
    locations_enabled: props.settings.locations_enabled,
    orders_per_window: props.settings.orders_per_window,
    delivery_enabled: props.settings.delivery_enabled,
    delivery_fee: props.settings.delivery_fee,
    professionals_enabled: props.settings.professionals_enabled,
    any_professional_enabled: props.settings.any_professional_enabled ?? true,
    any_professional_rule: props.settings.any_professional_rule ?? 1,
    payment_alerts_enabled: props.settings.payment_alerts_enabled,
    payment_alert_hours: props.settings.payment_alert_hours,
    whatsapp_template: props.settings.whatsapp_template,
    whatsapp_templates: Object.fromEntries(props.whatsappMessages.map((message) => [message.key, message.text])),
    timezone: props.settings.timezone,
    phone: props.settings.phone || '',
    address: props.settings.address || '',
})

const depositForm = useForm({
    manual_deposit_enabled: props.deposit?.manual_deposit_enabled ?? false,
    manual_deposit_type: props.deposit?.manual_deposit_type ?? 'percent',
    manual_deposit_percent: props.deposit?.manual_deposit_percent ?? 30,
    manual_deposit_fixed: props.deposit?.manual_deposit_fixed ?? null,
    manual_deposit_hours: props.deposit?.manual_deposit_hours ?? 2,
    pix_key: props.deposit?.pix_key || '',
    pix_name: props.deposit?.pix_name || '',
})

function submitDeposit() {
    depositForm.put('/painel/configuracoes/sinal', { preserveScroll: true })
}

const appearanceForm = useForm({
    primary_color: props.appearance.primary_color,
    secondary_color: props.appearance.secondary_color,
    logo: null,
    remove_logo: false,
})

const logoPreview = ref(props.appearance.logo_url)
const replicateFor = ref(null)

const intervalOptions = [10, 15, 20, 30, 45, 60, 90, 120]
const reminderOptions = [5, 10, 15, 20, 30, 60]
const deliveryOptions = [
    { value: false, label: 'Só retirada' },
    { value: true, label: 'Retirada e entrega' },
]

const windowOptions = [3, 5, 6, 8, 10, 15, 0]

function addRange(day) {
    day.ranges.push({ opens_at: '09:00', closes_at: '18:00' })
}

function removeRange(day, index) {
    day.ranges.splice(index, 1)
}

function toggleDay(day) {
    day.active = !day.active

    if (day.active && day.ranges.length === 0) {
        addRange(day)
    }
}

function replicate(source, targetWeekday) {
    const target = hoursForm.days.find((day) => day.weekday === targetWeekday)

    if (!target || target.weekday === source.weekday) {
        return
    }

    target.active = source.active
    target.ranges = source.ranges.map((range) => ({ ...range }))
}

function replicateAll(source, onlyWeekdays) {
    hoursForm.days.forEach((day) => {
        if (day.weekday === source.weekday) {
            return
        }

        if (onlyWeekdays && (day.weekday === 0 || day.weekday === 6)) {
            return
        }

        day.active = source.active
        day.ranges = source.ranges.map((range) => ({ ...range }))
    })

    replicateFor.value = null
}

function rangeError(dayIndex, rangeIndex, field) {
    return hoursForm.errors[`days.${dayIndex}.ranges.${rangeIndex}.${field}`]
}

function dayError(dayIndex) {
    return hoursForm.errors[`days.${dayIndex}.ranges`]
}

function submitHours() {
    hoursForm
        .transform((data) => ({
            days: data.days.map((day) => ({
                weekday: day.weekday,
                active: day.active,
                ranges: day.active ? day.ranges : [],
            })),
        }))
        .put('/painel/configuracoes/horarios', { preserveScroll: true })
}

function submitSettings() {
    settingsForm.put('/painel/configuracoes', { preserveScroll: true })
}

const modulesForm = useForm({
    modules: Object.fromEntries(props.modules.map((module) => [module.key, module.enabled])),
})

function submitModules() {
    modulesForm.put('/painel/configuracoes/modulos', { preserveScroll: true })
}

const pendingLogo = ref(null)

function onLogoChange(event) {
    pendingLogo.value = event.target.files?.[0] || null
    event.target.value = ''
}

function useLogo(file) {
    pendingLogo.value = null
    appearanceForm.logo = file
    appearanceForm.remove_logo = false
    logoPreview.value = URL.createObjectURL(file)
}

function removeLogo() {
    appearanceForm.logo = null
    appearanceForm.remove_logo = true
    logoPreview.value = null
}

function submitAppearance() {
    appearanceForm.post('/painel/configuracoes/aparencia', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            appearanceForm.logo = null
            appearanceForm.remove_logo = false
        },
    })
}
</script>

<template>
    <Head title="Configurações" />

    <PanelLayout title="Configurações" subtitle="Defina como sua agenda funciona e como ela aparece">
        <HorizontalScroll class="mb-6 w-full sm:w-fit" inner-class="flex gap-1 surface-quiet p-1 rounded-full">
            <button
                v-for="tab in tabs"
                :key="tab.key"
                type="button"
                @click="activeTab = tab.key"
                class="flex items-center gap-2 px-3 sm:px-4 py-2 text-sm font-semibold rounded-full transition-all whitespace-nowrap shrink-0"
                :class="activeTab === tab.key ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
            >
                {{ tab.label }}
                <span
                    v-if="tab.count !== null"
                    class="px-1.5 py-0.5 rounded-md text-xs font-bold"
                    :class="activeTab === tab.key ? 'brand-soft' : 'bg-zinc-200 text-zinc-500'"
                >
                    {{ tab.count }}
                </span>
            </button>
        </HorizontalScroll>

        <form v-show="activeTab === 'hours'" @submit.prevent="submitHours">
            <p class="text-sm text-zinc-500 mb-4">
                Defina abertura e fechamento de cada dia. Use <span class="font-semibold text-zinc-700">Replicar</span>
                para copiar o mesmo horário para outros dias.
            </p>

            <div class="space-y-2.5">
                <div
                    v-for="(day, dayIndex) in hoursForm.days"
                    :key="day.weekday"
                    class="surface-row px-4 sm:px-5 py-4"
                >
                    <div class="flex items-center gap-4 flex-wrap">
                        <button
                            type="button"
                            @click="toggleDay(day)"
                            class="flex items-center gap-3 shrink-0 py-2"
                        >
                            <div class="w-10 h-6 rounded-full transition-colors relative" :class="day.active ? 'bg-green-500' : 'bg-zinc-300'">
                                <div class="absolute top-1 w-4 h-4 bg-white rounded-full shadow transition-all" :class="day.active ? 'left-5' : 'left-1'" />
                            </div>
                            <span class="text-sm font-semibold text-zinc-800 w-28 text-left">{{ day.label }}</span>
                        </button>

                        <span v-if="!day.active" class="text-sm text-zinc-500">Fechado</span>

                        <div v-else class="flex flex-wrap items-center gap-2 flex-1 min-w-0 basis-full sm:basis-auto">
                            <div
                                v-for="(range, rangeIndex) in day.ranges"
                                :key="rangeIndex"
                                class="flex items-center gap-2 bg-zinc-50 border border-zinc-200 rounded-xl px-3 py-2 w-full sm:w-auto min-w-0"
                            >
                                <input
                                    v-model="range.opens_at"
                                    type="time"
                                    aria-label="Abre às"
                                    class="min-w-0 flex-1 sm:flex-none rounded-lg border border-zinc-300 px-2 py-1 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 transition"
                                />
                                <span class="text-xs text-zinc-600">até</span>
                                <input
                                    v-model="range.closes_at"
                                    type="time"
                                    aria-label="Fecha às"
                                    class="min-w-0 flex-1 sm:flex-none rounded-lg border border-zinc-300 px-2 py-1 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 transition"
                                />
                                <button
                                    type="button"
                                    @click="removeRange(day, rangeIndex)"
                                    aria-label="Remover período"
                                    class="p-2 -m-1 rounded-lg text-zinc-500 hover:text-red-500 hover:bg-red-50 transition-colors"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" d="M6 6l12 12M18 6 6 18" />
                                    </svg>
                                </button>
                            </div>

                            <button
                                type="button"
                                @click="addRange(day)"
                                class="px-3 py-2.5 sm:py-1.5 rounded-lg text-xs font-semibold text-zinc-500 border border-dashed border-zinc-300 hover:brand-text hover:brand-border transition-colors"
                            >
                                + Período
                            </button>
                        </div>

                        <button
                            type="button"
                            @click="replicateFor = replicateFor === day.weekday ? null : day.weekday"
                            class="ml-auto px-3 py-2.5 sm:py-1.5 rounded-lg bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:bg-zinc-50 transition-colors shrink-0"
                        >
                            Replicar
                        </button>
                    </div>

                    <div v-if="replicateFor === day.weekday" class="mt-3 pt-3 border-t border-zinc-100 flex flex-wrap items-center gap-2">
                        <span class="text-xs font-semibold text-zinc-600 shrink-0">Copiar este horário para</span>
                        <button
                            v-for="target in hoursForm.days.filter((d) => d.weekday !== day.weekday)"
                            :key="target.weekday"
                            type="button"
                            @click="replicate(day, target.weekday)"
                            class="px-3 py-1 rounded-lg text-xs font-semibold border bg-white text-zinc-500 border-zinc-300 hover:brand-text hover:brand-border transition-all"
                        >
                            {{ target.short_label }}
                        </button>
                        <button
                            type="button"
                            @click="replicateAll(day, true)"
                            class="px-3 py-1 rounded-lg text-xs font-semibold bg-teal-600 text-white border border-teal-600 transition-all"
                        >
                            Seg a Sex
                        </button>
                        <button
                            type="button"
                            @click="replicateAll(day, false)"
                            class="px-3 py-1 rounded-lg text-xs font-semibold bg-zinc-700 text-white border border-zinc-700 transition-all"
                        >
                            Todos os dias
                        </button>
                    </div>

                    <p v-if="dayError(dayIndex)" class="text-sm text-red-600 mt-2">{{ dayError(dayIndex) }}</p>
                    <template v-for="(range, rangeIndex) in day.ranges" :key="`error-${rangeIndex}`">
                        <p v-if="rangeError(dayIndex, rangeIndex, 'closes_at')" class="text-sm text-red-600 mt-1">
                            {{ day.label }}: {{ rangeError(dayIndex, rangeIndex, 'closes_at') }}
                        </p>
                    </template>
                </div>
            </div>

            <button
                type="submit"
                :disabled="hoursForm.processing"
                class="mt-6 px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
            >
                {{ hoursForm.processing ? 'Salvando...' : 'Salvar horários' }}
            </button>
        </form>

        <form v-show="activeTab === 'schedule'" @submit.prevent="submitSettings" class="max-w-3xl">
            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-5">Regras de agendamento</h2>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <InputLabel value="Intervalo entre um agendamento e outro" required />
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="option in intervalOptions"
                                :key="option"
                                type="button"
                                @click="settingsForm.slot_interval_minutes = option"
                                class="px-4 py-2 rounded-xl text-sm font-semibold border transition-all"
                                :class="settingsForm.slot_interval_minutes === option
                                    ? 'brand-solid'
                                    : 'bg-white text-zinc-500 border-zinc-300 hover:border-zinc-400'"
                            >
                                {{ option }} min
                            </button>
                        </div>
                        <p class="text-xs text-zinc-500 mt-2">
                            Esse é o tamanho de cada bloco da sua agenda. Serviços mais longos ocupam vários blocos seguidos.
                        </p>
                        <InputError :message="settingsForm.errors.slot_interval_minutes" />
                    </div>

                    <div>
                        <InputLabel value="Antecedência mínima (minutos)" required />
                        <NumberInput v-model="settingsForm.min_notice_minutes" placeholder="30" suffix="minutos" />
                        <InputError :message="settingsForm.errors.min_notice_minutes" />
                    </div>

                    <div class="sm:col-span-2" data-booking-window>
                        <p class="block text-sm font-semibold text-zinc-700 mb-1.5" id="booking-window">Como a agenda abre para os clientes</p>
                        <div class="grid gap-2 sm:grid-cols-2" role="radiogroup" aria-labelledby="booking-window">
                            <button
                                v-for="window in bookingWindows"
                                :key="window.value"
                                type="button"
                                role="radio"
                                :aria-checked="settingsForm.booking_window === window.value"
                                @click="settingsForm.booking_window = window.value"
                                class="px-4 py-3 rounded-xl border text-left transition-all"
                                :class="settingsForm.booking_window === window.value
                                    ? 'brand-solid'
                                    : 'bg-white text-zinc-600 border-zinc-300 hover:border-zinc-400'"
                            >
                                <span class="block text-sm font-semibold break-words">{{ window.label }}</span>
                                <span class="block text-xs mt-0.5 break-words" :class="settingsForm.booking_window === window.value ? 'opacity-80' : 'text-zinc-500'">{{ window.description }}</span>
                            </button>
                        </div>
                        <p class="text-xs text-zinc-500 mt-1.5">Vale só para a página pública. Pelo painel você agenda qualquer data.</p>
                    </div>

                    <div v-if="settingsForm.booking_window === 1">
                        <InputLabel value="Agendar com até (dias)" required />
                        <NumberInput v-model="settingsForm.max_advance_days" placeholder="60" suffix="dias" />
                        <InputError :message="settingsForm.errors.max_advance_days" />
                    </div>

                    <template v-else>
                        <div>
                            <InputLabel value="O mês seguinte abre no dia" required />
                            <NumberInput v-model="settingsForm.release_day" placeholder="20" :max-digits="2" />
                            <p class="text-xs text-zinc-500 mt-1.5">De 1 a 28. Com 20, dezembro abre em 20 de novembro.</p>
                            <InputError :message="settingsForm.errors.release_day" />
                        </div>

                        <div>
                            <InputLabel value="Às" required />
                            <input
                                v-model="settingsForm.release_time"
                                type="time"
                                class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                            />
                            <p v-if="bookingRelease.other_clock" class="text-xs text-amber-700 mt-1.5" data-release-timezone>Vale no {{ bookingRelease.timezone_label }}, o fuso do negócio, que é diferente do fuso deste aparelho. Confira o campo Fuso horário, logo abaixo.</p>
                            <p v-else class="text-xs text-zinc-500 mt-1.5">Na hora do seu relógio. O cliente de outro fuso vê a hora convertida para a dele.</p>
                            <InputError :message="settingsForm.errors.release_time" />
                        </div>

                        <div class="sm:col-span-2">
                            <InputLabel value="Abrir sozinho ou esperar você confirmar" />
                            <button
                                type="button"
                                @click="settingsForm.release_confirmation = !settingsForm.release_confirmation"
                                :aria-pressed="settingsForm.release_confirmation"
                                class="flex items-center gap-3 px-4 py-2.5 rounded-xl border transition-all w-full"
                                :class="settingsForm.release_confirmation ? 'border-green-300 bg-green-50 text-green-700' : 'border-zinc-300 bg-zinc-50 text-zinc-600'"
                            >
                                <div class="w-10 h-6 rounded-full transition-colors relative" :class="settingsForm.release_confirmation ? 'bg-green-500' : 'bg-zinc-300'">
                                    <div class="absolute top-1 w-4 h-4 bg-white rounded-full shadow transition-all" :class="settingsForm.release_confirmation ? 'left-5' : 'left-1'" />
                                </div>
                                <span class="text-sm font-medium text-left">
                                    {{ settingsForm.release_confirmation ? 'Espera você confirmar' : 'Abre sozinho no dia e hora' }}
                                </span>
                            </button>
                            <p class="text-xs text-zinc-500 mt-2">
                                Esperando a confirmação, você recebe um aviso no celular no dia e o mês só abre quando tocar em Abrir agora. Bom para quem ainda monta a escala.
                            </p>
                        </div>

                        <div v-if="settings.booking_window === 2 && bookingRelease.month" class="sm:col-span-2 surface-sunken rounded-xl px-4 py-3 flex flex-wrap items-center justify-between gap-3" data-release-status>
                            <p class="text-sm text-zinc-700 min-w-0 break-words">
                                Hoje os clientes agendam até <span class="font-semibold">{{ bookingRelease.open_until }}</span>. {{ bookingRelease.notice }}.
                            </p>
                            <button
                                type="button"
                                @click="openAgendaNow"
                                class="px-4 py-2 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50 transition-colors"
                                data-open-agenda
                            >
                                Abrir {{ bookingRelease.month }} agora
                            </button>
                        </div>
                    </template>

                    <div class="sm:col-span-2">
                        <InputLabel value="Avisar quantos minutos antes do atendimento" required />
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="option in reminderOptions"
                                :key="option"
                                type="button"
                                @click="settingsForm.reminder_minutes_before = option"
                                class="px-4 py-2 rounded-xl text-sm font-semibold border transition-all"
                                :class="settingsForm.reminder_minutes_before === option
                                    ? 'brand-solid'
                                    : 'bg-white text-zinc-500 border-zinc-300 hover:border-zinc-400'"
                            >
                                {{ option }} min
                            </button>
                        </div>
                        <p class="text-xs text-zinc-500 mt-2">
                            O aviso aparece aqui no painel em tempo real, com o nome de quem agendou, o serviço e o local.
                        </p>
                        <InputError :message="settingsForm.errors.reminder_minutes_before" />
                    </div>

                    <div>
                        <InputLabel value="Fuso horário" required />
                        <select
                            v-model="settingsForm.timezone"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        >
                            <option v-for="zone in timezones" :key="zone" :value="zone">{{ zone }}</option>
                        </select>
                        <InputError :message="settingsForm.errors.timezone" />
                    </div>

                    <div v-if="!settings.sells_products" class="sm:col-span-2">
                        <InputLabel value="Escolha de unidade no agendamento" />
                        <button
                            type="button"
                            @click="settingsForm.locations_enabled = !settingsForm.locations_enabled"
                            class="flex items-center gap-3 px-4 py-2.5 rounded-xl border transition-all w-full"
                            :class="settingsForm.locations_enabled ? 'border-green-300 bg-green-50 text-green-700' : 'border-zinc-300 bg-zinc-50 text-zinc-600'"
                        >
                            <div class="w-10 h-6 rounded-full transition-colors relative" :class="settingsForm.locations_enabled ? 'bg-green-500' : 'bg-zinc-300'">
                                <div class="absolute top-1 w-4 h-4 bg-white rounded-full shadow transition-all" :class="settingsForm.locations_enabled ? 'left-5' : 'left-1'" />
                            </div>
                            <span class="text-sm font-medium">
                                {{ settingsForm.locations_enabled ? 'Cliente escolhe a unidade' : 'Sem escolha de unidade' }}
                            </span>
                        </button>
                        <p class="text-xs text-zinc-500 mt-2">
                            Com a opção ligada, cada unidade tem a própria agenda: reservar 14:00 numa não ocupa 14:00 na outra.
                            <span v-if="settingsForm.locations_enabled && locationsCount === 0" class="text-red-600 font-semibold">
                                Cadastre ao menos um local em Locais para a escolha aparecer.
                            </span>
                        </p>
                        <InputError :message="settingsForm.errors.locations_enabled" />
                    </div>

                    <div v-if="settings.sells_products" class="sm:col-span-2">
                        <InputLabel value="Pedidos por janela de entrega" required />
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="option in windowOptions"
                                :key="option"
                                type="button"
                                @click="settingsForm.orders_per_window = option"
                                class="px-4 py-2 rounded-xl text-sm font-semibold border transition-all"
                                :class="settingsForm.orders_per_window === option
                                    ? 'brand-solid'
                                    : 'bg-white text-zinc-500 border-zinc-300 hover:border-zinc-400'"
                            >
                                {{ option === 0 ? 'Sem limite' : `${option} pedidos` }}
                            </button>
                        </div>
                        <p class="text-xs text-zinc-500 mt-2">
                            A janela não é exclusiva: várias entregas acontecem no mesmo período. Aqui você diz
                            quantos pedidos consegue dar conta em cada janela.
                        </p>
                        <InputError :message="settingsForm.errors.orders_per_window" />
                    </div>

                    <div v-if="settings.sells_products" class="sm:col-span-2">
                        <InputLabel value="Como o cliente recebe" />
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="option in deliveryOptions"
                                :key="String(option.value)"
                                type="button"
                                @click="settingsForm.delivery_enabled = option.value"
                                class="px-4 py-2 rounded-xl text-sm font-semibold border transition-all"
                                :class="settingsForm.delivery_enabled === option.value
                                    ? 'brand-solid'
                                    : 'bg-white text-zinc-500 border-zinc-300 hover:border-zinc-400'"
                            >
                                {{ option.label }}
                            </button>
                        </div>
                        <p class="text-xs text-zinc-500 mt-2">
                            Só retirada esconde o endereço de entrega no pedido. Retirada e entrega deixa o
                            cliente escolher.
                        </p>
                        <InputError :message="settingsForm.errors.delivery_enabled" />
                    </div>

                    <div v-if="settings.sells_products && settingsForm.delivery_enabled">
                        <InputLabel value="Taxa de entrega" />
                        <MoneyInput v-model="settingsForm.delivery_fee" placeholder="0,00" />
                        <p class="text-xs text-zinc-500 mt-2">
                            Entra no total do pedido. Deixe em branco ou zerada para entregar sem cobrar.
                        </p>
                        <InputError :message="settingsForm.errors.delivery_fee" />
                    </div>

                    <div v-if="!settings.sells_products" class="sm:col-span-2">
                        <InputLabel value="Agenda por profissional" />
                        <button
                            type="button"
                            @click="settingsForm.professionals_enabled = !settingsForm.professionals_enabled"
                            class="flex items-center gap-3 px-4 py-2.5 rounded-xl border transition-all w-full"
                            :class="settingsForm.professionals_enabled ? 'border-green-300 bg-green-50 text-green-700' : 'border-zinc-300 bg-zinc-50 text-zinc-600'"
                        >
                            <div class="w-10 h-6 rounded-full transition-colors relative" :class="settingsForm.professionals_enabled ? 'bg-green-500' : 'bg-zinc-300'">
                                <div class="absolute top-1 w-4 h-4 bg-white rounded-full shadow transition-all" :class="settingsForm.professionals_enabled ? 'left-5' : 'left-1'" />
                            </div>
                            <span class="text-sm font-medium text-left">
                                {{ settingsForm.professionals_enabled ? 'Cada profissional tem sua agenda' : 'Agenda única do negócio' }}
                            </span>
                        </button>
                        <p class="text-xs text-zinc-500 mt-2">
                            Cinco barbeiros na mesma unidade? Ligue aqui e cada um recebe a própria agenda.
                            <span v-if="settingsForm.professionals_enabled && professionalsCount === 0" class="text-red-600 font-semibold">
                                Cadastre ao menos um profissional para a escolha aparecer.
                            </span>
                        </p>
                        <InputError :message="settingsForm.errors.professionals_enabled" />
                    </div>

                    <div v-if="settingsForm.professionals_enabled" class="sm:col-span-2" data-any-professional-settings>
                        <InputLabel value="Agendar sem escolher profissional" />
                        <button
                            type="button"
                            @click="settingsForm.any_professional_enabled = !settingsForm.any_professional_enabled"
                            :aria-pressed="settingsForm.any_professional_enabled"
                            class="flex items-center gap-3 px-4 py-2.5 rounded-xl border transition-all w-full"
                            :class="settingsForm.any_professional_enabled ? 'border-green-300 bg-green-50 text-green-700' : 'border-zinc-300 bg-zinc-50 text-zinc-600'"
                        >
                            <div class="w-10 h-6 rounded-full transition-colors relative" :class="settingsForm.any_professional_enabled ? 'bg-green-500' : 'bg-zinc-300'">
                                <div class="absolute top-1 w-4 h-4 bg-white rounded-full shadow transition-all" :class="settingsForm.any_professional_enabled ? 'left-5' : 'left-1'" />
                            </div>
                            <span class="text-sm font-medium text-left">
                                {{ settingsForm.any_professional_enabled ? 'O cliente pode escolher "Sem preferência"' : 'O cliente sempre escolhe o profissional' }}
                            </span>
                        </button>
                        <p class="text-xs text-zinc-500 mt-2">
                            Com "Sem preferência", a página mostra os horários livres de toda a equipe e o sistema escolhe quem atende. Aparece quando há dois ou mais profissionais.
                        </p>
                        <InputError :message="settingsForm.errors.any_professional_enabled" />
                    </div>

                    <div v-if="settingsForm.professionals_enabled && settingsForm.any_professional_enabled" class="sm:col-span-2">
                        <p class="block text-sm font-semibold text-zinc-700 mb-1.5" id="any-professional-rule">Quem recebe o agendamento sem preferência</p>
                        <div class="grid gap-2 sm:grid-cols-3" role="radiogroup" aria-labelledby="any-professional-rule">
                            <button
                                v-for="rule in anyProfessionalRules"
                                :key="rule.value"
                                type="button"
                                role="radio"
                                :aria-checked="settingsForm.any_professional_rule === rule.value"
                                @click="settingsForm.any_professional_rule = rule.value"
                                class="px-4 py-3 rounded-xl border text-left transition-all"
                                :class="settingsForm.any_professional_rule === rule.value
                                    ? 'brand-solid'
                                    : 'bg-white text-zinc-600 border-zinc-300 hover:border-zinc-400'"
                                data-any-professional-rule
                            >
                                <span class="block text-sm font-semibold break-words">{{ rule.label }}</span>
                                <span class="block text-xs mt-0.5 break-words" :class="settingsForm.any_professional_rule === rule.value ? 'opacity-80' : 'text-zinc-500'">{{ rule.description }}</span>
                            </button>
                        </div>
                        <p class="text-xs text-zinc-500 mt-1.5">Empate segue a ordem de exibição dos profissionais. No painel, "Qualquer profissional" usa a mesma regra.</p>
                        <InputError :message="settingsForm.errors.any_professional_rule" />
                    </div>

                    <div class="sm:col-span-2">
                        <InputLabel value="Avisar sobre pedidos entregues sem pagamento" />
                        <button
                            type="button"
                            @click="settingsForm.payment_alerts_enabled = !settingsForm.payment_alerts_enabled"
                            class="flex items-center gap-3 px-4 py-2.5 rounded-xl border transition-all w-full"
                            :class="settingsForm.payment_alerts_enabled ? 'border-green-300 bg-green-50 text-green-700' : 'border-zinc-300 bg-zinc-50 text-zinc-600'"
                        >
                            <div class="w-10 h-6 rounded-full transition-colors relative" :class="settingsForm.payment_alerts_enabled ? 'bg-green-500' : 'bg-zinc-300'">
                                <div class="absolute top-1 w-4 h-4 bg-white rounded-full shadow transition-all" :class="settingsForm.payment_alerts_enabled ? 'left-5' : 'left-1'" />
                            </div>
                            <span class="text-sm font-medium text-left">
                                {{ settingsForm.payment_alerts_enabled ? 'Aviso diário do que está a receber' : 'Sem aviso de cobrança' }}
                            </span>
                        </button>
                        <InputError :message="settingsForm.errors.payment_alerts_enabled" />
                    </div>

                    <div v-if="settingsForm.payment_alerts_enabled" class="sm:col-span-2">
                        <InputLabel value="Esperar quanto tempo antes de avisar" />
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="option in [2, 6, 12, 24, 48, 72]"
                                :key="option"
                                type="button"
                                @click="settingsForm.payment_alert_hours = option"
                                class="px-4 py-2.5 rounded-xl text-sm font-semibold border transition-all"
                                :class="settingsForm.payment_alert_hours === option
                                    ? 'brand-solid'
                                    : 'bg-white text-zinc-600 border-zinc-300 hover:border-zinc-400'"
                            >
                                {{ option }}h
                            </button>
                        </div>
                        <p class="text-xs text-zinc-500 mt-1.5">
                            Contado a partir do momento em que o pedido foi marcado como concluído.
                        </p>
                        <InputError :message="settingsForm.errors.payment_alert_hours" />
                    </div>

                    <div>
                        <InputLabel value="Telefone de contato" />
                        <TextInput v-model="settingsForm.phone" />
                        <InputError :message="settingsForm.errors.phone" />
                    </div>

                    <div class="sm:col-span-2">
                        <InputLabel value="Endereço" />
                        <TextInput v-model="settingsForm.address" />
                        <InputError :message="settingsForm.errors.address" />
                    </div>
                </div>
            </section>

            <button
                type="submit"
                :disabled="settingsForm.processing"
                class="mt-6 px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
            >
                {{ settingsForm.processing ? 'Salvando...' : 'Salvar configurações' }}
            </button>
        </form>

        <form v-if="deposit" v-show="activeTab === 'schedule'" @submit.prevent="submitDeposit" class="surface p-5 sm:p-6 mt-6 space-y-5" data-deposit-settings>
            <div>
                <h2 class="text-sm font-bold text-zinc-800">Sinal por Pix para reservar</h2>
                <p class="text-xs text-zinc-500 mt-1">
                    Quem {{ settings.sells_products ? 'faz o pedido' : 'agenda' }} pelo seu link vê a sua chave Pix e o valor do sinal, e manda o comprovante.
                    O horário fica reservado até o prazo; você confere no banco e confirma. Sem comprovante no prazo, ele volta a ficar livre.
                </p>
                <p v-if="deposit.online_active" class="text-xs text-amber-700 mt-2">
                    O Pix pelo site (Mercado Pago) está ligado e vale no lugar deste sinal. Para usar o sinal com comprovante, deixe o pagamento online em "Não pedir".
                </p>
            </div>

            <button
                type="button"
                @click="depositForm.manual_deposit_enabled = !depositForm.manual_deposit_enabled"
                class="flex items-center gap-3 px-4 py-2.5 rounded-xl border transition-all w-full"
                :class="depositForm.manual_deposit_enabled ? 'border-green-300 bg-green-50 text-green-700' : 'border-zinc-300 bg-zinc-50 text-zinc-600'"
                data-deposit-toggle
            >
                <div class="w-10 h-6 rounded-full transition-colors relative shrink-0" :class="depositForm.manual_deposit_enabled ? 'bg-green-500' : 'bg-zinc-300'">
                    <div class="absolute top-1 w-4 h-4 bg-white rounded-full shadow transition-all" :class="depositForm.manual_deposit_enabled ? 'left-5' : 'left-1'" />
                </div>
                <span class="text-sm font-medium text-left">{{ depositForm.manual_deposit_enabled ? 'Pedir sinal para reservar' : 'Sem sinal: reserva na hora' }}</span>
            </button>

            <div v-if="depositForm.manual_deposit_enabled" class="grid gap-5 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <InputLabel value="Valor do sinal" />
                    <div class="flex flex-wrap gap-2 mb-2">
                        <button
                            v-for="option in [{ value: 'percent', label: 'Porcentagem do valor' }, { value: 'fixed', label: 'Valor fixo' }]"
                            :key="option.value"
                            type="button"
                            @click="depositForm.manual_deposit_type = option.value"
                            class="px-4 py-2.5 rounded-xl text-sm font-semibold border transition-all"
                            :class="depositForm.manual_deposit_type === option.value ? 'brand-solid' : 'bg-white text-zinc-600 border-zinc-300 hover:border-zinc-400'"
                        >
                            {{ option.label }}
                        </button>
                    </div>
                    <NumberInput v-if="depositForm.manual_deposit_type === 'percent'" v-model="depositForm.manual_deposit_percent" placeholder="30" suffix="% do valor" :max-digits="3" />
                    <MoneyInput v-else v-model="depositForm.manual_deposit_fixed" placeholder="30,00" />
                    <p class="text-xs text-zinc-500 mt-1.5">Nunca passa do valor do {{ settings.sells_products ? 'pedido' : 'atendimento' }}. O que a assinatura cobre não entra na conta.</p>
                    <InputError :message="depositForm.errors.manual_deposit_percent || depositForm.errors.manual_deposit_fixed" />
                </div>

                <div class="sm:col-span-2">
                    <InputLabel value="Prazo para mandar o comprovante" />
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="hours in deposit.hours_options"
                            :key="hours"
                            type="button"
                            @click="depositForm.manual_deposit_hours = hours"
                            class="px-4 py-2.5 rounded-xl text-sm font-semibold border transition-all"
                            :class="depositForm.manual_deposit_hours === hours ? 'brand-solid' : 'bg-white text-zinc-600 border-zinc-300 hover:border-zinc-400'"
                        >
                            {{ hours }}h
                        </button>
                    </div>
                    <p class="text-xs text-zinc-500 mt-1.5">Se o horário for antes disso, o prazo acaba no início dele.</p>
                </div>

                <div>
                    <InputLabel value="Chave Pix" />
                    <TextInput v-model="depositForm.pix_key" placeholder="E-mail, celular, CPF/CNPJ ou chave aleatória" maxlength="140" />
                    <InputError :message="depositForm.errors.pix_key" />
                </div>
                <div>
                    <InputLabel value="Nome que aparece no Pix" />
                    <TextInput v-model="depositForm.pix_name" placeholder="Como aparece no app do banco" maxlength="120" />
                    <InputError :message="depositForm.errors.pix_name" />
                </div>
            </div>

            <button type="submit" :disabled="depositForm.processing" class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60" data-deposit-save>
                {{ depositForm.processing ? 'Salvando...' : 'Salvar sinal' }}
            </button>
        </form>

        <form v-show="activeTab === 'whatsapp'" @submit.prevent="submitSettings" class="max-w-3xl">
            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Lembrete do {{ settings.sells_products ? 'pedido' : 'horário' }}</h2>
                <p class="text-xs text-zinc-500 mb-5">
                    É o texto que abre no WhatsApp quando você toca em <span class="font-semibold">Avisar no WhatsApp</span>
                    na agenda ou no aviso de horário. Você ainda revisa e envia manualmente.
                </p>

                <textarea
                    v-model="settingsForm.whatsapp_template"
                    rows="4"
                    class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                />
                <InputError :message="settingsForm.errors.whatsapp_template" />

                <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mt-5 mb-2">Toque para inserir</p>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="placeholder in whatsappPlaceholders"
                        :key="placeholder.token"
                        type="button"
                        @click="insertToken(placeholder.token)"
                        :title="placeholder.label"
                        class="px-3 py-1.5 rounded-lg text-xs font-semibold font-mono bg-zinc-100 text-zinc-600 hover:bg-zinc-200 transition-colors"
                    >
                        {{ placeholder.token }}
                    </button>
                </div>

                <div class="surface-sunken border-0 p-4 mt-5">
                    <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-2">Pré-visualização</p>
                    <div class="rounded-2xl bg-green-50 px-4 py-3 max-w-sm">
                        <p class="text-sm text-zinc-800 whitespace-pre-line">{{ whatsappPreview || 'Escreva a mensagem acima.' }}</p>
                    </div>
                </div>
            </section>

            <section v-if="whatsappMessages.length" class="surface p-5 sm:p-6 mt-6" data-whatsapp-messages>
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Outras mensagens</h2>
                <p class="text-xs text-zinc-500 mb-4">
                    As mensagens prontas de cobrança, remarcação, assinatura e orçamento. Toque para abrir e mudar o texto; em branco, vale o padrão.
                </p>

                <div class="space-y-2">
                    <div v-for="message in whatsappMessages" :key="message.key" class="surface-quiet" :data-whatsapp-message="message.key">
                        <button
                            type="button"
                            @click="openMessage = openMessage === message.key ? null : message.key"
                            class="w-full flex items-center justify-between gap-3 px-4 py-3 text-left"
                        >
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-zinc-800 break-words">{{ message.label }}</span>
                                <span class="block text-xs text-zinc-500 break-words">{{ message.hint }}</span>
                            </span>
                            <span class="shrink-0 text-xs font-semibold brand-text">{{ openMessage === message.key ? 'Fechar' : 'Editar' }}</span>
                        </button>

                        <div v-if="openMessage === message.key" class="px-4 pb-4">
                            <textarea
                                v-model="settingsForm.whatsapp_templates[message.key]"
                                rows="4"
                                :placeholder="message.default"
                                class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                            />
                            <InputError :message="settingsForm.errors[`whatsapp_templates.${message.key}`]" />

                            <div class="flex flex-wrap gap-2 mt-3">
                                <button
                                    v-for="placeholder in message.placeholders"
                                    :key="placeholder.token"
                                    type="button"
                                    @click="insertMessageToken(message.key, placeholder.token)"
                                    :title="placeholder.label"
                                    class="px-3 py-1.5 rounded-lg text-xs font-semibold font-mono bg-zinc-100 text-zinc-600 hover:bg-zinc-200 transition-colors"
                                >
                                    {{ placeholder.token }}
                                </button>
                                <button
                                    type="button"
                                    @click="restoreMessage(message)"
                                    class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50"
                                >
                                    Voltar ao texto padrão
                                </button>
                            </div>

                            <div class="rounded-2xl bg-green-50 px-4 py-3 mt-3 max-w-sm">
                                <p class="text-sm text-zinc-800 whitespace-pre-line break-words">{{ messagePreview(message) || 'Em branco: vale o texto padrão.' }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <button
                type="submit"
                :disabled="settingsForm.processing"
                class="mt-6 px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
            >
                {{ settingsForm.processing ? 'Salvando...' : 'Salvar mensagens' }}
            </button>
        </form>

        <form v-show="activeTab === 'appearance'" @submit.prevent="submitAppearance" class="max-w-3xl">
            <div class="grid gap-6 lg:grid-cols-2">
                <section class="surface p-5 sm:p-6 space-y-5">
                    <h2 class="text-sm font-bold text-zinc-800">Cores do sistema</h2>

                    <div>
                        <InputLabel value="Cor principal" required />
                        <ColorPicker v-model="appearanceForm.primary_color" />
                        <InputError :message="appearanceForm.errors.primary_color" />
                    </div>

                    <ColorSwap
                        v-model:primary="appearanceForm.primary_color"
                        v-model:secondary="appearanceForm.secondary_color"
                    />

                    <div>
                        <InputLabel value="Cor secundária" required />
                        <ColorPicker v-model="appearanceForm.secondary_color" />
                        <InputError :message="appearanceForm.errors.secondary_color" />
                    </div>
                </section>

                <section class="surface p-5 sm:p-6 space-y-5">
                    <h2 class="text-sm font-bold text-zinc-800">Logotipo</h2>

                    <div class="flex items-center gap-4">
                        <div
                            v-if="!logoPreview"
                            class="w-16 h-16 rounded-2xl flex items-center justify-center text-xl font-bold shrink-0"
                            :style="{ backgroundColor: appearanceForm.primary_color, color: readableOn(appearanceForm.primary_color) }"
                        >
                            ?
                        </div>
                        <img v-else :src="logoPreview" alt="Logotipo" class="w-16 h-16 rounded-2xl object-cover shrink-0" />

                        <div class="flex flex-col gap-2">
                            <label class="px-4 py-2 rounded-xl border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50 cursor-pointer transition-colors">
                                Escolher imagem
                                <input type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="onLogoChange" />
                            </label>
                            <ImageCropper :file="pendingLogo" title="Ajuste o logo" @done="useLogo" @cancel="pendingLogo = null" />
                            <button
                                v-if="logoPreview"
                                type="button"
                                @click="removeLogo"
                                class="px-4 py-2 rounded-xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50 transition-colors"
                            >
                                Remover logotipo
                            </button>
                        </div>
                    </div>
                    <InputError :message="appearanceForm.errors.logo" />

                    <div class="surface-sunken border-0 p-4">
                        <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-2">Pré-visualização</p>
                        <div
                            class="flex items-center gap-3 rounded-xl px-4 py-3"
                            :style="{
                                backgroundColor: appearanceForm.secondary_color,
                                color: readableOn(appearanceForm.secondary_color),
                            }"
                        >
                            <div
                                v-if="!logoPreview"
                                class="w-10 h-10 rounded-xl flex items-center justify-center font-bold shrink-0"
                                :style="{ backgroundColor: appearanceForm.primary_color, color: readableOn(appearanceForm.primary_color) }"
                            >
                                A
                            </div>
                            <img v-else :src="logoPreview" alt="Logotipo" class="w-10 h-10 rounded-xl object-cover shrink-0" />
                            <div>
                                <p class="text-sm font-semibold">Sua agenda</p>
                                <p class="text-xs opacity-60">Página pública de agendamento</p>
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <button
                type="submit"
                :disabled="appearanceForm.processing"
                class="mt-6 px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
            >
                {{ appearanceForm.processing ? 'Salvando...' : 'Salvar aparência' }}
            </button>
        </form>

        <form v-show="activeTab === 'modules'" @submit.prevent="submitModules" class="surface p-5 sm:p-6 space-y-3" data-modules>
            <div>
                <h2 class="text-sm font-bold text-zinc-800">Módulos</h2>
                <p class="text-xs text-zinc-500 mt-1">
                    Desligue o que você não usa: o item some do menu e da sua página. Nada é apagado, e religar volta tudo como estava.
                </p>
            </div>

            <div v-for="module in modules" :key="module.key" class="surface-quiet px-4 py-3" :data-module="module.key">
                <button
                    type="button"
                    @click="modulesForm.modules[module.key] = !modulesForm.modules[module.key]"
                    class="w-full flex items-start gap-3 text-left"
                    :aria-pressed="modulesForm.modules[module.key]"
                >
                    <span class="w-10 h-6 rounded-full transition-colors relative shrink-0 mt-0.5" :class="modulesForm.modules[module.key] ? 'bg-green-500' : 'bg-zinc-300'">
                        <span class="absolute top-1 w-4 h-4 bg-white rounded-full shadow transition-all" :class="modulesForm.modules[module.key] ? 'left-5' : 'left-1'" />
                    </span>
                    <span class="min-w-0">
                        <span class="block text-sm font-semibold text-zinc-800">{{ module.label }}</span>
                        <span class="block text-xs text-zinc-500 mt-0.5">{{ module.description }}</span>
                    </span>
                </button>
                <InputError :message="modulesForm.errors[`modules.${module.key}`]" />
            </div>

            <div class="pt-2">
                <button type="submit" :disabled="modulesForm.processing" class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full disabled:opacity-60">
                    {{ modulesForm.processing ? 'Salvando...' : 'Salvar módulos' }}
                </button>
            </div>
        </form>

        <div v-if="homeService" v-show="activeTab === 'home'" class="grid gap-6 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)] items-start" data-home-service>
            <section class="surface p-5 sm:p-6 space-y-4">
                <button type="button" @click="toggleHomeService" class="w-full flex items-start gap-3 text-left" :aria-pressed="homeService.enabled" data-home-toggle>
                    <span class="w-10 h-6 rounded-full transition-colors relative shrink-0 mt-0.5" :class="homeService.enabled ? 'bg-green-500' : 'bg-zinc-300'">
                        <span class="absolute top-1 w-4 h-4 bg-white rounded-full shadow transition-all" :class="homeService.enabled ? 'left-5' : 'left-1'" />
                    </span>
                    <span class="min-w-0">
                        <span class="block text-sm font-bold text-zinc-800">Atendimento a domicílio</span>
                        <span class="block text-xs text-zinc-500 mt-0.5">As regiões que você atende, com o tempo para chegar em cada uma. Em Serviços, escolha quais são feitos na casa do cliente.</span>
                    </span>
                </button>

                <p v-if="homeService.enabled && !homeService.areas.length" class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800">
                    Cadastre ao menos uma região para a sua página oferecer o atendimento a domicílio.
                </p>

                <div v-for="area in homeService.areas" :key="area.id" class="surface-quiet px-4 py-3" data-area-row>
                    <form v-if="editingArea === area.id" @submit.prevent="saveArea(area)" class="space-y-3">
                        <div class="grid gap-3 sm:grid-cols-3">
                            <div>
                                <InputLabel value="Nome" />
                                <TextInput v-model="editAreaForm.name" class="mt-1 w-full" maxlength="80" placeholder="Ex.: Zona Norte" />
                                <InputError :message="editAreaForm.errors.name" />
                            </div>
                            <div>
                                <InputLabel value="Tempo para chegar" />
                                <NumberInput v-model="editAreaForm.travel_minutes" suffix="min" :max-digits="3" placeholder="30" class="mt-1" />
                                <InputError :message="editAreaForm.errors.travel_minutes" />
                            </div>
                            <div>
                                <InputLabel value="Taxa (opcional)" />
                                <MoneyInput v-model="editAreaForm.fee" placeholder="Sem taxa" class="mt-1" />
                                <InputError :message="editAreaForm.errors.fee" />
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="submit" :disabled="editAreaForm.processing" class="px-4 py-2 brand-solid text-sm font-semibold rounded-full disabled:opacity-60">Salvar</button>
                            <button type="button" @click="editingArea = null" class="px-4 py-2 rounded-full bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50">Cancelar</button>
                        </div>
                    </form>
                    <div v-else class="flex flex-wrap items-center gap-3">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-zinc-800 break-words">{{ area.name }}</p>
                            <p class="text-xs text-zinc-500">
                                {{ area.travel_minutes }} min para chegar<span v-if="area.reserved_minutes !== area.travel_minutes"> (reserva {{ area.reserved_minutes }} min na agenda)</span>
                                · {{ area.fee ? `taxa de ${formatMoney(area.fee)}` : 'sem taxa' }}
                            </p>
                        </div>
                        <div class="flex gap-2">
                            <button type="button" @click="startEditArea(area)" class="px-3 py-1.5 rounded-lg bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:bg-zinc-50">Editar</button>
                            <button type="button" @click="removeArea(area)" class="px-3 py-1.5 rounded-lg bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50">Remover</button>
                        </div>
                    </div>
                </div>
            </section>

            <form @submit.prevent="addArea" class="surface p-5 sm:p-6 space-y-3" data-area-form>
                <h2 class="text-sm font-bold text-zinc-800">Nova região</h2>
                <div>
                    <InputLabel value="Nome" />
                    <TextInput v-model="areaForm.name" class="mt-1 w-full" maxlength="80" placeholder="Ex.: Zona Norte, Vila Planalto" />
                    <InputError :message="areaForm.errors.name" />
                </div>
                <div class="grid gap-3 grid-cols-2">
                    <div>
                        <InputLabel value="Tempo para chegar" />
                        <NumberInput v-model="areaForm.travel_minutes" suffix="min" :max-digits="3" placeholder="30" class="mt-1" />
                        <InputError :message="areaForm.errors.travel_minutes" />
                    </div>
                    <div>
                        <InputLabel value="Taxa (opcional)" />
                        <MoneyInput v-model="areaForm.fee" placeholder="Sem taxa" class="mt-1" />
                        <InputError :message="areaForm.errors.fee" />
                    </div>
                </div>
                <button type="submit" :disabled="areaForm.processing" class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full disabled:opacity-60">Adicionar região</button>
                <div class="rounded-xl brand-soft px-4 py-3 text-xs leading-relaxed">
                    <p class="font-bold">Como o tempo entra na agenda</p>
                    <p class="mt-1">O tempo para chegar fica reservado antes do atendimento. Com 30 minutos, quem marca às 14:00 ocupa a sua agenda a partir das 13:30. O tempo é arredondado para o intervalo da agenda ({{ homeService.interval }} min).</p>
                </div>
            </form>
        </div>

        <OnlinePaymentSettings v-if="onlinePayment" v-show="activeTab === 'payments'" :settings="onlinePayment" />

        <div v-show="activeTab === 'password'">
            <ProfilePhotoForm action="/painel/minha-conta/foto" />
            <PasswordForm action="/painel/configuracoes/senha" />
        </div>
    </PanelLayout>
</template>
