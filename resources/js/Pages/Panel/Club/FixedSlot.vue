<script setup>
import { computed, watch } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import { everyWeekday } from '@/clubSchedule'

const props = defineProps({
    membership: { type: Object, required: true },
    standing: { type: Object, default: null },
    services: { type: Array, default: () => [] },
    weekdays: { type: Array, default: () => [] },
    windows: { type: Object, default: () => ({}) },
    periods: { type: Object, default: () => ({}) },
    professionals: { type: Array, default: () => [] },
    locations: { type: Array, default: () => [] },
})

const editing = computed(() => props.standing !== null)

const form = useForm({
    weekday: props.standing?.weekday ?? 4,
    start_time: props.standing?.start_time ?? '',
    service_id: props.standing?.service_id ?? (props.services.length === 1 ? props.services[0].id : null),
    professional_id: props.standing?.professional_id ?? (props.professionals.length === 1 ? props.professionals[0].id : null),
    location_id: props.standing?.location_id ?? (props.locations.length === 1 ? props.locations[0].id : null),
    active: props.standing?.active ?? true,
})

const service = computed(() => props.services.find((candidate) => candidate.id === form.service_id))

function minutes(time) {
    const [hours, mins] = time.split(':').map(Number)

    return hours * 60 + mins
}

const times = computed(() => {
    const all = props.windows[form.weekday] || props.windows[String(form.weekday)] || []
    const periods = props.periods[form.weekday] || props.periods[String(form.weekday)] || []
    const duration = service.value?.duration || 0

    return all.filter((time) => periods.some(([opens, closes]) => minutes(time) >= minutes(opens) && minutes(time) + duration <= minutes(closes)))
})

watch(() => [form.weekday, form.service_id], () => {
    if (!times.value.includes(form.start_time)) {
        form.start_time = times.value[0] || ''
    }
}, { immediate: !props.standing })

function submit() {
    if (editing.value) {
        form.put(`/painel/clube/horarios-fixos/${props.standing.id}`)
    } else {
        form.post(`/painel/clube/membros/${props.membership.id}/horarios-fixos`)
    }
}
</script>

<template>
    <Head :title="editing ? 'Editar horário fixo' : 'Novo horário fixo'" />

    <PanelLayout :title="editing ? 'Editar horário fixo' : 'Novo horário fixo'" :subtitle="`${membership.customer} · ${membership.plan || 'Assinatura'}`">
        <form @submit.prevent="submit" class="grid gap-6 lg:grid-cols-3" data-fixed-slot-form>
            <div class="lg:col-span-2 space-y-6">
                <section class="surface p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-800 mb-1">Quando</h2>
                    <p class="text-xs text-zinc-500 mb-5">
                        O horário fica reservado para ela nas próximas semanas, até onde a sua agenda abre (no mínimo 3 meses),
                        enquanto a assinatura estiver ativa. Cada semana entra como <strong>Pendente</strong> e vira
                        <strong>Confirmado</strong> quando a mensalidade daquele mês é paga (baixa ou Pix). Se a assinatura for
                        cancelada, ou encerrar por falta de pagamento, as reservas são canceladas.
                    </p>

                    <InputLabel value="Dia da semana" required />
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="day in weekdays"
                            :key="day.value"
                            type="button"
                            @click="form.weekday = day.value"
                            class="px-3 py-2 rounded-xl border text-sm font-semibold transition-all"
                            :class="form.weekday === day.value ? 'brand-solid' : 'bg-white border-zinc-300 text-zinc-600 hover:border-zinc-400'"
                        >
                            {{ day.label }}
                        </button>
                    </div>
                    <InputError :message="form.errors.weekday" />

                    <div class="mt-5">
                        <InputLabel value="Horário" required />
                        <div v-if="times.length" class="flex flex-wrap gap-2">
                            <button
                                v-for="time in times"
                                :key="time"
                                type="button"
                                @click="form.start_time = time"
                                class="px-3 py-2 rounded-xl border text-sm font-semibold transition-all"
                                :class="form.start_time === time ? 'brand-solid' : 'bg-white border-zinc-300 text-zinc-600 hover:border-zinc-400'"
                            >
                                {{ time }}
                            </button>
                        </div>
                        <p v-else class="text-sm text-amber-600">O negócio não abre neste dia. Escolha outro dia.</p>
                        <InputError :message="form.errors.start_time" />
                    </div>
                </section>

                <section class="surface p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-800 mb-1">Serviço</h2>
                    <p class="text-xs text-zinc-500 mb-5">Só aparecem os serviços que o plano cobre.</p>

                    <p v-if="standing && !standing.available" class="text-xs font-semibold text-amber-600 mb-4" data-fixed-slot-unavailable>
                        O serviço deste horário fixo foi desativado ou saiu do plano. Escolha outro.
                    </p>

                    <div v-if="services.length" class="grid gap-2.5 sm:grid-cols-2">
                        <button
                            v-for="option in services"
                            :key="option.id"
                            type="button"
                            @click="form.service_id = option.id"
                            class="text-left px-4 py-3 rounded-xl border transition-all"
                            :class="form.service_id === option.id ? 'brand-solid' : 'bg-white border-zinc-300 hover:border-zinc-400'"
                        >
                            <span class="block text-sm font-semibold break-words">{{ option.name }}</span>
                            <span class="block text-xs opacity-80 mt-0.5">{{ option.duration }} min</span>
                        </button>
                    </div>
                    <p v-else class="text-sm text-zinc-500">Este plano ainda não cobre nenhum serviço ativo.</p>
                    <InputError :message="form.errors.service_id" />

                    <div v-if="professionals.length > 1" class="mt-5">
                        <InputLabel value="Com quem" />
                        <select
                            v-model.number="form.professional_id"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        >
                            <option :value="null">Qualquer profissional</option>
                            <option v-for="person in professionals" :key="person.id" :value="person.id">{{ person.name }}</option>
                        </select>
                        <InputError :message="form.errors.professional_id" />
                    </div>

                    <div v-if="locations.length > 1" class="mt-5">
                        <InputLabel value="Onde" />
                        <select
                            v-model.number="form.location_id"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        >
                            <option v-for="place in locations" :key="place.id" :value="place.id">{{ place.name }}</option>
                        </select>
                        <InputError :message="form.errors.location_id" />
                    </div>
                </section>
            </div>

            <div class="space-y-6">
                <section class="surface-sunken border-0 p-5">
                    <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-2">Pré-visualização</p>
                    <p class="text-sm font-bold text-zinc-800 break-words">
                        {{ everyWeekday(form.weekday) }}<template v-if="form.start_time">, {{ form.start_time }}</template>
                    </p>
                    <p class="text-xs text-zinc-500 mt-1 break-words">{{ service?.name || 'Nenhum serviço ainda' }}</p>
                    <p v-if="membership.uses_per_cycle && membership.per_package" class="text-xs text-zinc-600 mt-2">
                        Pacote de {{ membership.uses_per_cycle }}: cada horário entra no pacote em uso, e quando ele acaba o próximo já é a renovação, confirmada quando for paga.
                    </p>
                    <p v-else-if="membership.uses_per_cycle && membership.per_week" class="text-xs text-zinc-600 mt-2">
                        O plano é de {{ membership.uses_per_cycle }} por semana: toda semana tem o horário dela.
                    </p>
                    <p v-else-if="membership.uses_per_cycle" class="text-xs text-zinc-600 mt-2">
                        O plano cobre {{ membership.uses_per_cycle }} por mês: num mês com mais semanas, o excedente não é marcado.
                    </p>
                    <p v-if="membership.schedule" class="text-xs text-zinc-600 mt-1">Regra do plano: {{ membership.schedule }}. O horário fixo vale mesmo fora dela.</p>
                </section>

                <div class="flex flex-wrap items-center gap-3">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                    >
                        {{ form.processing ? 'Salvando...' : editing ? 'Salvar horário fixo' : 'Criar horário fixo' }}
                    </button>
                    <Link
                        href="/painel/clube?aba=membros"
                        class="px-5 py-2.5 bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors"
                    >
                        Cancelar
                    </Link>
                </div>
            </div>
        </form>
    </PanelLayout>
</template>
