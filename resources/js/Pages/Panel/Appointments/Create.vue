<script setup>
import PhoneInput from '@/Components/PhoneInput.vue'
import { computed, ref, watch } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import axios from 'axios'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import TextInput from '@/Components/TextInput.vue'
import NumberInput from '@/Components/NumberInput.vue'
import { formatDate, formatMoney } from '@/format'

const props = defineProps({
    services: { type: Array, default: () => [] },
    locations: { type: Array, default: () => [] },
    professionals: { type: Array, default: () => [] },
    frequencies: { type: Array, default: () => [] },
    today: { type: String, default: '' },
    homeAreas: { type: Array, default: () => [] },
})

const slots = ref([])
const loadingSlots = ref(false)
const preview = ref([])
const loadingPreview = ref(false)

const query = new URLSearchParams(window.location.search)
const askedLocation = props.locations.find((item) => item.id === Number(query.get('location')))
const askedProfessional = props.professionals.find((item) => item.id === Number(query.get('professional')))
const askedDate = /^\d{4}-\d{2}-\d{2}$/.test(query.get('date') || '') && query.get('date') >= props.today ? query.get('date') : null
let askedTime = askedDate ? query.get('time') : null

const form = useForm({
    service_id: props.services[0]?.id ?? null,
    location_id: askedLocation?.id ?? props.locations[0]?.id ?? null,
    professional_id: askedProfessional?.id ?? null,
    scheduled_date: askedDate ?? props.today,
    start_time: '',
    customer_name: '',
    customer_phone: '',
    customer_email: '',
    notes: '',
    frequency: 1,
    occurrences: 1,
    at_home: false,
    service_area_id: null,
    address: '',
    address_reference: '',
})

const availableProfessionals = computed(() => {
    if (!props.professionals.length) {
        return []
    }

    if (!form.location_id) {
        return props.professionals
    }

    return props.professionals.filter((item) => !item.location_id || item.location_id === form.location_id)
})

const service = computed(() => props.services.find((item) => item.id === form.service_id) || null)
const isRecurring = computed(() => form.occurrences > 1)
const servicePlace = computed(() => Number(service.value?.place || 1))
const homeChoice = computed(() => props.homeAreas.length > 0 && servicePlace.value !== 1)
const homeArea = computed(() => props.homeAreas.find((item) => item.id === form.service_area_id) || null)

const familyMembers = ref([])

watch(() => form.customer_phone, async (phone) => {
    const digits = String(phone || '').replace(/\D/g, '')

    if (digits.length < 10) {
        familyMembers.value = []

        return
    }

    try {
        const { data } = await axios.get('/painel/agendamentos/familia', { params: { telefone: digits } })

        if (String(form.customer_phone || '').replace(/\D/g, '') === digits) {
            familyMembers.value = data.members || []
        }
    } catch {
        familyMembers.value = []
    }
})

const familyHolder = computed(() => familyMembers.value.find((member) => member.holder) || familyMembers.value[0])
const pickedMember = computed(() => familyMembers.value.find((member) => member.name === form.customer_name) || null)

function pickMember(member) {
    form.customer_name = member ? member.name : ''
}

watch(servicePlace, (place) => {
    form.at_home = place === 2
}, { immediate: true })
const conflicts = computed(() => preview.value.filter((item) => !item.available).length)

function durationLabel(minutes) {
    const hours = Math.floor(minutes / 60)
    const rest = minutes % 60

    if (hours && rest) {
        return `${hours}h${String(rest).padStart(2, '0')}`
    }

    return hours ? `${hours}h` : `${rest} min`
}


async function loadSlots() {
    if (!form.service_id || !form.scheduled_date) {
        slots.value = []
        return
    }

    loadingSlots.value = true

    try {
        const params = new URLSearchParams({ service: form.service_id, date: form.scheduled_date })

        if (form.location_id) {
            params.set('location', form.location_id)
        }

        if (form.professional_id) {
            params.set('professional', form.professional_id)
        }

        if (form.at_home && form.service_area_id) {
            params.set('area', form.service_area_id)
        }

        const response = await fetch(`/painel/agendamentos/disponibilidade?${params.toString()}`, {
            headers: { Accept: 'application/json' },
        })
        const data = await response.json()

        slots.value = data.slots || []
    } finally {
        loadingSlots.value = false
    }
}

async function loadPreview() {
    if (!isRecurring.value || !form.start_time) {
        preview.value = []
        return
    }

    loadingPreview.value = true

    try {
        const response = await fetch('/painel/agendamentos/previsao', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
            body: JSON.stringify({
                service_id: form.service_id,
                location_id: form.location_id,
                professional_id: form.professional_id,
                scheduled_date: form.scheduled_date,
                start_time: form.start_time,
                frequency: form.frequency,
                occurrences: form.occurrences,
                at_home: form.at_home,
                service_area_id: form.service_area_id,
            }),
        })
        const data = await response.json()

        preview.value = data.dates || []
    } finally {
        loadingPreview.value = false
    }
}

watch(
    () => [form.service_id, form.scheduled_date, form.location_id, form.professional_id, form.at_home, form.service_area_id],
    async () => {
        form.start_time = ''
        preview.value = []
        await loadSlots()

        if (askedTime && slots.value.some((slot) => slot.time === askedTime && slot.available)) {
            form.start_time = askedTime
        }

        askedTime = null
    },
    { immediate: true }
)

watch(() => [form.start_time, form.frequency, form.occurrences], loadPreview)

function submit() {
    form.post('/painel/agendamentos')
}
</script>

<template>
    <Head title="Novo agendamento" />

    <PanelLayout title="Novo agendamento" subtitle="Agende manualmente, com ou sem recorrência">
        <form @submit.prevent="submit" class="grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2 space-y-6">
                <section class="surface p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-800 mb-5">Atendimento</h2>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div :class="locations.length || availableProfessionals.length ? '' : 'sm:col-span-2'">
                            <InputLabel value="Serviço" required />
                            <select
                                v-model.number="form.service_id"
                                class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                            >
                                <option v-for="item in services" :key="item.id" :value="item.id">
                                    {{ item.name }} · {{ durationLabel(item.duration) }}
                                </option>
                            </select>
                            <InputError :message="form.errors.service_id" />
                        </div>

                        <div v-if="locations.length">
                            <InputLabel value="Unidade" />
                            <select
                                v-model.number="form.location_id"
                                class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                            >
                                <option v-for="location in locations" :key="location.id" :value="location.id">
                                    {{ location.name }}
                                </option>
                            </select>
                            <InputError :message="form.errors.location_id" />
                        </div>

                        <div v-if="availableProfessionals.length">
                            <InputLabel value="Profissional" />
                            <select
                                v-model="form.professional_id"
                                class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                            >
                                <option :value="null">Qualquer profissional (quem estiver livre)</option>
                                <option v-for="person in availableProfessionals" :key="person.id" :value="person.id">
                                    {{ person.name }}<span v-if="person.role"> · {{ person.role }}</span>
                                </option>
                            </select>
                            <InputError :message="form.errors.professional_id" />
                        </div>

                        <div>
                            <InputLabel value="Data do primeiro atendimento" required />
                            <TextInput v-model="form.scheduled_date" type="date" />
                            <InputError :message="form.errors.scheduled_date" />
                        </div>
                    </div>

                    <div v-if="homeChoice" class="mt-5 rounded-2xl surface-quiet p-4 space-y-4" data-panel-home>
                        <div v-if="servicePlace === 3" class="flex flex-wrap gap-2">
                            <button
                                v-for="option in [{ value: false, label: 'No local' }, { value: true, label: 'Na casa do cliente' }]"
                                :key="String(option.value)"
                                type="button"
                                @click="form.at_home = option.value"
                                class="px-4 py-2 rounded-lg text-sm font-semibold border transition-all"
                                :class="form.at_home === option.value ? 'brand-solid' : 'bg-white text-zinc-600 border-zinc-300 hover:border-zinc-400'"
                            >
                                {{ option.label }}
                            </button>
                        </div>
                        <p v-else class="text-sm font-semibold text-zinc-700">Na casa do cliente</p>

                        <div v-if="form.at_home" class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <InputLabel value="Região" required />
                                <select
                                    v-model="form.service_area_id"
                                    class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                                >
                                    <option :value="null">Escolha a região</option>
                                    <option v-for="area in homeAreas" :key="area.id" :value="area.id">
                                        {{ area.name }} · {{ area.travel_minutes }} min{{ area.fee > 0 ? ` · ${formatMoney(area.fee)}` : '' }}
                                    </option>
                                </select>
                                <InputError :message="form.errors.service_area_id" />
                            </div>
                            <div>
                                <InputLabel value="Endereço" required />
                                <TextInput v-model="form.address" maxlength="160" placeholder="Rua, número e complemento" />
                                <InputError :message="form.errors.address" />
                            </div>
                            <div class="sm:col-span-2">
                                <InputLabel value="Ponto de referência" />
                                <TextInput v-model="form.address_reference" maxlength="80" placeholder="Ex.: portão azul, interfone 42" />
                            </div>
                            <p class="sm:col-span-2 text-xs text-zinc-500">Os horários abaixo já reservam o tempo de chegar antes do atendimento.</p>
                        </div>
                    </div>

                    <div class="mt-5">
                        <InputLabel value="Horário" required />
                        <p v-if="loadingSlots" class="text-sm text-zinc-500 py-3">Carregando horários...</p>

                        <div v-else-if="slots.length" class="grid grid-cols-3 sm:grid-cols-5 lg:grid-cols-6 gap-2">
                            <button
                                v-for="slot in slots"
                                :key="slot.time"
                                type="button"
                                @click="form.start_time = slot.time"
                                :disabled="!slot.available"
                                :title="slot.reason || ''"
                                class="py-2.5 rounded-xl text-sm font-semibold border transition-all disabled:opacity-40 disabled:cursor-not-allowed"
                                :class="form.start_time === slot.time
                                    ? 'brand-solid'
                                    : 'bg-white text-zinc-600 border-zinc-300 hover:border-zinc-400'"
                            >
                                {{ slot.time }}
                                <span v-if="slot.capacity" class="block text-[11px] font-medium opacity-75" data-class-seats>
                                    {{ slot.remaining === 0 ? 'Lotada' : `${slot.enrolled}/${slot.capacity}` }}
                                </span>
                            </button>
                        </div>

                        <p v-else class="text-sm text-zinc-500 py-3">Fechado nesta data ou sem horários disponíveis.</p>
                        <InputError :message="form.errors.start_time" />
                    </div>
                </section>

                <section class="surface p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-800 mb-5">Cliente</h2>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <InputLabel value="Nome" required />
                            <TextInput v-model="form.customer_name" />
                            <InputError :message="form.errors.customer_name" />
                        </div>

                        <div>
                            <InputLabel value="Telefone / WhatsApp" required />
                            <PhoneInput v-model="form.customer_phone" />
                            <InputError :message="form.errors.customer_phone" />
                        </div>

                        <div v-if="familyMembers.length" class="sm:col-span-2 surface-quiet px-4 py-4 space-y-3" data-panel-family>
                            <p id="family-pick" class="text-sm font-semibold text-zinc-800">
                                Telefone da família de {{ familyHolder?.name }}. Para quem é?
                            </p>
                            <div role="radiogroup" aria-labelledby="family-pick" class="flex flex-wrap gap-2">
                                <button
                                    v-for="member in familyMembers"
                                    :key="member.id"
                                    type="button"
                                    role="radio"
                                    :aria-checked="pickedMember?.id === member.id"
                                    @click="pickMember(member)"
                                    class="px-3.5 py-2 rounded-xl text-sm font-semibold transition-colors"
                                    :class="pickedMember?.id === member.id ? 'brand-solid' : 'bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50'"
                                >
                                    {{ member.name }}
                                </button>
                                <button
                                    type="button"
                                    role="radio"
                                    :aria-checked="!pickedMember && !!form.customer_name"
                                    @click="pickMember(null)"
                                    class="px-3.5 py-2 rounded-xl text-sm font-semibold bg-white border border-dashed border-zinc-300 text-zinc-600 hover:bg-zinc-50"
                                >
                                    + Outra pessoa
                                </button>
                            </div>
                            <p v-if="pickedMember?.club" class="text-xs font-semibold brand-text">
                                {{ pickedMember.name }} tem o {{ pickedMember.club }}: este atendimento entra na assinatura dele.
                            </p>
                            <p v-else-if="!pickedMember" class="text-xs text-zinc-500">
                                Digite o nome no campo acima: ao salvar, a pessoa entra na família de {{ familyHolder?.name }}.
                            </p>
                        </div>

                        <div class="sm:col-span-2">
                            <InputLabel value="E-mail" />
                            <TextInput v-model="form.customer_email" type="email" />
                            <InputError :message="form.errors.customer_email" />
                        </div>

                        <div class="sm:col-span-2">
                            <InputLabel value="Observações" />
                            <textarea
                                v-model="form.notes"
                                rows="3"
                                class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                            />
                            <InputError :message="form.errors.notes" />
                        </div>
                    </div>
                </section>
            </div>

            <div class="space-y-6">
                <section class="surface p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-800 mb-1">Recorrência</h2>
                    <p class="text-xs text-zinc-500 mb-5">
                        Para pacotes: a mesma pessoa, no mesmo horário, várias semanas seguidas.
                    </p>

                    <InputLabel value="Repetir" />
                    <div class="flex flex-wrap gap-2 mb-5">
                        <button
                            v-for="option in frequencies"
                            :key="option.value"
                            type="button"
                            @click="form.frequency = option.value"
                            :title="option.description"
                            class="px-3 py-2.5 sm:py-1.5 rounded-lg text-xs font-semibold border transition-all"
                            :class="form.frequency === option.value
                                ? 'brand-solid'
                                : 'bg-white text-zinc-500 border-zinc-300 hover:border-zinc-400'"
                        >
                            {{ option.label }}
                        </button>
                    </div>

                    <InputLabel value="Quantas vezes" required />
                    <div class="flex flex-wrap gap-2 mb-3">
                        <button
                            v-for="option in [1, 2, 4, 8, 12]"
                            :key="option"
                            type="button"
                            @click="form.occurrences = option"
                            class="px-3 py-2.5 sm:py-1.5 rounded-lg text-xs font-semibold border transition-all"
                            :class="form.occurrences === option
                                ? 'brand-solid'
                                : 'bg-white text-zinc-500 border-zinc-300 hover:border-zinc-400'"
                        >
                            {{ option === 1 ? 'Uma vez' : `${option}x` }}
                        </button>
                    </div>
                    <NumberInput v-model="form.occurrences" placeholder="1" suffix="vezes" :max-digits="2" />
                    <InputError :message="form.errors.occurrences" />

                    <div v-if="isRecurring" class="mt-5 pt-5 border-t border-zinc-100">
                        <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-2">Datas geradas</p>

                        <p v-if="!form.start_time" class="text-sm text-zinc-500">Escolha um horário para ver as datas.</p>
                        <p v-else-if="loadingPreview" class="text-sm text-zinc-500">Calculando...</p>

                        <div v-else class="space-y-1.5 max-h-56 overflow-y-auto">
                            <div
                                v-for="item in preview"
                                :key="item.date"
                                class="flex items-center justify-between gap-2 text-sm px-3 py-1.5 rounded-lg"
                                :class="item.available ? 'bg-zinc-50 text-zinc-700' : 'bg-red-50 text-red-600'"
                            >
                                <span>{{ formatDate(item.date) }} · {{ item.time }}</span>
                                <span class="text-xs font-semibold">{{ item.available ? 'Livre' : 'Ocupado' }}</span>
                            </div>
                        </div>

                        <p v-if="conflicts > 0" class="text-xs text-amber-600 mt-3">
                            {{ conflicts }} data(s) em conflito serão puladas ao salvar.
                        </p>
                    </div>
                </section>

                <section v-if="service" class="surface p-5 sm:p-6">
                    <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-2">Resumo</p>
                    <p class="text-sm font-semibold text-zinc-800">{{ service.name }}</p>
                    <p class="text-xs text-zinc-500 mt-0.5">
                        {{ durationLabel(service.duration) }}
                        <span v-if="form.start_time"> · {{ form.start_time }}</span>
                    </p>
                    <p v-if="form.at_home && homeArea" class="text-xs text-zinc-500 mt-1">
                        Na casa do cliente · {{ homeArea.name }}<span v-if="homeArea.fee > 0"> · taxa de {{ formatMoney(homeArea.fee) }}</span>
                    </p>
                    <p v-if="isRecurring" class="text-xs text-zinc-500 mt-1">
                        {{ form.occurrences }} atendimentos
                    </p>
                </section>

                <div class="flex flex-col gap-3">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                    >
                        {{ form.processing ? 'Salvando...' : 'Criar agendamento' }}
                    </button>
                    <Link
                        href="/painel/agendamentos"
                        class="px-5 py-2.5 text-center bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors"
                    >
                        Cancelar
                    </Link>
                </div>
            </div>
        </form>
    </PanelLayout>
</template>
