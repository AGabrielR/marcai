<script setup>
import { computed, ref, watch } from 'vue'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import TextInput from '@/Components/TextInput.vue'

const props = defineProps({
    form: { type: Object, required: true },
    locations: { type: Array, default: () => [] },
    professionals: { type: Array, default: () => [] },
})

const chosenProfessional = computed(() => props.professionals.find((item) => item.id === props.form.professional_id) || null)
const canPauseAccess = computed(() => Boolean(chosenProfessional.value?.has_login) && props.form.all_day)

watch(canPauseAccess, (allowed) => {
    if (!allowed) {
        props.form.pauses_access = false
    }
})

const preview = ref({ total: 0, appointments: [] })
const checking = ref(false)

let timer = null

const presets = [
    { label: 'Só hoje', days: 0 },
    { label: 'Amanhã', days: 1, offset: 1 },
    { label: 'Uma semana', days: 6 },
    { label: 'Duas semanas', days: 13 },
]

function applyPreset(preset) {
    const start = new Date()
    start.setDate(start.getDate() + (preset.offset || 0))

    const end = new Date(start)
    end.setDate(end.getDate() + preset.days)

    props.form.starts_on = start.toISOString().slice(0, 10)
    props.form.ends_on = end.toISOString().slice(0, 10)
}

function check() {
    if (!props.form.starts_on || !props.form.ends_on) {
        preview.value = { total: 0, appointments: [] }

        return
    }

    checking.value = true

    fetch('/painel/bloqueios/previsao', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
        },
        body: JSON.stringify({
            starts_on: props.form.starts_on,
            ends_on: props.form.ends_on,
            all_day: props.form.all_day,
            starts_at: props.form.all_day ? null : props.form.starts_at,
            ends_at: props.form.all_day ? null : props.form.ends_at,
            location_id: props.form.location_id,
            professional_id: props.form.professional_id,
        }),
    })
        .then((response) => (response.ok ? response.json() : { total: 0, appointments: [] }))
        .then((data) => {
            preview.value = data
        })
        .catch(() => {
            preview.value = { total: 0, appointments: [] }
        })
        .finally(() => {
            checking.value = false
        })
}

watch(
    () => [
        props.form.starts_on,
        props.form.ends_on,
        props.form.all_day,
        props.form.starts_at,
        props.form.ends_at,
        props.form.location_id,
        props.form.professional_id,
    ],
    () => {
        clearTimeout(timer)
        timer = setTimeout(check, 350)
    },
    { immediate: true }
)
</script>

<template>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2 space-y-6">
            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Período fechado</h2>
                <p class="text-xs text-zinc-500 mb-5">
                    Os horários somem da página pública imediatamente. Quem já tinha agendado continua na lista,
                    para você remarcar ou avisar.
                </p>

                <div class="flex flex-wrap gap-2 mb-5">
                    <button
                        v-for="preset in presets"
                        :key="preset.label"
                        type="button"
                        @click="applyPreset(preset)"
                        class="px-3.5 py-2 rounded-xl text-sm font-semibold border border-zinc-300 text-zinc-600 brand-hover transition-all"
                    >
                        {{ preset.label }}
                    </button>
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <InputLabel value="Primeiro dia" required />
                        <TextInput v-model="form.starts_on" type="date" />
                        <InputError :message="form.errors.starts_on" />
                    </div>

                    <div>
                        <InputLabel value="Último dia" required />
                        <TextInput v-model="form.ends_on" type="date" />
                        <InputError :message="form.errors.ends_on" />
                    </div>

                    <div class="sm:col-span-2">
                        <InputLabel value="Motivo" />
                        <TextInput v-model="form.reason" placeholder="Férias, feriado, consulta médica..." />
                        <p class="text-xs text-zinc-500 mt-1.5">Aparece na sua lista e na mensagem pronta do WhatsApp.</p>
                        <InputError :message="form.errors.reason" />
                    </div>
                </div>
            </section>

            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-5">Dia inteiro ou parte dele</h2>

                <div class="flex gap-2 mb-5">
                    <button
                        type="button"
                        @click="form.all_day = true"
                        class="flex-1 px-4 py-3 rounded-xl text-sm font-semibold border transition-all"
                        :class="form.all_day
                            ? 'brand-solid'
                            : 'bg-white text-zinc-600 border-zinc-300 hover:border-zinc-400'"
                    >
                        Dia inteiro
                    </button>
                    <button
                        type="button"
                        @click="form.all_day = false"
                        class="flex-1 px-4 py-3 rounded-xl text-sm font-semibold border transition-all"
                        :class="!form.all_day
                            ? 'brand-solid'
                            : 'bg-white text-zinc-600 border-zinc-300 hover:border-zinc-400'"
                    >
                        Só um intervalo
                    </button>
                </div>

                <div v-if="!form.all_day" class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <InputLabel value="A partir de" required />
                        <TextInput v-model="form.starts_at" type="time" />
                        <InputError :message="form.errors.starts_at" />
                    </div>
                    <div>
                        <InputLabel value="Até" required />
                        <TextInput v-model="form.ends_at" type="time" />
                        <InputError :message="form.errors.ends_at" />
                    </div>
                    <p class="sm:col-span-2 text-xs text-zinc-500">
                        Para fechar mais cedo, coloque o horário de saída no campo "a partir de" e o de fechamento em "até".
                    </p>
                </div>
            </section>

            <section v-if="locations.length || professionals.length" class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Quem para</h2>
                <p class="text-xs text-zinc-500 mb-5">Sem escolher nada, o negócio inteiro fecha.</p>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div v-if="locations.length">
                        <InputLabel value="Unidade" />
                        <select
                            v-model="form.location_id"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        >
                            <option :value="null">Todas as unidades</option>
                            <option v-for="location in locations" :key="location.id" :value="location.id">
                                {{ location.name }}
                            </option>
                        </select>
                        <InputError :message="form.errors.location_id" />
                    </div>

                    <div v-if="professionals.length">
                        <InputLabel value="Profissional" />
                        <select
                            v-model="form.professional_id"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        >
                            <option :value="null">Todos os profissionais</option>
                            <option v-for="professional in professionals" :key="professional.id" :value="professional.id">
                                {{ professional.name }}
                            </option>
                        </select>
                        <InputError :message="form.errors.professional_id" />
                    </div>
                </div>

                <div v-if="chosenProfessional" class="mt-5" data-pause-access>
                    <label class="flex items-start gap-3 cursor-pointer" :class="canPauseAccess ? '' : 'opacity-60 cursor-not-allowed'">
                        <input v-model="form.pauses_access" type="checkbox" :disabled="!canPauseAccess" class="mt-0.5 w-4 h-4 accent-[var(--brand)]" />
                        <span>
                            <span class="block text-sm font-semibold text-zinc-800">Tirar o acesso de {{ chosenProfessional.name }} ao painel nesse período</span>
                            <span class="block text-xs text-zinc-500">
                                <template v-if="!chosenProfessional.has_login">{{ chosenProfessional.name }} não tem login no painel. Crie em Equipe, se quiser usar isso.</template>
                                <template v-else-if="!form.all_day">Só vale para o dia inteiro: marque "Dia inteiro" acima.</template>
                                <template v-else>O login fica pausado do primeiro ao último dia e volta sozinho no dia seguinte. Se tentar entrar, aparece até quando.</template>
                            </span>
                        </span>
                    </label>
                    <InputError :message="form.errors.pauses_access" />
                </div>
            </section>
        </div>

        <div class="space-y-6">
            <section class="surface p-5 sm:p-6">
                <div class="flex items-center justify-between mb-1">
                    <h2 class="text-sm font-bold text-zinc-800">Quem será afetado</h2>
                    <span v-if="checking" class="text-xs text-zinc-400">conferindo...</span>
                </div>

                <p v-if="!preview.total" class="text-xs text-zinc-500 mt-2">
                    Nenhum agendamento cai nesse período. Pode fechar tranquilo.
                </p>

                <template v-else>
                    <p class="text-xs text-amber-700 font-semibold mt-2 mb-4">
                        {{ preview.total }} agendamento(s) precisam ser remarcados ou cancelados.
                    </p>

                    <div class="space-y-2">
                        <div
                            v-for="appointment in preview.appointments"
                            :key="appointment.id"
                            class="surface-quiet px-3.5 py-2.5"
                        >
                            <p class="text-sm font-semibold text-zinc-800 break-words">{{ appointment.customer_name }}</p>
                            <p class="text-xs text-zinc-500">
                                {{ appointment.scheduled_date }} às {{ appointment.start_time }} · {{ appointment.service }}
                            </p>
                            <p v-if="appointment.professional || appointment.location" class="text-xs text-zinc-400">
                                {{ [appointment.professional, appointment.location].filter(Boolean).join(' · ') }}
                            </p>
                        </div>
                    </div>

                    <p v-if="preview.total > preview.appointments.length" class="text-xs text-zinc-400 mt-3">
                        e mais {{ preview.total - preview.appointments.length }}...
                    </p>
                </template>
            </section>
        </div>
    </div>
</template>
