<script setup>
import { computed, ref } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import StatusBadge from '@/Components/StatusBadge.vue'
import { formatDate, formatMoney } from '@/format'

const props = defineProps({
    customer: { type: Object, required: true },
    summary: { type: Object, required: true },
    history: { type: Array, default: () => [] },
    clubs: { type: Array, default: null },
    clubPlans: { type: Array, default: () => [] },
    today: { type: String, default: '' },
})

const availablePlans = computed(() => props.clubPlans.filter((plan) => !(props.clubs || []).some((membership) => membership.plan?.id === plan.id)))

const clubForm = useForm({
    customer_id: props.customer.id,
    club_plan_id: null,
    started_on: props.today,
})

const addingClub = ref(false)

function addToClub() {
    clubForm.post('/painel/clube/membros', {
        preserveScroll: true,
        onSuccess: () => {
            addingClub.value = false
            clubForm.reset('club_plan_id')
        },
    })
}

function clubUsage(membership) {
    if (membership.plan?.uses_per_cycle === null || membership.plan?.uses_per_cycle === undefined) {
        return `À vontade · ${membership.used} ${membership.used === 1 ? 'uso' : 'usos'} neste mês, contando os já marcados`
    }

    return `${membership.used} de ${membership.plan.uses_per_cycle} usos do mês, contando os já marcados`
}

const page = usePage()
const labels = computed(() => page.props.tenant?.labels || {})

const cards = computed(() => [
    { label: 'Atendimentos', value: props.summary.visits },
    { label: 'Total gasto', value: formatMoney(props.summary.spent) },
    { label: 'Primeira visita', value: props.summary.first_visit || '—' },
    { label: 'Última visita', value: props.summary.last_visit || '—' },
])

function whatWasBooked(appointment) {
    if (appointment.items?.length) {
        return appointment.items.map((item) => `${item.quantity}x ${item.name}`).join(', ')
    }

    return appointment.service?.name || '—'
}

function destroy() {
    const message = `Remover ${props.customer.name}? O cliente some da lista agora e os dados pessoais `
        + 'são apagados em definitivo em 90 dias, inclusive o nome e o telefone gravados nos agendamentos. '
        + 'Os valores continuam nos relatórios.'

    if (!confirm(message)) {
        return
    }

    router.delete(`/painel/clientes/${props.customer.id}`)
}
</script>

<template>
    <Head :title="customer.name" />

    <PanelLayout :title="customer.name" :subtitle="customer.phone">
        <template #actions>
            <Link
                :href="`/painel/clientes/${customer.id}/editar`"
                class="inline-flex items-center gap-2 px-4 sm:px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors"
            >
                Editar
            </Link>
        </template>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
            <div v-for="card in cards" :key="card.label" class="surface px-4 sm:px-5 py-4">
                <p class="text-[11px] sm:text-xs font-semibold text-zinc-500 uppercase sm:tracking-wider break-words">{{ card.label }}</p>
                <p class="text-lg sm:text-xl font-bold text-zinc-900 mt-1 break-words">{{ card.value }}</p>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2 space-y-2.5">
                <div class="flex items-center justify-between gap-3 mb-1">
                    <h2 class="text-sm font-bold text-zinc-800">Histórico</h2>
                    <p class="text-xs text-zinc-500">
                        {{ summary.cancellations }} {{ summary.cancellations === 1 ? 'cancelamento' : 'cancelamentos' }}
                        · {{ summary.upcoming }} {{ summary.upcoming === 1 ? 'marcado' : 'marcados' }}
                    </p>
                </div>

                <div
                    v-for="appointment in history"
                    :key="appointment.id"
                    class="surface-row px-4 sm:px-5 py-4 flex flex-wrap sm:flex-nowrap items-start sm:items-center gap-x-3 gap-y-2 sm:gap-4"
                >
                    <div class="w-24 shrink-0">
                        <p class="text-sm font-bold text-zinc-700">{{ formatDate(appointment.scheduled_date) }}</p>
                        <p class="text-xs text-zinc-400">{{ appointment.start_time }}</p>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-zinc-800 break-words">{{ whatWasBooked(appointment) }}</p>
                        <p class="text-xs text-zinc-500 break-words">
                            <span v-if="appointment.professional">{{ appointment.professional.name }}</span>
                            <span v-if="appointment.professional && appointment.location"> · </span>
                            <span v-if="appointment.location">{{ appointment.location.name }}</span>
                        </p>
                    </div>
                    <div class="w-full sm:w-auto flex sm:flex-col items-center sm:items-end justify-between gap-1 shrink-0 pt-2 sm:pt-0 border-t sm:border-t-0 border-zinc-100">
                        <StatusBadge :label="appointment.status.label" :color="appointment.status.color" />
                        <p v-if="appointment.club" class="text-xs font-semibold brand-text" :title="appointment.club.plan">Clube</p>
                        <p v-else class="text-xs font-semibold text-zinc-600">{{ formatMoney(appointment.price) }}</p>
                    </div>
                </div>

                <EmptyState
                    v-if="!history.length"
                    :title="`Nenhum ${labels.booking === 'Pedidos' ? 'pedido' : 'agendamento'} ainda`"
                />
            </div>

            <div class="space-y-6">
                <section v-if="clubs !== null && (clubs.length || clubPlans.length)" class="surface p-5 sm:p-6" data-customer-club>
                    <div class="flex items-center justify-between gap-3 mb-3">
                        <h2 class="text-sm font-bold text-zinc-800">Clube</h2>
                        <Link href="/painel/clube?aba=membros" class="text-xs font-semibold brand-text">Ver todos</Link>
                    </div>

                    <div v-for="membership in clubs" :key="membership.id" class="surface-quiet px-4 py-3 mb-2.5">
                        <div class="flex items-center gap-2 flex-wrap">
                            <p class="text-sm font-semibold text-zinc-800 break-words">{{ membership.plan?.name }}</p>
                            <StatusBadge :label="membership.status.label" :color="membership.status.color" />
                        </div>
                        <p class="text-xs text-zinc-500 mt-1">{{ clubUsage(membership) }}</p>
                        <p v-if="membership.plan?.schedule_label" class="text-xs text-zinc-500">Vale: {{ membership.plan.schedule_label }}</p>
                        <p class="text-xs text-zinc-400">{{ formatMoney(membership.price) }} por mês · desde {{ membership.started_on }}</p>
                    </div>

                    <p v-if="!clubs.length" class="text-sm text-zinc-500 mb-3">Não faz parte de nenhum clube.</p>

                    <template v-if="availablePlans.length">
                        <button
                            v-if="!addingClub"
                            type="button"
                            @click="addingClub = true; clubForm.club_plan_id = availablePlans[0].id"
                            class="w-full px-4 py-2.5 rounded-full text-sm font-semibold brand-soft transition-colors"
                        >
                            Adicionar ao clube
                        </button>
                        <form v-else @submit.prevent="addToClub" class="space-y-3">
                            <select
                                v-model.number="clubForm.club_plan_id"
                                class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                            >
                                <option v-for="plan in availablePlans" :key="plan.id" :value="plan.id">
                                    {{ plan.name }} · {{ formatMoney(plan.price) }} · {{ plan.uses_label }}
                                </option>
                            </select>
                            <p v-if="clubForm.errors.club_plan_id" class="text-sm text-red-600">{{ clubForm.errors.club_plan_id }}</p>
                            <div class="flex gap-2">
                                <button type="submit" :disabled="clubForm.processing" class="flex-1 px-4 py-2.5 rounded-full text-sm font-semibold brand-solid disabled:opacity-60">
                                    Começar hoje
                                </button>
                                <button type="button" @click="addingClub = false" class="px-4 py-2.5 rounded-full text-sm font-semibold text-zinc-600 ring-1 ring-zinc-200">
                                    Voltar
                                </button>
                            </div>
                        </form>
                    </template>
                </section>

                <section class="surface p-5 sm:p-6 space-y-4">
                    <h2 class="text-sm font-bold text-zinc-800">Contato</h2>
                    <div>
                        <p class="text-xs text-zinc-500">Telefone</p>
                        <p class="text-sm font-semibold text-zinc-800">{{ customer.phone }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-zinc-500">E-mail</p>
                        <p class="text-sm font-semibold text-zinc-800 break-all">{{ customer.email || '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-zinc-500">Observações</p>
                        <p class="text-sm text-zinc-700 whitespace-pre-line">{{ customer.notes || '—' }}</p>
                    </div>
                    <p class="text-xs text-zinc-400">Cliente desde {{ customer.created_at }}</p>

                    <a
                        v-if="customer.whatsapp_url"
                        :href="customer.whatsapp_url"
                        target="_blank"
                        rel="noopener"
                        class="flex items-center justify-center w-full px-4 py-2.5 rounded-full text-sm font-semibold text-zinc-600 ring-1 ring-zinc-200 brand-hover transition-colors"
                    >
                        Chamar no WhatsApp
                    </a>
                </section>

                <section class="surface p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-800 mb-1">Remover cliente</h2>
                    <p class="text-xs text-zinc-500 mb-4">
                        Use quando a pessoa pedir a exclusão dos dados dela. Em 90 dias, nome, telefone e e-mail
                        são apagados em definitivo, inclusive dos agendamentos antigos.
                    </p>
                    <button
                        type="button"
                        @click="destroy"
                        class="w-full px-4 py-2.5 rounded-full text-sm font-semibold text-red-600 ring-1 ring-red-200 hover:bg-red-50 transition-colors"
                    >
                        Remover cliente
                    </button>
                </section>
            </div>
        </div>
    </PanelLayout>
</template>
