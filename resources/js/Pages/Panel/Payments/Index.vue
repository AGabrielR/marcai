<script setup>
import { computed, ref } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import RefreshButton from '@/Components/RefreshButton.vue'
import KpiStrip from '@/Components/KpiStrip.vue'
import { formatDate, formatMoney as money } from '@/format'

const props = defineProps({
    pending: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({}) },
    methods: { type: Array, default: () => [] },
    alerts: { type: Object, default: () => ({}) },
})

const page = usePage()
const labels = computed(() => page.props.tenant?.labels || {})

const confirming = ref(null)
const method = ref(null)



function open(appointment) {
    confirming.value = appointment
    method.value = null
}

function confirm() {
    router.patch(
        `/painel/agendamentos/${confirming.value.id}/pagamento`,
        { payment_method: method.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                confirming.value = null
            },
        }
    )
}

function markCharged(appointment) {
    router.patch(`/painel/agendamentos/${appointment.id}/cobrado`, {}, { preserveScroll: true })
}
</script>

<template>
    <Head title="A receber" />

    <PanelLayout
        title="A receber"
        :subtitle="`${labels.booking === 'Pedidos' ? 'Pedidos entregues' : 'Atendimentos concluídos'} que ainda não foram pagos`"
    >
        <template #actions>
            <div class="hidden sm:block">
                <RefreshButton :only="['pending', 'summary']" />
            </div>
        </template>

        <KpiStrip :items="[{ label: 'Total a receber', value: money(summary.total), tone: 'amber' }, { label: 'Em aberto', value: summary.count || 0 }]">
            <RefreshButton :only="['pending', 'summary']" />
        </KpiStrip>

        <div class="hidden sm:grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
            <div class="surface px-4 sm:px-5 py-4">
                <p class="text-xl sm:text-2xl font-bold text-zinc-900">{{ summary.count || 0 }}</p>
                <p class="text-xs text-zinc-500 mt-0.5">Em aberto</p>
            </div>
            <div class="surface px-4 sm:px-5 py-4">
                <p class="text-base min-[360px]:text-xl sm:text-2xl font-bold text-amber-600 break-words">{{ money(summary.total) }}</p>
                <p class="text-xs text-zinc-500 mt-0.5">Total a receber</p>
            </div>
            <div class="surface px-4 sm:px-5 py-4">
                <p class="text-xl sm:text-2xl font-bold text-zinc-900">{{ summary.overdue || 0 }}</p>
                <p class="text-xs text-zinc-500 mt-0.5">De dias anteriores</p>
            </div>
            <div class="surface px-4 sm:px-5 py-4">
                <p class="text-2xl font-bold text-zinc-900">{{ alerts.enabled ? `${alerts.hours}h` : 'Off' }}</p>
                <p class="text-xs text-zinc-500 mt-0.5">Aviso automático</p>
            </div>
        </div>

        <div v-if="pending.length" class="space-y-2.5">
            <div v-for="appointment in pending" :key="appointment.id" class="surface-row px-4 sm:px-5 py-4">
                <div class="flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-4">
                    <div class="w-24 shrink-0">
                        <p class="text-sm font-bold text-amber-600">{{ money(appointment.amount_due) }}</p>
                        <p class="text-xs text-zinc-600">{{ formatDate(appointment.scheduled_date) }}</p>
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-x-2 gap-y-1 flex-wrap">
                            <p class="font-semibold text-zinc-800 break-words min-w-0">{{ appointment.customer_name }}</p>
                            <span
                                v-if="appointment.charged_at"
                                class="px-2 py-0.5 rounded-full text-xs font-semibold bg-blue-50 text-blue-700"
                            >
                                Cobrado em {{ appointment.charged_at }}
                            </span>
                        </div>
                        <p class="text-xs text-zinc-600 mt-1 break-words">
                            <template v-if="appointment.items?.length">
                                {{ appointment.items.map((item) => `${item.quantity}x ${item.name}`).join(', ') }}
                            </template>
                            <template v-else>{{ appointment.service?.name }}</template>
                        </p>
                        <p class="text-xs text-zinc-500 mt-0.5">{{ appointment.customer_phone }}</p>
                        <p v-if="appointment.fulfillment || appointment.professional" class="text-xs text-zinc-600 break-words">
                            <span v-if="appointment.fulfillment">{{ appointment.fulfillment.label }}</span>
                            <span v-if="appointment.fulfillment && appointment.professional"> · </span>
                            <span v-if="appointment.professional">{{ appointment.professional.name }}</span>
                        </p>
                    </div>

                    <div class="flex items-center gap-2 shrink-0 pt-3 sm:pt-0 border-t sm:border-t-0 border-zinc-100">
                        <a
                            v-if="appointment.whatsapp_charge_url"
                            :href="appointment.whatsapp_charge_url"
                            target="_blank"
                            rel="noopener"
                            title="Cobrar pelo WhatsApp"
                            class="p-2 rounded-lg text-green-600 hover:bg-green-50 transition-colors"
                            @click="markCharged(appointment)"
                        >
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M17.5 14.4c-.3-.2-1.8-.9-2-1-.3-.1-.5-.2-.7.1-.2.3-.8 1-.9 1.2-.2.2-.3.2-.6.1-.3-.2-1.3-.5-2.4-1.5-.9-.8-1.5-1.8-1.7-2.1-.2-.3 0-.5.1-.6l.5-.6c.1-.2.2-.3.3-.5 0-.2 0-.4-.1-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.4s1.1 2.8 1.2 3c.2.2 2.1 3.2 5.1 4.5.7.3 1.3.5 1.7.6.7.2 1.4.2 1.9.1.6-.1 1.8-.7 2-1.5.3-.7.3-1.3.2-1.4-.1-.1-.3-.2-.6-.3ZM12 2a10 10 0 0 0-8.6 15L2 22l5.2-1.4A10 10 0 1 0 12 2Zm0 18.2c-1.6 0-3.1-.4-4.4-1.2l-.3-.2-3.1.8.8-3-.2-.3a8.2 8.2 0 1 1 7.2 3.9Z" />
                            </svg>
                        </a>
                        <button
                            type="button"
                            @click="open(appointment)"
                            class="px-3.5 py-2 rounded-xl brand-solid text-sm font-semibold transition-colors"
                        >
                            Confirmar pagamento
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <EmptyState
            v-else
            title="Nada a receber"
            description="Todo pedido entregue já está pago. Quando algum ficar em aberto, ele aparece aqui e você recebe um aviso."
        />

        <Teleport to="body">
            <div v-if="confirming" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center px-4 pb-5 sm:pb-0">
                <div class="absolute inset-0 bg-black/50" @click="confirming = null" />

                <div class="relative surface w-full max-w-sm p-5 sm:p-6">
                    <h2 class="text-base font-bold text-zinc-900">Confirmar pagamento</h2>
                    <p class="text-xs text-zinc-500 mt-0.5 mb-5">
                        {{ confirming.customer_name }} · {{ money(confirming.amount_due) }}
                    </p>

                    <p class="text-xs font-semibold text-zinc-500 mb-2">Como foi pago</p>

                    <div class="grid grid-cols-2 gap-2 mb-6">
                        <button
                            v-for="option in methods"
                            :key="option.value"
                            type="button"
                            @click="method = option.value"
                            class="px-3 py-2.5 rounded-xl text-sm font-semibold border transition-all"
                            :class="method === option.value
                                ? 'brand-solid'
                                : 'bg-white text-zinc-600 border-zinc-300 hover:border-zinc-400'"
                        >
                            {{ option.label }}
                        </button>
                    </div>

                    <div class="flex flex-col sm:flex-row gap-3">
                        <button
                            type="button"
                            @click="confirm"
                            class="flex-1 px-5 py-2.5 brand-solid text-sm font-semibold rounded-xl transition-colors"
                        >
                            Marcar como pago
                        </button>
                        <button
                            type="button"
                            class="px-5 py-2.5 rounded-xl border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50 transition-colors"
                            @click="confirming = null"
                        >
                            Fechar
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </PanelLayout>
</template>
