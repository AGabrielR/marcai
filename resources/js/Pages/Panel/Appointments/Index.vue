<script setup>
import { ref, watch } from 'vue'
import { computed } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import RefreshButton from '@/Components/RefreshButton.vue'
import StatusBadge from '@/Components/StatusBadge.vue'
import AppointmentDetails from '@/Components/AppointmentDetails.vue'
import { formatDate, formatMoney } from '@/format'

const props = defineProps({
    appointments: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
    view: { type: String, default: 'proximos' },
    statuses: { type: Array, default: () => [] },
})

const page = usePage()
const labels = computed(() => page.props.tenant?.labels || {})

const details = ref(null)

try {
    const wanted = Number(new URLSearchParams(window.location.search).get('abrir'))

    if (wanted) {
        details.value = props.appointments.find((appointment) => appointment.id === wanted) || null
    }
} catch {
}

const noun = computed(() => (labels.value.booking === 'Pedidos' ? 'pedido' : 'agendamento'))
const showFilters = ref(Boolean(props.filters.status || props.filters.from || props.filters.to))
const search = ref(props.filters.search || '')
const status = ref(props.filters.status || '')
const from = ref(props.filters.from || '')
const to = ref(props.filters.to || '')

const activeFilters = computed(() => [status.value, from.value, to.value].filter(Boolean).length)

function showPeriod(period) {
    router.get('/painel/agendamentos', period === 'anteriores' ? { periodo: 'anteriores' } : {}, { preserveState: false })
}

function clearFilters() {
    search.value = ''
    status.value = ''
    from.value = ''
    to.value = ''
}

let timer = null

watch([search, status, from, to], () => {
    clearTimeout(timer)
    timer = setTimeout(() => {
        router.get(
            '/painel/agendamentos',
            {
                search: search.value || undefined,
                status: status.value || undefined,
                from: from.value || undefined,
                to: to.value || undefined,
            },
            { preserveState: true, replace: true }
        )
    }, 300)
})


function formatPrice(value) {
    if (value === null || value === undefined) {
        return null
    }

    return formatMoney(value)
}

function updateStatus(appointment, newStatus) {
    router.patch(`/painel/agendamentos/${appointment.id}`, { status: newStatus, notes: appointment.notes }, { preserveScroll: true })
}

function changeStatus(appointment, event) {
    const value = Number(event.target.value)

    event.target.value = ''

    if (!value) {
        return
    }

    if (value === 4 && !confirm(`Cancelar o ${noun.value} de ${appointment.customer_name}?`)) {
        return
    }

    updateStatus(appointment, value)
}

function destroySeries(appointment) {
    if (!confirm('Cancelar toda a recorrência? Os agendamentos futuros dessa série serão removidos.')) {
        return
    }

    router.delete(`/painel/recorrencias/${appointment.series_id}`, { preserveScroll: true })
}

function destroy(appointment) {
    if (!confirm(`Remover o agendamento de ${appointment.customer_name}?`)) {
        return
    }

    router.delete(`/painel/agendamentos/${appointment.id}`, { preserveScroll: true })
}
</script>

<template>
    <Head :title="labels.booking || 'Agendamentos'" />

    <PanelLayout
        :title="labels.booking || 'Agendamentos'"
        :subtitle="labels.booking === 'Pedidos' ? 'Pedidos recebidos' : 'Horários reservados pelos seus clientes'"
    >
        <template #actions>
            <RefreshButton :only="['appointments']" />

            <Link
                :href="labels.booking === 'Pedidos' ? '/painel/pedidos/novo' : '/painel/agendamentos/novo'"
                class="inline-flex items-center gap-2 px-4 sm:px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors"
            >
                <span class="hidden sm:inline">{{ labels.new_booking || 'Novo agendamento' }}</span>
                <span class="sm:hidden">Novo</span>
            </Link>
        </template>

        <div class="flex items-center gap-2 flex-wrap mb-3" data-appointments-view>
            <div class="flex gap-1 bg-zinc-100 p-1 rounded-xl w-fit" role="group" aria-label="Período">
                <button
                    v-for="tab in [{ key: 'proximos', label: 'Próximos' }, { key: 'anteriores', label: 'Anteriores' }]"
                    :key="tab.key"
                    type="button"
                    @click="showPeriod(tab.key)"
                    :aria-pressed="view === tab.key"
                    class="px-4 py-2.5 text-sm font-semibold rounded-lg transition-colors"
                    :class="view === tab.key ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-600 hover:text-zinc-800'"
                >
                    {{ tab.label }}
                </button>
            </div>
            <button
                v-if="view === 'filtrado'"
                type="button"
                @click="clearFilters"
                class="px-4 py-2.5 rounded-xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50 transition-colors"
                data-clear-filters
            >
                Limpar filtros
            </button>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 sm:items-end mb-6">
            <div class="flex gap-2">
                <input
                    v-model="search"
                    type="search"
                    aria-label="Buscar por nome, telefone ou código"
                    placeholder="Nome, telefone ou código"
                    class="min-w-0 flex-1 rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                />
                <button
                    type="button"
                    @click="showFilters = !showFilters"
                    :aria-expanded="showFilters"
                    class="sm:hidden inline-flex items-center gap-2 px-4 rounded-xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50 transition-colors"
                    data-filters-toggle
                >
                    Filtros
                    <span v-if="activeFilters" class="min-w-5 h-5 px-1.5 inline-flex items-center justify-center rounded-full text-xs font-bold brand-soft">{{ activeFilters }}</span>
                </button>
            </div>

            <div :class="showFilters ? 'grid grid-cols-2 gap-3 sm:contents' : 'hidden sm:contents'" data-filters>
                <label class="block col-span-2 sm:col-span-1">
                    <span class="block text-xs font-semibold text-zinc-600 mb-1">Situação</span>
                    <select
                        v-model="status"
                        class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                    >
                        <option value="">Todas</option>
                        <option v-for="option in statuses" :key="option.value" :value="option.value">{{ option.label }}</option>
                    </select>
                </label>
                <label class="block min-w-0">
                    <span class="block text-xs font-semibold text-zinc-600 mb-1">De</span>
                    <input
                        v-model="from"
                        type="date"
                        class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                    />
                </label>
                <label class="block min-w-0">
                    <span class="block text-xs font-semibold text-zinc-600 mb-1">Até</span>
                    <input
                        v-model="to"
                        type="date"
                        class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                    />
                </label>
            </div>
        </div>

        <div v-if="appointments.length" class="space-y-2.5">
            <div
                v-for="appointment in appointments"
                :key="appointment.id"
                class="surface-row px-4 sm:px-5 py-4"
            >
                <div class="flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-4">
                    <button
                        type="button"
                        :title="`Ver detalhes de ${appointment.customer_name}`"
                        @click="details = appointment"
                        class="flex items-start gap-3 sm:gap-4 min-w-0 flex-1 text-left rounded-xl -m-1 p-1 hover:bg-zinc-50 transition-colors"
                    >
                        <div class="w-[4.75rem] sm:w-20 shrink-0">
                            <p class="text-sm font-bold text-zinc-700">{{ appointment.start_time }}</p>
                            <p class="text-xs text-zinc-600">{{ formatDate(appointment.scheduled_date) }}</p>
                        </div>

                        <div class="w-1.5 self-stretch min-h-10 rounded-full shrink-0" :style="{ backgroundColor: appointment.service?.color || '#a1a1aa' }" />

                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-x-2 gap-y-1 flex-wrap">
                                <p class="font-semibold text-zinc-800 break-words min-w-0">{{ appointment.customer_name }}</p>
                                <StatusBadge :label="appointment.status.label" :color="appointment.status.color" />
                                <span v-if="appointment.customer_unsure" class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-100 text-amber-800">
                                    Confira para quem é
                                </span>
                                <span v-if="appointment.series_id" class="px-2 py-0.5 rounded-full text-[11px] font-semibold brand-soft">
                                    Recorrente
                                </span>
                                <span v-if="appointment.club" class="px-2 py-0.5 rounded-full text-[11px] font-semibold brand-soft" :title="appointment.club.plan">
                                    Assinatura
                                </span>
                                <span v-if="appointment.promotion" class="px-2 py-0.5 rounded-full text-[11px] font-semibold brand-soft" :title="appointment.promotion">
                                    Promoção
                                </span>
                                <span class="hidden sm:inline text-xs text-zinc-600 font-mono">{{ appointment.code }}</span>
                            </div>
                            <p class="text-xs text-zinc-600 mt-1 break-words">
                                {{ appointment.service?.name }} ·
                                {{ appointment.start_time }} às {{ appointment.end_time }}
                                <span v-if="appointment.club"> · coberto pelo {{ appointment.club.plan }}</span>
                                <span v-else-if="formatPrice(appointment.price)"> · {{ formatPrice(appointment.price) }}</span>
                            </p>
                            <p class="text-xs text-zinc-500 mt-0.5">{{ appointment.customer_phone }}</p>
                            <p v-if="appointment.professional || appointment.location" class="text-xs text-zinc-600 mt-0.5 break-words">
                                <span v-if="appointment.professional">{{ appointment.professional.name }}</span>
                                <span v-if="appointment.professional && appointment.location"> · </span>
                                <span v-if="appointment.location">{{ appointment.location.name }}</span>
                            </p>
                        </div>
                    </button>

                    <div class="flex items-center gap-2 shrink-0 pt-3 sm:pt-0 border-t sm:border-t-0 border-zinc-100">
                        <a
                            v-if="appointment.whatsapp_url"
                            :href="appointment.whatsapp_url"
                            target="_blank"
                            rel="noopener"
                            title="Avisar no WhatsApp"
                            class="p-2 rounded-lg text-green-600 hover:bg-green-50 transition-colors shrink-0"
                        >
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M17.5 14.4c-.3-.2-1.8-.9-2-1-.3-.1-.5-.2-.7.1-.2.3-.8 1-.9 1.2-.2.2-.3.2-.6.1-.3-.2-1.3-.5-2.4-1.5-.9-.8-1.5-1.8-1.7-2.1-.2-.3 0-.5.1-.6l.5-.6c.1-.2.2-.3.3-.5 0-.2 0-.4-.1-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.4s1.1 2.8 1.2 3c.2.2 2.1 3.2 5.1 4.5.7.3 1.3.5 1.7.6.7.2 1.4.2 1.9.1.6-.1 1.8-.7 2-1.5.3-.7.3-1.3.2-1.4-.1-.1-.3-.2-.6-.3ZM12 2a10 10 0 0 0-8.6 15L2 22l5.2-1.4A10 10 0 1 0 12 2Zm0 18.2c-1.6 0-3.1-.4-4.4-1.2l-.3-.2-3.1.8.8-3-.2-.3a8.2 8.2 0 1 1 7.2 3.9Z" />
                            </svg>
                        </a>
                        <select
                            value=""
                            :aria-label="`Alterar situação de ${appointment.customer_name}`"
                            @change="changeStatus(appointment, $event)"
                            class="flex-1 sm:flex-none rounded-lg border border-zinc-300 px-3 py-2.5 sm:py-1.5 text-xs font-semibold text-zinc-600 focus:outline-none focus:ring-2 focus:ring-teal-500 transition"
                            data-status-change
                        >
                            <option value="" disabled hidden>Alterar situação</option>
                            <option v-for="option in statuses.filter((item) => item.value !== appointment.status.value)" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </select>
                        <button
                            v-if="appointment.series_id"
                            type="button"
                            @click="destroySeries(appointment)"
                            title="Cancelar toda a recorrência"
                            class="p-2 rounded-lg text-zinc-500 hover:text-amber-600 hover:bg-amber-50 transition-colors shrink-0"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 2.1 21 6l-4 3.9M3 11V9a3 3 0 0 1 3-3h15M7 21.9 3 18l4-3.9M21 13v2a3 3 0 0 1-3 3H3" />
                            </svg>
                        </button>
                        <button
                            type="button"
                            @click="destroy(appointment)"
                            title="Remover agendamento"
                            class="p-2 rounded-lg text-zinc-500 hover:text-red-500 hover:bg-red-50 transition-colors shrink-0"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2m2 0v12a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2V7" />
                            </svg>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <EmptyState
            v-else-if="view === 'proximos'"
            :title="`Nenhum ${noun} daqui para a frente`"
            description="Divulgue a página pública para receber reservas."
        >
            <template #action>
                <button
                    type="button"
                    @click="showPeriod('anteriores')"
                    class="px-4 py-2.5 rounded-xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50 transition-colors"
                >
                    Ver anteriores
                </button>
            </template>
        </EmptyState>

        <EmptyState
            v-else
            :title="view === 'anteriores' ? `Nenhum ${noun} anterior` : `Nenhum ${noun} encontrado`"
            :description="view === 'anteriores' ? '' : 'Ajuste os filtros para ver mais resultados.'"
        />

        <AppointmentDetails :appointment="details" @close="details = null" />
    </PanelLayout>
</template>
